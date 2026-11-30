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

namespace App\Repository\System;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use App\Model\System\ConfigGroup;
use App\Model\System\ConfigItem;
use App\Repository\IRepository;
use Hyperf\Database\Model\Builder;
use Hyperf\DbConnection\Db;

/** @extends IRepository<ConfigItem> */
class ConfigRepository extends IRepository
{
    public function __construct(protected readonly ConfigItem $model) {}

    public function handleSearch(Builder $query, array $params): Builder
    {
        foreach (['group_id', 'key'] as $field) {
            if (isset($params[$field]) && $params[$field] !== '') {
                $query->where($field, $params[$field]);
            }
        }
        if (! empty($params['name'])) {
            $query->where('name', 'like', '%' . $params['name'] . '%');
        }
        $query->orderBy('sort')->orderBy('id');
        return $query;
    }

    public function groups(): array
    {
        return ConfigGroup::query()->useWritePdo()->orderBy('sort')->orderBy('id')->get()->toArray();
    }

    public function group(string $code): ConfigGroup
    {
        return ConfigGroup::query()->useWritePdo()->where('code', $code)->first() ?? throw new BusinessException(ResultCode::NOT_FOUND, '配置分组不存在，请先初始化系统配置');
    }

    public function items(int $groupId): array
    {
        return ConfigItem::query()->useWritePdo()->where('group_id', $groupId)->orderBy('sort')->orderBy('id')->get()->all();
    }

    /** 结构、值、切换与上传按同一分组行锁顺序串行提交。 */
    public function mutate(int $groupId, callable $callback): mixed
    {
        return Db::transaction(static function () use ($groupId, $callback) {
            $group = ConfigGroup::query()->whereKey($groupId)->lockForUpdate()->first();
            if (! $group) {
                throw new BusinessException(ResultCode::NOT_FOUND, '配置分组不存在');
            }
            return $callback($group);
        });
    }

    public static function assertRevision(int $expected, int $actual): void
    {
        if ($expected !== $actual) {
            throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '配置已被其他管理员修改，请重新加载');
        }
    }
}
