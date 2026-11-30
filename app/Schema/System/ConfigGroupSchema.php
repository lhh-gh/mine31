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

#[Schema(type: 'object', properties: [new Property(property: 'id', type: 'integer'), new Property(property: 'code', type: 'string'), new Property(property: 'name', type: 'string'), new Property(property: 'sort', type: 'integer'), new Property(property: 'remark', type: 'string'), new Property(property: 'is_builtin', type: 'boolean'), new Property(property: 'revision', type: 'integer')])]
final class ConfigGroupSchema {}
