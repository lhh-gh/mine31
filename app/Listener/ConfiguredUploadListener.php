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

namespace App\Listener;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use App\Service\System\StorageFilesystem;
use App\Service\System\StorageService;
use App\Service\System\StorageSnapshot;
use App\Service\System\UploadPolicy;
use Hyperf\Context\Context;
use Hyperf\Event\Contract\ListenerInterface;
use Mine\Upload\Event\UploadEvent;
use Mine\Upload\Upload;

class ConfiguredUploadListener implements ListenerInterface
{
    public const CONTEXT_KEY = 'system.upload.snapshot';

    public function __construct(private readonly StorageService $storage, private readonly StorageFilesystem $filesystems, private readonly UploadPolicy $policy) {}

    public function listen(): array
    {
        return [UploadEvent::class];
    }

    public function process(object $event): void
    {
        if (! $event instanceof UploadEvent || $event->isUploaded()) {
            return;
        }
        $path = $event->getUploadFile()->getRealPath();
        $stream = null;
        $filesystem = null;
        $key = null;
        try {
            $snapshot = Context::get(self::CONTEXT_KEY);
            if (! $snapshot instanceof StorageSnapshot) {
                $snapshot = $this->storage->acquireUpload();
            }
            $info = $this->policy->validate($path, $event->getUploadFile()->getFilename(), $snapshot->policy);
            $folder = date('Y-m-d');
            $name = bin2hex(random_bytes(16)) . '.' . $info['suffix'];
            $key = $folder . '/' . $name;
            $url = $snapshot->url($key);
            if (mb_strlen($url) > 255) {
                throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '访问域名过长，附件 URL 超出字段长度');
            }
            $filesystem = $this->filesystems->make($snapshot);
            if ($snapshot->marker !== [] && $filesystem->read($snapshot->marker['key']) !== $snapshot->marker['value']) {
                throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '存储位置标识校验失败');
            }
            $stream = fopen($path, 'r');
            if ($stream === false) {
                throw new BusinessException(ResultCode::FAIL, '无法读取上传临时文件');
            }
            $filesystem->writeStream($key, $stream, ['mime' => $info['mime'], 'Content-Type' => $info['mime']]);
            $event->setUpload(new Upload($snapshot->driver, $name, $info['mime'], $folder, md5_file($path), $info['suffix'], $info['size'], $info['size'], $url));
        } catch (\Throwable $error) {
            if ($filesystem !== null && $key !== null) {
                try {
                    $filesystem->delete($key);
                } catch (\Throwable) {
                    error_log('MineAdmin upload cleanup failed: ' . $key);
                }
            }
            if ($error instanceof BusinessException) {
                throw $error;
            }
            throw new BusinessException(ResultCode::FAIL, '文件存储失败，请检查当前存储配置');
        } finally {
            if (\is_resource($stream)) {
                fclose($stream);
            }
            if (\is_string($path) && is_file($path)) {
                unlink($path);
            }
        }
    }
}
