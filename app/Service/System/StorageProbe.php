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

use Hyperf\Contract\ConfigInterface;
use Hyperf\Logger\LoggerFactory;
use OSS\Core\OssException;

class StorageProbe
{
    public function __construct(private readonly StorageFilesystem $filesystems, private readonly PublicStorageHttp $http, private readonly ConfigInterface $config, private readonly LoggerFactory $loggerFactory) {}

    public function run(StorageSnapshot $snapshot): array
    {
        $key = '_mineadmin/probe/' . bin2hex(random_bytes(16)) . '.txt';
        $payload = bin2hex(random_bytes(32));
        $result = ['status' => 'failed', 'storage' => false, 'public' => null, 'cleanup' => false, 'step' => 'initialize', 'checked_at' => time(), 'tested_revision' => $snapshot->revision, 'location' => $snapshot->location()];
        $filesystem = null;
        $attempted = false;
        $createdMarker = null;
        try {
            $filesystem = $this->filesystems->make($snapshot);
            $result['step'] = 'marker_read';
            if ($snapshot->marker !== [] && $filesystem->read($snapshot->marker['key']) !== $snapshot->marker['value']) {
                throw new \RuntimeException('location-marker-mismatch');
            }
            $attempted = true;
            $result['step'] = 'write';
            $filesystem->write($key, $payload, ['mime' => 'text/plain', 'Content-Type' => 'text/plain']);
            $result['step'] = 'read';
            if (! hash_equals($payload, $filesystem->read($key))) {
                throw new \RuntimeException('storage-read-mismatch');
            }
            $result['storage'] = true;
            // 匿名 URL 读取仅用于预览诊断，不决定 SDK 连接测试是否通过。
            try {
                $trusted = $snapshot->driver === 'local' && $snapshot->fields['domain'] === $this->config->get('system_config.local_domain');
                if (! hash_equals($payload, $this->http->read($snapshot->url($key), $trusted, $snapshot->driver === 'qiniu'))) {
                    throw new \RuntimeException('public-read-mismatch');
                }
                $result['public'] = true;
            } catch (\Throwable $error) {
                $result['public'] = false;
                $result['public_error'] = $this->failure($error, $snapshot, true);
            }
            // 成功测试建立位置标识；后续轮换凭据必须读取同一对象。
            if ($snapshot->driver !== 'local' && $snapshot->marker === []) {
                $marker = ['key' => '_mineadmin/locations/' . bin2hex(random_bytes(16)) . '.txt', 'value' => bin2hex(random_bytes(32))];
                $createdMarker = $marker;
                $result['step'] = 'marker_write';
                $filesystem->write($marker['key'], $marker['value'], ['mime' => 'text/plain', 'Content-Type' => 'text/plain']);
                $result['step'] = 'marker_verify';
                if (! hash_equals($marker['value'], $filesystem->read($marker['key']))) {
                    throw new \RuntimeException('location-marker-failed');
                }
                $result['marker'] = $marker;
            }
        } catch (\Throwable $error) {
            $result += $this->failure($error, $snapshot);
        } finally {
            if ($filesystem !== null && $attempted) {
                try {
                    $filesystem->delete($key);
                    $result['cleanup'] = ! $filesystem->fileExists($key);
                } catch (\Throwable $error) {
                    $result['cleanup'] = false;
                    $result['cleanup_error'] = $this->failure($error, $snapshot);
                }
                if (! $result['cleanup']) {
                    $result['pending_cleanup'] = $key;
                    $result['cleanup_error'] ??= $this->failure(new \RuntimeException('cleanup-object-remains'), $snapshot);
                    if (! isset($result['message'])) {
                        $result['step'] = 'cleanup';
                        $result += $result['cleanup_error'];
                    }
                }
            }
        }
        if ($result['storage'] && $result['cleanup'] && ! isset($result['message'])) {
            $result['status'] = 'passed';
            $result['step'] = 'complete';
        }
        if ($result['status'] !== 'passed' && $createdMarker !== null) {
            unset($result['marker']);
            if (! $this->discard($snapshot, $createdMarker)) {
                $result['pending_marker_cleanup'] = $createdMarker['key'];
            }
        }
        if ($result['status'] !== 'passed') {
            $this->logFailure($snapshot, $result['step'], $result);
        }
        if (isset($result['public_error'])) {
            $this->logFailure($snapshot, 'public', $result['public_error'], 'warning');
        }
        if (isset($result['cleanup_error']) && $result['step'] !== 'cleanup') {
            $this->logFailure($snapshot, 'cleanup', $result['cleanup_error']);
        }
        return $result;
    }

    public function discard(StorageSnapshot $snapshot, array $marker): bool
    {
        try {
            $filesystem = $this->filesystems->make($snapshot);
            $filesystem->delete($marker['key']);
            return ! $filesystem->fileExists($marker['key']);
        } catch (\Throwable $error) {
            $this->logFailure($snapshot, 'marker_cleanup', $this->failure($error, $snapshot));
            return false;
        }
    }

    private function logFailure(StorageSnapshot $snapshot, string $step, array $failure, string $level = 'error'): void
    {
        $context = ['driver' => $snapshot->driver, 'revision' => $snapshot->revision, 'step' => $step];
        foreach (['message', 'detail', 'error_code', 'request_id'] as $key) {
            if (isset($failure[$key])) {
                $context[$key] = $this->redact((string) $failure[$key], $snapshot);
            }
        }
        if (isset($failure['http_status'])) {
            $context['http_status'] = $failure['http_status'];
        }
        try {
            $this->loggerFactory->get('storage-probe')->log($level, '存储连接测试诊断', $context);
        } catch (\Throwable) {
            // 日志写入异常不能改变测试结果或阻断对象清理。
        }
    }

    /** 仅保存脱敏诊断字段，不保存 SDK 原始响应、签名和异常堆栈。 */
    private function failure(\Throwable $error, StorageSnapshot $snapshot, bool $publicAccess = false): array
    {
        $cause = $error;
        while (! $cause instanceof OssException && ! $cause instanceof StorageProbeException && $cause->getPrevious() !== null) {
            $cause = $cause->getPrevious();
        }
        $code = '';
        $status = 0;
        $requestId = '';
        $detail = $cause->getMessage();
        if ($cause instanceof OssException) {
            $code = (string) $cause->getErrorCode();
            $status = (int) $cause->getHTTPStatus();
            $requestId = (string) $cause->getRequestId();
            $detail = $cause->getErrorMessage() ?: $detail;
        } elseif ($cause instanceof StorageProbeException) {
            $code = $cause->errorCode;
            $status = $cause->httpStatus;
            $requestId = $cause->requestId;
        }
        $code = $code !== '' ? $code : $detail;
        $message = match ($code) {
            'InvalidAccessKeyId', 'InvalidAccessKeyId.NotFound' => 'AccessKey ID 不存在或已被禁用，请核对凭据',
            'SignatureDoesNotMatch' => '请求签名校验失败，请核对 AccessKey Secret、Endpoint 和服务器时间',
            'AccessDenied' => $publicAccess ? '存储读写已通过，但公开 URL 的匿名访问被拒绝，请检查访问域名、匿名读取策略和防盗链规则' : '存储访问被拒绝，请检查当前测试阶段所需的读写权限和 Bucket 策略',
            'NoSuchBucket' => 'Bucket 不存在，请检查名称、所属账号和 Endpoint 区域',
            'PermanentRedirect', 'AuthorizationHeaderMalformed', 'InvalidRegion' => 'Bucket 与 Endpoint 区域不匹配，请使用该 Bucket 对应的公网 Endpoint',
            'SecondLevelDomainForbidden' => 'OSS 默认域名访问受限，请绑定并填写自定义访问域名',
            'RequestTimeTooSkewed', 'RequestExpired' => '请求时间无效，请同步服务器时间后重试',
            'SecurityTokenExpired', 'InvalidSecurityToken' => '临时安全令牌无效或已过期，请检查凭据类型',
            'domain-not-resolved', 'CurlError6' => '域名解析失败，请检查域名、DNS 和服务器网络',
            'non-public-address' => '访问域名解析到了非公网地址，请使用公网资源地址',
            'invalid-public-url' => '访问 URL 格式无效，请检查协议和域名',
            'CurlError7' => '连接服务器失败，请检查 Endpoint、网络和防火墙',
            'CurlError28' => '连接或读取超时，请检查服务器网络和存储服务',
            'CurlError35', 'CurlError60' => 'HTTPS 握手或证书验证失败，请检查域名证书和服务器 CA',
            'CurlError23' => '公开访问返回的内容超过测试读取上限，请检查域名是否指向正确的资源服务',
            'storage-read-mismatch' => '存储读回内容与写入内容不一致',
            'public-read-mismatch' => '公开地址返回的内容与测试文件不一致，请检查域名、路径和 CDN 缓存',
            'location-marker-mismatch', 'location-marker-failed' => '存储位置标识校验失败，请确认仍连接原 Bucket 和路径',
            'cleanup-object-remains' => '删除后测试对象仍存在，请检查删除权限并在存储端清理',
            default => match ($status) {
                301, 302, 307, 308 => '公开访问返回了重定向，请填写直接访问资源的地址',
                401, 403 => '公开访问被拒绝，请检查匿名读取权限、域名绑定和防盗链规则',
                404 => '公开访问未找到测试文件，请检查域名对应的 Bucket 和路径前缀',
                default => '存储测试失败，请根据日志中的错误详情检查配置',
            },
        };
        $result = ['message' => $message, 'detail' => $this->redact($detail, $snapshot)];
        // 未知异常文本不能用作机器错误码。
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,95}$/D', $code)) {
            $result['error_code'] = $this->redact($code, $snapshot);
        }
        if ($status >= 100 && $status <= 599) {
            $result['http_status'] = $status;
        }
        if ($requestId !== '') {
            $result['request_id'] = $this->redact($requestId, $snapshot);
        }
        return $result;
    }

    private function redact(string $value, StorageSnapshot $snapshot): string
    {
        foreach (StorageOptions::SECRETS[$snapshot->driver] as $key) {
            $secret = $snapshot->fields[$key] ?? '';
            if ($secret !== '') {
                $value = str_replace(array_unique([$secret, rawurlencode($secret), urlencode($secret)]), '[REDACTED]', $value);
            }
        }
        $value = preg_replace('/Authorization\s*[:=][^\r\n]*/i', 'Authorization: [REDACTED]', $value) ?? '';
        $value = preg_replace('/((?:OSSAccessKeyId|AccessKeyId|AccessKeySecret|Signature|SecurityToken|x-oss-security-token|secret_key|access_secret|token)["\x27]?\s*[=:]\s*["\x27]?)[^\s&<>"\x27,}]+/i', '$1[REDACTED]', $value) ?? '';
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
        return mb_substr(trim($value), 0, 600);
    }
}
