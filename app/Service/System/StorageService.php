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

use App\Model\Attachment;
use App\Model\System\ConfigGroup;
use App\Model\System\ConfigItem;
use App\Repository\System\ConfigRepository;
use Hyperf\Contract\ConfigInterface;

class StorageService
{
    public function __construct(private readonly ConfigRepository $repository, private readonly ConfigCipher $cipher, private readonly StorageProbe $probe, private readonly ConfigInterface $config) {}

    public function index(): array
    {
        $group = $this->repository->group('upload_config');
        return $this->repository->mutate($group->id, function (ConfigGroup $current): array {
            $items = $this->items($current->id);
            $default = json_decode($items['upload_mode']->value, true, 512, \JSON_THROW_ON_ERROR);
            $configs = [];
            foreach (StorageOptions::DRIVERS as $driver) {
                $item = $items['storage_' . $driver];
                $metadata = $item->metadata ?? [];
                $fields = [];
                $error = null;
                try {
                    $fields = $this->fields($item);
                } catch (\Throwable) {
                    $error = '配置解密不可用，请核对部署主密钥';
                }
                $secrets = [];
                foreach (StorageOptions::SECRETS[$driver] as $key) {
                    $secrets[$key] = ! empty($fields[$key]);
                    unset($fields[$key]);
                }
                $test = $metadata['test'] ?? null;
                if ($test !== null) {
                    unset($test['marker']);
                    $test['expired'] = (time() - $test['checked_at']) > $this->ttl();
                }
                $configs[$driver] = ['fields' => $fields, 'secrets' => $secrets, 'revision' => $item->revision, 'is_set' => $item->value !== null, 'locked' => $this->inUse($item, $default), 'test' => $test, 'error' => $error];
                if ($driver === 'local') {
                    $configs[$driver]['root'] = $this->root();
                }
            }
            return ['driver' => $default, 'group_revision' => $current->revision, 'encryption_available' => $this->cipher->available(), 'configs' => $configs];
        });
    }

    public function save(string $driver, array $data, int $user): array
    {
        StorageOptions::driver($driver);
        $group = $this->repository->group('upload_config');
        [$old, $default, $policy] = $this->repository->mutate($group->id, function (ConfigGroup $current) use ($driver): array {
            $items = $this->items($current->id);
            return [$items['storage_' . $driver], json_decode($items['upload_mode']->value, true), $this->policy($items)];
        });
        ConfigRepository::assertRevision((int) $data['expected_revision'], $old->revision);
        $fields = $this->fields($old);
        foreach ($data['fields'] as $key => $value) {
            if (! \in_array($key, StorageOptions::FIELDS[$driver], true)) {
                ConfigDefinition::reject('未知存储字段：' . $key);
            }
            $fields[$key] = $value;
        }
        $automaticDomain = $driver === 'oss' && (! isset($fields['domain']) || (\is_string($fields['domain']) && trim($fields['domain']) === ''));
        $fields = StorageOptions::validate($driver, $fields);
        $metadata = $old->metadata ?? [];
        $originalMarker = $metadata['marker'] ?? [];
        $candidate = new StorageSnapshot($driver, $old->revision + 1, $fields, $policy, $this->root(), $originalMarker);
        $used = $this->inUse($old, $default);
        $oldLocation = StorageOptions::location($driver, $this->fields($old), $this->root());
        if ($used) {
            $this->assertLocation($metadata, $oldLocation, $candidate->location());
        } elseif ($oldLocation !== $candidate->location()) {
            $metadata = [];
            $candidate = new StorageSnapshot($driver, $old->revision + 1, $fields, $policy, $this->root());
        }
        $test = $used ? $this->probe->run($candidate) : null;
        if ($test !== null && $test['status'] !== 'passed') {
            ConfigDefinition::reject('候选参数测试失败，原配置已保留，请查看服务端日志');
        }
        $storedFields = $fields;
        if ($automaticDomain) {
            // 保留自动模式，后续调整尚未使用的 Bucket / Endpoint 时重新推导。
            $storedFields['domain'] = '';
        }
        $encoded = $driver === 'local' ? json_encode($storedFields, \JSON_THROW_ON_ERROR) : $this->cipher->encrypt($storedFields, 'storage_' . $driver);
        try {
            $this->repository->mutate($group->id, function (ConfigGroup $current) use ($driver, $data, $encoded, $candidate, $oldLocation, $originalMarker, $test, $metadata, $user): void {
                $items = $this->items($current->id);
                $item = $items['storage_' . $driver];
                ConfigRepository::assertRevision((int) $data['expected_revision'], $item->revision);
                if ((($item->metadata ?? [])['marker'] ?? []) !== $originalMarker) {
                    ConfigDefinition::reject('存储测试状态已变化，请重新保存');
                }
                $defaultNow = json_decode($items['upload_mode']->value, true);
                if ($this->inUse($item, $defaultNow)) {
                    $this->assertLocation($item->metadata ?? [], $oldLocation, $candidate->location());
                    if ($test === null) {
                        ConfigDefinition::reject('存储已开始使用，请重新保存以测试候选参数');
                    }
                    $metadata = $item->metadata ?? [];
                    $metadata['locked_location'] = $candidate->location();
                }
                $metadata['test'] = $test;
                if (isset($test['marker'])) {
                    $metadata['marker'] = $test['marker'];
                }
                $item->value = $encoded;
                $item->revision = $candidate->revision;
                $item->metadata = $metadata;
                $item->updated_by = $user;
                $item->save();
                $this->bump($current, $user);
            });
        } catch (\Throwable $error) {
            $this->discardCreatedMarker($candidate, $test ?? []);
            throw $error;
        }
        return $this->index();
    }

    public function test(string $driver, int $revision, int $user): array
    {
        StorageOptions::driver($driver);
        $group = $this->repository->group('upload_config');
        $snapshot = $this->repository->mutate($group->id, function (ConfigGroup $current) use ($driver, $revision): StorageSnapshot {
            $items = $this->items($current->id);
            $item = $items['storage_' . $driver];
            ConfigRepository::assertRevision($revision, $item->revision);
            return $this->snapshot($driver, $items);
        });
        $result = $this->probe->run($snapshot);
        try {
            $this->repository->mutate($group->id, function (ConfigGroup $current) use ($driver, $revision, $result, $user, $snapshot): void {
                $item = $this->items($current->id)['storage_' . $driver];
                ConfigRepository::assertRevision($revision, $item->revision);
                $metadata = $item->metadata ?? [];
                if (($metadata['marker'] ?? []) !== $snapshot->marker) {
                    ConfigDefinition::reject('存储测试状态已变化，请重新测试');
                }
                $metadata['test'] = $result;
                if (isset($result['marker'])) {
                    $metadata['marker'] = $result['marker'];
                }
                $item->metadata = $metadata;
                $item->updated_by = $user;
                $item->save();
            });
        } catch (\Throwable $error) {
            $this->discardCreatedMarker($snapshot, $result);
            throw $error;
        }
        return $this->index();
    }

    public function switchDefault(array $data, int $user): array
    {
        $driver = $data['driver'];
        StorageOptions::driver($driver);
        $group = $this->repository->group('upload_config');
        $this->repository->mutate($group->id, function (ConfigGroup $current) use ($driver, $data, $user): void {
            ConfigRepository::assertRevision((int) $data['expected_group_revision'], $current->revision);
            $items = $this->items($current->id);
            $item = $items['storage_' . $driver];
            ConfigRepository::assertRevision((int) $data['expected_revision'], $item->revision);
            $snapshot = $this->snapshot($driver, $items);
            $metadata = $item->metadata ?? [];
            $test = $metadata['test'] ?? [];
            if (($test['status'] ?? '') !== 'passed' || ($test['tested_revision'] ?? -1) !== $item->revision || ($test['location'] ?? '') !== $snapshot->location() || time() - ($test['checked_at'] ?? 0) > $this->ttl()) {
                ConfigDefinition::reject('请先测试当前版本，测试通过后 10 分钟内可切换默认存储');
            }
            if ($driver !== 'local' && empty($metadata['marker'])) {
                ConfigDefinition::reject('存储位置标识缺失，请重新测试');
            }
            $metadata['locked_location'] = $snapshot->location();
            $item->metadata = $metadata;
            $item->updated_by = $user;
            $item->save();
            $mode = $items['upload_mode'];
            $mode->value = json_encode($driver, \JSON_THROW_ON_ERROR);
            ++$mode->revision;
            $mode->updated_by = $user;
            $mode->save();
            $this->bump($current, $user);
        });
        return $this->index();
    }

    public function acquireUpload(): StorageSnapshot
    {
        $group = $this->repository->group('upload_config');
        return $this->repository->mutate($group->id, function (ConfigGroup $current): StorageSnapshot {
            $items = $this->items($current->id);
            $driver = json_decode($items['upload_mode']->value, true, 512, \JSON_THROW_ON_ERROR);
            $snapshot = $this->snapshot($driver, $items);
            $item = $items['storage_' . $driver];
            $metadata = $item->metadata ?? [];
            $this->assertLocation($metadata, $snapshot->location(), $snapshot->location());
            if ($driver !== 'local' && empty($metadata['marker'])) {
                ConfigDefinition::reject('云存储位置未验证，请先测试并切换默认存储');
            }
            if (empty($metadata['locked_location'])) {
                $metadata['locked_location'] = $snapshot->location();
                $item->metadata = $metadata;
                $item->save();
                $this->bump($current, 0);
            }
            return $snapshot;
        });
    }

    public function forDriver(string $driver): StorageSnapshot
    {
        StorageOptions::driver($driver);
        $group = $this->repository->group('upload_config');
        return $this->repository->mutate($group->id, fn (ConfigGroup $current) => $this->snapshot($driver, $this->items($current->id)));
    }

    public function uploadPolicy(): array
    {
        $group = $this->repository->group('upload_config');
        return $this->repository->mutate($group->id, fn (ConfigGroup $current) => $this->policy($this->items($current->id)) + ['revision' => $current->revision]);
    }

    private function discardCreatedMarker(StorageSnapshot $snapshot, array $result): void
    {
        if ($snapshot->marker !== [] || ! isset($result['marker'])) {
            return;
        }
        try {
            $item = ConfigItem::query()->useWritePdo()->where('key', 'storage_' . $snapshot->driver)->first();
            if ($item !== null && (($item->metadata ?? [])['marker'] ?? []) !== $result['marker']) {
                $this->probe->discard($snapshot, $result['marker']);
            }
        } catch (\Throwable) {
            // 无法确定提交状态时保留对象，避免删除已经登记的位置标识。
            error_log('MineAdmin probe marker commit could not be verified');
        }
    }

    private function snapshot(string $driver, array $items): StorageSnapshot
    {
        StorageOptions::driver($driver);
        $item = $items['storage_' . $driver];
        $snapshot = new StorageSnapshot($driver, $item->revision, StorageOptions::validate($driver, $this->fields($item)), $this->policy($items), $this->root(), ($item->metadata ?? [])['marker'] ?? []);
        $this->assertLocation($item->metadata ?? [], $snapshot->location(), $snapshot->location());
        return $snapshot;
    }

    private function fields(ConfigItem $item): array
    {
        if ($item->value === null) {
            return [];
        }
        return $item->is_sensitive ? $this->cipher->decrypt($item->value, $item->key) : json_decode($item->value, true, 512, \JSON_THROW_ON_ERROR);
    }

    private function items(int $groupId): array
    {
        $result = [];
        foreach ($this->repository->items($groupId) as $item) {
            $result[$item->key] = $item;
        }
        foreach (['upload_mode', 'upload_allow_image', 'upload_allow_file', 'upload_image_max_size', 'upload_file_max_size', 'storage_local', 'storage_oss', 'storage_qiniu', 'storage_cos'] as $key) {
            if (! isset($result[$key])) {
                ConfigDefinition::reject('上传配置未初始化：' . $key);
            }
        }
        return $result;
    }

    private function policy(array $items): array
    {
        $values = [];
        foreach (['upload_allow_image', 'upload_allow_file', 'upload_image_max_size', 'upload_file_max_size'] as $key) {
            $values[$key] = json_decode($items[$key]->value, true, 512, \JSON_THROW_ON_ERROR);
        }
        return $values;
    }

    private function inUse(ConfigItem $item, string $default): bool
    {
        $driver = mb_substr($item->key, mb_strlen('storage_'));
        return $default === $driver || ! empty(($item->metadata ?? [])['locked_location']) || Attachment::query()->useWritePdo()->where('storage_mode', $driver)->exists();
    }

    private function assertLocation(array $metadata, string $old, string $candidate): void
    {
        if ($old !== $candidate || (! empty($metadata['locked_location']) && $metadata['locked_location'] !== $candidate)) {
            ConfigDefinition::reject('存储位置已使用，不能修改 Bucket、区域、Endpoint 或本地目录');
        }
    }

    private function root(): string
    {
        return BASE_PATH . '/storage/uploads';
    }

    private function ttl(): int
    {
        return (int) $this->config->get('system_config.test_ttl', 600);
    }

    private function bump(ConfigGroup $group, int $user): void
    {
        ++$group->revision;
        $group->updated_by = $user;
        $group->save();
    }
}
