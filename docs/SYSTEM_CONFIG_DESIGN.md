# 系统配置设计与实施说明

- 创建日期：2026-11-29，Asia/Shanghai。
- 工程：MineAdmin 3.1 的 mine31；功能参照相邻 MineAdmin 2.0 的 mine2。
- 更新日期：2026-11-30，Asia/Shanghai。状态：系统配置、运行时站点信息、上传策略、四驱动和授权图片预览已实施；OSS / 七牛读取与浏览器预览已验收，四家完整上传及普通角色流程仍待验收。
- 存储标识固定为 `local/oss/qiniu/cos`；只新增配置组、配置项两张表，复用附件表。本文保留初始设计的主要章节，以下规则以当前项目源码为准。

## 目标与推荐组织

已作为项目内置模块实现，沿用 Controller → Service → Repository → Model 分层及 Vue 3、TypeScript、Element Plus 和 MineAdmin 表单。

当前实施范围：

| 能力 | 用户可见结果 |
| --- | --- |
| 站点配置 | 修改名称、Logo、描述、关键词、备案号和版权，登录页及后台相关展示读取实际配置。 |
| 上传配置 | 设置图片 / 文件的类型与大小限制，选择四种存储之一作为默认。 |
| 分组管理 | 新建、重命名、排序、删除自定义分组；站点和上传两个内置分组保留。 |
| 配置项管理 | 新建、编辑、排序、删除自定义配置，按控件类型生成表单。 |
| 四种存储 | 各保存一套参数，分别提供保存、测试连接、设为默认；显示配置状态和历史使用提示。 |
| 权限与保护 | 分开控制配置值维护、结构管理、存储设置、测试和切换权限；凭据加密、响应脱敏。 |

自定义配置提供数据保存和统一读取能力。业务代码接入对应 key 后才产生业务行为，例如新建短信配置不会自动完成短信发送。

## 源码对照与已确认现状

mine2 的 [配置页面](../../mine2/web/src/views/setting/config/index.vue)、[添加配置项](../../mine2/web/src/views/setting/config/components/addConfig.vue) 和 [添加分组](../../mine2/web/src/views/setting/config/components/addGroup.vue) 已有分组标签、结构管理与动态表单；[配置模型](../../mine2/app/Setting/Model/SettingConfig.php) 和 [分组模型](../../mine2/app/Setting/Model/SettingConfigGroup.php) 分别保存配置与分组。当前参考工程还包含当天增强的 [存储管理方案](../../mine2/docs/storage-admin-design.md)，不能把这些增强当成原始 2.0 的默认能力。

mine31 当前入口：

| 范围 | 实现 | 行为 |
| --- | --- | --- |
| 配置 | [ConfigService](../app/Service/System/ConfigService.php)、[ConfigRepository](../app/Repository/System/ConfigRepository.php) | 分组、定义和值分开维护，保护内置项并校验并发版本。 |
| 初始化 | [ConfigInitializer](../app/Service/System/ConfigInitializer.php)、[命令](../app/Command/SystemConfigCommand.php) | 幂等创建 2 组、15 项及页面和按钮权限；不覆盖已保存值。 |
| 存储 | [StorageService](../app/Service/System/StorageService.php)、[StorageFilesystem](../app/Service/System/StorageFilesystem.php) | 加密保存云参数，构造快照，测试及切换默认驱动。 |
| 上传 | [ConfiguredUploadListener](../app/Listener/ConfiguredUploadListener.php)、[监听器注册](../config/autoload/listeners.php) | 替换原固定本地的监听器，按每次上传快照构造适配器。 |
| 云适配 | [Adapter](../app/Service/System/Adapter/)、[composer.json](../composer.json) | 接入 OSS、七牛、COS；项目适配处理流式上传。依赖安装不代表云端验收通过。 |
| 附件 | [AttachmentService](../app/Service/AttachmentService.php) | hash 全局去重，复用原存储与 URL；附件删除仍仅删除数据库记录。 |
| 页面 | [页面](../web/src/modules/base/views/system/config/)、[API](../web/src/modules/base/api/systemConfig.ts) | 标签表单、分组和配置项管理、四家参数表单及测试状态。 |
| 站点 | [SiteController](../app/Http/Api/Controller/SiteController.php)、[useSiteStore](../web/src/store/modules/useSiteStore.ts) | 公开白名单读取，接入标题、Logo、描述、关键词和版权。 |

## 页面与交互

菜单为「系统管理 → 系统配置」，页面权限码 `system:config:index`，路由 `/system/config`，组件 `base/views/system/config/index`，稳定组件名 `SystemConfig`。

```text
系统配置                    [新增分组] [管理分组] [管理配置项]
─────────────────────────────────────────────────────────
站点配置 | 上传配置 | 自定义分组……

站点配置：站点名称、Logo、描述、关键词、备案、版权   [保存]

上传配置：
  图片允许类型 / 图片大小上限
  文件允许类型 / 文件大小上限                      [保存限制]
  当前默认：本地
  本地 | 阿里云 OSS | 七牛云 | 腾讯云 COS
  参数表单；已保存 / 未测试 / 测试通过 / 默认存储 / 已使用
  [保存配置] [测试连接] [设为默认]

自定义分组：按配置项定义生成表单                    [保存]
```

配置结构在管理弹窗或抽屉中维护，日常页面集中修改配置值。切换标签时提示尚未保存的内容；提交时禁用重复操作；保存失败保留输入。版本冲突显示“配置已被其他管理员修改，请重新加载”，不得覆盖他人内容。

内置分组按 code 和服务端内置标记保护；自定义组有配置项时先移走或删除配置项，再删除分组。key 和分组 code 创建后固定，名称和排序可以调整。内置配置的 key、类型、所属组和保护属性由代码维护。

### 站点字段

| key | 名称 | 类型 / 使用方式 |
| --- | --- | --- |
| site_name | 站点名称 | 必填文本；用于网页标题、登录名称及后台默认名称。 |
| site_logo | Logo | 通过现有图片上传 / 资源选择器选取 URL；留空使用工程默认 Logo。 |
| site_desc | 站点描述 | 文本域；更新当前页面的 description 元信息。 |
| site_keywords | 关键词 | 文本；更新 keywords 元信息。 |
| site_record_number | 备案号 | 文本；登录和后台版权区域展示。 |
| site_copyright | 版权文本 | 纯文本；版权区域展示。 |

新建配置时提供文本、文本域、数字、下拉、单选、复选、开关、图片和 JSON / 键值对控件白名单。选项保存为结构化 label / value；后端同步校验类型、选项范围和长度。富文本作为后续扩展，动态表单仅使用已注册的安全控件。

### 上传限制

沿用 mine2 的 `upload_allow_image`、`upload_allow_file`、`upload_mode` 语义，新增 `upload_image_max_size` 和 `upload_file_max_size`。允许类型存为小写后缀数组；大小以整数 MiB 配置，后端按字节判断，1 MiB = 1,048,576 字节。

初始图片范围为 jpg / jpeg / png / gif / webp，图片上限 5 MiB、文件上限 20 MiB；普通文件初始白名单见 ConfigInitializer。后缀在页面使用单行逗号分隔输入，提交契约仍为小写后缀数组；没有扩展 SVG / BMP 支持。后端联合校验真实 MIME、后缀和文件大小，图片按图片规则判定，伪装扩展名拒绝。

限制在哈希复用前校验；前端限制用于及时提示，服务端为最终依据。超出 PHP、HTTP 服务或反向代理部署上限时，页面提示同时核对部署限制。

## 数据结构

新增两张表，配置组与配置项分离。采用 id 主键和唯一 key，避免让可展示的字段同时承担主键职责。迁移通过新文件执行，不改写历史附件迁移。

### system_config_group

| 字段 | 类型 | 约束 |
| --- | --- | --- |
| id | bigint 主键 | 自增。 |
| code | varchar(64) | 唯一、固定、小写字母 / 数字 / 下划线。 |
| name | varchar(100) | 展示名称。 |
| sort | int | 组排序。 |
| is_builtin | boolean | 服务端维护的内置保护。 |
| revision | bigint | 每次配置值或结构变更递增，组级并发校验。 |
| remark | varchar(255) | 分组备注。 |
| created_by / updated_by | bigint | 当前操作者写入。 |
| created_at / updated_at | datetime | 沿用工程约定。 |

初始 code 为 `site_config`、`upload_config`。

### system_config

| 字段 | 类型 | 约束 |
| --- | --- | --- |
| id | bigint 主键 | 自增。 |
| group_id | bigint + 索引 | 必须属于有效分组；禁止留下悬空配置。 |
| key | varchar(128) | 全局唯一、创建后固定。 |
| name | varchar(100) | 表单标签。 |
| value | text | 普通值保存规范化 JSON；敏感值保存加密信封。 |
| value_type | varchar(20) | string / number / boolean / array / object。 |
| input_type | varchar(32) | 控件白名单标识。 |
| options | JSON nullable | 下拉等选项；不接收脚本和任意组件路径。 |
| sort / remark | int / varchar(255) | 排序与帮助文案。 |
| is_builtin / is_sensitive | boolean | 内置保护、敏感值策略；受保护项由服务端管理。 |
| revision | bigint | 内容或定义变更递增；测试状态写入不改变内容版本。 |
| metadata | JSON nullable | 服务端维护存储位置锁和测试状态，通用写入不接受此字段。 |
| 审计字段 | 同分组表 | 当前操作者与时间。 |

图片值仍使用现有 URL 契约。敏感自定义项的管理响应只返回“已设置”和版本，省略新值表示保留原值，不能把掩码当作真实数据保存。

上传组中额外初始化四个内部项 `storage_local`、`storage_oss`、`storage_qiniu`、`storage_cos`。各项保存该厂商完整参数，云参数整体加密；metadata 保存位置锁、位置标识和对应内容版本的测试结果。它们通过专用存储接口维护，通用配置接口返回摘要。

`upload_mode` 也由切换接口维护。创建、编辑、移动、删除和批量保存接口统一拦截内置规则及 `storage_*` 等保留 key；不能通过自定义 JSON、批量保存或修改标记绕过存储检查。

一期每个厂商只有一套固定位置，附件继续使用 storage_mode，不增加 storage_id。同厂商多个 Bucket / 多实例适合作为后续独立扩展，届时需新增位置身份及历史附件映射。

## 四种存储的参数与生命周期

| 存储 | driver | 后台字段 | 位置保护 |
| --- | --- | --- | --- |
| 本地 | local | 本地资源访问地址；目录只读显示。 | 默认目录沿用 storage/uploads，由部署控制。 |
| 阿里云 OSS | oss | AccessKey ID、AccessKey Secret、Bucket、Endpoint、OSS 自定义域名（可选）。 | 使用后锁定 Bucket 和实际存储 Endpoint。 |
| 七牛云 | qiniu | AccessKey、SecretKey、Bucket、七牛访问域名。 | 使用后锁定 Bucket，并在凭据轮换时确认仍为原存储位置。 |
| 腾讯云 COS | cos | SecretId、SecretKey、Bucket、Region、COS 访问域名；APPID 按适配器需要派生或校验。 | 使用后锁定 Bucket 和 Region。 |

部署与参数转换由项目 Storage 模块集中维护，后台使用统一蛇形命名，适配器工厂转换为各包要求的字段。页面按平台显示名称和填写提示，接口字段继续使用 domain。七牛访问域名支持 http:// 与 https://，显式端口须分别为 80 / 443；OSS、COS 继续要求 HTTPS。本地允许 HTTP / HTTPS 与部署端口。Endpoint 只允许对应厂商地址或部署明确配置的允许地址；网络探测拒绝任意内网目标和不受控跳转。本地探测使用部署确定的自身访问地址。

七牛适配器的读回和位置标识读取会对配置域名生成内部签名 URL，因此域名协议也影响连接测试。HTTP 按配置显式启用，不在 HTTPS 失败时自动降级，也不关闭证书校验；允许 HTTP 仍会检查公网地址、固定 DNS 解析并拒绝重定向。云图片预览已采用后端授权读取与前端 Blob，内部签名不返回浏览器，表单继续保存稳定 URL。

实现复用 [FilesystemFactory::getAdapter](../vendor/hyperf/filesystem/src/FilesystemFactory.php) 接受显式 options 的接口，参数转换集中于 StorageFilesystem 和项目 Adapter；依赖声明见 composer.json。

### OSS 访问基础 URL 可选

OSS 的 `domain` 可省略，或提交 null、空字符串、空白。留空时校验 Bucket 和公网 Endpoint 后生成 `https://{bucket}.{endpoint-host}`，例如 Bucket 为 `example-bucket`、Endpoint 为 `oss-cn-hangzhou.aliyuncs.com` 时生成 `https://example-bucket.oss-cn-hangzhou.aliyuncs.com`。前端实时展示推导地址。

数据库保留 `domain: ''` 表示自动模式，不固化推导结果；未使用位置调整 Bucket 或 Endpoint 后，下一次快照重新推导。已有自定义 URL 在更新时省略该字段会保留；明确清空可恢复自动模式。自定义 URL 优先并继续进行 HTTPS 和 URL 格式校验。local、qiniu、cos 的 URL 仍必填。生成默认地址只决定地址格式，不改变 Bucket 的匿名权限、云端域名访问策略或防盗链配置。

### 保存、测试、切换

1. **保存配置**：校验字段与 expected_revision，保存后递增版本。未使用的非默认存储可以先保存再测试；默认或曾使用的存储在保存前自动测试候选参数，失败保留原配置。保存参数不改变默认厂商。
2. **测试连接**：针对已保存版本执行随机小对象写入、读回校验、位置标识读写与测试对象清理，这些结果决定 status。另做匿名 URL 读取，仅用于预览诊断；public 为 true / false，未执行时为 null，失败详情单列 public_error，不阻止连接测试通过。结果绑定 tested_revision，连接通过不表示浏览器预览可用。
3. **设为默认**：校验配置版本和上传组版本，要求该版本连接测试通过且未过期；匿名读取失败不阻止切换或已使用配置的候选参数保存。测试有效期 10 分钟。事务中更新 upload_mode。切换期间已开始上传的请求完成原快照，后续请求使用新快照。

测试过程使用独立随机 key，不创建业务附件。测试结果保留失败阶段、说明、脱敏详情，以及可提取的错误码、HTTP 状态和 RequestId。SDK 原始响应、签名及堆栈不保存；清理错误通过 cleanup_error 单列，保留最初错误。页面只展示连接测试状态，失败提示“连接测试失败，请查看服务端日志”，不展示具体错误或独立匿名诊断；已使用配置保存前的候选测试失败也只返回通用提示并保留原配置。清理失败不能显示全部通过；保留脱敏的待清理对象标识供重试。

测试诊断通过 LoggerFactory 的 storage-probe 通道写入 default 日志组，按现有配置落在 runtime/logs/debug-YYYY-MM-DD.log。连接失败使用 ERROR，匿名 URL 诊断使用 WARNING；记录 driver、revision、实际 step、中文 message、脱敏 detail，以及可提取的 error_code、http_status、request_id。日志写入失败不改变测试或清理结果。签名 URL 的 token、密钥、Authorization 等均脱敏，日志不附带原始异常对象或配置字段。

位置在首次取得上传快照前锁定，而非等上传完成后才锁，避免首个上传与修改 Bucket 并发。所有位置变更、切换和快照取得共同锁定上传分组行，锁内只处理数据库状态，网络请求在锁外完成。提交时复查版本与是否已使用；若状态变化导致原校验不再适用，拒绝该次提交并重新验证。

凭据可轮换，但必须能访问原位置；锁定时保存一个独立位置标识对象，轮换候选凭据应先读取核对原标识，再做新对象探测，避免同名 Bucket 指向另一账号的位置。使用过的位置保留锁定，即使暂时不为默认也不能清空参数。

访问域名变更只影响后续生成的 URL；已有附件 URL、以及业务表中已保存的 URL继续使用原地址。变更时明确提示保留旧域名服务；批量替换历史地址作为后续迁移操作设计。

### 与 mine2 的测试差异

mine2 的 [StorageProbe](../../mine2/app/System/Service/Storage/StorageProbe.php) 仅通过 SDK 写入、读回和删除，记录 `public_access = not_checked`，不会主动匿名请求资源地址。mine31 原实现将匿名读取也作为硬性门槛；按用户确认，当前 [StorageProbe](../app/Service/System/StorageProbe.php) 已将 [PublicStorageHttp](../app/Service/System/PublicStorageHttp.php) 的匿名读取拆为独立诊断，连接成功后即使 public 为 false 也能设为默认。

因此 public_error 中的 AccessDenied 表示存储读写已通过，但资源 URL 的匿名读取被拒绝；具体原因仍需结合 detail、error_code 和 RequestId 核对。不能从连接测试通过推断同一 URL 可匿名访问，也不能把 public 失败直接解释成密钥错误。SDK 读回阶段的错误仍会让连接测试失败，例如七牛签名读回遇到 CurlError60 时，应核对配置域名对应的证书和协议。云图片已接入[授权预览](PRIVATE_STORAGE_PREVIEW_DESIGN.md)，不要求匿名 URL 成功，不改变 Bucket ACL。旧版本 failed 结果不会自动改为 passed，需要重新测试。

### 凭据

使用独立部署主密钥和 AES-256-GCM，加密信封记录格式版本、nonce、tag、ciphertext；主密钥不保存在配置表，不复用登录 JWT 密钥。所有节点使用相同部署主密钥，备份数据时保留可恢复的密钥管理方式。

后台读接口只返回非敏感参数及各密钥“已设置”状态。密钥省略表示保留；替换须明确提交新值；使用中的参数不支持直接清空。主密钥缺失时本地仍可工作，云参数保存、解密和启用返回明确错误。

当前复用 [操作日志订阅器](../app/Http/Admin/Subscriber/Logstash/UserOperationSubscriber.php) 记录操作者、方法、路由、IP 和操作说明，没有整体记录请求体，也没有额外实现厂商、变更字段名、版本及最终业务结果的结构化审计。SDK 错误经脱敏后保存在测试结果中，禁止把原始响应、签名和堆栈写入配置或展示详情。

## 运行时接入与历史附件

```mermaid
flowchart LR
  Page["配置页面"] --> Config["配置 / 存储管理接口"]
  Config --> DB["分组与配置表"]
  Public["公开站点接口"] --> DB
  Public --> Store["站点 Store / 页面展示"]
  Upload["现有附件上传入口"] --> Policy["校验限制 / 哈希复用"]
  Policy --> Snapshot["取得配置快照"]
  Snapshot --> DB
  Snapshot --> Listener["项目上传监听器"]
  Listener --> Driver["local / oss / qiniu / cos"]
  Driver --> Attachment["附件记录与 URL"]
```

已新增项目监听器并替换 [listeners.php](../config/autoload/listeners.php) 的唯一 UploadSubscriber 注册，保留现有 UploadInterface / Factory / UploadEvent 入口。项目监听器不继承构造时固定文件系统的实现，直接实现事件监听接口；每次处理事件用显式快照构建适配器，采用流式写入。

对业务公开的读取接口保持简洁：

| 接口 | 行为 |
| --- | --- |
| ConfigService::get(key, default) | 读取规范化的自定义配置值，供服务端业务调用。 |
| ConfigService::getGroup(code) | 一次读取组内普通值；内部存储参数由 Storage 模块读取。 |
| StorageService::acquireUpload() | 取得默认厂商、版本、位置与参数快照，并完成首次位置锁定。 |
| StorageService::forDriver(driver) | 按历史附件 driver 取得原位置，用于授权预览、位置检查或后续物理清理。 |

上传策略和厂商快照在同一操作中一致取得；哈希复用前使用该次策略校验。初版从主库读取配置，不设置常驻进程中的可变配置缓存，也不通过 ConfigInterface::set 修改共享 file 配置。数据库保存后下一次请求读取新版本，后端代码或依赖部署仍需重启。

上传成功、重复复用、校验失败和异常路径均在最终清理临时文件。并发同 hash 时，以现有唯一索引决定保留记录；冲突请求复读已保留附件，仅清理自己新增且确认未被引用的对象。数据库提交结果不明确时先复核记录，避免删掉已提交对象；网络补偿失败留下脱敏清理记录，不能声称数据库事务能回滚云对象。

保留全局 hash 去重：例如原附件在 local，切到 oss 后上传同一内容，返回的仍是原 local 附件。新内容才进入当前默认存储。修改为“每厂商分别保存”需要另行调整唯一索引和业务语义，不属于本设计默认规则。

一期附件删除沿用记录删除，不自动移除共享 URL 指向的物理资源。以后增加资源清理时，必须按原 storage_mode、storage_path、object_name 定位，并解决业务引用、权限、失败重试及孤立对象记录问题。

附件及业务表继续保存稳定 URL，匿名访问能力由云端权限决定。[私有图片预览](PRIVATE_STORAGE_PREVIEW_DESIGN.md) 已实施：登录与全局素材库 list + read 权限检查后，按原驱动取得最多 20 MiB 的图片，浏览器通过 Bearer 请求并创建 Blob 展示。内部云签名不外发，已登记云图片失败不回退匿名 URL；本次新增 0 表，不改 Bucket ACL。该授权属于全局素材库，不等于业务对象私密隔离。本地公开入口及站点 Logo 的匿名发布边界见预览说明。浏览器直传、断点续传、大文件下载 / Range、同厂商多位置、历史迁移和 S3 / MinIO 仍为后续扩展。

### 站点展示与读取

新增 `GET /api/site/config`，无需登录，仅返回上述六个固定站点字段和 site_config revision。新增自定义项不会自动公开；上传参数和凭据不会进入此响应。

前端新增运行时站点 Store，在 Pinia 初始化后加载；加载有超时和静态默认值，读取失败不阻碍登录。网页标题、[后台 Logo](../web/src/layouts/components/logo/index.tsx)、登录 Logo / 名称、描述 / 关键词和[版权区域](../web/src/layouts/components/footer/index.tsx) 接入响应式数据；调用方显式提供的标题仍优先。全局站点信息与账号的主题 / 布局偏好分别维护。

站点保存成功后当前窗口刷新 Store 与页面标题。其他窗口在重新加载，或导航 / 恢复焦点且距离上次读取超过 60 秒时重新读取。站点值不写成长驻本地持久缓存，以免旧设置覆盖新配置。

## 管理接口与权限

全部管理接口沿用令牌、权限与操作日志中间件、FormRequest::validated()、Result 的 `{ code, message, data }`。分页沿用 page / page_size 和 `{ list, total }`。统一使用明确的业务冲突 / 校验错误，保持现有 HTTP 客户端错误处理可用。

| 方法与路径 | 用途 | 权限码 |
| --- | --- | --- |
| GET /admin/system/config-groups | 分组列表 | system:config:index |
| POST /admin/system/config-groups | 新建分组 | system:config:group:save |
| PUT /admin/system/config-groups/{id} | 编辑名称、排序、备注 | system:config:group:update |
| DELETE /admin/system/config-groups/{id} | 删除空自定义组 | system:config:group:delete |
| GET /admin/system/configs | 配置项管理列表，按组筛选 | system:config:index |
| POST /admin/system/configs | 新建配置项 | system:config:item:save |
| PUT /admin/system/configs/{id} | 编辑自定义项定义 | system:config:item:update |
| DELETE /admin/system/configs/{id} | 删除自定义项 | system:config:item:delete |
| GET /admin/system/config-groups/{code}/form | 当前组表单定义、普通值及版本 | system:config:index |
| PUT /admin/system/config-groups/{code}/values | 原子保存普通值或上传限制 | system:config:update |
| GET /admin/system/storage | 四家脱敏参数、默认与测试状态 | system:storage:index |
| PUT /admin/system/storage/{driver} | 保存厂商参数 | system:storage:update |
| POST /admin/system/storage/{driver}/test | 测试已保存版本 | system:storage:test |
| PUT /admin/system/storage/default | 设为默认 | system:storage:switch |

`GET /admin/attachment/policy` 使用 `dataCenter:attachment:upload` 权限，仅返回四个上传限制字段和 revision；由 [useUploadPolicyStore](../web/src/store/modules/useUploadPolicyStore.ts) 提供给资源选择器。`GET /api/site/config` 只公开六个站点字段及 revision。

普通值写入形如 `{ expected_revision, values: { site_name: "我的站点" } }`。单项结构修改和删除校验项版本；组值保存校验组版本，校验全部字段后一次提交，失败整体回滚。

厂商保存使用 `{ expected_revision, fields }`；测试使用 `{ expected_revision }`；切换使用 `{ driver, expected_revision, expected_group_revision }`。响应提供更新后的相关版本。测试更新 metadata 时再次比较内容版本，不能把旧版本结果记到新配置上。

页面与按钮权限同步对应后端权限码。查看普通配置不包含查看云参数权限；有上传权限的普通业务页面只读取必要上传限制，无需取得云配置。系统配置属于全局管理，不套用个人数据范围来决定配置归属。

菜单采用增量、幂等初始化，按 name 检查创建，并按实际角色授权；沿用工程菜单缓存刷新流程。不得重跑会 truncate 菜单或用户表的历史全量种子。

## 实施阶段与验收

代码已实现配置基础、页面、运行时站点信息、四家参数管理、上传接入和授权图片预览。OSS / 七牛的真实只读与浏览器预览已通过；四家完整上传、COS 预览及普通角色业务仍需分别验收，不把 SDK 安装或模拟测试视为真实云端通过。

### 首次部署与生效

先部署独立主密钥 `SYSTEM_CONFIG_MASTER_KEY`，所有应用节点使用同一值；可通过以下命令生成，不把实际密钥写入仓库或日志：

```sh
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

首次部署执行专属迁移和幂等初始化，禁止重跑全量种子：

```sh
php bin/hyperf.php migrate --path=databases/migrations/2026_11_29_000002_create_system_config_tables.php
php bin/hyperf.php system:config:init
```

当前已有环境执行过上述迁移；OSS URL 可选、匿名诊断拆分、七牛 HTTP / HTTPS、测试日志及授权图片预览均无需新迁移。预览需要重新运行幂等初始化，增补 dataCenter:attachment:read；2026-11-30 本地已执行，普通角色未自动授权。普通角色需同时具备附件 list 与 read 并重新加载授权。后端代码及配置变动按部署方式加载，前端刷新或重新构建部署；配置值保存后下次请求直接读取新版本。

### 本地资源与上传部署上限

[PublicUploadController](../app/Http/Api/Controller/PublicUploadController.php) 提供 `GET /uploads/{path}`，根固定为 storage/uploads，检查路径格式与 realpath 根边界，拒绝穿越、目录和越界软链接；返回真实 MIME、长度和 nosniff。未启用 Swoole 静态目录映射。

[server.php](../config/autoload/server.php) 从 `HTTP_UPLOAD_MAX_SIZE` 读取 HTTP 硬上限，默认 32 MiB，范围 1–1024 MiB；multipart 请求另预留 1 MiB。业务图片和文件上限仍独立校验，反向代理也需允许相应请求大小。修改硬上限需要重启服务。

回退默认驱动需重新测试仍可用的位置并切换，保留云参数、部署主密钥、历史域名和对象。回退旧代码前确认它能读取全部已使用位置。

## 验证记录与待验证项

2026-11-30 前序系统配置验证（预览实施后的增量验证见下方）：

- 隔离系统配置测试通过，覆盖初始化、结构保护、事务和版本、加密脱敏、四驱动快照、OSS URL 省略/空值/自定义/恢复自动、位置锁、并发测试结果、策略边界、MIME 伪装、hash 前校验、流上传、DB 失败补偿、普通角色权限，以及 OSS/HTTP 错误诊断和清理失败不覆盖根因。新增回归覆盖四驱动匿名诊断不决定连接结果、匿名拒绝后默认切换及凭据轮换、位置或清理失败仍拒绝通过、七牛双协议与公网限制、日志阶段与脱敏、日志故障不改变测试结果，以及候选测试失败只返回通用提示、保留原配置并记录具体原因。数据使用内存 SQLite 和临时文件，不读业务 .env。
- 隔离本地 HTTP 测试通过，覆盖实际 StorageProbe、5 MiB multipart、上传后读取、路径穿越和软链接拒绝，以及 OSS XML 的错误码/HTTP/RequestId 提取、重定向拒绝、读取超限。测试使用随机端口的独立 Swoole 子进程。
- 两个测试文件合计 29 tests / 375 assertions。目标 PHP 语法、PHP-CS-Fixer、PHPStan level 5，前端目标 ESLint、Stylelint 和 Vite 构建通过；Swagger 已重新生成，public 的 nullable 和 public_error 引用与源码一致。
- 全量 vue-tsc 仍有 100 条既有错误；对照 HEAD 基线，忽略此次代码增加造成的行列号移动后诊断相同，无新增错误。资源选择器的既有样式问题不在本次整理范围。
- 前序浏览器检查确认系统配置页可渲染且 t 缺失错误已消除；未完成浏览器 CRUD、真实四家云端上传/预览、普通角色完整业务流程和多进程数据库锁验收。用户报告 OSS 在 public 阶段被拒绝，未将该云配置标为验收通过。

2026-11-30 授权预览增量验证：

- SystemConfigTest 32 tests / 415 assertions，LocalUploadHttpTest 1 test / 36 assertions；前端 Node 隔离测试 18 项通过，包含二进制认证刷新与预览缓存回归。
- 目标 PHP 语法、格式、PHPStan level 5、前端 ESLint 与 Vite 构建通过；图片组件保留既有 prop 默认值警告。全量 vue-tsc 99 条诊断、目标 Stylelint 39 个既有问题，未改动对应原有样式和无关类型代码。
- 新读取链路只读取得两张 OSS、一张七牛 PNG；浏览器管理员素材库 5 张云图片均成功加载为 Blob，OSS / 七牛大图正常。没有修改云 ACL 或上传测试对象；仅执行幂等权限菜单初始化，未授予普通角色。
- COS 无已登记测试图片，真实云端验收待补；完整上传、业务回填与普通角色流程没有据此标为通过。实现及边界见[私有图片预览说明](PRIVATE_STORAGE_PREVIEW_DESIGN.md)。

复现隔离验证：

```sh
php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Isolated/SystemConfigTest.php
php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Isolated/LocalUploadHttpTest.php
```

数据库与 Redis 测试条件遵循 [项目约定](PROJECT_CONVENTIONS.md#常用命令与验证条件)。真实云端验收需分别确认测试对象写入/读回/删除、公开 URL、切换后新内容上传，以及原附件继续访问；不通过修改 Bucket ACL 自动绕过诊断。
