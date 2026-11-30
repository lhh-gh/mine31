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

#[Schema(type: 'object', required: ['expected_revision', 'fields'], properties: [new Property(property: 'expected_revision', type: 'integer', minimum: 1), new Property(property: 'fields', type: 'object', description: '按驱动提交字段。敏感字段省略保留，响应不返回凭据', properties: [new Property(property: 'domain', type: 'string', nullable: true, description: 'OSS 可省略或留空，按 Bucket 和 Endpoint 自动生成默认地址；其他驱动必填'), new Property(property: 'bucket', type: 'string'), new Property(property: 'endpoint', type: 'string'), new Property(property: 'region', type: 'string'), new Property(property: 'access_id', type: 'string', writeOnly: true), new Property(property: 'access_secret', type: 'string', writeOnly: true), new Property(property: 'access_key', type: 'string', writeOnly: true), new Property(property: 'secret_id', type: 'string', writeOnly: true), new Property(property: 'secret_key', type: 'string', writeOnly: true)])])]
class StorageSaveRequest extends FormRequest
{
    use NoAuthorizeTrait;

    public function rules(): array
    {
        return ['expected_revision' => ['required', 'integer', 'min:1'], 'fields' => ['required', 'array', 'max:10'], 'fields.*' => ['string', 'max:512'], 'fields.domain' => ['nullable', 'string', 'max:512']];
    }
}
