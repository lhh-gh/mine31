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
use App\Model\Permission\User;
use App\Repository\Permission\UserRepository;
use Hyperf\Redis\RedisFactory;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\UnencryptedToken;

final class LoginSessionService
{
    // 所有会话变更在一个脚本内完成；刷新只延长已有会话，不能恢复撤销的 sid。
    private const SCRIPT = <<<'LUA'
        local action, sid = ARGV[1], ARGV[2]
        local deadline = tonumber(ARGV[3])
        if ARGV[4] ~= '' and redis.call('GET', KEYS[2]) ~= ARGV[4] then
            return -1
        end
        local now = tonumber(redis.call('TIME')[1])
        local current = tonumber(redis.call('ZSCORE', KEYS[1], sid))
        if action == 'check' then
            return current and current > now and 1 or 0
        end
        if action ~= 'login' and action ~= 'logout' and (not current or current <= now) then
            return 0
        end
        if (action == 'login' or action == 'refresh') and (not deadline or deadline <= now) then
            return 0
        end
        redis.call('ZREMRANGEBYSCORE', KEYS[1], '-inf', now)
        if action == 'login' then
            if ARGV[5] == '0' then redis.call('DEL', KEYS[1]) end
            redis.call('ZADD', KEYS[1], deadline, sid)
        elseif action == 'settings' then
            if ARGV[5] == '0' then
                redis.call('DEL', KEYS[1])
                redis.call('ZADD', KEYS[1], current, sid)
            end
        elseif action == 'refresh' then
            redis.call('ZADD', KEYS[1], math.max(current, deadline), sid)
        elseif action == 'logout' then
            redis.call('ZREM', KEYS[1], sid)
        end
        local last = redis.call('ZREVRANGE', KEYS[1], 0, 0, 'WITHSCORES')
        if #last > 0 then
            redis.call('EXPIREAT', KEYS[1], math.ceil(tonumber(last[2])))
        else
            redis.call('DEL', KEYS[1])
        end
        return 1
        LUA;

    public function __construct(
        private readonly RedisFactory $redisFactory,
        private readonly UserRepository $repository
    ) {}

    /** 调用方必须持有该账号的数据库行锁。 */
    public function open(User $user, string $sid, int $validUntil): void
    {
        $sequence = $this->nextSequence($user->id);
        $this->execute($user->id, 'login', $sid, $validUntil, $sequence, $user->allow_multi_device_login);
    }

    public function check(UnencryptedToken $token): void
    {
        [$userId, $sid] = $this->identity($token);
        $this->execute($userId, 'check', $sid);
    }

    public function refresh(UnencryptedToken $token, int $validUntil): void
    {
        [$userId, $sid] = $this->identity($token);
        $this->execute($userId, 'refresh', $sid, $validUntil);
    }

    public function logout(UnencryptedToken $token): void
    {
        [$userId, $sid] = $this->identity($token);
        $this->execute($userId, 'logout', $sid);
    }

    /** @return array{allow_multi_device_login: bool} */
    public function settings(int $userId): array
    {
        $user = $this->repository->findLoginSettings($userId);
        $this->assertEnabledUser($user);
        return ['allow_multi_device_login' => $user->allow_multi_device_login];
    }

    /** @return array{allow_multi_device_login: bool} */
    public function updateSettings(UnencryptedToken $token, bool $allow): array
    {
        [$userId, $sid] = $this->identity($token);
        return $this->repository->withLockedUser($userId, function (User $user) use ($sid, $allow): array {
            $this->assertEnabledUser($user);
            $this->execute($user->id, 'check', $sid);
            $sequence = $this->nextSequence($user->id);
            $user->allow_multi_device_login = $allow;
            $user->save();
            // 数据库回滚不能恢复已经撤销的会话；失败后由页面复读实际设置。
            $this->execute($user->id, 'settings', $sid, 0, $sequence, $allow);
            return ['allow_multi_device_login' => $allow];
        });
    }

    private function assertEnabledUser(User $user): void
    {
        if ($user->status->isDisable()) {
            throw new BusinessException(ResultCode::DISABLED);
        }
    }

    /** @return array{int, string} */
    private function identity(UnencryptedToken $token): array
    {
        $userId = $token->claims()->get(RegisteredClaims::ID);
        $sid = $token->claims()->get('sid');
        if (! \is_string($userId) || ! ctype_digit($userId) || (int) $userId < 1
            || ! \is_string($sid) || ! preg_match('/^[a-f0-9]{32}$/D', $sid)) {
            throw new JwtInBlackException();
        }
        return [(int) $userId, $sid];
    }

    private function nextSequence(int $userId): int
    {
        // 不随会话过期，阻止超时后延迟到达的旧登录/设置脚本覆盖后续操作。
        $sequence = $this->redisFactory->get('default')->incr($this->key($userId, 'sequence'));
        if (! \is_int($sequence) || $sequence < 1) {
            throw new \RuntimeException('Unable to allocate login session sequence.');
        }
        return $sequence;
    }

    private function execute(int $userId, string $action, string $sid, int $validUntil = 0, ?int $sequence = null, bool $allow = true): void
    {
        $result = $this->redisFactory->get('default')->eval(self::SCRIPT, [
            $this->key($userId, 'sessions'), $this->key($userId, 'sequence'),
            $action, $sid, $validUntil, $sequence === null ? '' : (string) $sequence, $allow ? '1' : '0',
        ], 2);
        if ($result === 0) {
            throw new JwtInBlackException();
        }
        if ($result !== 1) {
            throw new \RuntimeException('Unable to update login session.');
        }
    }

    private function key(int $userId, string $suffix): string
    {
        return 'passport:{default:' . $userId . '}:' . $suffix;
    }
}
