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
use App\Http\Admin\Controller\AttachmentController;
use App\Http\Admin\Controller\System\ConfigController;
use App\Http\Admin\Controller\System\StorageController;
use App\Http\Admin\Middleware\PermissionMiddleware;
use App\Http\Admin\Request\AttachmentPreviewRequest;
use App\Http\Admin\Request\System\StorageSaveRequest;
use App\Http\Common\Middleware\AccessTokenMiddleware;
use App\Http\Common\ResultCode;
use App\Http\CurrentUser;
use App\Listener\ConfiguredUploadListener;
use App\Model\Attachment;
use App\Model\Permission\Menu;
use App\Model\Permission\User;
use App\Model\System\ConfigGroup;
use App\Model\System\ConfigItem;
use App\Repository\AttachmentRepository;
use App\Repository\System\ConfigRepository;
use App\Service\Attachment\AttachmentPreviewService;
use App\Service\AttachmentService;
use App\Service\System\Adapter\CloudAdapterFactory;
use App\Service\System\Adapter\QiniuStreamAdapter;
use App\Service\System\ConfigCipher;
use App\Service\System\ConfigInitializer;
use App\Service\System\ConfigService;
use App\Service\System\PublicStorageHttp;
use App\Service\System\StorageFilesystem;
use App\Service\System\StorageOptions;
use App\Service\System\StorageProbe;
use App\Service\System\StorageProbeException;
use App\Service\System\StorageService;
use App\Service\System\StorageSnapshot;
use App\Service\System\UploadPolicy;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Hyperf\Config\Config;
use Hyperf\Context\ApplicationContext;
use Hyperf\Context\Context;
use Hyperf\Database\Connection;
use Hyperf\Database\ConnectionResolver;
use Hyperf\Database\ConnectionResolverInterface;
use Hyperf\Database\Query\Builder;
use Hyperf\Database\Query\Grammars\Grammar;
use Hyperf\DbConnection\Db;
use Hyperf\Di\Annotation\AnnotationCollector;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Router\Dispatched;
use Hyperf\HttpServer\Router\Handler;
use Hyperf\Logger\LoggerFactory;
use Hyperf\Translation\ArrayLoader;
use Hyperf\Translation\Translator;
use Hyperf\Validation\ValidatorFactory;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Mine\Access\Attribute\Permission;
use Mine\Upload\Event\UploadEvent;
use Mine\Upload\Upload;
use Mine\Upload\UploadInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use OSS\Core\OssException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Component\Finder\SplFileInfo;

/**
 * 不读取项目 .env，不启动项目服务；全部数据和对象仅存在于内存 SQLite / 临时目录。
 * @internal
 * @coversNothing
 */
final class SystemConfigTest extends TestCase
{
    private Connection $connection;

    private ConfigRepository $repository;

    private ConfigService $service;

    private ConfigCipher $cipher;

    private Config $config;

    private ScriptedStorageProbe $probe;

    private LoggerFactory $loggerFactory;

    private TestHandler $logHandler;

    private StorageService $storage;

    private string $directory;

    private ?ContainerInterface $previous = null;

    protected function setUp(): void
    {
        if (! \defined('BASE_PATH')) {
            \define('BASE_PATH', \dirname(__DIR__, 2));
        }
        $this->previous = ApplicationContext::hasContainer() ? ApplicationContext::getContainer() : null;
        $this->directory = sys_get_temp_dir() . '/mine31-config-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0o700);
        $this->connection = new Connection(new \PDO('sqlite::memory:'));
        $this->connection->setQueryGrammar(new ConfigTestGrammar());
        $schemas = [
            'CREATE TABLE system_config_group (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, name TEXT, sort INTEGER DEFAULT 0, remark TEXT DEFAULT \'\', is_builtin INTEGER DEFAULT 0, revision INTEGER DEFAULT 1, created_by INTEGER DEFAULT 0, updated_by INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE system_config (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER, key TEXT UNIQUE, name TEXT, value TEXT, value_type TEXT, input_type TEXT, options TEXT DEFAULT \'[]\', metadata TEXT DEFAULT \'[]\', sort INTEGER DEFAULT 0, remark TEXT DEFAULT \'\', is_builtin INTEGER DEFAULT 0, is_sensitive INTEGER DEFAULT 0, revision INTEGER DEFAULT 1, created_by INTEGER DEFAULT 0, updated_by INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE attachment (id INTEGER PRIMARY KEY AUTOINCREMENT, storage_mode TEXT, hash TEXT UNIQUE, storage_path TEXT, object_name TEXT, origin_name TEXT, mime_type TEXT, suffix TEXT, size_byte INTEGER, size_info TEXT, url TEXT, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE menu (id INTEGER PRIMARY KEY AUTOINCREMENT, parent_id INTEGER DEFAULT 0, name TEXT UNIQUE, component TEXT DEFAULT \'\', path TEXT DEFAULT \'\', redirect TEXT DEFAULT \'\', meta TEXT, status INTEGER DEFAULT 1, sort INTEGER DEFAULT 0, remark TEXT, created_by INTEGER DEFAULT 0, updated_by INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE role (id INTEGER PRIMARY KEY, code TEXT, status INTEGER DEFAULT 1, sort INTEGER DEFAULT 0)',
            'CREATE TABLE user_belongs_role (user_id INTEGER, role_id INTEGER)',
            'CREATE TABLE role_belongs_menu (role_id INTEGER, menu_id INTEGER)',
        ];
        foreach ($schemas as $sql) {
            $this->connection->statement($sql);
        }
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(static fn (object $event): object => $event);
        $container = new ConfigTestContainer();
        $container->entries = [ConnectionResolverInterface::class => new ConnectionResolver(['default' => $this->connection]), EventDispatcherInterface::class => $dispatcher];
        $container->entries[Db::class] = new Db($container);
        ApplicationContext::setContainer($container);
        $this->config = new Config(['system_config' => ['master_key' => base64_encode(str_repeat('x', 32)), 'local_domain' => 'http://127.0.0.1:9501/uploads', 'test_ttl' => 600]]);
        $this->repository = new ConfigRepository(new ConfigItem());
        $this->cipher = new ConfigCipher($this->config);
        $this->service = new ConfigService($this->repository, $this->cipher);
        $this->logHandler = new TestHandler();
        $this->loggerFactory = $this->createMock(LoggerFactory::class);
        $this->loggerFactory->method('get')->with('storage-probe')->willReturn(new Logger('storage-probe', [$this->logHandler]));
        $this->probe = new ScriptedStorageProbe();
        $this->storage = new StorageService($this->repository, $this->cipher, $this->probe, $this->config);
        (new ConfigInitializer($this->config))->run();
    }

    protected function tearDown(): void
    {
        Context::destroy(ConfiguredUploadListener::CONTEXT_KEY);
        Context::destroy('current_user');
        foreach ([ConfigController::class, StorageController::class, AttachmentController::class] as $class) {
            AnnotationCollector::clear($class);
        }
        if ($this->previous !== null) {
            ApplicationContext::setContainer($this->previous);
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->directory);
    }

    public function testInitializationIsIdempotentAndPreservesExistingValues(): void
    {
        $form = $this->service->form('site_config');
        $this->service->saveValues('site_config', ['expected_revision' => $form['group']['revision'], 'values' => ['site_name' => '已保存站点']], 7);
        (new ConfigInitializer($this->config))->run();
        self::assertSame('已保存站点', $this->service->get('site_name'));
        self::assertSame(2, ConfigGroup::query()->count());
        self::assertSame(15, ConfigItem::query()->count());
        self::assertSame(13, Menu::query()->count());
    }

    public function testCustomDefinitionMoveAndDeletionProtectBuiltinAndNonemptyGroups(): void
    {
        $group = $this->service->createGroup(['code' => 'business', 'name' => '业务'], 7);
        $item = $this->service->createItem(['group_id' => $group['id'], 'key' => 'business_enabled', 'name' => '启用', 'input_type' => 'switch', 'value' => false], 7);
        self::assertFalse($this->service->get('business_enabled'));
        $this->reject(fn () => $this->service->deleteGroup($group['id'], 2));
        $this->reject(fn () => $this->service->createItem(['group_id' => $group['id'], 'key' => 'site_custom', 'name' => '保留', 'input_type' => 'text', 'value' => ''], 7));
        $builtin = ConfigItem::query()->where('key', 'site_name')->first();
        $this->reject(fn () => $this->service->deleteItem($builtin->id, 1, 7));
        $moved = $this->service->updateItem($item['id'], ['group_id' => 1, 'expected_revision' => 1], 7);
        self::assertSame(1, $moved['group_id']);
        $this->service->deleteGroup($group['id'], 3);
        self::assertSame(2, ConfigGroup::query()->count());
    }

    public function testGroupValuesRollbackAndRejectStaleRevision(): void
    {
        $form = $this->service->form('site_config');
        $this->reject(fn () => $this->service->saveValues('site_config', ['expected_revision' => 1, 'values' => ['site_name' => '不能部分保存', 'site_logo' => 'javascript:alert(1)']], 7));
        self::assertSame('MineAdmin', $this->service->get('site_name'));
        self::assertSame($form['group']['revision'], $this->service->form('site_config')['group']['revision']);
        $this->service->saveValues('site_config', ['expected_revision' => 1, 'values' => ['site_name' => '新站点']], 7);
        $this->reject(fn () => $this->service->saveValues('site_config', ['expected_revision' => 1, 'values' => ['site_name' => '过时值']], 7));
        self::assertSame('新站点', $this->service->get('site_name'));
        $this->reject(fn () => $this->service->saveValues('upload_config', ['expected_revision' => 1, 'values' => ['upload_mode' => 'oss']], 7));
    }

    public function testSecretEncryptionOmissionAndPublicWhitelist(): void
    {
        $item = $this->service->createItem(['group_id' => 1, 'key' => 'private_token', 'name' => '私有值', 'input_type' => 'text', 'is_sensitive' => true, 'value' => 'secret-for-test'], 7);
        self::assertArrayNotHasKey('value', $item);
        self::assertStringNotContainsString('secret-for-test', ConfigItem::query()->whereKey($item['id'])->first()->value);
        $form = $this->service->form('site_config');
        $this->service->saveValues('site_config', ['expected_revision' => $form['group']['revision'], 'values' => ['site_desc' => '公开描述']], 7);
        self::assertSame('secret-for-test', $this->service->get('private_token'));
        self::assertSame('secret-for-test', $this->service->getGroup('site_config')['private_token']);
        self::assertArrayNotHasKey('private_token', $this->service->site());
        self::assertCount(7, $this->service->site());
        $this->reject(fn () => $this->service->updateItem($item['id'], ['expected_revision' => 1, 'is_sensitive' => false], 7));
        $this->reject(fn () => $this->service->updateItem($item['id'], ['expected_revision' => 1, 'value' => '******'], 7));
        $renamed = $this->service->updateItem($item['id'], ['expected_revision' => 1, 'name' => '新名称'], 7);
        self::assertSame(2, $renamed['revision']);
        self::assertSame('secret-for-test', $this->service->get('private_token'));
    }

    public function testEncryptionRejectsWrongContextTamperingAndMissingKey(): void
    {
        $this->config->set('system_config.master_key', base64_encode(str_repeat("\xC3\xA9", 16)));
        self::assertTrue($this->cipher->available());
        for ($attempt = 0; $attempt < 32; ++$attempt) {
            self::assertSame('中文配置', $this->cipher->decrypt($this->cipher->encrypt('中文配置', 'binary-length'), 'binary-length'));
        }
        $encoded = $this->cipher->encrypt(['token' => 'test'], 'a');
        self::assertSame(['token' => 'test'], $this->cipher->decrypt($encoded, 'a'));
        $this->reject(fn () => $this->cipher->decrypt($encoded, 'b'), ResultCode::FAIL);
        $envelope = json_decode($encoded, true);
        $envelope['tag'] = base64_encode(str_repeat('z', 16));
        $this->reject(fn () => $this->cipher->decrypt(json_encode($envelope), 'a'), ResultCode::FAIL);
        $this->config->set('system_config.master_key', '');
        self::assertFalse($this->cipher->available());
        self::assertSame('local', $this->storage->acquireUpload()->driver);
        $this->reject(fn () => $this->cipher->encrypt('test', 'a'));
    }

    public function testCloudFieldsAreEncryptedAndResponsesNeverExposeSecrets(): void
    {
        self::assertSame(['upload_allow_image', 'upload_allow_file', 'upload_image_max_size', 'upload_file_max_size', 'revision'], array_keys($this->storage->uploadPolicy()));
        foreach (['oss', 'qiniu', 'cos'] as $driver) {
            $state = $this->storage->save($driver, ['expected_revision' => 1, 'fields' => $this->fields($driver)], 7);
            self::assertSame(2, $state['configs'][$driver]['revision']);
            foreach (StorageOptions::SECRETS[$driver] as $key) {
                self::assertTrue($state['configs'][$driver]['secrets'][$key]);
                self::assertArrayNotHasKey($key, $state['configs'][$driver]['fields']);
            }
        }
        self::assertStringNotContainsString('secret-for-test', json_encode($this->storage->index()));
        self::assertStringNotContainsString('secret-for-test', json_encode($this->service->form('upload_config')));
        $this->reject(fn () => $this->storage->save('s3', ['expected_revision' => 1, 'fields' => []], 7));
        $this->reject(fn () => $this->storage->save('oss', ['expected_revision' => 2, 'fields' => ['endpoint' => 'http://127.0.0.1']], 7));
    }

    public function testDefaultSwitchRequiresFreshTestAndBothRevisions(): void
    {
        $this->storage->save('oss', ['expected_revision' => 1, 'fields' => $this->fields('oss')], 7);
        $data = ['driver' => 'oss', 'expected_revision' => 2, 'expected_group_revision' => 2];
        $this->reject(fn () => $this->storage->switchDefault($data, 7));
        $this->storage->test('oss', 2, 7);
        $item = ConfigItem::query()->where('key', 'storage_oss')->first();
        $metadata = $item->metadata;
        $metadata['test']['checked_at'] = time() - 601;
        $item->metadata = $metadata;
        $item->save();
        $this->reject(fn () => $this->storage->switchDefault($data, 7));
        $this->storage->test('oss', 2, 7);
        $this->reject(fn () => $this->storage->switchDefault(array_replace($data, ['expected_group_revision' => 1]), 7));
        self::assertSame('oss', $this->storage->switchDefault($data, 7)['driver']);
    }

    public function testOssBaseUrlCanBeOmittedOrBlankThroughRequestValidation(): void
    {
        $request = (new \ReflectionClass(StorageSaveRequest::class))->newInstanceWithoutConstructor();
        $factory = new ValidatorFactory(new Translator(new ArrayLoader(), 'en'));
        $fields = $this->fields('oss');
        unset($fields['domain']);
        $revision = 1;
        foreach ([[], ['domain' => ''], ['domain' => '   '], ['domain' => null]] as $optional) {
            $validator = $factory->make(['expected_revision' => $revision, 'fields' => array_replace($fields, $optional)], $request->rules());
            self::assertTrue($validator->passes(), json_encode($validator->errors()->toArray()));
            $state = $this->storage->save('oss', $validator->validated(), 7);
            $revision = $state['configs']['oss']['revision'];
            self::assertSame('', $state['configs']['oss']['fields']['domain']);
            $snapshot = $this->storage->forDriver('oss');
            self::assertSame('https://oss-cn-hangzhou.aliyuncs.com', $snapshot->fields['endpoint']);
            self::assertSame('https://test-bucket.oss-cn-hangzhou.aliyuncs.com/folder/a%20b.png', $snapshot->url('folder/a b.png'));
        }
        self::assertFalse($factory->make(['expected_revision' => $revision, 'fields' => ['domain' => []]], $request->rules())->passes());
    }

    public function testOssAutomaticUrlTracksLocationAndCustomUrlCanBeRestored(): void
    {
        $fields = $this->fields('oss');
        $fields['domain'] = 'https://cdn.example.com/assets/';
        $this->storage->save('oss', ['expected_revision' => 1, 'fields' => $fields], 7);
        $custom = $this->storage->forDriver('oss');
        self::assertSame('https://cdn.example.com/assets/file.txt', $custom->url('file.txt'));
        $this->storage->save('oss', ['expected_revision' => 2, 'fields' => ['access_secret' => 'replacement']], 7);
        self::assertSame($custom->fields['domain'], $this->storage->forDriver('oss')->fields['domain']);
        $this->storage->save('oss', ['expected_revision' => 3, 'fields' => ['domain' => '']], 7);
        self::assertSame('https://test-bucket.oss-cn-hangzhou.aliyuncs.com/file.txt', $this->storage->forDriver('oss')->url('file.txt'));
        $this->storage->save('oss', ['expected_revision' => 4, 'fields' => ['bucket' => 'other-bucket', 'endpoint' => 'https://oss-cn-shanghai.aliyuncs.com']], 7);
        $snapshot = $this->storage->forDriver('oss');
        self::assertSame('https://other-bucket.oss-cn-shanghai.aliyuncs.com/file.txt', $snapshot->url('file.txt'));
        self::assertSame('replacement', $snapshot->fields['access_secret']);
        self::assertSame('https://cdn.example.com/assets/file.txt', $custom->url('file.txt'));
        $this->reject(fn () => $this->storage->save('oss', ['expected_revision' => 5, 'fields' => ['domain' => 'http://cdn.example.com']], 7));
        $this->reject(fn () => $this->storage->save('oss', ['expected_revision' => 5, 'fields' => ['domain' => '', 'endpoint' => 'http://127.0.0.1']], 7));
        $this->reject(fn () => $this->storage->save('oss', ['expected_revision' => 5, 'fields' => ['access_secret' => '']], 7));
        foreach (['qiniu', 'cos'] as $driver) {
            $this->reject(fn () => $this->storage->save($driver, ['expected_revision' => 1, 'fields' => array_replace($this->fields($driver), ['domain' => ''])], 7));
        }
    }

    public function testQiniuSupportsHttpAndHttpsWithoutRelaxingOtherCloudOrNetworkRules(): void
    {
        $revision = 1;
        foreach (['http://cdn.example.com', 'http://cdn.example.com:80', 'https://cdn.example.com', 'https://cdn.example.com:443'] as $domain) {
            $fields = array_replace($this->fields('qiniu'), ['domain' => $domain . '/']);
            $state = $this->storage->save('qiniu', ['expected_revision' => $revision, 'fields' => $fields], 7);
            $revision = $state['configs']['qiniu']['revision'];
            self::assertSame($domain, $state['configs']['qiniu']['fields']['domain']);
            self::assertSame($domain . '/folder/a%20b.txt', $this->storage->forDriver('qiniu')->url('folder/a b.txt'));
            $adapter = new QiniuStreamAdapter($fields['access_key'], $fields['secret_key'], $fields['bucket'], $domain);
            self::assertStringStartsWith($domain . '/probe.txt?', $adapter->privateDownloadUrl('probe.txt'));
        }
        foreach (['', 'ftp://cdn.example.com', 'http://cdn.example.com:443', 'https://cdn.example.com:80', 'http://user:password@cdn.example.com', 'http://cdn.example.com?token=value', 'http://cdn.example.com#fragment'] as $domain) {
            $this->reject(fn () => $this->storage->save('qiniu', ['expected_revision' => $revision, 'fields' => ['domain' => $domain]], 7));
        }
        foreach (['oss', 'cos'] as $driver) {
            $this->reject(fn () => $this->storage->save($driver, ['expected_revision' => 1, 'fields' => array_replace($this->fields($driver), ['domain' => 'http://cdn.example.com'])], 7));
        }
        $adapter = new QiniuStreamAdapter('id-for-test', 'secret-for-test', 'test-bucket', 'http://127.0.0.1');
        try {
            $adapter->read('probe.txt');
            self::fail('Qiniu HTTP read bypassed the public address check');
        } catch (\RuntimeException $error) {
            self::assertSame('non-public-address', $error->getMessage());
        }
        try {
            (new PublicStorageHttp())->read('http://127.0.0.1');
            self::fail('HTTP was enabled without an explicit opt-in');
        } catch (\RuntimeException $error) {
            self::assertSame('invalid-public-url', $error->getMessage());
        }
    }

    public function testTestedUnusedStorageLocationCanChangeAndBeRetested(): void
    {
        foreach (['oss', 'qiniu', 'cos'] as $driver) {
            $fields = $this->fields($driver);
            $this->storage->save($driver, ['expected_revision' => 1, 'fields' => $fields], 7);
            $state = $this->storage->test($driver, 2, 7);
            self::assertFalse($state['configs'][$driver]['locked']);
            $original = $this->storage->forDriver($driver);
            self::assertNotEmpty($original->marker);

            $state = $this->storage->save($driver, ['expected_revision' => 2, 'fields' => ['bucket' => 'other-' . $fields['bucket']]], 7);
            self::assertSame(3, $state['configs'][$driver]['revision']);
            self::assertNull($state['configs'][$driver]['test']);
            self::assertFalse($state['configs'][$driver]['locked']);
            $candidate = $this->storage->forDriver($driver);
            self::assertSame('other-' . $fields['bucket'], $candidate->fields['bucket']);
            self::assertNotSame($original->location(), $candidate->location());
            self::assertSame([], $candidate->marker);
            $this->reject(fn () => $this->storage->switchDefault(['driver' => $driver, 'expected_revision' => 3, 'expected_group_revision' => $state['group_revision']], 7));

            $state = $this->storage->test($driver, 3, 7);
            self::assertSame('passed', $state['configs'][$driver]['test']['status']);
            self::assertNotEmpty($this->storage->forDriver($driver)->marker);
            self::assertNotSame($original->marker, $this->storage->forDriver($driver)->marker);
            self::assertSame($driver, $this->storage->switchDefault(['driver' => $driver, 'expected_revision' => 3, 'expected_group_revision' => $state['group_revision']], 7)['driver']);
        }
    }

    public function testLocationLockCandidateFailureAndInflightSnapshot(): void
    {
        $this->storage->save('oss', ['expected_revision' => 1, 'fields' => $this->fields('oss')], 7);
        $state = $this->storage->test('oss', 2, 7);
        $this->storage->switchDefault(['driver' => 'oss', 'expected_revision' => 2, 'expected_group_revision' => $state['group_revision']], 7);
        $snapshot = $this->storage->acquireUpload();
        $this->reject(fn () => $this->storage->save('oss', ['expected_revision' => 2, 'fields' => ['bucket' => 'different-bucket']], 7));
        $this->probe->passed = false;
        $this->reject(fn () => $this->storage->save('oss', ['expected_revision' => 2, 'fields' => ['access_secret' => 'replacement']], 7));
        self::assertSame('secret-for-test', $this->storage->forDriver('oss')->fields['access_secret']);
        $this->probe->passed = true;
        $state = $this->storage->save('oss', ['expected_revision' => 2, 'fields' => ['access_secret' => 'replacement']], 7);
        self::assertSame(3, $state['configs']['oss']['revision']);
        self::assertSame('replacement', $this->storage->forDriver('oss')->fields['access_secret']);
        self::assertSame('secret-for-test', $snapshot->fields['access_secret']);
        self::assertSame(2, $snapshot->revision);
    }

    public function testConcurrentTestCannotPersistOldResultOrOverwriteMarker(): void
    {
        $this->storage->save('qiniu', ['expected_revision' => 1, 'fields' => $this->fields('qiniu')], 7);
        $this->probe->during = function (): void {
            $this->probe->during = null;
            $this->storage->save('qiniu', ['expected_revision' => 2, 'fields' => ['domain' => 'https://new.example.com']], 7);
        };
        $this->reject(fn () => $this->storage->test('qiniu', 2, 7));
        self::assertSame(1, $this->probe->discarded);
        self::assertNull($this->storage->index()['configs']['qiniu']['test']);
        $this->probe->during = function (): void {
            $this->probe->during = null;
            $this->storage->test('qiniu', 3, 7);
        };
        $this->reject(fn () => $this->storage->test('qiniu', 3, 7));
        self::assertSame(2, $this->probe->discarded);
        self::assertSame('passed', $this->storage->index()['configs']['qiniu']['test']['status']);
    }

    public function testPolicyExactBoundaryAndContentSpoofing(): void
    {
        $policy = $this->storage->acquireUpload()->policy;
        $policy['upload_file_max_size'] = 1;
        $path = $this->temporary('txt', str_repeat('a', 1048576));
        self::assertSame(1048576, (new UploadPolicy())->validate($path, 'file.txt', $policy)['size']);
        file_put_contents($path, 'b', \FILE_APPEND);
        clearstatcache(true, $path);
        $this->reject(static fn () => (new UploadPolicy())->validate($path, 'file.txt', $policy));
        $this->reject(static fn () => (new UploadPolicy())->validate($path, 'fake.jpg', $policy));
        $zipPath = $this->temporary('docx', '');
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('xl/workbook.xml', '<workbook/>');
        $zip->close();
        $this->reject(static fn () => (new UploadPolicy())->validate($zipPath, 'fake.docx', $policy));
    }

    public function testValidationRunsBeforeHashReuseAndCleansTemporaryFile(): void
    {
        $path = $this->temporary('txt', 'deduplicated text');
        Attachment::create(['hash' => md5_file($path), 'storage_mode' => 'local', 'url' => 'http://example.com/existing']);
        $upload = $this->createMock(UploadInterface::class);
        $upload->expects(self::never())->method('upload');
        $filesystems = $this->getMockBuilder(StorageFilesystem::class)->disableOriginalConstructor()->getMock();
        $service = new AttachmentService(new AttachmentRepository(new Attachment()), $upload, $this->storage, $filesystems, new UploadPolicy());
        $file = $this->createMock(UploadedFileInterface::class);
        $file->method('getClientFilename')->willReturn('fake.jpg');
        $this->reject(static fn () => $service->upload(new SplFileInfo($path, '', ''), $file, 7));
        self::assertFileDoesNotExist($path);
        self::assertSame(1, Attachment::query()->count());
    }

    public function testListenerUsesCapturedSnapshotAndCleansLocalUpload(): void
    {
        $snapshot = $this->storage->acquireUpload();
        Context::set(ConfiguredUploadListener::CONTEXT_KEY, $snapshot);
        $factory = $this->getMockBuilder(StorageFilesystem::class)->disableOriginalConstructor()->getMock();
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->directory . '/objects'));
        $factory->method('make')->willReturn($filesystem);
        $path = $this->temporary('txt', 'stream contents');
        $event = new UploadEvent(new \SplFileInfo($path));
        (new ConfiguredUploadListener($this->storage, $factory, new UploadPolicy()))->process($event);
        self::assertFileDoesNotExist($path);
        self::assertTrue($event->isUploaded());
        self::assertSame('local', $event->getUpload()->getStorageMode());
        self::assertSame('stream contents', $filesystem->read($event->getUpload()->getStoragePath() . '/' . $event->getUpload()->getObjectName()));
    }

    public function testDatabaseFailureCompensatesOnlyUnreferencedObject(): void
    {
        $path = $this->temporary('txt', 'new upload');
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->directory . '/objects'));
        $upload = $this->createMock(UploadInterface::class);
        $upload->method('upload')->willReturnCallback(function () use ($filesystem): Upload {
            $filesystem->write('folder/new.txt', 'new upload');
            $this->connection->statement("CREATE TRIGGER reject_attachment BEFORE INSERT ON attachment BEGIN SELECT RAISE(FAIL, 'isolated insert failure'); END");
            return new Upload('local', 'new.txt', 'text/plain', 'folder', md5('new upload'), 'txt', 10, 10, 'http://example.com/new.txt');
        });
        $factory = $this->getMockBuilder(StorageFilesystem::class)->disableOriginalConstructor()->getMock();
        $factory->method('make')->willReturn($filesystem);
        $file = $this->createMock(UploadedFileInterface::class);
        $file->method('getClientFilename')->willReturn('file.txt');
        $service = new AttachmentService(new AttachmentRepository(new Attachment()), $upload, $this->storage, $factory, new UploadPolicy());
        $this->reject(static fn () => $service->upload(new SplFileInfo($path, '', ''), $file, 7), ResultCode::FAIL);
        self::assertFalse($filesystem->fileExists('folder/new.txt'));
        self::assertFileDoesNotExist($path);
        self::assertFalse(Context::has(ConfiguredUploadListener::CONTEXT_KEY));
    }

    public function testProbeWritesReadsPublicUrlAndDeletesTemporaryObject(): void
    {
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->directory . '/objects'));
        $factory = $this->getMockBuilder(StorageFilesystem::class)->disableOriginalConstructor()->getMock();
        $factory->method('make')->willReturn($filesystem);
        $http = $this->createMock(PublicStorageHttp::class);
        $http->method('read')->willReturnCallback(static fn (string $url): string => $filesystem->read(mb_substr(parse_url($url, \PHP_URL_PATH), mb_strlen('/uploads/'))));
        $probe = new StorageProbe($factory, $http, $this->config, $this->loggerFactory);
        $result = $probe->run($this->storage->acquireUpload());
        self::assertSame('passed', $result['status']);
        self::assertTrue($result['cleanup']);
        self::assertCount(0, iterator_to_array($filesystem->listContents('_mineadmin/probe')));
        self::assertSame(0, Attachment::query()->count());
    }

    public function testProbeKeepsOriginalOssErrorWhenCleanupAlsoFails(): void
    {
        $fields = $this->fields('oss');
        $snapshot = new StorageSnapshot('oss', 2, $fields, [], $this->directory);
        $error = new OssException(['code' => 'InvalidAccessKeyId', 'message' => 'Unknown key: ' . $fields['access_id'] . ' secret=' . $fields['access_secret'] . ' Signature=hidden-signature', 'request-id' => 'oss-test-request', 'status' => 403]);
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('write')->willThrowException(new \RuntimeException('wrapped', 0, $error));
        $filesystem->method('delete')->willThrowException(new OssException(['code' => 'AccessDenied', 'message' => 'Delete denied', 'request-id' => 'cleanup-test-request', 'status' => 403]));
        $factory = $this->createMock(StorageFilesystem::class);
        $factory->method('make')->willReturn($filesystem);
        $http = $this->createMock(PublicStorageHttp::class);
        $http->expects(self::never())->method('read');
        $result = (new StorageProbe($factory, $http, $this->config, $this->loggerFactory))->run($snapshot);
        self::assertSame('failed', $result['status']);
        self::assertSame('write', $result['step']);
        self::assertNull($result['public']);
        self::assertArrayNotHasKey('public_error', $result);
        self::assertSame('InvalidAccessKeyId', $result['error_code']);
        self::assertSame(403, $result['http_status']);
        self::assertSame('oss-test-request', $result['request_id']);
        self::assertStringContainsString('AccessKey ID', $result['message']);
        self::assertSame('AccessDenied', $result['cleanup_error']['error_code']);
        self::assertSame('cleanup-test-request', $result['cleanup_error']['request_id']);
        self::assertArrayHasKey('pending_cleanup', $result);
        foreach ([$fields['access_id'], $fields['access_secret'], 'hidden-signature', 'wrapped'] as $secret) {
            self::assertStringNotContainsString($secret, json_encode($result));
        }
    }

    public function testProbeReportsPublicDomainFailureSeparatelyFromStorageAccess(): void
    {
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->directory . '/objects'));
        $factory = $this->createMock(StorageFilesystem::class);
        $factory->method('make')->willReturn($filesystem);
        $http = $this->createMock(PublicStorageHttp::class);
        $http->method('read')->willThrowException(new StorageProbeException('SecondLevelDomainForbidden', 'Please use a custom domain', 403, 'public-test-request'));
        $snapshot = new StorageSnapshot('oss', 2, $this->fields('oss'), [], $this->directory);
        $result = (new StorageProbe($factory, $http, $this->config, $this->loggerFactory))->run($snapshot);
        self::assertSame('passed', $result['status']);
        self::assertSame('complete', $result['step']);
        self::assertTrue($result['storage']);
        self::assertFalse($result['public']);
        self::assertTrue($result['cleanup']);
        self::assertSame('SecondLevelDomainForbidden', $result['public_error']['error_code']);
        self::assertSame(403, $result['public_error']['http_status']);
        self::assertSame('public-test-request', $result['public_error']['request_id']);
        self::assertSame('Please use a custom domain', $result['public_error']['detail']);
        self::assertStringContainsString('自定义', $result['public_error']['message']);
        self::assertArrayNotHasKey('message', $result);
        self::assertArrayHasKey('marker', $result);
        self::assertArrayNotHasKey('cleanup_error', $result);
        self::assertCount(0, iterator_to_array($filesystem->listContents('_mineadmin/probe')));
    }

    public function testProbeReportsCleanupOnlyFailureAndRedactsGenericErrors(): void
    {
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->directory . '/objects'));
        $factory = $this->createMock(StorageFilesystem::class);
        $factory->method('make')->willReturn($filesystem);
        $fields = $this->fields('oss');
        $fields['access_secret'] = 'secret with+/symbols';
        $snapshot = new StorageSnapshot('oss', 2, $fields, [], $this->directory);
        $http = $this->createMock(PublicStorageHttp::class);
        $http->method('read')->willThrowException(new \RuntimeException('https://example.com/?AccessKeyId=' . $fields['access_id'] . '&Signature=hidden-signature&token=' . rawurlencode($fields['access_secret']) . "\nAuthorization: OSS hidden-authorization"));
        $result = (new StorageProbe($factory, $http, $this->config, $this->loggerFactory))->run($snapshot);
        self::assertSame('passed', $result['status']);
        self::assertSame('complete', $result['step']);
        self::assertArrayHasKey('public_error', $result);
        foreach ([$fields['access_id'], rawurlencode($fields['access_secret']), 'hidden-signature', 'hidden-authorization'] as $secret) {
            self::assertStringNotContainsString($secret, json_encode($result));
        }
        $broken = $this->createMock(Filesystem::class);
        $broken->method('read')->willReturnCallback(static fn (): string => 'not-the-random-probe');
        $broken->method('delete')->willThrowException(new \RuntimeException('delete failed'));
        $factory = $this->createMock(StorageFilesystem::class);
        $factory->method('make')->willReturn($broken);
        $result = (new StorageProbe($factory, $http, $this->config, $this->loggerFactory))->run($snapshot);
        self::assertSame('read', $result['step']);
        self::assertSame('storage-read-mismatch', $result['error_code']);
        self::assertSame('delete failed', $result['cleanup_error']['detail']);
        $fields = ['domain' => 'http://127.0.0.1:9501/uploads'];
        $snapshot = new StorageSnapshot('local', 1, $fields, [], $this->directory);
        $contents = '';
        $broken = $this->createMock(Filesystem::class);
        $broken->method('write')->willReturnCallback(static function (string $path, string $value) use (&$contents): void { $contents = $value; });
        $broken->method('read')->willReturnCallback(static function () use (&$contents): string { return $contents; });
        $broken->method('delete')->willThrowException(new \RuntimeException('delete failed'));
        $factory = $this->createMock(StorageFilesystem::class);
        $factory->method('make')->willReturn($broken);
        $http = $this->createMock(PublicStorageHttp::class);
        $http->method('read')->willReturnCallback(static function () use (&$contents): string { return $contents; });
        $result = (new StorageProbe($factory, $http, $this->config, $this->loggerFactory))->run($snapshot);
        self::assertSame('cleanup', $result['step']);
        self::assertTrue($result['storage']);
        self::assertTrue($result['public']);
        self::assertFalse($result['cleanup']);
        self::assertSame('failed', $result['status']);
        self::assertSame('delete failed', $result['detail']);
    }

    public function testPublicAccessDeniedDoesNotBlockDefaultSwitchOrCredentialRotation(): void
    {
        $this->storage->save('oss', ['expected_revision' => 1, 'fields' => $this->fields('oss')], 7);
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->directory . '/objects'));
        $factory = $this->createMock(StorageFilesystem::class);
        $factory->method('make')->willReturn($filesystem);
        $http = $this->createMock(PublicStorageHttp::class);
        $http->method('read')->willThrowException(new StorageProbeException('AccessDenied', 'Anonymous access is forbidden', 403, 'public-denied-request'));
        $probe = new StorageProbe($factory, $http, $this->config, $this->loggerFactory);
        $service = new StorageService($this->repository, $this->cipher, $probe, $this->config);
        $state = $service->test('oss', 2, 7);
        $result = $state['configs']['oss']['test'];
        self::assertSame('passed', $result['status']);
        self::assertSame('complete', $result['step']);
        self::assertTrue($result['storage']);
        self::assertTrue($result['cleanup']);
        self::assertFalse($result['public']);
        self::assertSame('AccessDenied', $result['public_error']['error_code']);
        self::assertSame('Anonymous access is forbidden', $result['public_error']['detail']);
        self::assertStringContainsString('存储读写已通过', $result['public_error']['message']);
        self::assertSame('public-denied-request', $service->index()['configs']['oss']['test']['public_error']['request_id']);
        self::assertSame('local', $state['driver']);
        self::assertStringNotContainsString('secret-for-test', json_encode($state));
        $state = $service->switchDefault(['driver' => 'oss', 'expected_revision' => 2, 'expected_group_revision' => $state['group_revision']], 7);
        self::assertSame('oss', $state['driver']);
        self::assertSame('oss', $service->acquireUpload()->driver);
        $marker = $service->forDriver('oss')->marker;
        self::assertSame($marker['value'], $filesystem->read($marker['key']));
        $state = $service->save('oss', ['expected_revision' => 2, 'fields' => ['access_secret' => 'rotated-secret-for-test']], 7);
        self::assertSame('passed', $state['configs']['oss']['test']['status']);
        self::assertSame('AccessDenied', $state['configs']['oss']['test']['public_error']['error_code']);
        self::assertSame('rotated-secret-for-test', $service->forDriver('oss')->fields['access_secret']);
        self::assertSame($marker, $service->forDriver('oss')->marker);
        self::assertStringNotContainsString('rotated-secret-for-test', json_encode($state));
    }

    public function testPublicWarningCannotHideLocationOrCleanupFailure(): void
    {
        $http = $this->createMock(PublicStorageHttp::class);
        $http->method('read')->willThrowException(new StorageProbeException('AccessDenied', 'Anonymous access is forbidden', 403));
        $snapshot = new StorageSnapshot('oss', 2, $this->fields('oss'), [], $this->directory);
        foreach (['marker_write', 'cleanup'] as $stage) {
            $objects = [];
            $filesystem = $this->createMock(Filesystem::class);
            $filesystem->method('write')->willReturnCallback(static function (string $key, string $value) use (&$objects, $stage): void {
                if ($stage === 'marker_write' && str_starts_with($key, '_mineadmin/locations/')) {
                    throw new \RuntimeException('marker write denied');
                }
                $objects[$key] = $value;
            });
            $filesystem->method('read')->willReturnCallback(static function (string $key) use (&$objects): string { return $objects[$key]; });
            $filesystem->method('delete')->willReturnCallback(static function (string $key) use (&$objects, $stage): void {
                if ($stage === 'cleanup' && str_starts_with($key, '_mineadmin/probe/')) {
                    throw new \RuntimeException('delete denied');
                }
                unset($objects[$key]);
            });
            $filesystem->method('fileExists')->willReturnCallback(static function (string $key) use (&$objects): bool { return isset($objects[$key]); });
            $factory = $this->createMock(StorageFilesystem::class);
            $factory->method('make')->willReturn($filesystem);
            $result = (new StorageProbe($factory, $http, $this->config, $this->loggerFactory))->run($snapshot);
            self::assertSame('failed', $result['status']);
            self::assertSame($stage, $result['step']);
            self::assertSame('AccessDenied', $result['public_error']['error_code']);
            self::assertSame($stage === 'cleanup' ? 'delete denied' : 'marker write denied', $result['detail']);
            self::assertArrayNotHasKey('marker', $result);
            self::assertArrayNotHasKey('pending_marker_cleanup', $result);
        }
    }

    public function testPublicUrlMismatchIsOnlyDiagnosticForEveryDriver(): void
    {
        $http = $this->createMock(PublicStorageHttp::class);
        $http->method('read')->willReturn('incorrect public response');
        foreach (StorageOptions::DRIVERS as $driver) {
            $filesystem = new Filesystem(new LocalFilesystemAdapter($this->directory . '/objects/' . $driver));
            $factory = $this->createMock(StorageFilesystem::class);
            $factory->method('make')->willReturn($filesystem);
            $fields = $driver === 'local' ? ['domain' => 'http://127.0.0.1:9501/uploads'] : $this->fields($driver);
            $snapshot = new StorageSnapshot($driver, 1, $fields, [], $this->directory);
            $result = (new StorageProbe($factory, $http, $this->config, $this->loggerFactory))->run($snapshot);
            self::assertSame('passed', $result['status'], $driver);
            self::assertFalse($result['public']);
            self::assertSame('public-read-mismatch', $result['public_error']['error_code']);
            self::assertTrue($result['cleanup']);
            self::assertCount(0, iterator_to_array($filesystem->listContents('_mineadmin/probe')));
        }
    }

    public function testProbeLogsTlsFailureWithActualStageAndRedactedDetails(): void
    {
        $fields = $this->fields('qiniu');
        $fields['domain'] = 'http://cdn.example.com';
        $snapshot = new StorageSnapshot('qiniu', 3, $fields, [], $this->directory);
        $error = new StorageProbeException('CurlError60', "SSL: no alternative certificate subject name matches target host name 'cdn.example.com' https://cdn.example.com/probe?token=id-for-test:hidden-qiniu-signature Authorization: secret-for-test");
        foreach (['read', 'public'] as $step) {
            $this->logHandler->clear();
            $filesystem = $step === 'read' ? $this->createMock(Filesystem::class) : new Filesystem(new LocalFilesystemAdapter($this->directory . '/logged-objects'));
            if ($step === 'read') {
                $filesystem->method('read')->willThrowException($error);
            }
            $factory = $this->createMock(StorageFilesystem::class);
            $factory->method('make')->willReturn($filesystem);
            $http = $this->createMock(PublicStorageHttp::class);
            if ($step === 'public') {
                $http->expects(self::once())->method('read')->with(self::stringStartsWith('http://cdn.example.com/'), false, true)->willThrowException($error);
            } else {
                $http->expects(self::never())->method('read');
            }
            $result = (new StorageProbe($factory, $http, $this->config, $this->loggerFactory))->run($snapshot);
            self::assertSame($step === 'read' ? 'failed' : 'passed', $result['status']);
            $records = $this->logHandler->getRecords();
            self::assertCount(1, $records);
            self::assertSame($step === 'read' ? Logger::ERROR : Logger::WARNING, $records[0]['level']);
            $context = $records[0]['context'];
            self::assertSame('qiniu', $context['driver']);
            self::assertSame(3, $context['revision']);
            self::assertSame($step, $context['step']);
            self::assertSame('CurlError60', $context['error_code']);
            self::assertStringContainsString('证书验证失败', $context['message']);
            self::assertStringContainsString('cdn.example.com', $context['detail']);
            foreach (['id-for-test', 'secret-for-test', 'hidden-qiniu-signature'] as $secret) {
                self::assertStringNotContainsString($secret, json_encode($context));
                self::assertStringNotContainsString($secret, json_encode($result));
            }
            self::assertArrayNotHasKey('exception', $context);
            self::assertArrayNotHasKey('fields', $context);
        }
    }

    public function testCandidateProbeFailureOnlyShowsGenericMessageAndPreservesConfiguration(): void
    {
        $this->storage->save('qiniu', ['expected_revision' => 1, 'fields' => $this->fields('qiniu')], 7);
        $state = $this->storage->test('qiniu', 2, 7);
        $this->storage->switchDefault(['driver' => 'qiniu', 'expected_revision' => 2, 'expected_group_revision' => $state['group_revision']], 7);
        $before = $this->storage->index();
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('read')->willThrowException(new StorageProbeException('CurlError60', 'isolated certificate mismatch'));
        $factory = $this->createMock(StorageFilesystem::class);
        $factory->method('make')->willReturn($filesystem);
        $http = $this->createMock(PublicStorageHttp::class);
        $http->expects(self::never())->method('read');
        $probe = new StorageProbe($factory, $http, $this->config, $this->loggerFactory);
        $service = new StorageService($this->repository, $this->cipher, $probe, $this->config);
        try {
            $service->save('qiniu', ['expected_revision' => 2, 'fields' => ['secret_key' => 'replacement']], 7);
            self::fail('Candidate with failed probe was accepted.');
        } catch (BusinessException $error) {
            self::assertSame('候选参数测试失败，原配置已保留，请查看服务端日志', $error->getResponse()->message);
        }
        self::assertSame($before, $service->index());
        self::assertSame('secret-for-test', $service->forDriver('qiniu')->fields['secret_key']);
        $records = $this->logHandler->getRecords();
        self::assertCount(1, $records);
        self::assertSame(Logger::ERROR, $records[0]['level']);
        self::assertSame('marker_read', $records[0]['context']['step']);
        self::assertSame('CurlError60', $records[0]['context']['error_code']);
        self::assertSame('isolated certificate mismatch', $records[0]['context']['detail']);
    }

    public function testLoggingFailureCannotChangeProbeResultOrPreventCleanup(): void
    {
        $loggerFactory = $this->createMock(LoggerFactory::class);
        $loggerFactory->method('get')->willThrowException(new \RuntimeException('isolated log unavailable'));
        $http = $this->createMock(PublicStorageHttp::class);
        $http->method('read')->willThrowException(new StorageProbeException('CurlError60', 'isolated certificate mismatch'));
        $snapshot = new StorageSnapshot('oss', 2, $this->fields('oss'), [], $this->directory);
        foreach ([false, true] as $brokenRead) {
            $filesystem = $brokenRead ? $this->createMock(Filesystem::class) : new Filesystem(new LocalFilesystemAdapter($this->directory . '/log-failure-objects'));
            if ($brokenRead) {
                $filesystem->method('read')->willThrowException(new \RuntimeException('isolated read failure'));
                $filesystem->expects(self::once())->method('delete');
            }
            $factory = $this->createMock(StorageFilesystem::class);
            $factory->method('make')->willReturn($filesystem);
            $result = (new StorageProbe($factory, $http, $this->config, $loggerFactory))->run($snapshot);
            self::assertSame($brokenRead ? 'failed' : 'passed', $result['status']);
            self::assertTrue($result['cleanup']);
            if ($brokenRead) {
                self::assertSame('isolated read failure', $result['detail']);
            } else {
                self::assertSame('CurlError60', $result['public_error']['error_code']);
                self::assertCount(0, iterator_to_array($filesystem->listContents('_mineadmin/probe')));
            }
        }
    }

    public function testCosSdkSendsEntireStreamWithMatchingMd5AndSignature(): void
    {
        $adapter = (new CloudAdapterFactory())->make(['storage_driver' => 'cos', 'bucket' => 'test', 'app_id' => 123456, 'region' => 'ap-guangzhou', 'secret_id' => 'test-id', 'secret_key' => 'test-secret', 'use_https' => true]);
        $captured = null;
        $handler = new MockHandler([static function ($request) use (&$captured): Response {
            $captured = $request;
            return new Response(200);
        }]);
        $adapter->getObjectClient()->getHandlerStack()->setHandler($handler);
        $contents = str_repeat('stream-data-', 200000);
        $path = $this->temporary('txt', $contents);
        $stream = fopen($path, 'r');
        try {
            $adapter->writeStream('nested/test.txt', $stream, new \League\Flysystem\Config(['mime' => 'text/plain']));
            self::assertSame($contents, (string) $captured->getBody());
            self::assertSame(base64_encode(md5($contents, true)), $captured->getHeaderLine('Content-MD5'));
            self::assertSame('text/plain', $captured->getHeaderLine('Content-Type'));
            self::assertNotSame('', $captured->getHeaderLine('Authorization'));
        } finally {
            fclose($stream);
        }
    }

    public function testEveryAdminActionEnforcesItsPermissionForOrdinaryRole(): void
    {
        Context::set('current_user', new User(['id' => 7, 'status' => 1]));
        $current = (new \ReflectionClass(CurrentUser::class))->newInstanceWithoutConstructor();
        $middleware = new PermissionMiddleware($current);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        foreach ([ConfigController::class, StorageController::class] as $class) {
            foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                $attributes = $method->getAttributes(Permission::class);
                if ($attributes === []) {
                    continue;
                }
                AnnotationCollector::collectMethod($class, $method->name, Permission::class, $attributes[0]->newInstance());
                $dispatched = new Dispatched([1, new Handler([$class, $method->name], '/isolated'), []]);
                $request = (new ServerRequest('PUT', 'http://example.com/isolated'))->withAttribute(Dispatched::class, $dispatched);
                $this->reject(static fn () => $middleware->process($request, $handler), ResultCode::FORBIDDEN);
            }
        }
    }

    public function testPreviewRequiresBothLibraryPermissionsAndRegistersReadIdempotently(): void
    {
        $parent = Menu::create(['name' => 'dataCenter:attachment']);
        (new ConfigInitializer($this->config))->run();
        (new ConfigInitializer($this->config))->run();
        self::assertSame(1, Menu::query()->where('name', 'dataCenter:attachment:read')->count());
        self::assertSame($parent->id, Menu::query()->where('name', 'dataCenter:attachment:read')->first()->parent_id);
        $controller = new \ReflectionClass(AttachmentController::class);
        $middlewares = array_map(static fn ($attribute) => $attribute->newInstance()->middleware, $controller->getAttributes(Middleware::class));
        self::assertContains(AccessTokenMiddleware::class, $middlewares);
        $permission = $controller->getMethod('preview')->getAttributes(Permission::class)[0]->newInstance();
        AnnotationCollector::collectMethod(AttachmentController::class, 'preview', Permission::class, $permission);
        $this->connection->table('role')->insert(['id' => 1, 'code' => 'staff']);
        $this->connection->table('user_belongs_role')->insert(['user_id' => 7, 'role_id' => 1]);
        Context::set('current_user', new User(['id' => 7, 'status' => 1]));
        $middleware = new PermissionMiddleware((new \ReflectionClass(CurrentUser::class))->newInstanceWithoutConstructor());
        $request = (new ServerRequest('GET', 'http://example.com/admin/attachment/preview'))->withAttribute(Dispatched::class, new Dispatched([1, new Handler([AttachmentController::class, 'preview'], '/isolated'), []]));
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->willReturn(new Response());
        foreach ([[], ['dataCenter:attachment:upload'], ['dataCenter:attachment:list'], ['dataCenter:attachment:read']] as $codes) {
            $this->connection->table('role_belongs_menu')->delete();
            foreach ($codes as $code) {
                $menu = Menu::firstOrCreate(['name' => $code]);
                $this->connection->table('role_belongs_menu')->insert(['role_id' => 1, 'menu_id' => $menu->id]);
            }
            $this->reject(static fn () => $middleware->process($request, $handler), ResultCode::FORBIDDEN);
        }
        $this->connection->table('role_belongs_menu')->insert(['role_id' => 1, 'menu_id' => Menu::query()->where('name', 'dataCenter:attachment:list')->first()->id]);
        self::assertSame(200, $middleware->process($request, $handler)->getStatusCode());
    }

    public function testPreviewUsesOriginalDriverAndExactStoredReferenceAndReleasesTemporaryFile(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aL1sAAAAASUVORK5CYII=', true);
        foreach (['oss', 'qiniu', 'cos'] as $driver) {
            $attachment = $this->previewAttachment(['storage_mode' => $driver, 'size_byte' => mb_strlen($png, '8bit')]);
            $storage = $this->createMock(StorageService::class);
            $snapshot = new StorageSnapshot($driver, 1, $this->fields($driver), [], $this->directory);
            $storage->expects(self::exactly(2))->method('forDriver')->with($driver)->willReturn($snapshot);
            $factory = $this->createMock(StorageFilesystem::class);
            $factory->expects(self::exactly(2))->method('previewStream')->with($snapshot, '20261130/test.png', AttachmentPreviewService::MAX_BYTES)->willReturnCallback(static function () use ($png) {
                $stream = tmpfile();
                fwrite($stream, $png);
                rewind($stream);
                return $stream;
            });
            $service = $this->previewService($storage, $factory);
            foreach ([[$attachment->id, null], [null, $attachment->url]] as [$id, $url]) {
                $response = $service->preview($id, $url);
                self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
                self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
                self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
                self::assertSame((string) mb_strlen($png, '8bit'), $response->getHeaderLine('Content-Length'));
                $path = $response->getBody()->getFilename();
                self::assertSame($png, file_get_contents($path));
                $response->getBody()->close();
                self::assertFileDoesNotExist($path);
            }
            $this->reject(static fn () => $service->preview(null, $attachment->url . '?unexpected=1'), ResultCode::NOT_FOUND);
            $this->reject(static fn () => $service->preview(null, 'http://127.0.0.1/internal'), ResultCode::NOT_FOUND);
        }
    }

    public function testPreviewRejectsInvalidTargetsAndNeverReadsUnsafePathsOrOversizeFiles(): void
    {
        $rules = (new \ReflectionClass(AttachmentPreviewRequest::class))->newInstanceWithoutConstructor()->rules();
        $validator = new ValidatorFactory(new Translator(new ArrayLoader(), 'zh_CN'));
        foreach ([[], ['id' => 0], ['id' => 1, 'url' => 'https://example.com/test.png'], ['url' => str_repeat('x', 2049)]] as $data) {
            self::assertTrue($validator->make($data, $rules)->fails());
        }
        $storage = $this->createMock(StorageService::class);
        $storage->expects(self::never())->method('forDriver');
        $factory = $this->createMock(StorageFilesystem::class);
        $factory->expects(self::never())->method('previewStream');
        $service = $this->previewService($storage, $factory);
        foreach ([['storage_path' => '../private'], ['storage_path' => '_mineadmin/locations'], ['object_name' => '../secret.png'], ['mime_type' => 'image/svg+xml'], ['size_byte' => AttachmentPreviewService::MAX_BYTES + 1]] as $invalid) {
            $attachment = $this->previewAttachment($invalid);
            $this->reject(static fn () => $service->preview($attachment->id, null));
        }
    }

    public function testPreviewContentFailureClosesFileAndHidesSdkDetails(): void
    {
        $attachment = $this->previewAttachment();
        $storage = $this->createMock(StorageService::class);
        $storage->method('forDriver')->willReturn(new StorageSnapshot('oss', 1, $this->fields('oss'), [], $this->directory));
        $factory = $this->createMock(StorageFilesystem::class);
        $paths = [];
        $factory->method('previewStream')->willReturnCallback(static function () use (&$paths) {
            if ($paths !== []) {
                throw new \RuntimeException('https://secret.example.com?Signature=do-not-log');
            }
            $stream = tmpfile();
            $paths[] = stream_get_meta_data($stream)['uri'];
            fwrite($stream, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
            rewind($stream);
            return $stream;
        });
        $service = $this->previewService($storage, $factory);
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            $this->reject(static fn () => $service->preview($attachment->id, null), ResultCode::FAIL);
        }
        self::assertFileDoesNotExist($paths[0]);
        $logs = json_encode(array_map(static fn ($record) => $record->toArray(), $this->logHandler->getRecords()));
        self::assertStringNotContainsString('do-not-log', $logs);
        self::assertCount(2, $this->logHandler->getRecords());
    }

    private function previewAttachment(array $values = []): Attachment
    {
        return Attachment::create(array_replace(['hash' => bin2hex(random_bytes(16)), 'storage_mode' => 'oss', 'storage_path' => '20261130', 'object_name' => 'test.png', 'mime_type' => 'image/png', 'size_byte' => 1, 'url' => 'https://example.com/' . bin2hex(random_bytes(8)) . '.png'], $values));
    }

    private function previewService(StorageService $storage, StorageFilesystem $factory): AttachmentPreviewService
    {
        $logger = $this->createMock(LoggerFactory::class);
        $logger->method('get')->with('storage-access')->willReturn(new Logger('storage-access', [$this->logHandler]));
        return new AttachmentPreviewService(new AttachmentRepository(new Attachment()), $storage, $factory, $logger);
    }

    private function fields(string $driver): array
    {
        return match ($driver) {
            'oss' => ['access_id' => 'id-for-test', 'access_secret' => 'secret-for-test', 'bucket' => 'test-bucket', 'endpoint' => 'oss-cn-hangzhou.aliyuncs.com', 'domain' => 'https://cdn.example.com'],
            'qiniu' => ['access_key' => 'id-for-test', 'secret_key' => 'secret-for-test', 'bucket' => 'test-bucket', 'domain' => 'https://cdn.example.com'],
            'cos' => ['secret_id' => 'id-for-test', 'secret_key' => 'secret-for-test', 'bucket' => 'test-bucket-123456', 'region' => 'ap-guangzhou', 'domain' => 'https://cdn.example.com'],
        };
    }

    private function temporary(string $suffix, string $contents): string
    {
        $path = $this->directory . '/' . bin2hex(random_bytes(8)) . '.' . $suffix;
        file_put_contents($path, $contents);
        return $path;
    }

    private function reject(callable $action, ResultCode $code = ResultCode::UNPROCESSABLE_ENTITY): void
    {
        try {
            $action();
            self::fail('Invalid configuration operation was accepted.');
        } catch (BusinessException $error) {
            self::assertSame($code, $error->getResponse()->code);
        }
    }
}

final class ConfigTestGrammar extends Grammar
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

final class ConfigTestContainer implements ContainerInterface
{
    public array $entries = [];

    public function get(string $id): mixed
    {
        return $this->entries[$id] ?? throw new \RuntimeException('Unexpected isolated dependency: ' . $id);
    }

    public function has(string $id): bool
    {
        return isset($this->entries[$id]);
    }
}

final class ScriptedStorageProbe extends StorageProbe
{
    public bool $passed = true;

    public ?\Closure $during = null;

    public int $discarded = 0;

    public function __construct() {}

    public function run(StorageSnapshot $snapshot): array
    {
        $this->during?->__invoke();
        $result = ['status' => $this->passed ? 'passed' : 'failed', 'storage' => $this->passed, 'public' => $this->passed, 'cleanup' => true, 'step' => 'complete', 'checked_at' => time(), 'tested_revision' => $snapshot->revision, 'location' => $snapshot->location()];
        if ($this->passed && $snapshot->marker === [] && $snapshot->driver !== 'local') {
            $result['marker'] = ['key' => 'isolated/' . bin2hex(random_bytes(8)), 'value' => 'isolated-marker'];
        }
        return $result;
    }

    public function discard(StorageSnapshot $snapshot, array $marker): bool
    {
        ++$this->discarded;
        return true;
    }
}
