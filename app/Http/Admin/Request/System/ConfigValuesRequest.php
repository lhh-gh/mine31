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

#[Schema(type: 'object', required: ['expected_revision', 'values'], properties: [new Property(property: 'expected_revision', type: 'integer', minimum: 1), new Property(property: 'values', type: 'object', description: '配置 key → 值；省略敏感项即保留，不能提交掩码')])]
class ConfigValuesRequest extends FormRequest
{
    use NoAuthorizeTrait;

    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:1'],
            'values' => ['present', 'array', 'max:200', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (\is_array($value) && $value !== [] && array_is_list($value)) {
                    $fail('values 必须使用配置标识作为键');
                }
            }],
        ];
    }
}
