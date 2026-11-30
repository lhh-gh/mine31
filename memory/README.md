# 工程长期记忆

本目录按文档创建日期保存跨会话可复用的技术决策、业务约束和已验证的问题经验，每天一份 `YYYY-MM-DD.md`，同一天的不同任务按条目追加；用户要求归档的完整工程案例保存在 `cases/`。文件随工程纳入版本管理，供后续任务读取和更新；读取入口由根目录 [AGENTS.md](../AGENTS.md#工程长期记忆) 约定。

## 读取顺序

1. 任务开始时读取本索引，明确当前模块和主题。
2. 按日期回看当日记录，或按模块和主题查找具体条目，无需默认加载整个记忆目录。
3. 记录引用实现或命令时，核对当前源码、配置及验证条件；记录与现状有差异时更新其依据和适用范围。

## 日期索引

| 文档创建日期 | 内容 | 入口 |
| --- | --- | --- |
| 2026-11-30 | 系统配置及四驱动、OSS URL 自动推导、七牛双协议、独立匿名诊断和日志、私有云授权图片预览实施与实际验证、私有桶配置设计及七牛域名要求、图片并发上传回填、本地资源读取、二进制长度及 JWT 日志。 | [2026-11-30 工程记忆](2026-11-30.md) |
| 2026-11-29 | 按日期归档规则，以及工程、插件、消息、日志、种子、账号登录、系统配置设计和附件存储类型结论；迁入条目保留原确认日期。 | [2026-11-29 工程记忆](2026-11-29.md) |

## 记忆索引

| 模块 / 主题 | 内容 | 入口 |
| --- | --- | --- |
| project / memory | 按文档创建日期每天一份，同一天追加；原分类组织方式已替代。 | [project-memory-002](2026-11-29.md#project-memory-002) |
| project / 产品定位 / 通用后台 | 面向不同业务项目复用；模块内置与插件化的具体选择仍在讨论。 | [project-product-001](2026-11-29.md#project-product-001) |
| project / 插件清理 | 已卸载系统配置 `west/sys-settings` 与 TinyMCE `west/tinymce`，并移除对应源码和依赖。 | [project-plugins-001](2026-11-29.md#project-plugins-001) |
| system / 系统配置 / 四种上传存储 | 已实施内置模块，两张配置表、四驱动和运行时站点信息；OSS / 七牛预览通过，完整上传与普通角色流程待验收。 | [system-config-002](2026-11-30.md#system-config-002) |
| storage / OSS 自定义域名 | 可选；空值表示自动模式，快照按 Bucket 与 Endpoint 推导，自定义优先。 | [storage-oss-domain-001](2026-11-30.md#storage-oss-domain-001) |
| storage / 未使用位置修改 | 测试过但未使用的配置可修改位置；并发检查使用原标记，候选标记与旧测试失效。 | [storage-unused-location-save-001](2026-11-30.md#storage-unused-location-save-001) |
| storage / 平台地址字段 / 七牛协议 | 按平台命名；七牛保存、签名读回和匿名诊断支持 HTTP / HTTPS，保留公网限制和证书校验。 | [storage-qiniu-domain-001](2026-11-30.md#storage-qiniu-domain-001) |
| storage / 测试连接 / public 拒绝 / 日志 | SDK 读写、位置与删除决定连接结果；匿名读取独立诊断，不阻止默认切换。页面只给状态和通用提示，具体错误写 storage-probe 日志。 | [storage-probe-public-001](2026-11-30.md#storage-probe-public-001) |
| storage / 七牛私有空间 / 域名限制 | 官方要求正式域名与回源鉴权；私有桶配置方案已确认，三种语言的页面提示已实施。 | [storage-qiniu-private-domain-001](2026-11-30.md#storage-qiniu-private-domain-001) |
| storage / 私有桶资源预览 | 已实施 Bearer + list / read 授权读取、Blob 展示与稳定引用分离，新增 0 表；OSS / 七牛实测通过，COS 待验收。 | [storage-private-preview-001](2026-11-30.md#storage-private-preview-001) |
| attachment / 图片上传回填 | 回传稳定引用时保留上传队列，回调按客户端 uid 匹配，兼容 hash 去重并忽略迟到回调。 | [upload-image-model-001](2026-11-30.md#upload-image-model-001) |
| storage / OSS 预览拒绝 / mine2 差异 | 原匿名直链 403；mine31 已接入正式授权读取，管理员 OSS / 七牛缩略图和大图正常，无需公开 Bucket。 | [storage-oss-preview-001](2026-11-30.md#storage-oss-preview-001) |
| attachment / 本地资源读取 | 固定根目录控制器提供 uploads 访问，校验 realpath 边界并拒绝穿越与越界软链接。 | [upload-public-http-001](2026-11-30.md#upload-public-http-001) |
| php / 二进制长度 | 格式规则转换为 mb_strlen 后，二进制和 cURL 回调显式指定 8bit。 | [php-binary-length-001](2026-11-30.md#php-binary-length-001) |
| attachment / 存储类型 | 用户确认 local/oss/qiniu/cos；已统一后端模型、Schema、前端 API 和资源选择器类型，完成局部验证。 | [attachment-storage-mode-001](2026-11-29.md#attachment-storage-mode-001) |
| message / 消息中心 / WebSocket | 参照 mine2 的消息中心，先设计，第一版包含 WebSocket；具体方案尚未实施。 | [message-center-001](2026-11-29.md#message-center-001) |
| db / 种子执行范围 | `db:seed --path` 会合并默认种子目录，用户种子会重置用户和角色。 | [db-seed-001](2026-11-29.md#db-seed-001) |
| log / MineAdmin 2.0 参考实现 | `mine2` 按配置组拆分 SQL 与普通日志；`CONSOLE_SQL` 同时控制 SQL 文件和控制台输出。 | [log-mine2-001](2026-11-29.md#log-mine2-001) |
| log / MineAdmin 3.x 日志分流 / 慢查询 | 已实施；SQL 始终写文件，debug 模式输出一次控制台；慢查询默认 300ms、0 关闭，已完成静态及临时事件验证。 | [log-design-001](2026-11-29.md#log-design-001) |
| log / 查询事件中的日志写入异常 | 慢日志写入异常已隔离并降级到 stderr，降级失败也不影响查询返回；已完成故障回归验证。 | [log-query-io-001](2026-11-29.md#log-query-io-001) |
| passport / 会话与浏览器边界 | 已接入独立会话登记；黑名单按具体令牌记录，同源多标签页通常共享前端缓存。 | [auth-login-001](2026-11-29.md#auth-login-001) |
| passport / 账号多设备登录设置 | 已实施账号级开关；关闭保留当前登录、撤销其他登录，完成隔离测试；首次上线需迁移、重启和重新登录。 | [auth-login-settings-001](2026-11-29.md#auth-login-settings-001) |
| passport / 前端退出与设置请求 | 退出失败仍清理本地登录；账号设置读取与保存互斥，避免旧响应覆盖保存结果。 | [auth-login-ui-001](2026-11-29.md#auth-login-ui-001) |
| passport / JWT 过期日志与自动刷新 | 已恢复原文案；刷新成功更新令牌并无提示重试，失败或缺少刷新令牌才提示退出，隔离测试通过。 | [auth-jwt-expiry-001](2026-11-30.md#auth-jwt-expiry-001) |
| 技术决策 / 业务约束 | 新增记录时使用统一字段，并在本索引登记模块和主题。 | [决策模板](templates/daily-memory.md#决策条目) |
| 排错 / 问题经验 | 记录已验证的症状、根因、解决方法和验证依据。 | [问题模板](templates/daily-memory.md#问题条目) |
| 工程日志 / 部署 / 联调 | 记录目标、环境、最终状态、根因、修复、验证和后续事项。 | [工程日志模板](templates/engineering-log.md) |
| MineAdmin / 宝塔 / Swagger / Vite / Nginx | 2026-11-09 部署及性能处理案例；来源为用户提供的历史日志，当前环境需另行核验。 | [部署案例](cases/2026-11-09-mineadmin-deployment.md) |

## 主文档入口

以下内容在各自主文档维护；记忆引用相应章节，避免复制整段架构、规范或能力说明。

| 内容 | 主文档 |
| --- | --- |
| 工程架构、前后端流程与协作入口 | [AGENTS.md](../AGENTS.md) |
| 编码、接口、命令与 Git 约定 | [PROJECT_CONVENTIONS.md](../docs/PROJECT_CONVENTIONS.md) |
| 上下文范围、能力边界与任务交接 | [CONTEXT_BOUNDARIES.md](../docs/CONTEXT_BOUNDARIES.md) |

## 更新规则

- 任务完成后，只补充新确认且可长期复用的结论；没有新增结论时无需修改记忆。
- 按 Asia/Shanghai 的当前日期创建 `YYYY-MM-DD.md`，例如 2026-11-29 创建 `2026-11-29.md`。同一天继续追加条目，换一天有新结论时新建对应日期的文档。日常决策与问题经验统一使用 [每日记忆模板](templates/daily-memory.md)，新增日期文件和条目时同步更新日期索引与主题索引。
- 文件名中的日期为文档创建日，文件内记录创建日期、整理日期和各条目的确认日期。补录历史结论时保留原确认日期、来源和验证范围；`2026-11-29.md` 中从原分类文件迁入的条目属于整理，不表示本次重新执行了旧验证。
- [decisions.md](decisions.md) 与 [pitfalls.md](pitfalls.md) 仅保留旧链接入口，完整记录维护在日期文档；新结论不再写入这两个分类文件。
- 用户要求归档工程日志时，使用 [工程日志模板](templates/engineering-log.md)，存放为 `cases/YYYY-MM-DD-主题.md`。先写最后一次变更后的状态，再记录关键处理过程；同一端口或配置的早期状态明确标注为已替代。
- 每条记录写明确认日期、状态、适用范围和依据。依据可以是源码或文档链接、实际验证结果、用户明确确认的决定；仅有猜测时保留在当前会话。
- 历史案例写明发生日期、整理日期、来源和当时的验证范围。环境、进程、端口与性能数据属于当时的快照；后续任务据此定位问题，再核对当前状态。用户提供的验证与本次实际执行的验证分别说明。
- 同一天更新同一主题时补充当天条目；跨日产生新结论时写入当天文档，在旧条目标明失效原因、范围和替代记录，并将主题索引指向当前有效记录。历史确认日期与验证来源保留，文字或链接勘误可直接修正原记录。
- 架构、规范或流程变化先更新对应主文档；记忆只补充决策理由或问题经验，并链接到主文档。
- 不保存凭据、令牌、完整用户数据、原始会话或大段日志。日常临时进度、待办、机器上的端口占用和服务状态按 [任务交接](../docs/CONTEXT_BOUNDARIES.md#任务交接) 保留在会话中；用户明确要求归档的案例可保留当时的状态和后续事项，注明日期与状态，后续使用前重新核对。
- 记忆属于背景资料，执行范围仍由当前会话与适用工程说明决定；记录过去的操作不构成未来任务的执行授权。
- 本目录使用中文、UTF-8 和 LF。日期文档内按任务或主题设置稳定的条目标题，详细设计与完整案例通过链接引用，并同步索引及相关链接。
