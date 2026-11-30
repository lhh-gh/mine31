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

class CreateSystemConfigTables extends Migration
{
    public function up(): void
    {
        Schema::create('system_config_group', static function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code', 64)->unique();
            $table->string('name', 100);
            $table->integer('sort')->default(0);
            $table->boolean('is_builtin')->default(false);
            $table->bigInteger('revision')->default(1);
            $table->string('remark', 255)->default('');
            $table->authorBy();
            $table->datetimes();
        });
        Schema::create('system_config', static function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('group_id')->index();
            $table->string('key', 128)->unique();
            $table->string('name', 100);
            $table->text('value')->nullable();
            $table->string('value_type', 20);
            $table->string('input_type', 32);
            $table->json('options')->nullable();
            $table->integer('sort')->default(0);
            $table->string('remark', 255)->default('');
            $table->boolean('is_builtin')->default(false);
            $table->boolean('is_sensitive')->default(false);
            $table->bigInteger('revision')->default(1);
            $table->json('metadata')->nullable();
            $table->authorBy();
            $table->datetimes();
            $table->foreign('group_id')->references('id')->on('system_config_group')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_config');
        Schema::dropIfExists('system_config_group');
    }
}
