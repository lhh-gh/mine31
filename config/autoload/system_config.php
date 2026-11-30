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
return [
    'master_key' => env('SYSTEM_CONFIG_MASTER_KEY', ''),
    'local_domain' => rtrim((string) env('APP_URL', 'http://127.0.0.1:9501'), '/') . '/uploads',
    'test_ttl' => 600,
];
