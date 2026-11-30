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

namespace App\Service\System;

use App\Service\System\Adapter\CloudAdapterFactory;
use Hyperf\Filesystem\Adapter\AliyunOssAdapterFactory;
use Hyperf\Filesystem\Adapter\LocalAdapterFactory;
use Hyperf\Filesystem\FilesystemFactory;
use League\Flysystem\Filesystem;
use Qiniu\Auth;

class StorageFilesystem
{
    public function __construct(private readonly FilesystemFactory $factory) {}

    /**
     * 签名仅在服务端使用，不返回浏览器；以有界临时文件替代 OSS 适配器的全量内存读取。
     * @return resource
     */
    public function previewStream(StorageSnapshot $snapshot, string $key, int $maxBytes)
    {
        if ($snapshot->driver === 'local') {
            return $this->make($snapshot)->readStream($key);
        }
        $url = $snapshot->driver === 'qiniu'
            ? (new Auth($snapshot->fields['access_key'], $snapshot->fields['secret_key']))->privateDownloadUrl($snapshot->url($key), 60)
            : $this->make($snapshot)->temporaryUrl($key, new \DateTimeImmutable('+60 seconds'));
        return (new PublicStorageHttp())->readStream($url, $maxBytes, allowHttp: $snapshot->driver === 'qiniu');
    }

    public function make(StorageSnapshot $snapshot): Filesystem
    {
        $f = $snapshot->fields;
        $options = match ($snapshot->driver) {
            'local' => ['driver' => LocalAdapterFactory::class, 'root' => $snapshot->root],
            'oss' => ['driver' => AliyunOssAdapterFactory::class, 'accessId' => $f['access_id'], 'accessSecret' => $f['access_secret'], 'bucket' => $f['bucket'], 'endpoint' => $f['endpoint'], 'timeout' => 30, 'connectTimeout' => 5, 'isCName' => false],
            'qiniu' => ['driver' => CloudAdapterFactory::class, 'storage_driver' => 'qiniu', 'accessKey' => $f['access_key'], 'secretKey' => $f['secret_key'], 'bucket' => $f['bucket'], 'domain' => $f['domain']],
            'cos' => ['driver' => CloudAdapterFactory::class, 'storage_driver' => 'cos', 'secret_id' => $f['secret_id'], 'secret_key' => $f['secret_key'], 'bucket' => mb_substr($f['bucket'], 0, (int) mb_strrpos($f['bucket'], '-')), 'app_id' => (int) mb_substr($f['bucket'], (int) mb_strrpos($f['bucket'], '-') + 1), 'region' => $f['region'], 'use_https' => true, 'signed_url' => false],
            default => ConfigDefinition::reject('未知存储类型'),
        };
        return new Filesystem($this->factory->getAdapter(['storage' => [$snapshot->driver => $options]], $snapshot->driver), ['public_url' => $f['domain']]);
    }
}
