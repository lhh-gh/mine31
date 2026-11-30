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

namespace App\Schema\System;

use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Schema;

#[Schema(type: 'object', properties: [new Property(property: 'driver', type: 'string', enum: ['local', 'oss', 'qiniu', 'cos']), new Property(property: 'group_revision', type: 'integer'), new Property(property: 'encryption_available', type: 'boolean'), new Property(property: 'configs', type: 'object', properties: [new Property(property: 'local', ref: StorageConfigSchema::class), new Property(property: 'oss', ref: StorageConfigSchema::class), new Property(property: 'qiniu', ref: StorageConfigSchema::class), new Property(property: 'cos', ref: StorageConfigSchema::class)])])]
final class StorageStateSchema {}
