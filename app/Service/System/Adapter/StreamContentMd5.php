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

use Psr\Http\Message\RequestInterface;

final class StreamContentMd5
{
    public function __invoke(callable $handler): \Closure
    {
        return static function (RequestInterface $request, array $options) use ($handler) {
            $body = $request->getBody();
            if (! $body->isSeekable()) {
                throw new \RuntimeException('COS requires a seekable upload stream');
            }
            $position = $body->tell();
            $hash = hash_init('md5');
            try {
                while (! $body->eof()) {
                    hash_update($hash, $body->read(1048576));
                }
            } finally {
                $body->seek($position);
            }
            return $handler($request->withHeader('Content-MD5', base64_encode(hash_final($hash, true))), $options);
        };
    }
}
