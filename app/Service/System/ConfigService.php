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

namespace App\Service\System;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use App\Model\System\ConfigGroup;
use App\Model\System\ConfigItem;
use App\Repository\System\ConfigRepository;
use Hyperf\DbConnection\Db;

class ConfigService
{
    public function __construct(private readonly ConfigRepository $repository, private readonly ConfigCipher $cipher) {}

    public function groups(): array
    {
        return $this->repository->groups();
    }

    public function page(array $params, int $page, int $size): array
    {
        $query = ConfigItem::query();
        $query->useWritePdo();
        $query = $this->repository->handleSearch($query, $params);
        $total = (clone $query)->count();
        $items = $query->forPage(max(1, $page), min(100, max(1, $size)))->get();
        return ['list' => $items->map(fn (ConfigItem $item) => $this->present($item))->all(), 'total' => $total];
    }

    public function form(string $code): array
    {
        $group = $this->repository->group($code);
        return $this->repository->mutate($group->id, function (ConfigGroup $current): array {
            return ['group' => $current->toArray(), 'items' => array_map(fn (ConfigItem $item) => $this->present($item), $this->repository->items($current->id))];
        });
    }

    public function createGroup(array $data, int $user): array
    {
        if (\in_array($data['code'], ['site_config', 'upload_config'], true)) {
            ConfigDefinition::reject('此分组编码由系统保留');
        }
        if (ConfigGroup::query()->where('code', $data['code'])->exists()) {
            ConfigDefinition::reject('分组编码已存在');
        }
        return ConfigGroup::create($data + ['created_by' => $user, 'updated_by' => $user])->toArray();
    }

    public function updateGroup(int $id, array $data, int $user): array
    {
        return $this->repository->mutate($id, static function (ConfigGroup $group) use ($data, $user): array {
            ConfigRepository::assertRevision((int) $data['expected_revision'], $group->revision);
            if (isset($data['code']) && $data['code'] !== $group->code) {
                ConfigDefinition::reject('分组编码创建后不能修改');
            }
            $group->fill(array_intersect_key($data, array_flip(['name', 'sort', 'remark'])));
            ++$group->revision;
            $group->updated_by = $user;
            $group->save();
            return $group->toArray();
        });
    }

    public function deleteGroup(int $id, int $revision): void
    {
        $this->repository->mutate($id, static function (ConfigGroup $group) use ($revision): void {
            ConfigRepository::assertRevision($revision, $group->revision);
            if ($group->is_builtin || \in_array($group->code, ['site_config', 'upload_config'], true)) {
                ConfigDefinition::reject('内置分组不能删除');
            }
            if (ConfigItem::query()->where('group_id', $group->id)->exists()) {
                ConfigDefinition::reject('请先移走或删除组内配置项');
            }
            $group->delete();
        });
    }

    public function createItem(array $data, int $user): array
    {
        if (ConfigDefinition::reserved($data['key'])) {
            ConfigDefinition::reject('此配置标识前缀由系统保留');
        }
        return $this->repository->mutate((int) $data['group_id'], function (ConfigGroup $group) use ($data, $user): array {
            if (ConfigItem::query()->where('key', $data['key'])->exists()) {
                ConfigDefinition::reject('配置标识已存在');
            }
            $definition = ConfigDefinition::definition($data);
            $value = ConfigDefinition::value($definition, $data['value']);
            $definition['value'] = $this->encode($value, (bool) ($data['is_sensitive'] ?? false), $data['key']);
            $item = ConfigItem::create($definition + ['created_by' => $user, 'updated_by' => $user]);
            $this->bump($group, $user);
            return $this->present($item);
        });
    }

    public function updateItem(int $id, array $data, int $user): array
    {
        $old = $this->item($id);
        $groupIds = array_unique([$old->group_id, (int) ($data['group_id'] ?? $old->group_id)]);
        sort($groupIds);
        return Db::transaction(function () use ($groupIds, $id, $old, $data, $user): array {
            $groups = [];
            foreach ($groupIds as $groupId) {
                $groups[$groupId] = ConfigGroup::query()->whereKey($groupId)->lockForUpdate()->first() ?? throw new BusinessException(ResultCode::NOT_FOUND, '配置分组不存在');
            }
            $item = $this->item($id);
            ConfigRepository::assertRevision((int) $data['expected_revision'], $item->revision);
            if ($item->group_id !== $old->group_id) {
                ConfigDefinition::reject('配置所属分组已变化，请重新加载');
            }
            $this->assertCustom($item);
            if (isset($data['key']) && $data['key'] !== $item->key) {
                ConfigDefinition::reject('配置标识创建后不能修改');
            }
            $definition = ConfigDefinition::definition(array_replace($item->toArray(), $data));
            $value = \array_key_exists('value', $data) ? $data['value'] : $this->decode($item);
            // 敏感配置不能通过结构修改降级为明文。
            if ($item->is_sensitive && isset($data['is_sensitive']) && ! $data['is_sensitive']) {
                ConfigDefinition::reject('敏感配置不能改为普通配置');
            }
            $value = ConfigDefinition::value($definition, $value);
            $definition['value'] = $this->encode($value, (bool) $definition['is_sensitive'], $item->key);
            unset($definition['expected_revision'], $definition['id'], $definition['revision']);
            $item->fill($definition);
            ++$item->revision;
            $item->updated_by = $user;
            $item->save();
            foreach ($groups as $group) {
                $this->bump($group, $user);
            }
            return $this->present($item);
        });
    }

    public function deleteItem(int $id, int $revision, int $user): void
    {
        $old = $this->item($id);
        $this->repository->mutate($old->group_id, function (ConfigGroup $group) use ($id, $revision, $user): void {
            $item = $this->item($id);
            if ($item->group_id !== $group->id) {
                ConfigDefinition::reject('配置所属分组已变化，请重新加载');
            }
            ConfigRepository::assertRevision($revision, $item->revision);
            $this->assertCustom($item);
            $item->delete();
            $this->bump($group, $user);
        });
    }

    public function saveValues(string $code, array $data, int $user): array
    {
        $group = $this->repository->group($code);
        $this->repository->mutate($group->id, function (ConfigGroup $current) use ($data, $user): void {
            ConfigRepository::assertRevision((int) $data['expected_revision'], $current->revision);
            $items = [];
            foreach ($this->repository->items($current->id) as $item) {
                $items[$item->key] = $item;
            }
            foreach ($data['values'] as $key => $value) {
                if (! isset($items[$key]) || str_starts_with($key, 'storage_') || $key === 'upload_mode') {
                    ConfigDefinition::reject('不能通过通用表单修改此配置：' . $key);
                }
                $item = $items[$key];
                if ($item->is_sensitive && ($value === '******' || $value === null)) {
                    ConfigDefinition::reject('保留敏感值请省略字段，替换时提交真实新值');
                }
                $item->value = $this->encode(ConfigDefinition::value($item->toArray(), $value), $item->is_sensitive, $key);
                ++$item->revision;
                $item->updated_by = $user;
                $item->save();
            }
            $this->bump($current, $user);
        });
        return $this->form($code);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (str_starts_with($key, 'storage_')) {
            ConfigDefinition::reject('存储参数请通过 StorageService 读取');
        }
        $item = ConfigItem::query()->useWritePdo()->where('key', $key)->first();
        return $item ? $this->decode($item) : $default;
    }

    public function getGroup(string $code): array
    {
        $group = $this->repository->group($code);
        return $this->repository->mutate($group->id, function (ConfigGroup $current): array {
            $values = [];
            foreach ($this->repository->items($current->id) as $item) {
                if (! str_starts_with($item->key, 'storage_')) {
                    $values[$item->key] = $this->decode($item);
                }
            }
            return $values;
        });
    }

    public function site(): array
    {
        $form = $this->form('site_config');
        $site = array_fill_keys(ConfigDefinition::SITE_KEYS, '');
        foreach ($form['items'] as $item) {
            if (\in_array($item['key'], ConfigDefinition::SITE_KEYS, true)) {
                $site[$item['key']] = $item['value'] ?? '';
            }
        }
        return $site + ['revision' => $form['group']['revision']];
    }

    private function present(ConfigItem $item): array
    {
        $data = $item->toArray();
        $data['is_set'] = $item->value !== null;
        $data['is_internal'] = str_starts_with($item->key, 'storage_') || $item->key === 'upload_mode';
        if (! $item->is_sensitive && ! str_starts_with($item->key, 'storage_')) {
            $data['value'] = $this->decode($item);
        }
        return $data;
    }

    private function decode(ConfigItem $item): mixed
    {
        if ($item->value === null) {
            return null;
        }
        return $item->is_sensitive ? $this->cipher->decrypt($item->value, $item->key) : json_decode($item->value, true, 512, \JSON_THROW_ON_ERROR);
    }

    private function encode(mixed $value, bool $sensitive, string $key): string
    {
        if ($sensitive && $value === '******') {
            ConfigDefinition::reject('不能保存掩码作为敏感值');
        }
        return $sensitive ? $this->cipher->encrypt($value, $key) : json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    private function item(int $id): ConfigItem
    {
        $query = ConfigItem::query();
        $query->useWritePdo();
        return $query->whereKey($id)->first() ?? throw new BusinessException(ResultCode::NOT_FOUND, '配置项不存在');
    }

    private function assertCustom(ConfigItem $item): void
    {
        if ($item->is_builtin || ConfigDefinition::reserved($item->key)) {
            ConfigDefinition::reject('内置配置定义受保护，请在对应表单修改值');
        }
    }

    private function bump(ConfigGroup $group, int $user): void
    {
        ++$group->revision;
        $group->updated_by = $user;
        $group->save();
    }
}
