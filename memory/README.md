# 工程长期记忆

本目录保存跨会话可复用的技术决策、业务约束、已验证的问题经验，以及用户要求归档的工程案例。文件随工程纳入版本管理，供后续任务读取和更新；读取入口由根目录 [AGENTS.md](../AGENTS.md#工程长期记忆) 约定。

## 读取顺序

1. 任务开始时读取本索引，明确当前模块和主题。
2. 按下方索引选择相关记录，无需默认加载整个记忆目录。
3. 记录引用实现或命令时，核对当前源码、配置及验证条件；记录与现状有差异时更新其依据和适用范围。

## 记忆索引

| 模块 / 主题 | 内容 | 入口 |
| --- | --- | --- |
| project / memory | 采用工程长期记忆目录的决策。 | [project-memory-001](decisions.md#project-memory-001) |
| project / 产品定位 / 通用后台 | 面向不同业务项目复用；模块内置与插件化的具体选择仍在讨论。 | [project-product-001](decisions.md#project-product-001) |
| project / 插件清理 | 已卸载系统配置 `west/sys-settings` 与 TinyMCE `west/tinymce`，并移除对应源码和依赖。 | [project-plugins-001](decisions.md#project-plugins-001) |
| message / 消息中心 / WebSocket | 参照 mine2 的消息中心，先设计，第一版包含 WebSocket；具体方案尚未实施。 | [message-center-001](decisions.md#message-center-001) |
| db / 种子执行范围 | `db:seed --path` 会合并默认种子目录，用户种子会重置用户和角色。 | [db-seed-001](pitfalls.md#db-seed-001) |
| log / MineAdmin 2.0 参考实现 | `mine2` 按配置组拆分 SQL 与普通日志；`CONSOLE_SQL` 同时控制 SQL 文件和控制台输出。 | [log-mine2-001](pitfalls.md#log-mine2-001) |
| log / MineAdmin 3.x 日志分流 / 慢查询 | 已实施；SQL 始终写文件，debug 模式输出一次控制台；慢查询默认 300ms、0 关闭，已完成静态及临时事件验证。 | [log-design-001](decisions.md#log-design-001) |
| log / 查询事件中的日志写入异常 | 慢日志写入异常已隔离并降级到 stderr，降级失败也不影响查询返回；已完成故障回归验证。 | [log-query-io-001](pitfalls.md#log-query-io-001) |
| 技术决策 / 业务约束 | 新增记录时使用统一字段，并在本索引登记模块和主题。 | [决策模板](decisions.md#记录模板) |
| 排错 / 问题经验 | 记录已验证的症状、根因、解决方法和验证依据。 | [问题经验](pitfalls.md) |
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
- 技术决策和业务约束写入 [decisions.md](decisions.md)，问题经验写入 [pitfalls.md](pitfalls.md)。新增记录同时更新本索引，便于按模块或主题定位。
- 用户要求归档工程日志时，使用 [工程日志模板](templates/engineering-log.md)，存放为 `cases/YYYY-MM-DD-主题.md`。先写最后一次变更后的状态，再记录关键处理过程；同一端口或配置的早期状态明确标注为已替代。
- 每条记录写明确认日期、状态、适用范围和依据。依据可以是源码或文档链接、实际验证结果、用户明确确认的决定；仅有猜测时保留在当前会话。
- 历史案例写明发生日期、整理日期、来源和当时的验证范围。环境、进程、端口与性能数据属于当时的快照；后续任务据此定位问题，再核对当前状态。用户提供的验证与本次实际执行的验证分别说明。
- 更新已有结论时直接维护原记录；被替代或失效时标明原因、范围和替代记录，避免追加相互矛盾的结论。验证方法和关联链接随实现变化更新。
- 架构、规范或流程变化先更新对应主文档；记忆只补充决策理由或问题经验，并链接到主文档。
- 不保存凭据、令牌、完整用户数据、原始会话或大段日志。日常临时进度、待办、机器上的端口占用和服务状态按 [任务交接](../docs/CONTEXT_BOUNDARIES.md#任务交接) 保留在会话中；用户明确要求归档的案例可保留当时的状态和后续事项，注明日期与状态，后续使用前重新核对。
- 记忆属于背景资料，执行范围仍由当前会话与适用工程说明决定；记录过去的操作不构成未来任务的执行授权。
- 本目录使用中文、UTF-8 和 LF。记录增多时按实际模块或主题拆分文件，并同步索引及相关链接。
