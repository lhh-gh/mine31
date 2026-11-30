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
use App\Http\Common\ResultCode;
use App\Listener\ConfiguredUploadListener;
use App\Model\Attachment;
use App\Repository\AttachmentRepository;
use App\Service\System\StorageFilesystem;
use App\Service\System\StorageService;
use App\Service\System\UploadPolicy;
use Hyperf\Context\Context;
use Mine\Upload\UploadInterface;
use Psr\Http\Message\UploadedFileInterface;
use Symfony\Component\Finder\SplFileInfo;

/**
 * @extends IService<Attachment>
 */
final class AttachmentService extends IService
{
    public function __construct(
        protected readonly AttachmentRepository $repository,
        protected readonly UploadInterface $upload,
        private readonly StorageService $storage,
        private readonly StorageFilesystem $filesystems,
        private readonly UploadPolicy $policy,
    ) {}

    public function uploadPolicy(): array
    {
        return $this->storage->uploadPolicy();
    }

    public function upload(SplFileInfo $fileInfo, UploadedFileInterface $uploadedFile, int $userId): Attachment
    {
        $path = $fileInfo->getRealPath();
        $previous = Context::get(ConfiguredUploadListener::CONTEXT_KEY);
        try {
            $snapshot = $this->storage->acquireUpload();
            // 必须先验证本次策略，再复用同 hash 的历史附件。
            $this->policy->validate($path, (string) $uploadedFile->getClientFilename(), $snapshot->policy);
            $fileHash = md5_file($path);
            if ($fileHash === false) {
                throw new BusinessException(ResultCode::FAIL, '无法计算文件摘要');
            }
            if ($attachment = $this->repository->findByHash($fileHash)) {
                return $attachment;
            }
            Context::set(ConfiguredUploadListener::CONTEXT_KEY, $snapshot);
            $upload = $this->upload->upload($fileInfo);
            try {
                return $this->repository->create([
                    'created_by' => $userId,
                    'origin_name' => $uploadedFile->getClientFilename(),
                    'storage_mode' => $upload->getStorageMode(),
                    'object_name' => $upload->getObjectName(),
                    'mime_type' => $upload->getMimeType(),
                    'storage_path' => $upload->getStoragePath(),
                    'hash' => $fileHash,
                    'suffix' => $upload->getSuffix(),
                    'size_byte' => $upload->getSizeByte(),
                    'size_info' => (string) $upload->getSizeInfo(),
                    'url' => $upload->getUrl(),
                ]);
            } catch (\Throwable $error) {
                // 提交结果不明确时先复读；查询失败则保留对象，避免删掉已提交资源。
                try {
                    $retained = $this->repository->findByHash($fileHash);
                    $key = $upload->getStoragePath() . '/' . $upload->getObjectName();
                    $referenced = Attachment::query()->useWritePdo()->where('storage_mode', $snapshot->driver)->where('storage_path', $upload->getStoragePath())->where('object_name', $upload->getObjectName())->exists();
                    if (! $referenced) {
                        try {
                            $this->filesystems->make($snapshot)->delete($key);
                        } catch (\Throwable) {
                            error_log('MineAdmin attachment cleanup failed: ' . $snapshot->driver . '/' . $key);
                        }
                    }
                    if ($retained !== null) {
                        return $retained;
                    }
                } catch (\Throwable) {
                    error_log('MineAdmin attachment commit could not be verified');
                }
                throw new BusinessException(ResultCode::FAIL, '附件记录保存失败，请稍后重试');
            }
        } finally {
            if ($previous === null) {
                Context::destroy(ConfiguredUploadListener::CONTEXT_KEY);
            } else {
                Context::set(ConfiguredUploadListener::CONTEXT_KEY, $previous);
            }
            if (\is_string($path) && is_file($path)) {
                unlink($path);
            }
        }
    }

    public function getRepository(): AttachmentRepository
    {
        return $this->repository;
    }
}
