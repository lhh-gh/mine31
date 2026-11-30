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
use App\Http\Admin\Request\System\ConfigGroupRequest;
use App\Http\Admin\Request\System\ConfigItemRequest;
use App\Http\Admin\Request\System\ConfigRevisionRequest;
use App\Http\Admin\Request\System\ConfigValuesRequest;
use App\Http\Common\Middleware\AccessTokenMiddleware;
use App\Http\Common\Middleware\OperationMiddleware;
use App\Http\Common\Result;
use App\Http\CurrentUser;
use App\Schema\System\ConfigFormSchema;
use App\Schema\System\ConfigGroupSchema;
use App\Schema\System\ConfigItemSchema;
use App\Service\System\ConfigService;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Swagger\Annotation\Delete;
use Hyperf\Swagger\Annotation\Get;
use Hyperf\Swagger\Annotation\HyperfServer;
use Hyperf\Swagger\Annotation\Items;
use Hyperf\Swagger\Annotation\JsonContent;
use Hyperf\Swagger\Annotation\Post;
use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Put;
use Hyperf\Swagger\Annotation\Response;
use Mine\Access\Attribute\Permission;
use Mine\Swagger\Attributes\ResultResponse;
use OpenApi\Attributes\RequestBody;

#[HyperfServer(name: 'http')]
#[Middleware(middleware: AccessTokenMiddleware::class, priority: 100)]
#[Middleware(middleware: PermissionMiddleware::class, priority: 99)]
#[Middleware(middleware: OperationMiddleware::class, priority: 98)]
class ConfigController extends AbstractController
{
    public function __construct(private readonly ConfigService $service, private readonly CurrentUser $user) {}

    #[Get(path: '/admin/system/config-groups', operationId: 'SystemConfig_groups', summary: '读取配置分组', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:index')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', type: 'array', items: new Items(ref: ConfigGroupSchema::class))]))]
    public function groups(): Result
    {
        return $this->success($this->service->groups());
    }

    #[Post(path: '/admin/system/config-groups', operationId: 'SystemConfig_createGroup', summary: '新增配置分组', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:group:save')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: ConfigGroupSchema::class)]))]
    #[RequestBody(required: true, content: new JsonContent(ref: ConfigGroupRequest::class))]
    public function createGroup(ConfigGroupRequest $request): Result
    {
        return $this->success($this->service->createGroup($request->validated(), $this->user->id()));
    }

    #[Put(path: '/admin/system/config-groups/{id}', operationId: 'SystemConfig_updateGroup', summary: '编辑配置分组', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:group:update')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: ConfigGroupSchema::class)]))]
    #[RequestBody(required: true, content: new JsonContent(ref: ConfigGroupRequest::class))]
    public function updateGroup(int $id, ConfigGroupRequest $request): Result
    {
        return $this->success($this->service->updateGroup($id, $request->validated(), $this->user->id()));
    }

    #[Delete(path: '/admin/system/config-groups/{id}', operationId: 'SystemConfig_deleteGroup', summary: '删除配置分组', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:group:delete')]
    #[ResultResponse(instance: new Result())]
    #[RequestBody(required: true, content: new JsonContent(ref: ConfigRevisionRequest::class))]
    public function deleteGroup(int $id, ConfigRevisionRequest $request): Result
    {
        $this->service->deleteGroup($id, (int) $request->validated()['expected_revision']);
        return $this->success();
    }

    #[Get(path: '/admin/system/configs', operationId: 'SystemConfig_items', summary: '配置项列表', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:index')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', type: 'object', properties: [new Property(property: 'list', type: 'array', items: new Items(ref: ConfigItemSchema::class)), new Property(property: 'total', type: 'integer')])]))]
    public function items(): Result
    {
        return $this->success($this->service->page($this->getRequest()->all(), $this->getCurrentPage(), $this->getPageSize()));
    }

    #[Post(path: '/admin/system/configs', operationId: 'SystemConfig_createItem', summary: '新增配置项', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:item:save')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: ConfigItemSchema::class)]))]
    #[RequestBody(required: true, content: new JsonContent(ref: ConfigItemRequest::class))]
    public function createItem(ConfigItemRequest $request): Result
    {
        return $this->success($this->service->createItem($request->validated(), $this->user->id()));
    }

    #[Put(path: '/admin/system/configs/{id}', operationId: 'SystemConfig_updateItem', summary: '编辑配置项', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:item:update')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: ConfigItemSchema::class)]))]
    #[RequestBody(required: true, content: new JsonContent(ref: ConfigItemRequest::class))]
    public function updateItem(int $id, ConfigItemRequest $request): Result
    {
        return $this->success($this->service->updateItem($id, $request->validated(), $this->user->id()));
    }

    #[Delete(path: '/admin/system/configs/{id}', operationId: 'SystemConfig_deleteItem', summary: '删除配置项', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:item:delete')]
    #[ResultResponse(instance: new Result())]
    #[RequestBody(required: true, content: new JsonContent(ref: ConfigRevisionRequest::class))]
    public function deleteItem(int $id, ConfigRevisionRequest $request): Result
    {
        $this->service->deleteItem($id, (int) $request->validated()['expected_revision'], $this->user->id());
        return $this->success();
    }

    #[Get(path: '/admin/system/config-groups/{code}/form', operationId: 'SystemConfig_form', summary: '读取分组表单', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:index')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: ConfigFormSchema::class)]))]
    public function form(string $code): Result
    {
        return $this->success($this->service->form($code));
    }

    #[Put(path: '/admin/system/config-groups/{code}/values', operationId: 'SystemConfig_values', summary: '保存分组配置值', tags: ['系统配置'], security: [['Bearer' => [], 'ApiKey' => []]])]
    #[Permission(code: 'system:config:update')]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: ConfigFormSchema::class)]))]
    #[RequestBody(required: true, content: new JsonContent(ref: ConfigValuesRequest::class))]
    public function values(string $code, ConfigValuesRequest $request): Result
    {
        return $this->success($this->service->saveValues($code, $request->validated(), $this->user->id()));
    }
}
