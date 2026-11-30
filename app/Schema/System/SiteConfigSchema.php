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

#[Schema(type: 'object', properties: [new Property(property: 'site_name', type: 'string'), new Property(property: 'site_logo', type: 'string'), new Property(property: 'site_desc', type: 'string'), new Property(property: 'site_keywords', type: 'string'), new Property(property: 'site_record_number', type: 'string'), new Property(property: 'site_copyright', type: 'string'), new Property(property: 'revision', type: 'integer')])]
final class SiteConfigSchema {}
