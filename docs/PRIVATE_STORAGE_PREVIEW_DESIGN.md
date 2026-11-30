# 私有云存储图片预览实施说明

- 创建与更新日期：2026-11-30，Asia/Shanghai。
- 状态：已实施“后端授权读取 + 前端 Blob 预览”，取代早先的浏览器短时签名优先设计。
- 范围：OSS / 七牛 / COS 图片预览，兼容全局素材库及 URL 表单值；新增 **0 张表、0 个附件字段**。

## 访问链路

浏览器携带 Bearer 请求图片，后端校验登录、素材库权限，再按附件原驱动与对象路径读取。前端将二进制转成 Blob URL 展示，表单继续保存稳定 URL。云签名只在服务端内部使用；未增加 read_mode 配置、批量签发接口或公开代理票据，不修改 Bucket ACL。

~~~mermaid
sequenceDiagram
    participant P as 图片组件
    participant A as 授权预览接口
    participant C as 原云存储位置
    P->>A: Bearer + id 或旧 URL
    A->>A: 校验登录、list 与 read 权限
    A->>C: 内部短时签名 GET
    C-->>A: 图片内容
    A->>A: 有界临时文件、MIME 与大小检查
    A-->>P: private no-store 二进制
    P->>P: 创建 Blob URL 展示
~~~

## 接口与权限

~~~http
GET /admin/attachment/preview?id=123
Authorization: Bearer ...
~~~

旧表单兼容 GET /admin/attachment/preview?url=<正确编码的稳定URL>。id 与 url 二选一；id 为正整数，url 最长 2048 个字符。

[AttachmentController](../app/Http/Admin/Controller/AttachmentController.php) 要求登录，并同时具备 dataCenter:attachment:list 与 dataCenter:attachment:read；超级管理员沿用已有规则。[AttachmentRepository](../app/Repository/AttachmentRepository.php) 从主库查询，URL 仅匹配已有记录并按字节复核，不抓取任意客户端地址。

成功返回真实 Content-Type、Content-Length、inline、nosniff、Cache-Control: private, no-store 和 Vary: Authorization。失败沿用 JSON Result，引用未登记为业务码 404。[HTTP 客户端](../web/src/utils/http.ts) 解析 JSON Blob 后保留令牌刷新与重试，也修复旧 FileReader 错误分支悬挂。

读取失败返回通用提示。storage-access 复用默认日志组，写入 runtime/logs/debug-YYYY-MM-DD.log，只记附件 ID、驱动及异常类，不写原始 SDK 异常、对象 URL、签名或凭据。前端普通预览失败静默显示占位，登录失效仍走统一流程。

权限含义为“读取全局素材库”。全局 hash 去重可能复用他人记录，不能直接以 created_by 授权。只有 upload 的角色不能读取私有云图片；回显需 list 与 read，或另行接入业务对象授权。

## 后端实现

[AttachmentPreviewService](../app/Service/Attachment/AttachmentPreviewService.php) 按原 storage_mode、storage_path 与 object_name 定位，不使用当前默认驱动或从 URL 反推 key；拒绝路径穿越、内部 _mineadmin/ 对象和非图片记录。

图片上限 **20 MiB**，支持 JPEG、PNG、GIF、WebP、BMP、ICO、AVIF；先检查记录，再按实际 finfo 与大小复核。SVG、HTML、PDF、视频不在本次范围。

[StorageFilesystem::previewStream](../app/Service/System/StorageFilesystem.php) 封装驱动差异：

| 驱动 | 读取方式 |
| --- | --- |
| local | 固定根目录读取流；已知本地资源前端仍用公开 URL。 |
| oss | 现有适配器生成 60 秒 GET 签名，使用校验后的 HTTPS 存储 Endpoint，不替换为公开域名。 |
| qiniu | 按配置访问域名拼接路径，Qiniu Auth 生成 60 秒签名，保留 HTTP / HTTPS。 |
| cos | 现有适配器生成 60 秒临时 URL，使用原生 HTTPS 地址。 |

[PublicStorageHttp](../app/Service/System/PublicStorageHttp.php) 写入有界 tmpfile，连接超时 5 秒、图片读取超时 30 秒；保留公网检查、固定 DNS、禁止重定向及 TLS 校验。七牛 HTTP 按配置显式允许，不遇错降级。

后端先完整读取不超过 20 MiB 的临时文件并校验，再通过 [PreviewFileStream](../app/Service/Attachment/PreviewFileStream.php) 交给 Swoole sendfile，发送后自动清理。未实现 HEAD、Range、大文件下载或视频协议。

## 前端与稳定引用

[useAttachmentPreview](../web/src/hooks/useAttachmentPreview.ts) 与[预览缓存](../web/src/utils/attachmentPreview.ts)供[资源选择器](../web/src/components/ma-resource-picker/panel.vue)和[图片上传组件](../web/src/components/ma-upload-image/index.vue)复用。

- 每组件缓存、请求去重，全局网络并发最多 4 个。资源变化取消旧请求并释放不再使用的 Blob；账号、登录、前端权限变化及组件卸载时清理。
- 缩略图和大图使用 Blob；选择与确认、上传成功、选择器及旧 URL 回填继续保留稳定引用。表单过滤临时 blob，删除单图返回空字符串，不向 localStorage 保存 Blob。
- local 与上传临时 blob 可直接显示。旧字符串先向后端匹配，仅明确业务 404“引用未登记”时兼容原有公开 URL。已登记云附件失败、无权限及网络异常均不回退匿名 URL，不循环重试或显示 SDK 详情。
- 图片上传回调按客户端 uid 匹配，兼容相同内容去重返回同一附件 ID；父表单回传相同稳定引用时保留上传队列，已替换或移除条目的迟到回调忽略。
- Blob 是已下载内容，无需按内部签名期限刷新。撤权拒绝后续请求；前端观察到权限变化时清理，但不能收回已下载或另存的图片。

## 初始化与生效

本次无需迁移。已有环境执行幂等命令登记“读取附件”按钮权限，不自动授权普通角色：

~~~sh
php bin/hyperf.php system:config:init
~~~

2026-11-30 本地已执行并新增该菜单。普通角色按职责分配 list 与 read，刷新菜单 / 用户缓存后重新加载授权。新部署先按[系统配置说明](SYSTEM_CONFIG_DESIGN.md#首次部署与生效)完成原有两表迁移。部署后加载新后端代码、刷新或构建前端，不重跑全量种子。

## 验证记录

2026-11-30：

- SystemConfigTest：32 tests / 415 assertions；LocalUploadHttpTest：1 test / 36 assertions。内存 SQLite、临时文件与随机端口 HTTP 服务覆盖初始化、权限组合、原驱动、非法引用 / 路径 / MIME / 大小、下载上限、文件清理、日志脱敏及既有探测回归。
- 前端 Node 隔离测试 18 项通过，覆盖缓存、并发、取消、撤权、不匿名回退、JSON Blob 和认证刷新。
- 目标 PHP 语法、PHP-CS-Fixer、PHPStan level 5、前端 ESLint 及 Vite 构建通过；ESLint 保留图片组件原有 prop 默认值警告。
- 全量 vue-tsc 99 条诊断、目标 Stylelint 39 个既有问题；新增预览模块无类型诊断，面板既有类型问题及两个 Vue 原有样式不作无关修改。
- 真实云端只读成功取得两张 OSS 和一张七牛 PNG；未上传测试对象、修改 ACL 或记录凭据与完整对象 URL。
- 管理员浏览器素材库 5 张云图片均成功加载 Blob，OSS 与七牛“查看”大图均有非零 naturalWidth / naturalHeight。当前只有一页，未验收多页、普通角色及完整上传业务流程。COS 暂无已登记测试图片，真实验收待补。

后续私有桶配置及上传回显复核见[本轮实施验证](PRIVATE_BUCKET_CONFIG_DESIGN.md#验收条件)：后端上述 33 项重新通过，前端新增 2 项图片上传组件回归后共 20 项通过。没有重跑真实云端上传或普通角色浏览器流程。

PHP 隔离命令见[系统配置验证](SYSTEM_CONFIG_DESIGN.md#验证记录与待验证项)。前端在 web/ 执行：

~~~sh
node --test tests/attachment-preview.test.mjs tests/upload-image.test.mjs tests/login-settings.test.mjs
~~~

## 能力边界

当前仍是全局素材库。合同、证件等资料需业务引用和逐对象授权；多桶、多租户及附件可见性不在本次范围。

本地旧 /uploads 仍公开。站点 Logo 等需要匿名长期访问，不能保存 Blob 或临时签名；私有云文件用于站点需受控发布，或使用现有本地公开资源。大文件下载、视频 Range 与签名直连按后续需求扩展。
