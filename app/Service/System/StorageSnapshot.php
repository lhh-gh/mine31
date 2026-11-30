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

final class StorageSnapshot
{
    public function __construct(
        public readonly string $driver,
        public readonly int $revision,
        public readonly array $fields,
        public readonly array $policy,
        public readonly string $root,
        public readonly array $marker = [],
    ) {}

    public function location(): string
    {
        return StorageOptions::location($this->driver, $this->fields, $this->root);
    }

    public function url(string $path): string
    {
        return rtrim($this->fields['domain'], '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
