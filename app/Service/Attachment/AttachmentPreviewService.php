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

namespace App\Service\Attachment;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use App\Repository\AttachmentRepository;
use App\Service\System\StorageFilesystem;
use App\Service\System\StorageService;
use Hyperf\HttpMessage\Server\Response;
use Hyperf\Logger\LoggerFactory;
use Psr\Http\Message\ResponseInterface;

final class AttachmentPreviewService
{
    public const MAX_BYTES = 20 * 1024 * 1024;

    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/x-ms-bmp', 'image/x-icon', 'image/vnd.microsoft.icon', 'image/avif'];

    public function __construct(
        private readonly AttachmentRepository $repository,
        private readonly StorageService $storage,
        private readonly StorageFilesystem $filesystems,
        private readonly LoggerFactory $loggerFactory,
    ) {}

    /** 调用入口必须校验登录、附件列表及全局素材库读取权限。URL 仅用于精确匹配旧引用。 */
    public function preview(?int $id, ?string $url): ResponseInterface
    {
        $attachment = $this->repository->findForPreview($id, $url);
        if ($attachment === null) {
            throw new BusinessException(ResultCode::NOT_FOUND, '附件引用不存在');
        }
        $path = $attachment->storage_path . '/' . $attachment->object_name;
        // 不从 URL 反推路径，也不允许读取位置标识、路径穿越或任意配置文件。
        if (! preg_match('#^(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+$#D', $path) || str_starts_with($path, '_mineadmin/')
            || ! \in_array($attachment->mime_type, self::IMAGE_MIMES, true) || $attachment->size_byte <= 0 || $attachment->size_byte > self::MAX_BYTES) {
            throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '该资源不支持图片预览或超过 20 MiB');
        }
        $stream = null;
        try {
            $snapshot = $this->storage->forDriver($attachment->storage_mode);
            $stream = $this->filesystems->previewStream($snapshot, $path, self::MAX_BYTES);
            $metadata = stream_get_meta_data($stream);
            $size = fstat($stream)['size'];
            $mime = (new \finfo(\FILEINFO_MIME_TYPE))->file($metadata['uri']);
            if ($size <= 0 || $size > self::MAX_BYTES || ! \in_array($mime, self::IMAGE_MIMES, true)) {
                throw new \RuntimeException('invalid-preview-content');
            }
            $body = new PreviewFileStream($stream);
            $response = (new Response())->withBody($body)
                ->withHeader('Content-Type', $mime)
                ->withHeader('Content-Length', (string) $size)
                ->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('Vary', 'Authorization')
                ->withHeader('X-Content-Type-Options', 'nosniff')
                ->withHeader('Content-Disposition', 'inline');
            $stream = null; // 响应接管文件生命周期。
            return $response;
        } catch (\Throwable $error) {
            // SDK 异常可能含凭据或签名 URL；日志只记录类型和安全标识。
            try {
                $this->loggerFactory->get('storage-access')->warning('Attachment preview failed', ['attachment_id' => $attachment->id, 'driver' => $attachment->storage_mode, 'error_type' => $error::class]);
            } catch (\Throwable) {
                error_log('MineAdmin attachment preview failed: ' . $attachment->id);
            }
            throw new BusinessException(ResultCode::FAIL, '资源暂时无法预览，请稍后重试');
        } finally {
            if (\is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
