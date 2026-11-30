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

use App\Model\Permission\Menu;
use App\Model\Permission\Meta;
use App\Model\System\ConfigGroup;
use App\Model\System\ConfigItem;
use Hyperf\Contract\ConfigInterface;
use Hyperf\DbConnection\Db;

final class ConfigInitializer
{
    public function __construct(private readonly ConfigInterface $config) {}

    public function run(): void
    {
        Db::transaction(function (): void {
            $site = ConfigGroup::firstOrCreate(['code' => 'site_config'], ['name' => '站点配置', 'sort' => 10, 'is_builtin' => true]);
            $upload = ConfigGroup::firstOrCreate(['code' => 'upload_config'], ['name' => '上传配置', 'sort' => 20, 'is_builtin' => true]);
            $rows = [
                ['site_name', '站点名称', 'text', 'MineAdmin'],
                ['site_logo', '站点 Logo', 'image', ''],
                ['site_desc', '站点描述', 'textarea', ''],
                ['site_keywords', '站点关键词', 'text', ''],
                ['site_record_number', '备案号', 'text', ''],
                ['site_copyright', '版权文本', 'text', ''],
                ['upload_allow_image', '允许图片后缀', 'array', UploadPolicy::IMAGES],
                ['upload_allow_file', '允许文件后缀', 'array', ['pdf', 'txt', 'csv', 'zip', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx']],
                ['upload_image_max_size', '图片大小上限（MiB）', 'number', 5],
                ['upload_file_max_size', '文件大小上限（MiB）', 'number', 20],
                ['upload_mode', '默认存储', 'text', 'local'],
            ];
            foreach ($rows as $sort => [$key, $name, $input, $value]) {
                ConfigItem::firstOrCreate(['key' => $key], ['group_id' => str_starts_with($key, 'site_') ? $site->id : $upload->id, 'name' => $name, 'input_type' => $input, 'value_type' => ConfigDefinition::INPUTS[$input], 'value' => json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), 'sort' => $sort, 'options' => [], 'is_builtin' => true]);
            }
            foreach (StorageOptions::DRIVERS as $driver) {
                ConfigItem::firstOrCreate(['key' => 'storage_' . $driver], ['group_id' => $upload->id, 'name' => $driver, 'input_type' => 'json', 'value_type' => 'object', 'is_builtin' => true, 'is_sensitive' => $driver !== 'local', 'value' => $driver === 'local' ? json_encode(['domain' => $this->config->get('system_config.local_domain')], \JSON_THROW_ON_ERROR) : null, 'metadata' => []]);
            }
            $this->menus();
            $attachment = Menu::query()->where('name', 'dataCenter:attachment')->first();
            if ($attachment !== null) {
                Menu::firstOrCreate(['name' => 'dataCenter:attachment:read'], ['parent_id' => $attachment->id, 'meta' => new Meta(['title' => '读取附件', 'type' => 'B'])]);
            }
        });
    }

    private function menus(): void
    {
        $parent = Menu::firstOrCreate(['name' => 'system'], ['path' => '/system', 'meta' => new Meta(['title' => '系统管理', 'type' => 'M', 'icon' => 'ri:settings-3-line', 'componentPath' => 'modules/', 'componentSuffix' => '.vue']), 'sort' => 30]);
        $page = Menu::firstOrCreate(['name' => 'system:config:index'], ['parent_id' => $parent->id, 'path' => '/system/config', 'component' => 'base/views/system/config/index', 'meta' => new Meta(['title' => '系统配置', 'type' => 'M', 'icon' => 'ri:settings-3-line', 'componentPath' => 'modules/', 'componentSuffix' => '.vue', 'cache' => 1, 'copyright' => 1]), 'sort' => 10]);
        foreach (['system:config:update' => '保存配置值', 'system:config:group:save' => '新增分组', 'system:config:group:update' => '编辑分组', 'system:config:group:delete' => '删除分组', 'system:config:item:save' => '新增配置项', 'system:config:item:update' => '编辑配置项', 'system:config:item:delete' => '删除配置项', 'system:storage:index' => '读取存储配置', 'system:storage:update' => '保存存储配置', 'system:storage:test' => '测试存储', 'system:storage:switch' => '切换默认存储'] as $name => $title) {
            Menu::firstOrCreate(['name' => $name], ['parent_id' => $page->id, 'meta' => new Meta(['title' => $title, 'type' => 'B'])]);
        }
    }
}
