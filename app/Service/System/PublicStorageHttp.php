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

/** 固定解析结果、禁止重定向；七牛签名读取显式允许 HTTP。 */
class PublicStorageHttp
{
    public function read(string $url, bool $trustedLocal = false, bool $allowHttp = false): string
    {
        $stream = $this->readStream($url, 4096, $allowHttp, $trustedLocal);
        try {
            return stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    /** @return resource 有界临时文件；调用方负责关闭，关闭后自动删除。 */
    public function readStream(string $url, int $maxBytes, bool $allowHttp = false, bool $trustedLocal = false)
    {
        $parts = parse_url($url);
        if (! \is_array($parts) || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || ! \in_array($parts['scheme'] ?? '', $trustedLocal || $allowHttp ? ['http', 'https'] : ['https'], true)) {
            throw new \RuntimeException('invalid-public-url');
        }
        $host = $parts['host'];
        $addresses = filter_var($host, \FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if ($addresses === []) {
            throw new \RuntimeException('domain-not-resolved');
        }
        foreach ($addresses as $address) {
            if (! $trustedLocal && ! filter_var($address, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE)) {
                throw new \RuntimeException('non-public-address');
            }
        }
        $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);
        $handle = curl_init($url);
        if ($handle === false) {
            throw new \RuntimeException('http-unavailable');
        }
        $stream = tmpfile();
        if ($stream === false) {
            curl_close($handle);
            throw new \RuntimeException('temporary-file-unavailable');
        }
        $body = '';
        $bytes = 0;
        try {
            curl_setopt_array($handle, [\CURLOPT_FOLLOWLOCATION => false, \CURLOPT_CONNECTTIMEOUT => 5, \CURLOPT_TIMEOUT => $maxBytes > 4096 ? 30 : 10, \CURLOPT_PROXY => '', \CURLOPT_SSL_VERIFYPEER => true, \CURLOPT_SSL_VERIFYHOST => 2, \CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $addresses[0]], \CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, &$bytes, $stream, $maxBytes): int {
                $length = mb_strlen($chunk, '8bit');
                if ($bytes + $length > $maxBytes) {
                    return 0;
                }
                $bytes += $length;
                $body .= mb_substr($chunk, 0, max(0, 4096 - mb_strlen($body, '8bit')), '8bit');
                return fwrite($stream, $chunk) ?: 0;
            }]);
            if (curl_exec($handle) === false) {
                throw new StorageProbeException('CurlError' . curl_errno($handle), curl_error($handle));
            }
            $status = (int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE);
            if ($status !== 200) {
                $code = 'HttpError';
                $message = '公开访问返回 HTTP ' . $status;
                $requestId = '';
                // 只读取 OSS 的诊断字段，不回传原始 XML / HTML 或请求头。
                $previous = libxml_use_internal_errors(true);
                try {
                    $xml = simplexml_load_string($body, \SimpleXMLElement::class, \LIBXML_NONET);
                    if ($xml !== false && $xml->getName() === \Error::class) {
                        $code = (string) $xml->Code ?: $code;
                        $message = (string) $xml->Message ?: $message;
                        $requestId = (string) $xml->RequestId;
                    }
                } finally {
                    libxml_clear_errors();
                    libxml_use_internal_errors($previous);
                }
                throw new StorageProbeException($code, $message, $status, $requestId);
            }
            rewind($stream);
            return $stream;
        } catch (\Throwable $error) {
            fclose($stream);
            throw $error;
        } finally {
            curl_close($handle);
        }
    }
}
