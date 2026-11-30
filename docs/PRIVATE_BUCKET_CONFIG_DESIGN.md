# 私有桶配置与访问设计

- 创建日期：2026-11-30，Asia/Shanghai。
- 状态：一期代码已接入并通过隔离验证；配置页及三种语言提示已实施，后端复用现有授权预览，图片组件已修复并发上传回填。真实云端完整上传及普通角色浏览器验收仍待完成；多桶、业务逐对象授权与下载扩展仍为后续设计。
- 目标：配置 OSS / 七牛 / COS 私有桶，让后台授权用户能够上传、回显和预览图片。
- 范围：沿用每厂商一个固定位置及全局素材库；本期新增 0 张表、0 个附件字段。

## 推荐方案

云平台决定桶是否私有，MineAdmin 管理凭据并校验应用内读取权限。沿用现有后端授权读取，不新增会让管理员误以为能改变云端权限的“公有 / 私有”开关，也不增加访问模式、签名有效期等配置。

现有后台图片授权预览已有实现，见[实施说明](PRIVATE_STORAGE_PREVIEW_DESIGN.md)。本设计补充管理员配置流程与验收要求，不替代现有实施记录。

~~~mermaid
sequenceDiagram
    participant U as 后台用户
    participant A as MineAdmin
    participant B as 私有桶
    U->>A: 上传文件（Bearer）
    A->>A: 校验上传权限和文件规则
    A->>B: 按默认驱动上传
    A-->>U: 附件记录及稳定引用
    U->>A: 按附件 ID 请求预览（Bearer）
    A->>A: 校验 list 和 read 权限并定位原对象
    A->>B: 服务端签名读取
    B-->>A: 图片内容
    A-->>U: 经校验的图片二进制
    U->>U: 创建 Blob URL 展示
~~~

## 配置页面

继续使用当前存储配置表单。

| 驱动 | 现有参数 | 私有桶配置要求 |
| --- | --- | --- |
| OSS | AccessKey ID / Secret、Bucket、Endpoint、可选自定义域名 | 云端桶设为私有；检查对象 ACL 和授权策略。Endpoint 使用项目支持的公网 HTTPS 地址，自定义域名留空沿用自动地址。 |
| 七牛 | AccessKey / SecretKey、Bucket、访问域名 | 空间设为私有；使用绑定到该空间的正式域名，推荐 HTTPS；自定义域名开启回源鉴权并核验缓存与访问规则。 |
| COS | SecretId / SecretKey、带 APPID 的 Bucket、Region、访问域名 | 云端桶设为私有；检查对象 ACL 和授权策略，区域与桶匹配。 |
| local | 本地根目录、资源访问地址 | 当前本地资源仍公开，不提供本地私有模式。 |

云驱动表单已增加“支持私有桶”说明，内容包括：

> 请在云平台设置桶和文件的访问权限。后台图片需登录并具有素材库读取权限后访问，访问域名不代表可匿名访问。站点 Logo、登录页图片请使用公开资源。

七牛访问域名下已增加持续可见的说明：私有空间使用已绑定的正式域名，测试域名不可用，自定义域名需开启回源鉴权，建议使用 HTTPS。上述文案已同步简体、繁体和英文；本地驱动不显示云存储提示。

继续采用“保存参数 → 测试连接 → 设为默认”。失败沿用现有通用提示，具体原因写脱敏日志。密钥沿用加密保存、脱敏读回，不放入站点公开配置。

## 云平台准备

1. 选择或建立私有桶 / 私有空间。
2. 给应用身份授予该位置需要的读、写、删除权限；删除用于连接探测和上传失败补偿。实际动作按 SDK 与位置标识操作确认，不直接授予云账号全权限。
3. 检查历史对象 ACL、匿名授权策略及已有 CDN 入口。仅把 Bucket ACL 设为私有，不能断言历史对象和分发入口均已私有。
4. 七牛配置正式绑定域名，自定义域名开启回源鉴权，核验缓存及实际访问鉴权；按项目约束配置协议及有效证书。
5. 在 MineAdmin 保存参数，测试连接通过后设为默认。

应用不自动修改桶、对象 ACL 或 CDN 策略，不为此增加管理云端 ACL 的权限。

## 上传与读取

上传复用当前 UploadPolicy、StorageSnapshot 和 ConfiguredUploadListener；保存已有 storage_mode、对象路径及稳定 URL。上传链路不添加公有读设置；真实上传验收仍需检查适配器最终写出的对象 ACL，不能仅依据调用参数认定私有化完成。

默认驱动只决定新上传的目标。已有附件按记录中的原驱动及对象路径读取，已使用的位置继续锁定；更换同厂商桶须另行设计位置标识及迁移。

沿用当前预览接口：

~~~http
GET /admin/attachment/preview?id=123
Authorization: Bearer <access_token>
~~~

- 同时要求 dataCenter:attachment:list 和 dataCenter:attachment:read；上传权限单独校验。
- 新调用优先传 ID；旧 URL 只精确匹配已登记附件，不作为任意地址代理。
- 后端生成短期签名并在服务端读取，不向浏览器返回云签名。
- 沿用 20 MiB 图片上限、实际 MIME 校验、有界临时文件和 private, no-store 响应。
- 已登记云附件读取失败显示占位，不回退匿名直链。SVG、PDF、视频和大文件下载不走本图片接口。

前端继续用 useAttachmentPreview 获取 Blob 展示。表单保存稳定引用，不保存 Blob 或临时签名；新业务建议保存附件 ID，旧 URL 表单保持兼容，本次不批量修改业务字段。账号切换、观察到权限变化及组件卸载时清理 Blob；已下载内容无法通过撤权收回。

## 测试连接与私有性验收

| 验证 | 目的与判定 |
| --- | --- |
| 测试连接 | 验证凭据、位置、写入、读回、清理可用，复用当前测试。 |
| 匿名读取诊断 | 只反映当前探测对象地址是否可匿名读取；匿名失败不阻止私有桶连接通过。 |
| 私有性验收 | 检查真实对象、ACL、匿名策略及实际分发域名，不能由单次探测推断整个桶安全。 |
| 应用授权验收 | 分别测试管理员、普通授权角色、仅上传角色与未登录请求。 |

匿名失败也可能来自域名、证书或网络问题，不能将任意失败显示为“已确认私有桶”。继续保留现有页面只显示连接状态的规则。

## 公开资源与业务私密文件

站点 Logo、登录页图片需要匿名读取，建议继续使用现有本地公开资源。站点配置保存永久公开引用，不保存 Blob、云临时签名或要求 Bearer 的预览地址。

若后续增加“发布为公开资源”，应建立显式发布动作和独立公开副本；不要提供可匿名读取整个私有桶的代理。

当前 list + read 表示可读取全局素材库，不表示仅能读取本人文件。全局 hash 去重可能复用其他用户的记录，不能直接用 created_by 授权。

合同、证件等业务文件需另行设计业务记录与附件的关联：先校验业务记录权限，再读取对象；列表、元数据、上传关联、去重范围与下载均需按安全边界处理。不能只新增 visibility 字段或给普通业务角色分配全局 read 权限。

## 落地点与扩展边界

| 部分 | 现状 / 建议动作 |
| --- | --- |
| StoragePanel.vue 及三种语言文件 | 已补充私有桶说明和域名提示，沿用现有字段与操作。 |
| StorageService / StorageOptions | 复用配置保存、版本及位置锁定，不新增访问模式。 |
| StorageFilesystem / AttachmentPreviewService | 复用已有授权读取。 |
| 资源选择器 / 图片上传组件 | 复用 Blob 展示与稳定引用分离；按上传 uid 回填，父表单回传相同稳定引用时保留上传队列。真实云端上传回显验收待完成。 |
| 数据库 | 本期不增表、不增字段，未执行迁移和全量种子。 |
| 同厂商公私双桶 / 多桶 | 后续引入 storage_id 定位配置档案，并让附件关联原存储位置；仅 storage_mode 无法区分同厂商多个桶。 |
| PDF / 下载 / 视频 | 后续建立独立接口，明确逐对象授权、大小、响应类型及 Range 要求。 |

代理读取会占用应用网络及临时磁盘。当前小图片沿用现有方案；流量或文件类型扩大时，再评估缩略图、授权下载或短期签名直连。

## 验收条件

1. 三家云分别完成真实上传、后台回显及大图预览，检查上传对象的实际访问控制。
2. 选定私有对象匿名不可读，后台授权读取成功；在所用原生地址和分发域名分别验证。
3. 普通角色有 list + read 时可预览；缺任一权限或未登录被拒绝，仅上传角色不获得全局读取权限。
4. 默认驱动切换后旧附件继续读取；密钥轮换后旧附件正常，候选配置失败时保留原配置。
5. 表单不持久化 Blob / 签名，已登记附件失败不回退匿名，退出后组件清理预览。
6. 未登录时站点 Logo 正常；本地公开资源与私有云预览分别核验。

配置页实施验证（2026-11-30，前序执行）：

- 配置页与三种语言文件 ESLint 通过，配置页 Stylelint 通过，Vite 生产构建通过。
- 全量 vue-tsc 修改前后均为 99 条诊断；逐条对比结果一致，没有新增类型诊断，全量类型检查尚未通过。
- 本次没有改动上传、鉴权、存储配置接口或数据库结构，也没有运行迁移、测试云凭据或变更云端权限。
- 上述真实云端上传、匿名访问和普通角色验收未在本次重跑。历史测试与云端验证见[实施说明](PRIVATE_STORAGE_PREVIEW_DESIGN.md#验证记录)，不视为本次新验收。

上传回显补齐与一期链路复核（2026-11-30，本轮实际执行）：

- 修复多图上传首张成功后，父表单回传 modelValue 导致上传队列重建、丢失待完成条目的问题；回传值与当前稳定引用一致时保留原列表及 uid。
- 上传成功回调按客户端 uid 定位，避免全局 hash 去重返回相同附件 ID 时覆盖错误条目；表单已替换或移除条目后，迟到的成功回调不再修改表单。持久值继续过滤 Blob URL。
- 新增[图片上传组件回归测试](../web/tests/upload-image.test.mjs)，通过真实 SFC 编译与 Vue 响应式更新，覆盖并发上传、相同附件去重、稳定引用和迟到回调；修复前两项测试均复现失败，修复后通过。
- SystemConfigTest 32 项 / 415 个断言通过，LocalUploadHttpTest 1 项 / 36 个断言通过；使用内存 SQLite、临时目录及随机端口 HTTP，不访问运行数据库或真实云服务。覆盖配置、上传快照与补偿、普通角色权限中间件的 list + read 组合、原驱动读取、内容限制和清理。
- 前端相关 Node 测试共 20 项通过；目标 ESLint 通过，保留图片组件原有 1 条 prop 默认值警告；Vite 生产构建通过。全量 vue-tsc 修改前后均为 99 条诊断且逐条一致；图片组件 Stylelint 修改前后均有原有 9 个问题，样式未改动。
- 核对当前 OSS / 七牛 / COS 上传适配器调用：未主动加入 public-read ACL 或全局 public visibility；源码检查不能替代真实对象 ACL 与 CDN 匿名访问验收。
- 本轮没有改变后端接口、配置字段或数据库结构，没有运行迁移、初始化命令、全量种子或修改云端 ACL。真实云端上传、域名匿名拒绝与普通角色浏览器流程仍按上方验收条件单独执行。

本轮前端回归在 web/ 执行：

~~~sh
node --test tests/attachment-preview.test.mjs tests/upload-image.test.mjs tests/login-settings.test.mjs
~~~

## 依据

- [存储配置页面](../web/src/modules/base/views/system/config/StoragePanel.vue)
- [配置字段](../app/Service/System/StorageOptions.php)与[配置服务](../app/Service/System/StorageService.php)
- [上传监听器](../app/Listener/ConfiguredUploadListener.php)
- [驱动与签名读取](../app/Service/System/StorageFilesystem.php)
- [授权预览接口](../app/Http/Admin/Controller/AttachmentController.php)与[图片读取服务](../app/Service/Attachment/AttachmentPreviewService.php)
- [前端预览 Hook](../web/src/hooks/useAttachmentPreview.ts)
- [系统配置实施说明](SYSTEM_CONFIG_DESIGN.md)

厂商官方资料，查阅日期 2026-11-30：

- [OSS Object ACL](https://www.alibabacloud.com/help/en/oss/user-guide/object-acl/)：对象 ACL 可独立配置，default 才继承桶 ACL。
- [七牛访问控制](https://developer-doc.qiniu.com/products/kodo/development-guidelines/management-of-storage-space/1-dev-access-control)：私有空间读取需授权，测试域名不支持私有空间，自定义域名必须开启回源鉴权。
- [七牛私有资源下载](https://developer-doc.qiniu.com/products/kodo/development-guidelines/download-process/1-download-private)：使用带有效期的下载凭证。
- [COS 对象概述](https://intl.cloud.tencent.com/zh/document/product/436/13324)与[授权认证](https://cloud.tencent.com/document/product/436/68279)：核对对象权限与匿名访问规则。
