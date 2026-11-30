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

use League\Flysystem\Config;
use League\Flysystem\UnableToWriteFile;
use Overtrue\Flysystem\Cos\CosAdapter;

class CosStreamAdapter extends CosAdapter
{
    public function writeStream(string $path, $contents, Config $config): void
    {
        $headers = $config->get('headers', []);
        $headers['Content-Type'] = $config->get('mime', 'application/octet-stream');
        $response = $this->getObjectClient()->put(rawurlencode($this->prefixer->prefixPath($path)), ['body' => $contents, 'headers' => $headers]);
        if (! $response->isSuccessful()) {
            throw UnableToWriteFile::atLocation($path, 'COS upload failed');
        }
    }
}
