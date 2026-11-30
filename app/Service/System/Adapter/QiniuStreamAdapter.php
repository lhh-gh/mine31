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

namespace App\Service\System\Adapter;

use App\Service\System\PublicStorageHttp;
use League\Flysystem\Config;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToWriteFile;
use Overtrue\Flysystem\Qiniu\QiniuAdapter;
use Qiniu\Http\Client;
use Qiniu\Http\RequestOptions;
use Qiniu\Http\Response;
use Qiniu\Storage\UploadManager;

class QiniuStreamAdapter extends QiniuAdapter
{
    private readonly \Qiniu\Config $sdkConfig;

    private readonly RequestOptions $requestOptions;

    public function __construct(string $accessKey, string $secretKey, string $bucket, string $domain)
    {
        parent::__construct($accessKey, $secretKey, $bucket, $domain);
        $this->sdkConfig = new \Qiniu\Config();
        $this->sdkConfig->useHTTPS = true;
        $this->requestOptions = new RequestOptions(connection_timeout: 5, timeout: 30, proxy: '');
        $this->uploadManager = new UploadManager($this->sdkConfig, $this->requestOptions);
    }

    public function fileExists(string $path): bool
    {
        $response = $this->resourceRequest('stat', $path);
        if ($response->statusCode === 612) {
            return false;
        }
        if (! $response->ok()) {
            throw UnableToCheckFileExistence::forLocation($path);
        }
        return true;
    }

    public function delete(string $path): void
    {
        $response = $this->resourceRequest('delete', $path);
        if (! $response->ok() && $response->statusCode !== 612) {
            throw UnableToDeleteFile::atLocation($path);
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $temporary = tmpfile();
        if ($temporary === false) {
            throw UnableToWriteFile::atLocation($path);
        }
        try {
            if (stream_copy_to_stream($contents, $temporary) === false) {
                throw UnableToWriteFile::atLocation($path);
            }
            $filename = stream_get_meta_data($temporary)['uri'];
            [, $error] = $this->getUploadManager()->putFile($this->getUploadToken($path), $path, $filename, null, $config->get('mime', 'application/octet-stream'));
            if ($error !== null) {
                throw UnableToWriteFile::atLocation($path, 'Qiniu upload failed');
            }
        } finally {
            fclose($temporary);
        }
    }

    public function read(string $path): string
    {
        // 仅用于小型连接探测和位置标识，设置超时并固定公网解析。
        return (new PublicStorageHttp())->read($this->privateDownloadUrl($path), allowHttp: true);
    }

    private function resourceRequest(string $operation, string $path): Response
    {
        [$host, $error] = $this->sdkConfig->getRsHostV2($this->accessKey, $this->bucket, $this->requestOptions);
        if ($error !== null) {
            throw new \RuntimeException('Qiniu region lookup failed');
        }
        $url = $host . '/' . $operation . '/' . \Qiniu\entry($this->bucket, $path);
        $method = $operation === 'stat' ? 'GET' : 'POST';
        $headers = $this->getAuthManager()->authorizationV2($url, $method, null, 'application/x-www-form-urlencoded');
        return $method === 'GET' ? Client::get($url, $headers, $this->requestOptions) : Client::post($url, null, $headers, $this->requestOptions);
    }
}
