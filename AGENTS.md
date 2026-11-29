# MineAdmin 项目协作说明

本文件是 Codex 自动读取的仓库级说明，适用于整个仓库。MineAdmin 架构和前后端开发流程直接维护在这里；编码规范、命令和上下文细则分别见 [项目约定](docs/PROJECT_CONVENTIONS.md) 与 [上下文边界](docs/CONTEXT_BOUNDARIES.md)。

当前会话的系统、开发者和用户指令优先于仓库文档。子目录存在 `AGENTS.md` 或 `AGENTS.override.md` 时，同时遵循其适用范围内的说明。长期文档只记录可核验的项目事实和工作规则，临时进度、凭据与未经验证的推测保留在会话中。

## 开始任务与协作

1. 明确当前目标、验收条件和涉及模块，沿用会话中已有的授权与约束。
2. 确认工作目录并查看 `git status --short`；有提交历史时再按需查看差异。保留已有暂存、未暂存和未跟踪内容，不因初始化文档创建提交历史。
3. 先阅读目标目录适用的说明与 [长期记忆索引](memory/README.md)，按当前模块和主题选择相关记录，再沿目标入口、直接调用链和相关测试定位实现。遵守下方 CodeGraph 规则；无索引时使用 `rg`、`rg --files`，无需安装工具或建立索引。
4. 使用中文交流，标识符和代码风格沿用所在模块。完成当前请求必要的跨层修改，避免夹带无关重构或格式整理。
5. 已授权的常规读写、修复和验证直接执行。缺失信息确实阻碍后续工作时再提出具体问题；提交、推送、发布、部署和消息发送遵循当前会话授权。
6. 不默认委派或创建其他聊天；用户或适用说明明确要求并行代理时，分配清晰的文件职责并保留共同工作区的其他编辑。

## 工程长期记忆

[memory/](memory/README.md) 按文档创建日期保存跨会话可复用的工程结论，默认每天一份 `memory/YYYY-MM-DD.md`，日期使用 Asia/Shanghai。当天文件不存在时新建，存在时按任务或主题追加；换一天有新结论时新建对应日期文档。使用 [每日记忆模板](memory/templates/daily-memory.md)，保留创建日期、条目确认日期、来源和验证范围，并同步日期与主题索引。`decisions.md` 和 `pitfalls.md` 仅保留已有链接入口，完整内容维护在日期文档。

任务结束时，将本次新确认且可长期复用的结论写入当天记忆文件；没有新增结论时无需创建空文件或修改记忆。跨日结论发生变化时，在当天文档记录新结论，旧条目标注原因、失效范围和替代链接，主题索引指向当前有效记录。

架构、开发流程、编码规范和上下文边界继续在现有主文档维护，记忆通过链接引用。用户要求归档的完整工程日志使用 [工程日志模板](memory/templates/engineering-log.md)，存放为 `memory/cases/YYYY-MM-DD-主题.md`；案例日期表示事项发生日，另外注明整理日期、来源和验证范围。

## MineAdmin 架构

| 范围 | 当前实现与主要入口 |
| --- | --- |
| 后端 | MineAdmin `3.1.0`、Hyperf `3.1.*`、PHP `>=8.1`；依赖以 [composer.json](composer.json) 为准。默认在 Linux / WSL / 容器中运行 Swoole，运行要求见 [README.md](README.md)。 |
| 前端 | `web/` 中的 Vue 3、TypeScript、Vite 8、Element Plus、Pinia、UnoCSS；包版本为 `3.0.0`，以 [web/package.json](web/package.json) 为准，前后端版本分别维护。 |
| 核心与扩展 | MineAdmin 核心能力来自 Composer 的 `mineadmin/*` 包；项目业务在 `app/`，后端插件在 `plugin/`，前端插件在 `web/src/plugins/`。 |
| 数据与资源 | 迁移在 `databases/migrations/`，种子在 `databases/seeders/`；后端翻译源码在 `storage/languages/`，前端全局翻译在 `web/src/locales/`。 |

### 后端启动与分层

[bin/hyperf.php](bin/hyperf.php) 加载 Composer 自动加载器，执行 `Mine\AppStore\Plugin::init()`，初始化 Hyperf ClassLoader，再通过 [config/container.php](config/container.php) 创建 DI 容器并运行应用。HTTP 服务由 [server.php](config/autoload/server.php) 配置，当前端口为 `9501`。应用依赖 Hyperf 的 DI、Attributes、AOP、事件和协程机制。

业务采用现有 `Http → Service → Repository → Model` 分层：

| 层 | 职责与参考 |
| --- | --- |
| HTTP | `app/Http/Admin/` 和 `app/Http/Api/` 中的控制器、FormRequest、中间件；负责路由、输入校验、权限元信息及响应。参考 [UserController](app/Http/Admin/Controller/Permission/UserController.php)。 |
| Service | 业务编排、事务、关系同步及缓存协调。参考 [UserService](app/Service/Permission/UserService.php)；[IService](app/Service/IService.php) 是抽象基类。 |
| Repository | 查询条件、筛选、分页与数据访问。参考 [UserRepository](app/Repository/Permission/UserRepository.php)；[IRepository](app/Repository/IRepository.php) 是抽象基类。 |
| Model | Hyperf ORM 模型、字段转换和关联关系。参考 [User](app/Model/Permission/User.php)。 |
| Schema / 响应 | `app/Schema/` 描述接口数据；[Result](app/Http/Common/Result.php) 统一序列化 `{ code, message, data }`，分页数据为 `{ list, total }`。 |

```mermaid
flowchart LR
  Page["Vue 页面 / 表单"] --> API["模块 API / useHttp"]
  API --> MW["Hyperf HTTP 中间件"]
  MW --> Controller["Controller / FormRequest"]
  Controller --> Service["Service"]
  Service --> Repository["Repository"]
  Repository --> Model["ORM Model"]
  Model --> DB["数据库"]
```

管理端路由主要声明在控制器的 PHP Attributes 中；[config/routes.php](config/routes.php) 只包含少量显式路由。新增或定位接口时检查 `HyperfServer`、`Get/Post/Put/Delete`、`Middleware`、`Permission` 以及 Swagger 响应声明。

全局中间件由 [middlewares.php](config/autoload/middlewares.php) 配置请求 ID、翻译、CORS 和 FormRequest 校验。受保护的管理端控制器通常配置 `AccessTokenMiddleware`、`PermissionMiddleware`、`OperationMiddleware`，优先级分别为 `100 / 99 / 98`；全局与控制器中间件由框架组合，具体顺序按配置和优先级判断。

### 登录、权限与操作日志

- [PassportController](app/Http/Admin/Controller/PassportController.php) 提供 `POST /admin/passport/login`、`GET /admin/passport/getInfo`、`POST /admin/passport/refresh`、`POST /admin/passport/logout`。[PassportService](app/Service/PassportService.php) 校验密码和用户状态、触发登录事件、生成访问令牌与刷新令牌，并处理令牌黑名单；[LoginSessionService](app/Service/LoginSessionService.php) 统一校验访问与刷新会话。用户中心提供账号级多设备开关，关闭保留当前会话，规则与首次上线步骤见 [账号登录设置](docs/ACCOUNT_LOGIN_SETTINGS_DESIGN.md)。
- `AccessTokenMiddleware` 复用 JWT 包的令牌校验；[dependencies.php](config/autoload/dependencies.php) 将 `CheckTokenInterface` 绑定到 `PassportService`。[CurrentUser](app/Http/CurrentUser.php) 使用协程 Context 保存当前请求的用户；请求状态应按此模式管理。
- [PermissionMiddleware](app/Http/Admin/Middleware/PermissionMiddleware.php) 拒绝禁用用户，对超级管理员放行，再检查类与方法的 `Permission` 声明。权限码通过 `User::hasPermission()` 按“用户 → 角色 → 菜单”的关系匹配菜单 `name`，声明内支持 AND / OR。
- 数据范围由 `DataScope` Attributes、[DataScopeAspect](app/Library/DataPermission/Aspects/DataScopeAspect.php)、协程上下文和查询条件协作实现。当前切面在查询上增加过滤，`update` 和 `delete` 分支直接继续执行；写入功能需明确校验目标记录的数据权限。
- [OperationMiddleware](app/Http/Common/Middleware/OperationMiddleware.php) 在调用业务处理器前发出 `RequestOperationEvent`，[UserOperationSubscriber](app/Http/Admin/Subscriber/Logstash/UserOperationSubscriber.php) 用协程保存操作日志。分析日志时需结合业务结果，事件发出本身不表示操作成功。

### 前端启动、路由与权限

[main.ts](web/src/main.ts) 创建 Vue 应用，等待 [bootstrap.ts](web/src/bootstrap.ts) 完成后挂载。Bootstrap 先发现并初始化 `provider/**/index.ts`，再装配 Pinia、Router、Element Plus、指令、字典和其他设置，随后初始化 i18n、注册插件、等待路由就绪并应用主题。`provider/mine-core/` 提供 MineAdmin 表格、搜索和表单组件；项目还提供字典、设置及插件 Provider。

业务页面放在 `web/src/modules/<模块>/views/`，请求和类型集中在模块 `api/`。共享 [useHttp](web/src/hooks/auto-imports/useHttp.ts) 与 [HTTP 客户端](web/src/utils/http.ts) 处理 Bearer 令牌、刷新和响应错误；跨页面状态使用现有 Pinia Store。Vue、Vue Router、Pinia 及指定 hooks / stores 有自动导入配置，沿用现有机制。

登录后的装配流程如下：

1. [useUserStore](web/src/store/modules/useUserStore.ts) 登录并保存访问令牌、刷新令牌；获取用户信息后请求 `GET /admin/permission/menus` 与 `GET /admin/permission/roles`。
2. [useRouteStore](web/src/store/modules/useRouteStore.ts) 将授权菜单转换为路由，扁平化后加入 `MineRootLayoutRoute`，再加入启用的插件页面并执行 `registerRoute` Hook。
3. 菜单 `component` 解析为 `modules/` 或 `plugins/` 下的页面，扩展名由 `meta.componentSuffix` 指定，默认 `.vue`。`meta.type === 'B'` 的菜单项表示按钮权限，不生成页面路由。
4. User Store 递归收集菜单 `name` 作为权限码，超级管理员加入 `*`；[v-auth](web/src/directives/permission/auth/index.ts) 与 [hasAuth](web/src/utils/permission/hasAuth.ts) 控制操作入口可见性。
5. [Router](web/src/router/index.ts) 的守卫处理登录及用户信息加载，并检查路由 `meta.auth / meta.role / meta.user`；页面缓存依赖稳定的组件 `name`。

### 插件边界

后端插件按 `plugin/<作者>/<插件>/` 组织，入口读取 `mine.json` 和 `install.lock`，加载已安装插件的自动加载配置；项目示例见 [应用市场插件](plugin/mine-admin/app-store/mine.json) 与 [ConfigProvider](plugin/mine-admin/app-store/src/ConfigProvider.php)。

前端 [插件 Provider](web/src/provider/plugins/index.ts) 发现 `web/src/plugins/*/*/index.ts`，由 [usePluginStore](web/src/store/modules/usePluginStore.ts) 注册启用插件及 Hooks，路由 Store 集成插件页面。插件安装与卸载可能改变依赖、执行迁移和种子、复制或移除前端资源；插件任务先检查具体生命周期及副作用。

## 后端开发流程

以下 `<模块>`、`<业务>` 为路径占位符；现有用户管理模块可作为参考。

1. **确定接口契约。** 定义请求方法、路径、字段、分页、错误语义和权限码，并确认前端调用方式。分页参数沿用管理端 `page / page_size`，响应沿用 `Result` 和 `{ list, total }`。
2. **设计数据与 Model。** 数据结构变化新增 `databases/migrations/` 迁移，补齐 `app/Model/<模块>/` 的字段、类型转换、关系与必要索引；按业务需要定义部门或创建人字段。已有环境的数据变更通过新迁移实施。
3. **实现 Repository。** 在 `app/Repository/<模块>/` 复用 `IRepository`，组织筛选、排序和分页条件，检查关联查询及结果字段。参考 `UserRepository` 的现有模式。
4. **实现 Service。** 在 `app/Service/<模块>/` 复用 `IService`，处理业务规则、多表事务、关系同步与缓存失效；异常沿用 `BusinessException`。需要数据范围时配置 `DataScope` 的表和字段，并为修改、删除明确验证可操作的记录。
5. **实现 Request 与 Schema。** 在 `app/Http/Admin/Request/<模块>/` 定义 FormRequest 校验，写入使用 `validated()` 的字段；在 `app/Schema/` 维护接口数据描述，区分创建和更新所需约束。
6. **接入 Controller。** 在 `app/Http/Admin/Controller/<模块>/` 注入 Service，声明路由、令牌与权限中间件、`Permission` 和 Swagger 响应，调用业务后返回 `success() / error()`。用户创建、更新中的 `created_by / updated_by` 由当前用户提供。
7. **接入菜单与授权。** 新增页面菜单和 `B` 类型操作权限，协调菜单 `name`、控制器权限码和前端引用，授权给实际角色，并检查权限或用户缓存刷新。新增菜单使用管理功能或有针对性的增量种子；[历史菜单种子](databases/seeders/menu_seeder_20240926.php) 会执行 `Menu::truncate()`，不能用重跑全部种子的方式注册一个新功能。
8. **验证后端。** 检查语法、目标范围格式和静态分析，再在隔离数据库、Redis 中运行必要测试，覆盖校验失败、无权限、数据范围和事务失败等实际行为。具体命令见 [验证约定](docs/PROJECT_CONVENTIONS.md#常用命令与验证条件)。

## 前端开发流程

1. **建立 API 与类型。** 在 `web/src/modules/<模块>/api/` 定义请求、实体和搜索类型，通过 `useHttp` 实现与后端一致的方法和路径，使用 `ResponseStruct<T> / PageList<T>`；类型与分页字段必须匹配真实响应。
2. **实现列表与搜索。** 在 `views/<业务>/index.vue` 配置 `MaProTable`，将模块分页函数接入 `requestOptions.api`；搜索项、表格列和表单项可沿用用户管理页面放在相邻 `data/` 文件中的模式。
3. **实现新增与编辑。** 复用 `MaForm`、`useForm` 和 `useDialog`，完成表单验证、回填、提交状态和错误提示；提交成功后关闭弹窗并刷新列表。批量删除等操作同时处理选择状态和确认交互。
4. **接入菜单与页面路由。** 协调菜单 `name / path / component / meta` 与页面位置。用户管理的页面菜单 `name` 为 `permission:user`、`path` 为 `/permission/user`、`component` 为 `base/views/permission/user/index`，解析到 `web/src/modules/base/views/permission/user/index.vue`。新增页面设置唯一稳定的 `defineOptions({ name: ... })`，按需配置缓存和路由权限。
5. **接入按钮权限与文案。** 新增、编辑、删除等按钮使用与后端一致的 `v-auth / hasAuth` 权限码；表格操作列也要检查权限。维护模块翻译和需要的字典，复用共享组件、hooks 与导入别名。
6. **验证前端并联调。** 执行类型检查和目标文件的 ESLint / Stylelint；构建受影响时执行构建。联调确认菜单加载、页面刷新、搜索分页、表单提交、错误提示和操作后列表刷新，同时使用普通角色验证按钮权限与接口拒绝行为。

## 用户管理参考

以现有 CRUD 为例，前后端对应关系为：

| 操作 | 后端接口与权限码 | 前端 API |
| --- | --- | --- |
| 列表 | `GET /admin/user/list`；`permission:user:index` | `page()` |
| 新增 | `POST /admin/user`；`permission:user:save` | `create()` |
| 编辑 | `PUT /admin/user/{userId}`；`permission:user:update` | `save(id, data)` |
| 删除 | `DELETE /admin/user`；`permission:user:delete` | `deleteByIds(ids)` |

后端从 [UserController::pageList()](app/Http/Admin/Controller/Permission/UserController.php) 调用 [UserService::page()](app/Service/Permission/UserService.php)，经 [UserRepository](app/Repository/Permission/UserRepository.php) 和 ORM 返回分页数据。前端 [user.ts](web/src/modules/base/api/user.ts) 的 `page()` 接入 [用户页面](web/src/modules/base/views/permission/user/index.vue) 的 `MaProTable.requestOptions.api`；[form.vue](web/src/modules/base/views/permission/user/form.vue) 调用 `create / save`，页面在操作成功后 `refresh()`。搜索、表格列和表单项分别维护在页面的 `data/` 下。

## 本地联调与验收

1. 先确认运行环境、依赖、数据库和 Redis 配置。后端命令在仓库根目录的 Linux / WSL / 容器环境执行；前端命令在 `web/` 执行。Node 需同时满足包的 `engines` 与实际依赖要求。
2. 需要联调时在根目录运行 `composer start`，在 `web/` 运行 `pnpm run dev`。[前端开发配置](web/.env.development) 当前使用 `2888` 端口，API 地址为 `http://127.0.0.1:9501`；代理由 [Vite 配置](web/vite.config.ts) 与环境配置控制，运行前检查实际可达地址。
3. 用已有开发账号验证“登录 → 用户信息 → 菜单与角色 → 动态路由 → 页面 → API → 数据”链路；同时验证普通角色、无权限请求、令牌刷新和数据范围。创建、编辑、删除使用可清理的测试数据。
4. [docker-compose.yml](docker-compose.yml) 的 Hyperf 服务当前以 `tail -F /dev/null` 保持容器运行，启动 Compose 后还需启动应用进程。安装、迁移和种子按任务范围单独处理。

## 项目约定与上下文边界

- PHP 使用 `declare(strict_types=1)`，遵循 PSR-4、项目 PHP-CS-Fixer 和现有类型约定；Vue 使用 Composition API 和 TypeScript，沿用自动导入、pnpm、ESLint / Stylelint。详细目录职责和命令以 [PROJECT_CONVENTIONS.md](docs/PROJECT_CONVENTIONS.md) 为主。
- 上下文从当前功能的 Controller / 页面及直接依赖开始；契约变化扩展到前后端调用方，权限变化扩展到角色、菜单、数据权限和相关缓存。默认不整仓读取，具体范围见 [CONTEXT_BOUNDARIES.md](docs/CONTEXT_BOUNDARIES.md)。
- `vendor/`、`web/node_modules/`、运行缓存、构建产物、完整锁文件和用户上传文件按需定位。配置结构优先读示例和配置源码；实际凭据、令牌和用户数据不写入长期文档或交付日志。
- Hyperf 是常驻协程服务，当前用户、请求和数据权限状态通过当前用户访问器或协程 Context 管理。依赖源码按需阅读，业务修改通过项目源码或正式扩展实施。
- 数据库测试、迁移、种子与安装器有真实写入副作用。`composer install` 会调用安装脚本，可能改写配置、入口及包定义，并执行迁移和种子；普通文档编辑和已有依赖上的局部修复无需重装。
- API V1 登录仍是示例实现；现有前端 E2E 用例访问 Playwright 官网，没有覆盖 MineAdmin 的业务链路。能力与验证范围以 [已确认的能力边界](docs/CONTEXT_BOUNDARIES.md#已确认的能力边界) 为准。

## Git 提交规范

本项目日常开发使用 Conventional Commits，格式为 `type(scope): 简短说明`；`type` 和 `scope` 使用小写英文，说明使用简洁中文，`scope` 推荐填写。完整规则见 [项目约定](docs/PROJECT_CONVENTIONS.md#git-提交规范)。

- 类型沿用现有前端提交提示：`feat / fix / docs / style / refactor / perf / test / build / ci / revert / chore`，根据实际改动选择。
- 范围优先使用业务模块，例如 `user`、`role`、`passport`、`menu`、`app-store`；工程变更可使用 `web`、`db`、`ci`、`project`。同一功能的前后端改动使用同一业务范围。
- 每个提交完成一个可独立说明的目标，配套接口、权限、迁移、页面和测试可以一起提交；无关格式整理、依赖升级和功能变更分别提交。
- 只暂存本次涉及的文件或区块，保留已有编辑与暂存状态。提交前检查实际提交内容及 `git diff --cached --check`，并完成改动所需的验证。
- 标题说明具体行为变化，避免只写“更新”或“修改”。不兼容变更用 `!` 标记，并说明影响及迁移方式。
- 需要新建工作分支时默认使用 `codex/<简短英文主题>`；已有适合的分支则沿用。提交、推送、标签和历史改写分别遵循当前会话授权，编写规范本身不触发提交。
- 向 MineAdmin 上游贡献时遵循 [CONTRIBUTING.md](CONTRIBUTING.md) 的 `文件名: 简短说明` 格式及功能分支要求；不要为了统一文档规则擅自改写既有提交历史。

标题示例：

```text
docs(project): 补充 Git 提交规范
fix(user): 修复用户列表筛选条件
feat(role): 支持批量分配角色权限
```

## 验证与交付

| 修改类型 | 验证要求 |
| --- | --- |
| 文档 | 核对目录、命令、源码事实、相对链接和锚点；无需启动服务或执行数据库测试。 |
| PHP | 修改文件执行 `php -l`，限定范围的格式检查、相关静态检查和必要测试。 |
| Vue / TypeScript / 样式 | 类型检查及目标范围的 ESLint / Stylelint；构建或页面行为变化时补充对应验证。 |
| 数据库 / 权限 / 认证 / 契约 | 检查调用方、失败路径和实际授权行为；涉及数据的测试先确认隔离环境。 |

为风险和行为变化补充有效测试。全量格式命令可能修改无关文件，应先限定范围；检查失败时判断是否由本次改动引起，未执行的检查明确说明原因，验证结果来自实际执行。

交付先说明结果，再说明必要影响、验证与未解决事项。目录、契约、流程和命令随实现变化时同步维护，详细规则保持一个主要维护位置。上下文压缩或会话切换按 [任务交接](docs/CONTEXT_BOUNDARIES.md#任务交接) 保留目标、已有授权、修改、验证和下一步。

<!-- CODEGRAPH_START -->
## CodeGraph

In repositories indexed by CodeGraph (a `.codegraph/` directory exists at the repo root), reach for it BEFORE grep/find or reading files when you need to understand or locate code:

- **MCP tool** (when available): `codegraph_explore` answers most code questions in one call — the relevant symbols' verbatim source plus the call paths between them, including dynamic-dispatch hops grep can't follow. Name a file or symbol in the query to read its current line-numbered source. If it's listed but deferred, load it by name via tool search.
- **Shell** (always works): `codegraph explore "<symbol names or question>"` prints the same output.

If there is no `.codegraph/` directory, skip CodeGraph entirely — indexing is the user's decision.
<!-- CODEGRAPH_END -->

## Ponytail invocation

Keep Ponytail off by default. Use Ponytail mode or any Ponytail skill only when the user explicitly asks to use it. Ordinary coding or review tasks, merely mentioning Ponytail, or asking about it do not activate it.
