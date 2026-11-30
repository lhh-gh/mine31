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

class UploadPolicy
{
    public const IMAGES = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public const MIMES = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'pdf' => ['application/pdf'], 'txt' => ['text/plain'], 'csv' => ['text/plain', 'text/csv', 'application/csv'], 'zip' => ['application/zip'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'], 'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'], 'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'], 'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'], 'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'rar' => ['application/x-rar', 'application/vnd.rar'], '7z' => ['application/x-7z-compressed'], 'mp3' => ['audio/mpeg'], 'mp4' => ['video/mp4'],
    ];

    public function validate(string $path, string $filename, array $policy): array
    {
        $suffix = mb_strtolower(pathinfo($filename, \PATHINFO_EXTENSION));
        $mime = (new \finfo(\FILEINFO_MIME_TYPE))->file($path);
        $image = \in_array($suffix, self::IMAGES, true);
        $allowed = $policy[$image ? 'upload_allow_image' : 'upload_allow_file'];
        $size = filesize($path);
        $maximum = $policy[$image ? 'upload_image_max_size' : 'upload_file_max_size'] * 1048576;
        if (! \in_array($suffix, $allowed, true) || ! isset(self::MIMES[$suffix]) || ! \in_array($mime, self::MIMES[$suffix], true)) {
            ConfigDefinition::reject('文件后缀或实际 MIME 类型不符合上传限制');
        }
        if ($size === false || $size < 1 || $size > $maximum) {
            ConfigDefinition::reject('文件大小超过限制或为空');
        }
        if ($image && getimagesize($path) === false) {
            ConfigDefinition::reject('图片内容无效');
        }
        if (\in_array($suffix, ['docx', 'xlsx', 'pptx'], true)) {
            $zip = new \ZipArchive();
            $entry = match ($suffix) {
                'docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'
            };
            if ($zip->open($path) !== true) {
                ConfigDefinition::reject('Office 文件格式无效');
            }
            try {
                if ($zip->locateName($entry) === false || $zip->locateName('[Content_Types].xml') === false) {
                    ConfigDefinition::reject('Office 文件内容与后缀不匹配');
                }
            } finally {
                $zip->close();
            }
        }
        return ['suffix' => $suffix, 'mime' => $mime, 'size' => $size];
    }
}
