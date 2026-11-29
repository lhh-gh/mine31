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

namespace App\Schema;

use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Schema;

#[Schema(title: 'LoginSettingsSchema')]
final class LoginSettingsSchema
{
    #[Property(property: 'allow_multi_device_login', title: '允许多设备登录', type: 'boolean', default: true)]
    public bool $allowMultiDeviceLogin;
}
