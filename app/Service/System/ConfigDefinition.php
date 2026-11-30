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

final class ConfigDefinition
{
    public const INPUTS = ['text' => 'string', 'textarea' => 'string', 'number' => 'number', 'select' => 'string', 'radio' => 'string', 'checkbox' => 'array', 'switch' => 'boolean', 'image' => 'string', 'json' => 'object', 'array' => 'array'];

    public const SITE_KEYS = ['site_name', 'site_logo', 'site_desc', 'site_keywords', 'site_record_number', 'site_copyright'];

    public static function reserved(string $key): bool
    {
        return str_starts_with($key, 'storage_') || str_starts_with($key, 'site_') || str_starts_with($key, 'upload_');
    }

    public static function definition(array $data): array
    {
        $input = $data['input_type'];
        if (! isset(self::INPUTS[$input])) {
            self::reject('不支持的控件类型');
        }
        $data['value_type'] = self::INPUTS[$input];
        $options = $data['options'] ?? [];
        if (\count($options) > 100) {
            self::reject('选项最多 100 个');
        }
        $seen = [];
        foreach ($options as $option) {
            if (! \is_array($option) || ! \is_string($option['label'] ?? null) || ! \is_string($option['value'] ?? null) || mb_strlen($option['label']) > 300 || mb_strlen($option['value']) > 200 || \in_array($option['value'], $seen, true)) {
                self::reject('选项须包含唯一字符串 value 和文本 label');
            }
            $seen[] = $option['value'];
        }
        if (\in_array($input, ['select', 'radio', 'checkbox'], true) && $options === []) {
            self::reject('此控件需要提供选项');
        }
        $data['options'] = $options;
        return $data;
    }

    public static function value(array $definition, mixed $value): mixed
    {
        $type = $definition['value_type'];
        $valid = match ($type) {
            'string' => \is_string($value) && mb_strlen($value) <= 10000,
            'number' => (\is_int($value) || \is_float($value)) && is_finite((float) $value),
            'boolean' => \is_bool($value),
            'array' => \is_array($value) && array_is_list($value),
            'object' => \is_array($value) && ($value === [] || ! array_is_list($value)),
            default => false,
        };
        if (! $valid || mb_strlen(json_encode($value, \JSON_THROW_ON_ERROR)) > 60000) {
            self::reject(($definition['name'] ?? '') . ' 的值类型或长度不符合配置定义');
        }
        if (\in_array($definition['input_type'], ['select', 'radio', 'checkbox'], true)) {
            $allowed = array_column($definition['options'] ?? [], 'value');
            foreach (\is_array($value) ? $value : [$value] as $selected) {
                if (! \in_array($selected, $allowed, true)) {
                    self::reject('配置值不在选项范围内');
                }
            }
        }
        $key = $definition['key'];
        if ($key === 'site_name' && trim($value) === '') {
            self::reject('站点名称不能为空');
        }
        if ($definition['input_type'] === 'image' && $value !== '' && (! filter_var($value, \FILTER_VALIDATE_URL) || ! \in_array(parse_url($value, \PHP_URL_SCHEME), ['http', 'https'], true) || mb_strlen($value) > 255)) {
            self::reject('图片须使用有效的 HTTP/HTTPS 资源 URL');
        }
        if (\in_array($key, ['upload_image_max_size', 'upload_file_max_size'], true) && (! \is_int($value) || $value < 1 || $value > 1024)) {
            self::reject('上传大小须为 1 至 1024 的整数 MiB');
        }
        if (\in_array($key, ['upload_allow_image', 'upload_allow_file'], true)) {
            $allowed = $key === 'upload_allow_image' ? UploadPolicy::IMAGES : array_keys(UploadPolicy::MIMES);
            if ($value === [] || \count($value) !== \count(array_unique($value, \SORT_REGULAR))) {
                self::reject('允许后缀不能为空或重复');
            }
            foreach ($value as $extension) {
                if (! \is_string($extension) || ! \in_array($extension, $allowed, true)) {
                    self::reject('不支持此上传后缀');
                }
            }
        }
        return $type === 'object' && $value === [] ? (object) [] : $value;
    }

    public static function reject(string $message): never
    {
        throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, $message);
    }
}
