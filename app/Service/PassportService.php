<?php

declare(strict_types=1);
/**
 * This file is part of MineAdmin.
 *
 * @link     https://www.mineadmin.com
 * @document https://doc.mineadmin.com
 * @contact  root@imoi.cn
 * @license  https://github.com/mineadmin/MineAdmin/blob/master/LICENSE
 */

namespace App\Service;

use App\Exception\BusinessException;
use App\Exception\JwtInBlackException;
use App\Http\Common\ResultCode;
use App\Model\Enums\User\Status;
use App\Model\Enums\User\Type;
use App\Model\Permission\Department;
use App\Model\Permission\Position;
use App\Model\Permission\Role;
use App\Model\Permission\User;
use App\Repository\Permission\UserRepository;
use Lcobucci\JWT\Builder;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\UnencryptedToken;
use Mine\Jwt\Factory;
use Mine\Jwt\JwtInterface;
use Mine\JwtAuth\Event\UserLoginEvent;
use Mine\JwtAuth\Interfaces\CheckTokenInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final class PassportService extends IService implements CheckTokenInterface
{
    /**
     * @var string jwt场景
     */
    private string $jwt = 'default';

    public function __construct(
        protected readonly UserRepository $repository,
        protected readonly Factory $jwtFactory,
        protected readonly EventDispatcherInterface $dispatcher,
        private readonly LoginSessionService $sessions
    ) {}

    /**
     * @return array<string,int|string>
     */
    public function login(string $username, string $password, Type $userType = Type::SYSTEM, string $ip = '0.0.0.0', string $browser = 'unknown', string $os = 'unknown'): array
    {
        $user = $this->repository->findByUnameType($username, $userType);
        $result = $this->repository->withLockedUser($user->id, function (User $lockedUser) use ($password, $ip, $os, $browser): array {
            if (! $lockedUser->verifyPassword($password)) {
                $this->dispatcher->dispatch(new UserLoginEvent($lockedUser, $ip, $os, $browser, false));
                throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, trans('auth.password_error'));
            }
            if ($lockedUser->status->isDisable()) {
                throw new BusinessException(ResultCode::DISABLED);
            }
            $sid = bin2hex(random_bytes(16));
            [$access, $refresh] = $this->issueTokens((string) $lockedUser->id, $sid);
            $this->sessions->open($lockedUser, $sid, $this->validUntil($access, $refresh));
            return $this->tokenResponse($access, $refresh);
        });
        $this->dispatcher->dispatch(new UserLoginEvent($user, $ip, $os, $browser));
        return $result;
    }

    /**
     * @return array<string,mixed>
     */
    public function formatUserInfo(?User $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        return [
            'id' => $user->id,
            'username' => $user->username,
            'nickname' => $user->nickname,
            'avatar' => $user->avatar,
            'signed' => $user->signed,
            'backend_setting' => $user->backend_setting,
            'phone' => $user->phone,
            'email' => $user->email,
            'departments' => $this->getUserDepartments($user),
            'positions' => $this->getUserPositions($user),
            'roles' => $this->getUserRoles($user),
        ];
    }

    public function checkJwt(UnencryptedToken $token): void
    {
        $this->getJwt()->hasBlackList($token) && throw new JwtInBlackException();
        $this->sessions->check($token);
    }

    public function logout(UnencryptedToken $token): void
    {
        $this->sessions->logout($token);
        $this->getJwt()->addBlackList($token);
    }

    public function getJwt(): JwtInterface
    {
        return $this->jwtFactory->get($this->jwt);
    }

    /**
     * @return array<string,int|string>
     */
    public function refreshToken(UnencryptedToken $token): array
    {
        $this->checkJwt($token);
        [$access, $refresh] = $this->issueTokens(
            $token->claims()->get(RegisteredClaims::ID),
            $token->claims()->get('sid')
        );
        $this->getJwt()->addBlackList($token);
        $this->sessions->refresh($token, $this->validUntil($access, $refresh));
        return $this->tokenResponse($access, $refresh);
    }

    /** @return array{UnencryptedToken, UnencryptedToken} */
    private function issueTokens(string $userId, string $sid): array
    {
        $claims = static fn (Builder $builder): Builder => $builder
            ->withClaim('sid', $sid)->withClaim('nonce', bin2hex(random_bytes(16)));
        return [
            $this->getJwt()->builderAccessToken($userId, $claims),
            $this->getJwt()->builderRefreshToken($userId, $claims),
        ];
    }

    private function validUntil(UnencryptedToken $access, UnencryptedToken $refresh): int
    {
        // 当前 JWT 解析器使用 ttl / refresh_ttl 作为 leeway，登记覆盖两种实际接受窗口。
        return max(
            $access->claims()->get(RegisteredClaims::EXPIRATION_TIME)->getTimestamp() + (int) $this->getJwt()->getConfig('ttl', 3600),
            $refresh->claims()->get(RegisteredClaims::EXPIRATION_TIME)->getTimestamp() + (int) $this->getJwt()->getConfig('refresh_ttl', 7200)
        ) + 1;
    }

    /** @return array{access_token: string, refresh_token: string, expire_at: int} */
    private function tokenResponse(UnencryptedToken $access, UnencryptedToken $refresh): array
    {
        return [
            'access_token' => $access->toString(),
            'refresh_token' => $refresh->toString(),
            'expire_at' => (int) $this->getJwt()->getConfig('ttl', 0),
        ];
    }

    /**
     * @return array<int,array{id:int,name:string}>
     */
    private function getUserDepartments(User $user): array
    {
        return $user->department()
            ->select(['department.id', 'department.name'])
            ->orderBy('department.id')
            ->get()
            ->map(static fn (Department $department): array => [
                'id' => $department->id,
                'name' => $department->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int,array{id:int,dept_id:int,name:string}>
     */
    private function getUserPositions(User $user): array
    {
        return $user->position()
            ->select(['position.id', 'position.dept_id', 'position.name'])
            ->orderBy('position.id')
            ->get()
            ->map(static fn (Position $position): array => [
                'id' => $position->id,
                'dept_id' => $position->dept_id,
                'name' => $position->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int,array{id:int,code:string,name:string}>
     */
    private function getUserRoles(User $user): array
    {
        return $user->roles()
            ->where('role.status', Status::Normal->value)
            ->select(['role.id', 'role.code', 'role.name'])
            ->orderBy('role.sort')
            ->get()
            ->map(static fn (Role $role): array => [
                'id' => $role->id,
                'code' => $role->code,
                'name' => $role->name,
            ])
            ->values()
            ->all();
    }
}
