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

namespace App\Http\Api\Controller;

use Hyperf\HttpMessage\Server\Response;
use Hyperf\HttpMessage\Stream\SwooleFileStream;
use Hyperf\Swagger\Annotation\Get;
use Hyperf\Swagger\Annotation\HyperfServer;
use Hyperf\Swagger\Annotation\Response as SwaggerResponse;
use Psr\Http\Message\ResponseInterface;

#[HyperfServer(name: 'http')]
final class PublicUploadController
{
    #[Get(path: '/uploads/{path:.+}', operationId: 'PublicLocalUpload', summary: '读取本地上传资源', tags: ['附件'])]
    #[SwaggerResponse(response: 200, description: '上传文件的二进制内容，Content-Type 根据文件内容确定')]
    #[SwaggerResponse(response: 404, description: '文件不存在或路径不允许访问')]
    public function show(string $path): ResponseInterface
    {
        $root = realpath(BASE_PATH . '/storage/uploads');
        if ($root === false || ! preg_match('#^(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+$#D', $path)) {
            return (new Response())->withStatus(404);
        }
        $file = realpath($root . '/' . $path);
        if ($file === false || ! str_starts_with($file, $root . '/') || ! is_file($file) || ! is_readable($file)) {
            return (new Response())->withStatus(404);
        }
        $mime = (new \finfo(\FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream';
        return (new Response())->withBody(new SwooleFileStream($file))
            ->withHeader('Content-Type', $mime)
            ->withHeader('Content-Length', (string) filesize($file))
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
