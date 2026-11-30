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

use Hyperf\HttpMessage\Stream\SwooleFileStream;

/** 保持临时文件打开直到 sendfile 完成；释放响应时 tmpfile 自动删除。 */
final class PreviewFileStream extends SwooleFileStream
{
    /** @param resource $stream */
    public function __construct(private mixed $stream)
    {
        parent::__construct(stream_get_meta_data($stream)['uri']);
    }

    public function __destruct()
    {
        $this->close();
    }

    public function close(): void
    {
        if (\is_resource($this->stream)) {
            fclose($this->stream);
        }
    }
}
