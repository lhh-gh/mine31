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

#[Schema(type: 'object', properties: [new Property(property: 'message', type: 'string'), new Property(property: 'detail', type: 'string', description: '脱敏并限制长度的错误详情'), new Property(property: 'error_code', type: 'string'), new Property(property: 'http_status', type: 'integer'), new Property(property: 'request_id', type: 'string')])]
final class StorageTestErrorSchema {}
