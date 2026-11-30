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

namespace App\Http\Api\Controller;

use App\Http\Common\Controller\AbstractController;
use App\Http\Common\Result;
use App\Schema\System\SiteConfigSchema;
use App\Service\System\ConfigService;
use Hyperf\Swagger\Annotation\Get;
use Hyperf\Swagger\Annotation\HyperfServer;
use Hyperf\Swagger\Annotation\JsonContent;
use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Response;

#[HyperfServer(name: 'http')]
class SiteController extends AbstractController
{
    public function __construct(private readonly ConfigService $service) {}

    #[Get(path: '/api/site/config', operationId: 'PublicSiteConfig', summary: '公开站点配置', tags: ['站点'])]
    #[Response(response: 200, description: '成功响应', content: new JsonContent(properties: [new Property(property: 'code', type: 'integer', example: 200), new Property(property: 'message', type: 'string'), new Property(property: 'data', ref: SiteConfigSchema::class)]))]
    public function config(): Result
    {
        return $this->success($this->service->site());
    }
}
