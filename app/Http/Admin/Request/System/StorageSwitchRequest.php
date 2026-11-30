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

namespace App\Http\Admin\Request\System;

use App\Http\Common\Request\Traits\NoAuthorizeTrait;
use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Schema;
use Hyperf\Validation\Request\FormRequest;

#[Schema(type: 'object', required: ['driver', 'expected_revision', 'expected_group_revision'], properties: [new Property(property: 'driver', type: 'string', enum: ['local', 'oss', 'qiniu', 'cos']), new Property(property: 'expected_revision', type: 'integer', minimum: 1), new Property(property: 'expected_group_revision', type: 'integer', minimum: 1)])]
class StorageSwitchRequest extends FormRequest
{
    use NoAuthorizeTrait;

    public function rules(): array
    {
        return ['driver' => ['required', 'in:local,oss,qiniu,cos'], 'expected_revision' => ['required', 'integer', 'min:1'], 'expected_group_revision' => ['required', 'integer', 'min:1']];
    }
}
