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

use Hyperf\Swagger\Annotation\Items;
use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Schema;

#[Schema(type: 'object', properties: [new Property(property: 'id', type: 'integer'), new Property(property: 'group_id', type: 'integer'), new Property(property: 'key', type: 'string'), new Property(property: 'name', type: 'string'), new Property(property: 'input_type', type: 'string', enum: ['text', 'textarea', 'number', 'select', 'radio', 'checkbox', 'switch', 'image', 'json', 'array']), new Property(property: 'value_type', type: 'string', enum: ['string', 'number', 'boolean', 'array', 'object']), new Property(property: 'value', description: '普通配置值；敏感项与内部存储项省略'), new Property(property: 'options', type: 'array', items: new Items(type: 'object', properties: [new Property(property: 'label', type: 'string'), new Property(property: 'value', type: 'string')])), new Property(property: 'sort', type: 'integer'), new Property(property: 'remark', type: 'string'), new Property(property: 'is_builtin', type: 'boolean'), new Property(property: 'is_sensitive', type: 'boolean'), new Property(property: 'is_set', type: 'boolean'), new Property(property: 'is_internal', type: 'boolean'), new Property(property: 'revision', type: 'integer')])]
final class ConfigItemSchema {}
