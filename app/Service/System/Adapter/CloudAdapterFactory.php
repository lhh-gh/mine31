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

use Hyperf\Filesystem\Contract\AdapterFactoryInterface;
use League\Flysystem\FilesystemAdapter;
use Overtrue\CosClient\Middleware\SetContentMd5;

class CloudAdapterFactory implements AdapterFactoryInterface
{
    public function make(array $options): FilesystemAdapter
    {
        if ($options['storage_driver'] === 'qiniu') {
            return new QiniuStreamAdapter($options['accessKey'], $options['secretKey'], $options['bucket'], $options['domain']);
        }
        $adapter = new CosStreamAdapter($options);
        $client = $adapter->getObjectClient();
        $client->setMiddlewares(array_map(static fn ($middleware) => $middleware instanceof SetContentMd5 ? new StreamContentMd5() : $middleware, $client->getMiddlewares()));
        $client->mergeHttpClientOptions(['timeout' => 30, 'connect_timeout' => 5, 'allow_redirects' => false]);
        return $adapter;
    }
}
