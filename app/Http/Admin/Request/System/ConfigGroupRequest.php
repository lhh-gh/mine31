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

#[Schema(type: 'object', required: ['name'], properties: [new Property(property: 'code', type: 'string', description: '创建必填，创建后固定'), new Property(property: 'name', type: 'string'), new Property(property: 'sort', type: 'integer'), new Property(property: 'remark', type: 'string'), new Property(property: 'expected_revision', type: 'integer', description: '编辑必填')])]
class ConfigGroupRequest extends FormRequest
{
    use NoAuthorizeTrait;

    public function rules(): array
    {
        return [
            'code' => [$this->getMethod() === 'POST' ? 'required' : 'sometimes', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/D'],
            'name' => ['required', 'string', 'max:100'],
            'sort' => ['sometimes', 'integer', 'between:-100000,100000'],
            'remark' => ['sometimes', 'string', 'max:255'],
            'expected_revision' => [$this->getMethod() === 'PUT' ? 'required' : 'sometimes', 'integer', 'min:1'],
        ];
    }
}
