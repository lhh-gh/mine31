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
use Hyperf\Contract\ConfigInterface;

final class ConfigCipher
{
    public function __construct(private readonly ConfigInterface $config) {}

    public function available(): bool
    {
        $key = base64_decode((string) $this->config->get('system_config.master_key', ''), true);
        // 密钥、nonce 和认证标签使用字节长度，不能按 UTF-8 字符计数。
        return \is_string($key) && mb_strlen($key, '8bit') === 32;
    }

    public function encrypt(mixed $value, string $context): string
    {
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), 'aes-256-gcm', $this->key(), \OPENSSL_RAW_DATA, $nonce, $tag, $context);
        if ($ciphertext === false) {
            throw new BusinessException(ResultCode::FAIL, '配置加密失败');
        }
        return json_encode(['v' => 1, 'nonce' => base64_encode($nonce), 'tag' => base64_encode($tag), 'ciphertext' => base64_encode($ciphertext)], \JSON_THROW_ON_ERROR);
    }

    public function decrypt(string $envelope, string $context): mixed
    {
        $key = $this->key();
        try {
            $data = json_decode($envelope, true, 512, \JSON_THROW_ON_ERROR);
            if (($data['v'] ?? null) !== 1) {
                throw new \RuntimeException();
            }
            $nonce = base64_decode($data['nonce'], true);
            $tag = base64_decode($data['tag'], true);
            $ciphertext = base64_decode($data['ciphertext'], true);
            if ($nonce === false || mb_strlen($nonce, '8bit') !== 12 || $tag === false || mb_strlen($tag, '8bit') !== 16 || $ciphertext === false) {
                throw new \RuntimeException();
            }
            $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, \OPENSSL_RAW_DATA, $nonce, $tag, $context);
            if ($plain === false) {
                throw new \RuntimeException();
            }
            return json_decode($plain, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new BusinessException(ResultCode::FAIL, '配置解密失败，请核对部署主密钥');
        }
    }

    private function key(): string
    {
        if (! $this->available()) {
            throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '请配置独立 SYSTEM_CONFIG_MASTER_KEY（32 字节 Base64），云存储和敏感配置需要此密钥');
        }
        return (string) base64_decode((string) $this->config->get('system_config.master_key'), true);
    }
}
