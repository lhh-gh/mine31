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

namespace App\Schema\System;

use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Schema;

#[Schema(type: 'object', properties: [new Property(property: 'fields', type: 'object', description: '厂商非敏感参数；云凭据省略。OSS domain 为空表示自动生成默认访问地址'), new Property(property: 'secrets', type: 'object', description: '敏感字段是否已设置，仅含布尔值'), new Property(property: 'revision', type: 'integer'), new Property(property: 'is_set', type: 'boolean'), new Property(property: 'locked', type: 'boolean'), new Property(property: 'root', type: 'string', description: '仅本地目录'), new Property(property: 'error', type: 'string', nullable: true), new Property(property: 'test', type: 'object', nullable: true, properties: [new Property(property: 'status', type: 'string', enum: ['passed', 'failed'], description: 'SDK 读写、位置校验及删除结果，不受匿名 URL 访问结果影响'), new Property(property: 'storage', type: 'boolean'), new Property(property: 'public', type: 'boolean', nullable: true, description: '匿名 URL 读取结果；null 表示未检测，仅用于预览诊断'), new Property(property: 'public_error', ref: StorageTestErrorSchema::class, description: '公开 URL 的独立诊断，不决定连接测试是否通过'), new Property(property: 'cleanup', type: 'boolean'), new Property(property: 'expired', type: 'boolean'), new Property(property: 'checked_at', type: 'integer'), new Property(property: 'tested_revision', type: 'integer'), new Property(property: 'step', type: 'string'), new Property(property: 'message', type: 'string'), new Property(property: 'detail', type: 'string', description: '脱敏并限制长度的错误详情'), new Property(property: 'error_code', type: 'string'), new Property(property: 'http_status', type: 'integer'), new Property(property: 'request_id', type: 'string'), new Property(property: 'cleanup_error', ref: StorageTestErrorSchema::class), new Property(property: 'pending_cleanup', type: 'string'), new Property(property: 'pending_marker_cleanup', type: 'string')])])]
final class StorageConfigSchema {}
