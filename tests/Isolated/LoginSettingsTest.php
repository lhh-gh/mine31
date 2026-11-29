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

namespace HyperfTests\Isolated;

use App\Exception\BusinessException;
use App\Exception\JwtInBlackException;
use App\Http\Admin\Request\Permission\LoginSettingsRequest;
use App\Http\Common\Middleware\AccessTokenMiddleware;
use App\Http\Common\Middleware\RefreshTokenMiddleware;
use App\Model\Permission\User;
use App\Repository\Permission\UserRepository;
use App\Service\LoginSessionService;
use App\Service\PassportService;
use Hyperf\Cache\CacheManager;
use Hyperf\Cache\Driver\DriverInterface;
use Hyperf\Config\Config;
use Hyperf\Context\ApplicationContext;
use Hyperf\Contract\TranslatorInterface;
use Hyperf\Database\Connection;
use Hyperf\Database\ConnectionResolver;
use Hyperf\Database\ConnectionResolverInterface;
use Hyperf\Database\Query\Builder;
use Hyperf\Database\Query\Grammars\Grammar;
use Hyperf\Database\Query\Grammars\MySqlGrammar;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Grammars\MySqlGrammar as MySqlSchemaGrammar;
use Hyperf\HttpMessage\Server\Request;
use Hyperf\HttpMessage\Server\Response;
use Hyperf\Redis\RedisFactory;
use Hyperf\Redis\RedisProxy;
use Hyperf\Support\Fluent;
use Hyperf\Validation\Validator;
use Lcobucci\JWT\Builder as JwtBuilder;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\UnencryptedToken;
use Mine\Jwt\AccessTokenConstraint;
use Mine\Jwt\Clock;
use Mine\Jwt\Factory;
use Mine\Jwt\Jwt;
use Mine\Jwt\RefreshTokenConstraint;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 不加载项目容器/.env；所有数据在内存 SQLite 和临时 Unix socket Redis 中。
 * @internal
 * @coversNothing
 */
final class LoginSettingsTest extends TestCase
{
    private static string $directory;

    private static mixed $process;

    private \Redis $redis;

    private IsolatedRedisProxy $proxy;

    private Connection $connection;

    private LoginSessionService $sessions;

    private PassportService $passport;

    private Factory $jwtFactory;

    private ContainerInterface $container;

    private ?ContainerInterface $previousContainer = null;

    private array $blacklist = [];

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir() . '/mine31-login-' . bin2hex(random_bytes(6));
        mkdir(self::$directory, 0o700);
        self::$process = proc_open([
            'redis-server', '--port', '0', '--unixsocket', self::$directory . '/redis.sock',
            '--unixsocketperm', '700', '--save', '', '--appendonly', 'no', '--dir', self::$directory,
        ], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
        if (! \is_resource(self::$process)) {
            throw new \RuntimeException('Unable to start isolated Redis.');
        }
        for ($attempt = 0; $attempt < 100; ++$attempt) {
            if (file_exists(self::$directory . '/redis.sock')) {
                return;
            }
            usleep(20000);
        }
        throw new \RuntimeException('Isolated Redis did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (\is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
        }
        if (file_exists(self::$directory . '/redis.sock')) {
            unlink(self::$directory . '/redis.sock');
        }
        rmdir(self::$directory);
    }

    protected function setUp(): void
    {
        $this->previousContainer = ApplicationContext::hasContainer() ? ApplicationContext::getContainer() : null;
        $this->redis = new \Redis();
        $this->redis->connect(self::$directory . '/redis.sock');
        $this->redis->flushDB(); // 仅限本测试创建的无 TCP 监听 Redis 进程。
        $this->proxy = new IsolatedRedisProxy($this->redis);
        $redisFactory = $this->getMockBuilder(RedisFactory::class)->disableOriginalConstructor()->onlyMethods(['get'])->getMock();
        $redisFactory->method('get')->with('default')->willReturn($this->proxy);
        $this->connection = new Connection(new \PDO('sqlite::memory:'));
        $this->connection->setQueryGrammar(new IsolatedSqliteGrammar());
        $this->connection->statement('CREATE TABLE user (id INTEGER PRIMARY KEY, username TEXT, password TEXT, user_type INTEGER DEFAULT 100, status INTEGER DEFAULT 1, allow_multi_device_login INTEGER NOT NULL DEFAULT 1, backend_setting TEXT, created_at TEXT, updated_at TEXT)');
        $password = password_hash('test-password', \PASSWORD_DEFAULT);
        $this->connection->insert('INSERT INTO user (id, username, password) VALUES (1, ?, ?), (2, ?, ?)', ['alice', $password, 'bob', $password]);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(static fn (object $event): object => $event);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $key): string => $key);
        $driver = $this->createMock(DriverInterface::class);
        $driver->method('has')->willReturnCallback(fn (string $key): bool => isset($this->blacklist[$key]));
        $driver->method('set')->willReturnCallback(function (string $key): bool {
            $this->blacklist[$key] = true;
            return true;
        });
        $manager = $this->getMockBuilder(CacheManager::class)->disableOriginalConstructor()->onlyMethods(['getDriver'])->getMock();
        $manager->method('getDriver')->willReturn($driver);
        $this->container = new IsolatedContainer([
            ConnectionResolverInterface::class => new ConnectionResolver(['default' => $this->connection]),
            EventDispatcherInterface::class => $dispatcher,
            TranslatorInterface::class => $translator,
        ], $manager);
        ApplicationContext::setContainer($this->container);
        $repository = new UserRepository(new User());
        $this->sessions = new LoginSessionService($redisFactory, $repository);
        $config = new Config(['jwt' => ['default' => [
            'alg' => new Sha256(), 'key' => InMemory::plainText(str_repeat('isolated-test-key', 4)),
            'ttl' => 180, 'refresh_ttl' => 60, 'blacklist' => ['enable' => true, 'connection' => 'default', 'ttl' => 361],
        ]]]);
        $this->jwtFactory = new Factory($config);
        $this->passport = new PassportService($repository, $this->jwtFactory, $dispatcher, $this->sessions);
    }

    protected function tearDown(): void
    {
        $this->redis->close();
        if ($this->previousContainer !== null) {
            ApplicationContext::setContainer($this->previousContainer);
        }
    }

    public function testAccountModesAndReopeningNeverRestoreRevokedSessions(): void
    {
        $a = $this->login();
        $b = $this->login();
        $other = $this->login('bob');
        self::assertTrue($this->sessions->settings(1)['allow_multi_device_login']);
        self::assertNotSame($a[0]->claims()->get('sid'), $b[0]->claims()->get('sid'));
        $this->passport->checkJwt($a[0]);
        $this->passport->checkJwt($b[0]);
        self::assertFalse($this->sessions->updateSettings($a[0], false)['allow_multi_device_login']);
        $this->passport->checkJwt($a[0]);
        $this->assertRejected(fn () => $this->passport->checkJwt($b[0]));
        $this->assertRejected(fn () => $this->passport->refreshToken($b[1]));
        $this->assertRejected(fn () => $this->sessions->updateSettings($b[0], true));
        $c = $this->login();
        $this->assertRejected(fn () => $this->passport->checkJwt($a[0]));
        $this->assertRejected(fn () => $this->passport->refreshToken($a[1]));
        $this->sessions->updateSettings($c[0], true);
        $d = $this->login();
        $this->passport->checkJwt($c[0]);
        $this->passport->checkJwt($d[0]);
        $this->passport->checkJwt($other[0]);
        $this->assertRejected(fn () => $this->passport->checkJwt($b[0]));
        self::assertTrue($this->sessions->settings(2)['allow_multi_device_login']);
    }

    public function testLogoutRevokesEntireSessionAndDelayedLogoutDoesNotRevokeNewLogin(): void
    {
        $a = $this->login();
        $b = $this->login();
        $response = $this->passport->refreshToken($a[1]);
        $access = $this->passport->getJwt()->parserAccessToken($response['access_token']);
        $refresh = $this->passport->getJwt()->parserRefreshToken($response['refresh_token']);
        self::assertSame($a[0]->claims()->get('sid'), $access->claims()->get('sid'));
        self::assertNotSame($a[1]->toString(), $refresh->toString());
        $this->assertRejected(fn () => $this->passport->refreshToken($a[1]));
        $this->passport->logout($a[0]);
        $this->assertRejected(fn () => $this->passport->checkJwt($access));
        $this->assertRejected(fn () => $this->passport->refreshToken($refresh));
        $c = $this->login();
        $this->sessions->logout($a[0]);
        $this->passport->checkJwt($b[0]);
        $this->passport->checkJwt($c[0]);
    }

    public function testWrongPasswordAndDisabledAccountCannotReplaceCurrentLogin(): void
    {
        $a = $this->login();
        $this->sessions->updateSettings($a[0], false);
        try {
            $this->passport->login('alice', 'wrong-password');
            self::fail('Wrong password was accepted.');
        } catch (BusinessException) {
            $this->passport->checkJwt($a[0]);
        }
        $this->connection->update('UPDATE user SET status = 2 WHERE id = 1');
        try {
            $this->passport->login('alice', 'test-password');
            self::fail('Disabled account was accepted.');
        } catch (BusinessException) {
            self::assertSame(1, $this->redis->zCard('passport:{default:1}:sessions'));
        }
        $this->expectException(BusinessException::class);
        $this->sessions->updateSettings($a[0], true);
    }

    public function testStrictBooleanValidationAndProfileWritesCannotChangeLoginMode(): void
    {
        $request = new LoginSettingsRequest($this->container);
        $translator = $this->container->get(TranslatorInterface::class);
        foreach ([true, false] as $value) {
            $validator = new Validator($translator, ['allow_multi_device_login' => $value, 'user_id' => 2, 'sid' => 'untrusted'], $request->rules());
            self::assertTrue($validator->passes());
            self::assertSame(['allow_multi_device_login' => $value], $validator->validated());
        }
        foreach ([null, 0, 1, 'true', 'false', '0', '1', [], ''] as $value) {
            self::assertFalse((new Validator($translator, ['allow_multi_device_login' => $value], $request->rules()))->passes());
        }
        self::assertFalse((new Validator($translator, [], $request->rules()))->passes());
        $user = (new User())->newQuery()->findOrFail(1);
        $user->fill(['allow_multi_device_login' => false, 'backend_setting' => ['theme' => 'dark']])->save();
        self::assertTrue($this->sessions->settings(1)['allow_multi_device_login']);
    }

    public function testRefreshCannotRecreateSessionRevokedAfterInitialValidation(): void
    {
        $a = $this->login();
        $b = $this->login();
        $this->proxy->before = function (string $command, array $arguments) use ($a): void {
            if ($command === 'eval' && $arguments[1][2] === 'refresh') {
                $this->proxy->before = null;
                $this->sessions->updateSettings($a[0], false);
            }
        };
        $this->assertRejected(fn () => $this->passport->refreshToken($b[1]));
        self::assertSame(1, $this->redis->zCard('passport:{default:1}:sessions'));
        $this->passport->checkJwt($a[0]);
    }

    public function testDelayedLoginScriptCannotOverwriteNewerSingleSession(): void
    {
        $a = $this->login();
        $this->sessions->updateSettings($a[0], false);
        $newSid = bin2hex(random_bytes(16));
        $this->proxy->before = function (string $command, array $arguments) use ($newSid): void {
            if ($command === 'eval' && $arguments[1][2] === 'login') {
                $this->proxy->before = null;
                $args = $arguments[1];
                $args[3] = $newSid;
                $args[5] = (string) $this->redis->incr($args[1]);
                self::assertSame(1, $this->redis->eval($arguments[0], $args, 2));
            }
        };
        try {
            $this->login();
            self::fail('A superseded login returned success.');
        } catch (\RuntimeException) {
            self::assertSame([$newSid], $this->redis->zRange('passport:{default:1}:sessions', 0, -1));
        }
    }

    public function testRedisFailuresRollbackSettingAndNeverRestoreRevokedSessions(): void
    {
        $a = $this->login();
        $b = $this->login();
        foreach (['before', 'after'] as $phase) {
            $this->proxy->{$phase} = static function (string $command, array $arguments): void {
                if ($command === 'eval' && $arguments[1][2] === 'settings') {
                    throw new \RuntimeException('Injected Redis timeout.');
                }
            };
            try {
                $this->sessions->updateSettings($a[0], false);
                self::fail('Unconfirmed save returned success.');
            } catch (\RuntimeException) {
                $this->proxy->{$phase} = null;
                self::assertTrue($this->sessions->settings(1)['allow_multi_device_login']);
                $this->passport->checkJwt($a[0]);
                if ($phase === 'before') {
                    $this->passport->checkJwt($b[0]);
                } else {
                    $this->assertRejected(fn () => $this->passport->checkJwt($b[0]));
                    $this->sessions->updateSettings($a[0], true);
                    $this->assertRejected(fn () => $this->passport->refreshToken($b[1]));
                }
            }
        }
        $this->proxy->before = static fn () => throw new \RedisException('Injected connection failure.');
        $this->expectException(\RedisException::class);
        $this->passport->checkJwt($a[0]);
    }

    public function testValidityCoversLeewayAndDoesNotShortenOtherSessions(): void
    {
        $a = $this->login();
        $sid = $a[0]->claims()->get('sid');
        $key = 'passport:{default:1}:sessions';
        self::assertGreaterThanOrEqual($a[0]->claims()->get(RegisteredClaims::EXPIRATION_TIME)->getTimestamp() + 180, $this->redis->zScore($key, $sid));
        $longer = time() + 1000;
        $this->sessions->refresh($a[1], $longer);
        $this->login();
        self::assertGreaterThanOrEqual(998, $this->redis->ttl($key));
        $this->sessions->refresh($a[1], time() + 20);
        self::assertSame((float) $longer, $this->redis->zScore($key, $sid));
        $this->redis->zAdd($key, time() - 1, $sid);
        $this->assertRejected(fn () => $this->sessions->check($a[0]));
        $this->assertRejected(fn () => $this->sessions->refresh($a[1], $longer));
        $this->redis->del($key);
        $this->assertRejected(fn () => $this->passport->checkJwt($a[0]));
        $legacy = $this->passport->getJwt()->builderAccessToken('1');
        $this->assertRejected(fn () => $this->passport->checkJwt($legacy));
    }

    public function testProductionLockQueryUsesPrimaryAndForUpdate(): void
    {
        $query = (new User())->newQuery()->useWritePdo()->lockForUpdate()->where('id', 1)->getQuery();
        $query->grammar = new MySqlGrammar();
        self::assertStringEndsWith('for update', $query->toSql());
        self::assertTrue($query->useWritePdo);
    }

    public function testBothTokenMiddlewaresEnforceSessionRevocation(): void
    {
        $a = $this->login();
        $b = $this->login();
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new Response())->withHeader('X-Session', $request->getAttribute('token')->claims()->get('sid'));
            }
        };
        $middlewares = [new AccessTokenMiddleware($this->jwtFactory, $this->passport), new RefreshTokenMiddleware($this->jwtFactory, $this->passport)];
        foreach ($middlewares as $index => $middleware) {
            $request = (new Request('GET', '/'))->withHeader('Authorization', 'Bearer ' . $b[$index]->toString());
            self::assertSame($b[$index]->claims()->get('sid'), $middleware->process($request, $handler)->getHeaderLine('X-Session'));
        }
        $this->sessions->updateSettings($a[0], false);
        foreach ($middlewares as $index => $middleware) {
            $request = (new Request('GET', '/'))->withHeader('Authorization', 'Bearer ' . $b[$index]->toString());
            $this->assertRejected(static fn () => $middleware->process($request, $handler));
        }
    }

    public function testRefreshLeewayDoesNotLoseAnAcceptedSession(): void
    {
        $sid = bin2hex(random_bytes(16));
        $jwt = $this->passport->getJwt();
        $token = $jwt->builderRefreshToken('1', static fn (JwtBuilder $builder): JwtBuilder => $builder
            ->withClaim('sid', $sid)->expiresAt(new \DateTimeImmutable('-30 seconds')));
        $user = (new User())->newQuery()->findOrFail(1);
        $this->sessions->open($user, $sid, time() + 31);
        $this->passport->checkJwt($jwt->parserRefreshToken($token->toString()));
        self::assertGreaterThan(0, $this->redis->ttl('passport:{default:1}:sessions'));
    }

    public function testMigrationDefaultAndRollbackOnIsolatedDatabase(): void
    {
        require_once \dirname(__DIR__, 2) . '/databases/migrations/2026_11_29_000001_add_allow_multi_device_login_to_user.php';
        $this->connection->statement('ALTER TABLE user DROP COLUMN allow_multi_device_login');
        $this->connection->setSchemaGrammar(new IsolatedSqliteSchemaGrammar());
        $migration = new \AddAllowMultiDeviceLoginToUser();
        $migration->up();
        self::assertTrue($this->sessions->settings(1)['allow_multi_device_login']);
        $this->connection->insert('INSERT INTO user (id, username) VALUES (3, ?)', ['new-user']);
        self::assertTrue($this->sessions->settings(3)['allow_multi_device_login']);
        $columns = $this->connection->select('PRAGMA table_info(user)');
        $column = array_values(array_filter($columns, static fn (object $column): bool => $column->name === 'allow_multi_device_login'))[0];
        self::assertSame(1, $column->notnull);
        $migration->down();
        self::assertCount(0, array_filter($this->connection->select('PRAGMA table_info(user)'), static fn (object $column): bool => $column->name === 'allow_multi_device_login'));
    }

    /** @return array{UnencryptedToken, UnencryptedToken} */
    private function login(string $username = 'alice'): array
    {
        $result = $this->passport->login($username, 'test-password');
        return [
            $this->passport->getJwt()->parserAccessToken($result['access_token']),
            $this->passport->getJwt()->parserRefreshToken($result['refresh_token']),
        ];
    }

    private function assertRejected(\Closure $action): void
    {
        try {
            $action();
            self::fail('A revoked or invalid session was accepted.');
        } catch (JwtInBlackException) {
            self::assertTrue(true);
        }
    }
}

final class IsolatedRedisProxy extends RedisProxy
{
    public ?\Closure $before = null;

    public ?\Closure $after = null;

    public function __construct(private readonly \Redis $client) {}

    public function __call($name, $arguments)
    {
        $this->before?->__invoke($name, $arguments);
        $result = $this->client->{$name}(...$arguments);
        $this->after?->__invoke($name, $arguments);
        return $result;
    }
}

// Hyperf 没有 SQLite 查询方言；仅适配 SQLite 不接受的 UPDATE 左侧表名前缀。
final class IsolatedSqliteGrammar extends Grammar
{
    protected function compileUpdateColumns(Builder $query, array $values): string
    {
        $columns = [];
        foreach ($values as $name => $value) {
            $parts = explode('.', $name);
            $columns[] = $this->wrap(end($parts)) . ' = ' . $this->parameter($value);
        }
        return implode(', ', $columns);
    }
}

final class IsolatedSqliteSchemaGrammar extends MySqlSchemaGrammar
{
    protected function modifyComment(Blueprint $blueprint, Fluent $column): string
    {
        return '';
    }
}

final class IsolatedContainer implements ContainerInterface
{
    public function __construct(private readonly array $entries, private readonly CacheManager $cache) {}

    public function get(string $id): mixed
    {
        return $this->entries[$id] ?? throw new \RuntimeException('Unexpected test dependency: ' . $id);
    }

    public function has(string $id): bool
    {
        return isset($this->entries[$id]);
    }

    public function make(string $name, array $parameters = []): object
    {
        if ($name === Jwt::class) {
            return new Jwt($parameters['config'], $this->cache, new Clock(), new AccessTokenConstraint(), new RefreshTokenConstraint());
        }
        return new $name(...array_values($parameters));
    }
}
