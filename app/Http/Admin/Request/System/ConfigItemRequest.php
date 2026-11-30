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
use Hyperf\Swagger\Annotation\Items;
use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Schema;
use Hyperf\Validation\Request\FormRequest;

#[Schema(type: 'object', required: ['group_id', 'name', 'input_type'], properties: [new Property(property: 'group_id', type: 'integer'), new Property(property: 'key', type: 'string', description: '创建必填，创建后固定'), new Property(property: 'name', type: 'string'), new Property(property: 'input_type', type: 'string', enum: ['text', 'textarea', 'number', 'select', 'radio', 'checkbox', 'switch', 'image', 'json', 'array']), new Property(property: 'options', type: 'array', items: new Items(type: 'object', properties: [new Property(property: 'label', type: 'string'), new Property(property: 'value', type: 'string')])), new Property(property: 'value', description: '创建必填；编辑省略保留已保存值。JSON 值须提交对象或数组'), new Property(property: 'is_sensitive', type: 'boolean'), new Property(property: 'sort', type: 'integer'), new Property(property: 'remark', type: 'string'), new Property(property: 'expected_revision', type: 'integer', description: '编辑必填')])]
class ConfigItemRequest extends FormRequest
{
    use NoAuthorizeTrait;

    public function rules(): array
    {
        return [
            'group_id' => ['required', 'integer', 'min:1'],
            'key' => [$this->getMethod() === 'POST' ? 'required' : 'sometimes', 'string', 'max:128', 'regex:/^[a-z][a-z0-9_]*$/D'],
            'name' => ['required', 'string', 'max:100'],
            'input_type' => ['required', 'string'],
            'options' => ['sometimes', 'array', 'max:100'],
            'options.*.label' => ['required', 'string', 'max:100'],
            'options.*.value' => ['required', 'string', 'max:100'],
            'is_sensitive' => ['sometimes', 'boolean'],
            'value' => [$this->getMethod() === 'POST' ? 'present' : 'sometimes'],
            'sort' => ['sometimes', 'integer', 'between:-100000,100000'],
            'remark' => ['sometimes', 'string', 'max:255'],
            'expected_revision' => [$this->getMethod() === 'PUT' ? 'required' : 'sometimes', 'integer', 'min:1'],
        ];
    }
}
