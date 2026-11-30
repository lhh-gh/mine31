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

namespace App\Command;

use App\Service\System\ConfigInitializer;
use Hyperf\Command\Annotation\AsCommand;
use Hyperf\Command\Concerns\InteractsWithIO;

class SystemConfigCommand
{
    use InteractsWithIO;

    public function __construct(private readonly ConfigInitializer $initializer) {}

    #[AsCommand(signature: 'system:config:init', description: '幂等初始化系统配置和菜单，保留已有值与角色授权')]
    public function handle(): void
    {
        $this->initializer->run();
        $this->output->success('系统配置和菜单已初始化。普通角色请在角色管理分配所需权限并重新加载菜单。');
    }
}
