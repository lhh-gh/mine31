# Mine31 消息中心设计

- 设计日期：2026-11-29。
- 状态：设计稿，尚未实施。已确认需求是参照 mine2 的 MineAdmin 2.0 消息中心，第一版接入 WebSocket；以下具体结构和规则为建议方案。
- 目标工程：mine31，后端 MineAdmin 3.1 / Hyperf 3.1，前端 Vue 3 / TypeScript / Element Plus。

## 设计依据

本次核对了相邻的 `/home/phpgo/www/mine2` 源码及当前工程源码，没有启动业务服务或操作数据库。

| 已确认事实 | 源码依据 |
| --- | --- |
| mine2 的首页路由包含 `/message` 消息中心。 | `mine2/web/src/router/homePageRoutes.js` |
| 消息中心提供收件箱、已发送、分类与阅读状态筛选、发私信、批量删除、详情和接收人列表。 | `mine2/web/src/views/userCenter/message.vue` |
| 消息分类为通知、公告、待办、抄送我的、私信。 | `mine2/app/System/Model/SystemQueueMessage.php` |
| mine2 客户端每 10 秒通过 WebSocket 请求未读消息；服务端响应当前用户的未读列表。 | `mine2/web/src/ws-serve/message.js`、`mine2/app/System/Controller/ServerController.php` |
| mine2 将正文与接收人阅读状态分表存储；旧删除方法会移除整条消息的所有接收关系。 | `mine2/app/System/Mapper/SystemQueueMessageMapper.php` |
| mine31 顶部通知目前使用静态示例列表，底部操作尚未连接业务。 | [notification.tsx](../web/src/layouts/components/bars/toolbar/components/notification.tsx) |
| mine31 当前仅配置 HTTP 服务，项目依赖声明没有 `hyperf/websocket-server`。 | [server.php](../config/autoload/server.php)、[composer.json](../composer.json) |

功能体验参照 mine2；实现遵循当前工程的 [开发约定](PROJECT_CONVENTIONS.md)，使用现有 Controller → Service → Repository → Model 分层、统一响应、登录和角色权限。

## 第一版功能与页面

首页工作台增加“消息中心”快捷入口；菜单注册 `/message` 页面，顶部铃铛的“查看全部”进入同一页面。菜单通过增量种子注册，角色授权后由现有动态路由机制装配。

```text
消息中心                                           [发私信]
┌──────────────┬─────────────────────────────────────────────┐
│ 收件箱  12   │ [全部] [未读] [已读]                         │
│ 已发送       │ 标题搜索 / 发送时间范围                     │
│ 通知     3   │ [标为已读] [当前分类全部已读] [删除所选]     │
│ 公告     2   │                                             │
│ 待办     1   │ 状态 │ 标题 │ 类型 │ 发送人 │ 时间 │ 操作    │
│ 抄送我的 1   │ ●    │ ……   │ 私信 │ ……     │ ……   │ 详情    │
│ 私信     5   │                                             │
└──────────────┴─────────────────────────────────────────────┘
```

| 区域 | 行为 |
| --- | --- |
| 左侧分类 | 收件箱汇总全部收到的消息，其余分类按 `content_type` 筛选；展示各分类未读数。已发送独立显示当前用户发送的消息。 |
| 消息列表 | 使用 `MaProTable`，支持分页、标题和发送时间筛选；未读行加粗并显示状态点。已发送列表展示接收人数和已读人数。 |
| 详情抽屉 | 独立请求完整正文。收到的消息在详情成功加载并展示后标为已读；查看已发送详情只查看发送记录。 |
| 发私信弹窗 | 标题、接收用户多选、富文本正文。用户搜索远程分页，表单复用现有 `MaForm`；富文本编辑器在实施时选型并声明所需依赖。 |
| 接收人弹窗 | 发送者可以查看自己发送消息的接收人及首次阅读时间，接收者只查看自己的状态。 |
| 顶部铃铛 | 显示未读总数；“消息”汇总私信与抄送，“通知”汇总通知与公告，“待办”展示待办分类。各页签预览最近 5 条未读消息。 |
| 窄屏 | 分类改为可横向滚动的选项；详情与编辑弹窗适配屏幕宽度，保留消息中心入口。 |

待办首期作为消息分类展示，关联业务通过受控的路由名称与参数跳转；审批状态及处理动作由相应业务模块提供。公告、通知和抄送通过内部消息发送服务接入，本次页面的手动发送入口为私信。

## 个人状态与权限规则

- 正文保存一份，每位接收人单独记录首次阅读时间和个人删除时间。
- 收件箱删除只隐藏自己的收件记录；已发送删除只隐藏发送者自己的发送记录。其他接收人的正文和阅读记录继续保留。
- 标为已读为幂等操作；全部已读限定当前用户、当前分类和操作时的消息 ID 上界，随后收到的新消息仍为未读。
- 所有列表、详情、阅读和删除操作都在服务端验证所属关系，超级管理员的个人消息接口也遵守该规则。
- 发送人从 `CurrentUser` 获取；接收查询不接受客户端指定当前用户 ID。接收人列表查询必须验证当前用户是发送者。
- 用户搜索只返回可接收消息的启用账号及最少字段：`id / username / nickname / avatar`。发送时再次验证账号和消息中心查看权限。
- 私信标题必填，最多 255 个字符；接收人去重后为 1–100 人；正文必填并限制为 50,000 个字符。富文本由服务端按白名单净化后保存、展示，链接与图片地址限制协议。
- 私信请求带 `client_request_id`；同一发送者重复提交同一请求返回原消息，同一请求 ID 携带不同内容时返回冲突。

建议权限码：`message:center:index`（查看、阅读、统计、连接）、`message:center:send`（发私信、查找可接收用户）、`message:center:delete`（个人删除）。页面菜单名称为 `message:center`，按钮权限使用 `B` 类型菜单；角色分配采用增量数据，沿用现有权限缓存刷新机制。

## 数据结构

建议新增三张表，表名前缀沿用环境配置。第三张表保存待推送事件，解决消息已提交、进程在推送前退出的重试问题。

| 表 | 主要字段 | 约束与用途 |
| --- | --- | --- |
| `messages` | `id`、`content_type`、`title`、`content`、`sender_id`、`client_request_id`、`business_key`、`source_type`、`source_id`、`target_route`、`sender_deleted_at`、`created_at`、`updated_at` | 正文及发送记录。系统消息允许 `sender_id` 为空。`(sender_id, client_request_id)` 唯一；可选业务幂等键 `business_key` 唯一。索引包含发送者、个人删除状态和消息 ID，以及分类和消息 ID。 |
| `message_receivers` | `message_id`、`user_id`、`read_at`、`deleted_at`、`created_at` | `(message_id, user_id)` 唯一。`read_at` 为空表示未读。按用户、删除状态、阅读状态和消息 ID 建立查询索引。 |
| `message_outbox` | `id`、`event_type`、`payload`、`status`、`attempts`、`available_at`、`published_at`、`created_at` | 保存消息创建、阅读或删除产生的推送事件；按状态、重试时间和 ID 索引。`published_at` 表示已发布到内部通道，阅读情况仍以 `read_at` 为准。 |

发送消息时在一个数据库事务中写入正文、全部接收记录和 outbox。事件发布失败不回滚已经成功保存的消息，后台进程重试事件发布。广播到大量用户的分批发送另行接入队列，第一版手动发送保持上述人数上限。

列表按消息 ID 倒序，筛选发送时间时查询 `created_at`；返回摘要和当前用户的阅读状态，完整正文只由详情接口返回。发送者、统计数据和接收人信息使用关联查询或聚合，避免逐条查询。

## HTTP 接口

接口使用现有 Bearer 认证和 `PermissionMiddleware`，写入操作记录操作日志。响应沿用 `{ code, message, data }`，分页沿用 `page / page_size` 和 `{ list, total }`，默认每页 20 条、最多 100 条。

| 方法与路径 | 用途 | 权限与所属关系 |
| --- | --- | --- |
| `GET /admin/message/inbox` | 收件列表；支持分类、阅读状态、标题、发送时间范围 | `index`，当前接收用户 |
| `GET /admin/message/sent` | 已发送列表；支持分类、标题、发送时间范围 | `index`，当前发送用户 |
| `GET /admin/message/summary` | 未读总数、分类数量、最近未读摘要、最新消息 ID | `index`，当前接收用户 |
| `GET /admin/message/{id}` | 正文详情 | `index`，尚未个人删除的发送或接收记录 |
| `GET /admin/message/{id}/receivers` | 接收人及阅读情况，分页 | `index`，当前用户必须是发送者 |
| `GET /admin/message/recipients` | 搜索可接收用户，分页 | `send`，返回最少账号字段 |
| `POST /admin/message/private` | 提交 `title / content / recipient_ids / client_request_id` | `send`，发送人由服务端提供 |
| `PUT /admin/message/read` | 按 `ids` 标为已读，返回实际更新数量 | `index`，当前接收用户 |
| `PUT /admin/message/read-all` | 按 `content_type / before_message_id` 全部已读 | `index`，当前接收用户 |
| `DELETE /admin/message` | 按 `box=inbox或sent / ids` 个人删除 | `delete`，分别验证接收或发送关系 |
| `POST /admin/message/ws-ticket` | 获取一次性连接票据与有效期 | `index`，启用用户及有效登录令牌 |

阅读状态请求使用明确的 `unread / read / all` 值；非法分类、空 ID 集合及过大批次由 FormRequest 拒绝。跨用户访问详情和接收人信息返回不可访问结果，批量操作遇到无权 ID 时整批拒绝，避免部分执行。

## WebSocket 与可靠推送

第一版使用服务端主动推送。HTTP 承担查询和写入，WebSocket 通知客户端哪些数据发生变化。

```mermaid
sequenceDiagram
    participant A as 发送者页面
    participant API as HTTP / MessageService
    participant DB as 数据库
    participant Relay as 事件发布进程
    participant Redis as Redis 内部通道
    participant WS as WebSocket Worker
    participant B as 接收者页面
    A->>API: 发送私信
    API->>DB: 事务写入消息、接收人、推送事件
    DB-->>API: 提交成功
    API-->>A: 返回消息 ID
    Relay->>DB: 领取待发布事件
    Relay->>Redis: 发布事件及目标用户
    Redis->>WS: 分发给各 Worker
    WS-->>B: message.created
    B->>API: 刷新未读统计与当前列表
```

### 连接与部署

1. 登录、用户信息和权限装配成功后，通过现有 HTTP 客户端申请连接票据。
2. 票据由服务端随机生成，Redis 保存 60 秒，握手时原子消费；绑定用户、访问令牌摘要与 JWT 有效期。浏览器使用 `/ws/message?ticket=...` 连接。
3. 握手验证票据、用户状态、权限和允许的 Origin，连接上下文按连接保存。当前项目将 JWT 的 `jti` 用作用户 ID，连接会话应按令牌摘要区分。
4. 建议新增名为 `message`、内部端口为 `9502` 的 WebSocket 服务及 `hyperf/websocket-server:3.1.*` 依赖。正式环境通过同域 Nginx `/ws/message` 转发并使用 `wss`，开发环境在 Vite 中配置 WebSocket 代理。
5. 每 25 秒应用心跳，75 秒无响应关闭连接；Nginx 读取超时高于心跳超时。JWT 过期、会话退出、用户禁用或权限撤回时关闭对应连接。

访问令牌不放入 WebSocket URL；票据 URL 不写入访问日志。后端通过既有 JWT 校验与撤销机制验证登录状态；退出、令牌变化和权限变化分别处理当前会话或账号的连接失效。

### 事件与恢复

| 事件 | 内容与处理 |
| --- | --- |
| `ready` | 鉴权成功后发送，客户端立即获取数据库中的统计和当前列表。 |
| `message.created` | 发送 `event_id / message_id`；接收者刷新未读数和列表，可显示新消息提示。 |
| `mailbox.changed` | 当前用户阅读、个人删除或发送记录变化后，刷新对应邮箱状态。 |
| `receipt.updated` | 接收人阅读后通知该消息发送者，刷新已读人数或打开的接收人弹窗。 |
| `ping / pong` | 心跳及连接状态确认。 |

- 每个 WebSocket Worker 订阅同一内部 Redis 通道，只向自己持有的目标用户连接发送；同一用户的多个标签页均能收到变化。
- outbox 发布进程失败后按退避策略重试；提交到通道后进程退出可能导致重复事件，客户端按 `event_id` 去重。
- 推送只携带变化标识，正文和接收人列表仍经 HTTP 权限检查获取。未读数从数据库重新查询，避免重复或乱序事件导致计数错误。
- 断线按 1、2、5、10、30 秒上限并加入随机延迟重连，每次申请新票据。重连成功后完整刷新统计、当前列表和打开的详情状态。
- 页面恢复可见时刷新；在线时每 60 秒轻量校验未读统计，补偿通道切换或推送遗漏。用户离线时消息与收件状态继续保存在数据库。
- 前端在每个标签页只维护一个连接，合并短时间内的刷新请求；退出和切换账号时关闭连接、清理定时器与消息状态，并丢弃旧账号的异步响应。

Redis 与 WebSocket 的推送用于及时提醒，数据库承担消息保存与读取依据。outbox 的发布成功不代表每个浏览器已经收到，断线恢复和周期校验共同补齐客户端状态。

## 建议落地位置与顺序

| 范围 | 建议位置 |
| --- | --- |
| 业务后端 | `app/Http/Admin/Controller/Message/`、`Request/Message/`、`app/Service/Message/`、`app/Repository/Message/`、`app/Model/Message/`、`app/Schema/` |
| 实时服务 | `app/WebSocket/Message/` 保存握手、连接和事件处理；`app/Process/` 保存 outbox 发布进程；服务及 Redis 配置放 `config/autoload/` |
| 表与权限初始化 | 新增 `databases/migrations/` 迁移及定向增量菜单种子，保留历史种子行为 |
| 业务前端 | `web/src/modules/message/api/`、`views/center/`，包含列表、发送表单、详情和接收人弹窗 |
| 共享状态与连接 | `web/src/store/modules/useMessageStore.ts`、`web/src/hooks/useMessageSocket.ts`；与当前用户登录、退出及令牌更新联动 |
| 页面接入 | 改造顶部 `notification.tsx`，增加首页快捷入口及模块翻译，调整 Vite 的 WebSocket 代理 |

实施顺序：先建立表与个人消息 API，再完成票据、主动推送与重连，最后接入页面和顶部提醒；这些都属于第一版验收范围。通知、公告、待办及抄送通过统一内部发送服务由业务接入；独立公告管理、审批流和历史数据导入可按后续需求设计。

## 验收与当前验证范围

实现后应验证以下行为：

1. 用户 A 发给 B、C 后，在线用户实时收到提醒，离线用户重新登录可查询到消息；发送者能看到接收与阅读情况。
2. B 阅读或删除消息后，C 的未读和正文继续保留；A 删除已发送记录后，B、C 的收件记录继续保留。
3. 普通用户越权查询详情、接收人列表、批量阅读或删除被拒绝；无发送权限时按钮和接口一致受限。
4. 重复发送请求、重复推送、推送乱序、全部已读时并发新消息均不造成重复消息或错误未读数。
5. 无效或重复票据、令牌过期、退出、账号禁用、权限撤回及切换账号，均正确阻止或结束连接。
6. 多 Worker、多个标签页、Redis 暂时不可用、连接中断与 outbox 重试后，页面最终与数据库状态一致。
7. 富文本净化、表单失败、空列表、分页、手机布局和接收用户搜索行为符合界面约定。

本次仅完成设计所需的源码核对和文档检查。以上是待实现后的验收项，尚未执行业务测试；实施时按项目约定完成语法、静态分析、类型、样式、构建以及隔离数据库和 Redis 下的行为测试。
