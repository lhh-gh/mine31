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

final class StorageOptions
{
    public const DRIVERS = ['local', 'oss', 'qiniu', 'cos'];

    public const FIELDS = ['local' => ['domain'], 'oss' => ['access_id', 'access_secret', 'bucket', 'endpoint', 'domain'], 'qiniu' => ['access_key', 'secret_key', 'bucket', 'domain'], 'cos' => ['secret_id', 'secret_key', 'bucket', 'region', 'domain']];

    public const SECRETS = ['local' => [], 'oss' => ['access_id', 'access_secret'], 'qiniu' => ['access_key', 'secret_key'], 'cos' => ['secret_id', 'secret_key']];

    public static function driver(string $driver): void
    {
        if (! \in_array($driver, self::DRIVERS, true)) {
            ConfigDefinition::reject('存储类型必须是 local/oss/qiniu/cos');
        }
    }

    public static function validate(string $driver, array $fields): array
    {
        self::driver($driver);
        if ($driver === 'oss' && ! isset($fields['domain'])) {
            $fields['domain'] = '';
        }
        foreach ($fields as $key => $value) {
            $optionalDomain = $driver === 'oss' && $key === 'domain';
            if (! \in_array($key, self::FIELDS[$driver], true) || ! \is_string($value) || (! $optionalDomain && trim($value) === '') || mb_strlen($value) > 512 || $value === '******') {
                ConfigDefinition::reject('存储字段无效：' . $key);
            }
            $fields[$key] = trim($value);
        }
        foreach (self::FIELDS[$driver] as $key) {
            if (! isset($fields[$key])) {
                ConfigDefinition::reject('请填写存储字段：' . $key);
            }
        }
        if ($driver !== 'local' && ! preg_match('/^[a-z0-9][a-z0-9-]{1,62}[a-z0-9]$/D', $fields['bucket'])) {
            ConfigDefinition::reject('Bucket 格式无效');
        }
        if ($driver === 'oss') {
            $endpoint = mb_strtolower(preg_replace('#^https://#', '', $fields['endpoint']));
            if (! preg_match('/^oss-[a-z0-9-]+\.aliyuncs\.com$/D', $endpoint) || str_contains($endpoint, '-internal.')) {
                ConfigDefinition::reject('OSS Endpoint 请填写公网 oss-区域.aliyuncs.com');
            }
            $fields['endpoint'] = 'https://' . $endpoint;
            if ($fields['domain'] === '') {
                $fields['domain'] = 'https://' . $fields['bucket'] . '.' . $endpoint;
            }
        }
        if ($driver === 'cos' && (! preg_match('/^[a-z]+-[a-z0-9-]+$/D', $fields['region']) || ! preg_match('/^([a-z0-9-]+)-(\d{5,20})$/D', $fields['bucket']))) {
            ConfigDefinition::reject('COS 请填写区域及带 APPID 后缀的完整 Bucket');
        }
        $fields['domain'] = rtrim($fields['domain'], '/');
        $parts = parse_url($fields['domain']);
        $schemes = \in_array($driver, ['local', 'qiniu'], true) ? ['http', 'https'] : ['https'];
        if (! \is_array($parts) || ! filter_var($fields['domain'], \FILTER_VALIDATE_URL) || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || ! \in_array($parts['scheme'] ?? '', $schemes, true) || mb_strlen($fields['domain']) > 180 || ($driver !== 'local' && isset($parts['port']) && $parts['port'] !== ($parts['scheme'] === 'https' ? 443 : 80))) {
            ConfigDefinition::reject($driver === 'qiniu' ? '七牛访问域名须为有效的 HTTP 或 HTTPS URL，并使用对应的标准端口' : '访问域名须为有效 URL；OSS 和 COS 使用 HTTPS 标准端口');
        }
        return $fields;
    }

    public static function location(string $driver, array $fields, string $root): string
    {
        $location = match ($driver) {
            'local' => [$root],
            'oss' => [$fields['bucket'] ?? '', $fields['endpoint'] ?? ''],
            'qiniu' => [$fields['bucket'] ?? ''],
            'cos' => [$fields['bucket'] ?? '', $fields['region'] ?? ''],
            default => ConfigDefinition::reject('未知存储类型'),
        };
        return hash('sha256', json_encode([$driver, $location], \JSON_THROW_ON_ERROR));
    }
}
