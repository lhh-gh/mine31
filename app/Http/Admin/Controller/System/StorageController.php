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

namespace App\Http\Admin\Controller\System;

use App\Http\Admin\Controller\AbstractController;
use App\Http\Admin\Middleware\PermissionMiddleware;
use App\Http\Admin\Request\System\ConfigRevisionRequest;
use App\Http\Admin\Request\System\StorageSaveRequest;
use App\Http\Admin\Request\System\StorageSwitchRequest;
use App\Http\Common\Middleware\AccessTokenMiddleware;
use App\Http\Common\Middleware\OperationMiddleware;
use App\Http\Common\Result;
use App\Http\CurrentUser;
use App\Schema\System\StorageStateSchema;
use App\Service\System\StorageService;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Swagger\Annotation\Get;
use Hyperf\Swagger\Annotation\HyperfServer;
use Hyperf\Swagger\Annotation\JsonContent;
use Hyperf\Swagger\Annotation\Post;
use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Put;
use Hyperf\Swagger\Annotation\Response;
use Mine\Access\Attribute\Permission;
use OpenApi\Attributes\RequestBody;

#[HyperfServer(name: 'http')]
#[Middleware(middleware: AccessTokenMiddleware::class, priority: 100)]
#[Middleware(middleware: PermissionMiddleware::class, priority: 99)]
#[Middleware(middleware: OperationMiddleware::class, priority: 98)]
class StorageController extends AbstractController
{
    public function __construct(private readonly StorageService $service, private readonly CurrentUser $user) {}

    #[Get(path: '/admin/system/storage', operationId: 'SystemConfig_index', summary: '读取存储配置', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:storage:index')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: StorageStateSchema::class)]))]
    public function index(): Result
    {
        return $this->success($this->service->index());
    }

    #[Put(path: '/admin/system/storage/default', operationId: 'SystemConfig_switchDefault', summary: '切换默认存储', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:storage:switch')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: StorageStateSchema::class)]))]
    #[RequestBody(required: true, content: new JsonContent(ref: StorageSwitchRequest::class))]
    public function switchDefault(StorageSwitchRequest $request): Result
    {
        return $this->success($this->service->switchDefault($request->validated(), $this->user->id()));
    }

    #[Put(path: '/admin/system/storage/{driver}', operationId: 'SystemConfig_save', summary: '保存存储配置', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:storage:update')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: StorageStateSchema::class)]))]
    #[RequestBody(required: true, content: new JsonContent(ref: StorageSaveRequest::class))]
    public function save(string $driver, StorageSaveRequest $request): Result
    {
        return $this->success($this->service->save($driver, $request->validated(), $this->user->id()));
    }

    #[Post(path: '/admin/system/storage/{driver}/test', operationId: 'SystemConfig_test', summary: '测试存储', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:storage:test')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: StorageStateSchema::class)]))]
    #[RequestBody(required: true, content: new JsonContent(ref: ConfigRevisionRequest::class))]
    public function test(string $driver, ConfigRevisionRequest $request): Result
    {
        return $this->success($this->service->test($driver, (int) $request->validated()['expected_revision'], $this->user->id()));
    }
}
