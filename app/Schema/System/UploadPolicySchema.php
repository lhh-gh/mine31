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

#[Schema(type: 'object', properties: [new Property(property: 'upload_allow_image', type: 'array', items: new Items(type: 'string')), new Property(property: 'upload_allow_file', type: 'array', items: new Items(type: 'string')), new Property(property: 'upload_image_max_size', type: 'integer', description: 'MiB'), new Property(property: 'upload_file_max_size', type: 'integer', description: 'MiB'), new Property(property: 'revision', type: 'integer')])]
final class UploadPolicySchema {}
