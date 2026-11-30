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

namespace App\Model\System;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id
 * @property int $group_id
 * @property string $key
 * @property string $name
 * @property ?string $value
 * @property string $value_type
 * @property string $input_type
 * @property array $options
 * @property array $metadata
 * @property int $revision
 * @property bool $is_sensitive
 * @property bool $is_builtin
 */
final class ConfigItem extends Model
{
    protected array $attributes = ['sort' => 0, 'remark' => '', 'is_builtin' => false, 'is_sensitive' => false, 'revision' => 1, 'options' => '[]', 'metadata' => '[]', 'created_by' => 0, 'updated_by' => 0];

    protected ?string $table = 'system_config';

    protected array $fillable = ['group_id', 'key', 'name', 'value', 'value_type', 'input_type', 'options', 'sort', 'remark', 'is_builtin', 'is_sensitive', 'revision', 'metadata', 'created_by', 'updated_by'];

    protected array $hidden = ['value', 'metadata'];

    protected array $casts = ['id' => 'integer', 'group_id' => 'integer', 'sort' => 'integer', 'revision' => 'integer', 'is_builtin' => 'boolean', 'is_sensitive' => 'boolean', 'options' => 'array', 'metadata' => 'array', 'created_by' => 'integer', 'updated_by' => 'integer'];
}
