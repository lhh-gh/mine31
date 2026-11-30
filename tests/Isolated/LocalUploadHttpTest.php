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

namespace MineTest\Isolated;

use App\Listener\ConfiguredUploadListener;
use App\Service\System\PublicStorageHttp;
use App\Service\System\StorageFilesystem;
use App\Service\System\StorageProbe;
use App\Service\System\StorageProbeException;
use App\Service\System\StorageService;
use App\Service\System\StorageSnapshot;
use App\Service\System\UploadPolicy;
use Hyperf\Config\Config;
use Hyperf\Context\Context;
use Hyperf\Filesystem\Adapter\LocalAdapterFactory;
use Hyperf\Filesystem\FilesystemFactory;
use Hyperf\Logger\LoggerFactory;
use Mine\Upload\Event\UploadEvent;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * 验证真实资源 HTTP、multipart 上限和本地流式上传，全部使用临时目录。
 * @internal
 * @coversNothing
 */
final class LocalUploadHttpTest extends TestCase
{
    public function testLocalUploadsAreReadableAndOtherStorageFilesStayPrivate(): void
    {
        if (! \extension_loaded('swoole')) {
            self::markTestSkipped('本地 HTTP 验证需要 Swoole');
        }
        $directory = sys_get_temp_dir() . '/mine-local-http-' . bin2hex(random_bytes(8));
        mkdir($directory . '/storage/uploads', 0o700, true);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $port = (int) mb_substr($address, mb_strrpos($address, ':') + 1);
        $serverPath = $directory . '/server.php';
        file_put_contents($serverPath, <<<'PHP'
            <?php
            require $argv[1] . '/vendor/autoload.php';
            define('BASE_PATH', $argv[2]);
            $configuration = require $argv[1] . '/config/autoload/server.php';
            $settings = $configuration['settings'];
            $settings['worker_num'] = 1;
            $settings['pid_file'] = BASE_PATH . '/server.pid';
            $settings['log_file'] = BASE_PATH . '/server.log';
            $server = new Swoole\Http\Server('127.0.0.1', (int) $argv[3], SWOOLE_BASE);
            $server->set($settings);
            $server->on('request', static function ($request, $response): void {
                if (str_starts_with($request->server['request_uri'], '/uploads/')) {
                    $result = (new App\Http\Api\Controller\PublicUploadController())->show(rawurldecode(substr($request->server['request_uri'], 9)));
                    $response->status($result->getStatusCode());
                    foreach ($result->getHeaders() as $name => $values) {
                        $response->header($name, implode(', ', $values));
                    }
                    $body = $result->getBody();
                    if ($body instanceof Hyperf\HttpMessage\Stream\FileInterface) {
                        $response->sendfile($body->getFilename());
                    } else {
                        $response->end((string) $body);
                    }
                    return;
                }
                if ($request->server['request_uri'] === '/accept') {
                    $file = $request->files['file'] ?? [];
                    $response->header('Content-Type', 'application/json');
                    $response->end(json_encode(['size' => $file['size'] ?? 0, 'error' => $file['error'] ?? -1]));
                    return;
                }
                if ($request->server['request_uri'] === '/diagnostic/oss') {
                    $response->status(403);
                    $response->header('Content-Type', 'application/xml');
                    $response->end('<Error><Code>SecondLevelDomainForbidden</Code><Message>Please use a custom domain</Message><RequestId>isolated-http-request</RequestId><AccessKeyId>must-not-be-returned</AccessKeyId></Error>');
                    return;
                }
                if ($request->server['request_uri'] === '/diagnostic/redirect') {
                    $response->status(302);
                    $response->header('Location', '/diagnostic/oss');
                    $response->end('redirect');
                    return;
                }
                if ($request->server['request_uri'] === '/diagnostic/oversize') {
                    $response->end(str_repeat('x', 5000));
                    return;
                }
                $response->status(404);
                $response->end('not found');
            });
            $server->start();
            PHP);
        $project = \dirname(__DIR__, 2);
        $process = proc_open([\PHP_BINARY, $serverPath, $project, $directory, (string) $port], [0 => ['pipe', 'r'], 1 => ['file', $directory . '/output.log', 'a'], 2 => ['file', $directory . '/output.log', 'a']], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        try {
            $ready = false;
            for ($attempt = 0; $attempt < 100; ++$attempt) {
                $connection = @stream_socket_client('tcp://127.0.0.1:' . $port, $errorCode, $errorMessage, 0.1);
                if ($connection !== false) {
                    fclose($connection);
                    $ready = true;
                    break;
                }
                if (! proc_get_status($process)['running']) {
                    break;
                }
                usleep(20000);
            }
            self::assertTrue($ready, file_get_contents($directory . '/output.log'));
            $domain = 'http://127.0.0.1:' . $port . '/uploads';
            $config = new Config(['system_config' => ['local_domain' => $domain]]);
            $container = new class implements ContainerInterface {
                public function get(string $id): mixed
                {
                    return new LocalAdapterFactory();
                }

                public function has(string $id): bool
                {
                    return $id === LocalAdapterFactory::class;
                }
            };
            $filesystems = new StorageFilesystem(new FilesystemFactory($container, $config));
            $policy = ['upload_allow_image' => UploadPolicy::IMAGES, 'upload_allow_file' => ['txt'], 'upload_image_max_size' => 5, 'upload_file_max_size' => 20];
            $snapshot = new StorageSnapshot('local', 1, ['domain' => $domain], $policy, $directory . '/storage/uploads');
            $loggerFactory = $this->createMock(LoggerFactory::class);
            $loggerFactory->method('get')->willReturn(new NullLogger());
            $result = (new StorageProbe($filesystems, new PublicStorageHttp(), $config, $loggerFactory))->run($snapshot);
            self::assertSame('passed', $result['status']);
            self::assertTrue($result['public']);
            self::assertTrue($result['cleanup']);
            $http = new PublicStorageHttp();
            $download = $http->readStream('http://127.0.0.1:' . $port . '/diagnostic/oversize', 6000, trustedLocal: true);
            $downloadPath = stream_get_meta_data($download)['uri'];
            self::assertSame(5000, fstat($download)['size']);
            self::assertSame(str_repeat('x', 5000), stream_get_contents($download));
            fclose($download);
            self::assertFileDoesNotExist($downloadPath);
            foreach ([['oss', 'SecondLevelDomainForbidden', 403], ['redirect', 'HttpError', 302], ['oversize', 'CurlError23', 0]] as [$path, $code, $expectedStatus]) {
                try {
                    $http->read('http://127.0.0.1:' . $port . '/diagnostic/' . $path, true);
                    self::fail('HTTP diagnostic failure was ignored');
                } catch (StorageProbeException $error) {
                    self::assertSame($code, $error->errorCode);
                    self::assertSame($expectedStatus, $error->httpStatus);
                    self::assertStringNotContainsString('must-not-be-returned', $error->getMessage());
                    if ($path === 'oss') {
                        self::assertSame('isolated-http-request', $error->requestId);
                        self::assertSame('Please use a custom domain', $error->getMessage());
                    }
                }
            }
            $payload = str_repeat('x', 5 * 1024 * 1024);
            $temporary = $directory . '/upload.txt';
            file_put_contents($temporary, $payload);
            $handle = curl_init('http://127.0.0.1:' . $port . '/accept');
            curl_setopt_array($handle, [\CURLOPT_RETURNTRANSFER => true, \CURLOPT_PROXY => '', \CURLOPT_TIMEOUT => 10, \CURLOPT_POSTFIELDS => ['file' => new \CURLFile($temporary, 'text/plain', 'upload.txt')]]);
            $body = curl_exec($handle);
            $status = curl_getinfo($handle, \CURLINFO_RESPONSE_CODE);
            curl_close($handle);
            self::assertSame(200, $status);
            self::assertSame(['size' => 5 * 1024 * 1024, 'error' => 0], json_decode($body, true, 512, \JSON_THROW_ON_ERROR));
            Context::set(ConfiguredUploadListener::CONTEXT_KEY, $snapshot);
            $event = new UploadEvent(new \SplFileInfo($temporary));
            (new ConfiguredUploadListener($this->createMock(StorageService::class), $filesystems, new UploadPolicy()))->process($event);
            self::assertFileDoesNotExist($temporary);
            self::assertSame('local', $event->getUpload()->getStorageMode());
            [$status, $body] = $this->get($event->getUpload()->getUrl());
            self::assertSame(200, $status);
            self::assertSame($payload, $body);
            file_put_contents($directory . '/storage/hidden.txt', 'private-test-value');
            symlink($directory . '/storage/hidden.txt', $directory . '/storage/uploads/linked.txt');
            foreach (['/hidden.txt', '/uploads/', '/uploads/../hidden.txt', '/uploads/%2e%2e/hidden.txt', '/uploads/linked.txt'] as $path) {
                [$status, $body] = $this->get('http://127.0.0.1:' . $port . $path);
                self::assertSame(404, $status, $path);
                self::assertStringNotContainsString('private-test-value', $body);
            }
        } finally {
            Context::destroy(ConfiguredUploadListener::CONTEXT_KEY);
            proc_terminate($process);
            proc_close($process);
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($directory);
        }
    }

    private function get(string $url): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [\CURLOPT_RETURNTRANSFER => true, \CURLOPT_PROXY => '', \CURLOPT_TIMEOUT => 5, \CURLOPT_PATH_AS_IS => true]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, \CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        return [$status, $body];
    }
}
