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
use Hyperf\Database\Migrations\Migration;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Schema;

class AddAllowMultiDeviceLoginToUser extends Migration
{
    public function up(): void
    {
        Schema::table('user', static function (Blueprint $table) {
            $table->boolean('allow_multi_device_login')->default(true)->comment('允许多设备登录');
        });
    }

    public function down(): void
    {
        Schema::table('user', static function (Blueprint $table) {
            $table->dropColumn('allow_multi_device_login');
        });
    }
}
