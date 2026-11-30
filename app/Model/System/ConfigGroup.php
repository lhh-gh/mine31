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
 * @property string $code
 * @property string $name
 * @property int $revision
 * @property bool $is_builtin
 */
final class ConfigGroup extends Model
{
    protected array $attributes = ['sort' => 0, 'remark' => '', 'is_builtin' => false, 'revision' => 1, 'created_by' => 0, 'updated_by' => 0];

    protected ?string $table = 'system_config_group';

    protected array $fillable = ['code', 'name', 'sort', 'is_builtin', 'revision', 'remark', 'created_by', 'updated_by'];

    protected array $casts = ['id' => 'integer', 'sort' => 'integer', 'revision' => 'integer', 'is_builtin' => 'boolean', 'created_by' => 'integer', 'updated_by' => 'integer'];
}
