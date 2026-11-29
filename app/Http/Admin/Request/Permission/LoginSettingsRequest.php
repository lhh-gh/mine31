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

namespace App\Http\Admin\Request\Permission;

use App\Http\Common\Request\Traits\NoAuthorizeTrait;
use App\Schema\LoginSettingsSchema;
use Hyperf\Validation\Request\FormRequest;

#[\Mine\Swagger\Attributes\FormRequest(schema: LoginSettingsSchema::class, required: ['allow_multi_device_login'])]
class LoginSettingsRequest extends FormRequest
{
    use NoAuthorizeTrait;

    public function rules(): array
    {
        return [
            'allow_multi_device_login' => ['required', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (! \is_bool($value)) {
                    $fail(trans('validation.boolean', ['attribute' => $attribute]));
                }
            }],
        ];
    }
}
