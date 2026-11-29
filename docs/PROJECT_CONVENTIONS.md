# 项目约定

本文件记录仓库已有结构及后续开发应遵循的约定。当前用户需求定义修改目标；实现细节和可用命令应以实际源码、配置及验证结果为依据。

架构、协作入口与完整流程见 [AGENTS.md](../AGENTS.md)：[MineAdmin 架构](../AGENTS.md#mineadmin-架构)、[后端开发流程](../AGENTS.md#后端开发流程)、[前端开发流程](../AGENTS.md#前端开发流程)。本文件维护具体编码、接口与验证约定。

## 依据与目录职责

| 范围 | 主要依据 |
| --- | --- |
| 后端依赖、自动加载、脚本 | [composer.json](../composer.json) |
| PHP 格式、静态分析 | [.php-cs-fixer.php](../.php-cs-fixer.php)、[phpstan.neon.dist](../phpstan.neon.dist) |
| 后端测试与贡献要求 | [phpunit.xml.dist](../phpunit.xml.dist)、[tests/bootstrap.php](../tests/bootstrap.php)、[CONTRIBUTING.md](../CONTRIBUTING.md)、[CI 测试脚本](../.github/ci/run.test.sh) |
| 前端依赖、脚本、格式及类型 | [web/package.json](../web/package.json)、[web/.editorconfig](../web/.editorconfig)、[web/eslint.config.js](../web/eslint.config.js)、[web/stylelint.config.js](../web/stylelint.config.js)、[web/tsconfig.json](../web/tsconfig.json) |
| 前端构建与端到端测试 | [web/vite.config.ts](../web/vite.config.ts)、[web/playwright.config.ts](../web/playwright.config.ts) |

| 目录 | 职责 |
| --- | --- |
| `app/Http/Admin/` | 管理端控制器、请求校验、中间件和订阅者。 |
| `app/Http/Api/` | 对外 API；版本由目录和路由共同定义。 |
| `app/Http/Common/`、`app/Http/CurrentUser.php` | 共享响应、请求辅助、中间件和当前用户访问。 |
| `app/Service/`、`app/Repository/`、`app/Model/` | 业务编排、数据访问、实体关系及字段转换。 |
| `app/Schema/`、`app/Library/DataPermission/` | 接口 Schema 和数据权限机制。 |
| `config/`、`databases/` | 服务配置、依赖绑定、迁移和种子数据。 |
| `plugin/`、`installer/` | 后端插件与安装生命周期；先读入口和副作用。 |
| `web/src/modules/` | 前端业务模块的 API、页面和模块翻译。 |
| `web/src/components/`、`hooks/`、`utils/` | 前端共享组件、组合函数和工具；这里的后两项均位于 `web/src/`。 |
| `web/src/router/`、`store/`、`provider/`、`plugins/` | 前端路由、状态、服务装配和插件；均位于 `web/src/`。 |
| `storage/languages/`、`web/src/locales/` | 后端与前端全局翻译源码。 |
| `tests/`、`web/tests/e2e/` | 后端测试与前端端到端测试。 |

## 后端开发

- 命名空间遵循 PSR-4：`App\` 对应 `app/`，`Installer\` 对应 `installer/`，测试使用 `HyperfTests\`。路径和大小写必须匹配 Linux 文件系统。
- PHP 使用 `declare(strict_types=1)`，补齐合理的参数和返回类型；格式以项目 PHP-CS-Fixer 配置为准。保留许可证头，沿用相邻文件的类、方法及注释风格。
- 控制器处理路由、鉴权元信息、请求输入和响应；输入校验放在 `FormRequest`。多步骤业务和事务由 Service 编排，查询、筛选与分页逻辑由 Repository 组织，Model 维护字段、类型转换和关系。
- [IService](../app/Service/IService.php) 和 [IRepository](../app/Repository/IRepository.php) 是抽象类，复用其现有行为和泛型注释，不按名称误当接口或批量改名。
- 管理端路由主要使用 PHP Attributes，包括 `HyperfServer`、HTTP 方法、`Middleware`、`Permission` 和 Swagger 响应描述。[config/routes.php](../config/routes.php) 只有少量显式路由，定位接口时同时检查控制器 Attributes。
- 受保护的管理端接口沿用访问令牌、权限校验及操作日志中间件；按钮可见性不替代后端鉴权。业务需要数据范围限制时，复用 `app/Library/DataPermission/` 的机制。
- 多表写入沿用服务层事务。参数经过校验后再传入写入逻辑；查询使用已有 ORM / 查询构造器及参数绑定。
- Hyperf 为常驻协程服务。请求、用户和数据权限状态应通过当前用户访问器或协程上下文管理，不能存入跨请求共享的可变状态。
- 业务异常沿用 `BusinessException` 和现有异常处理器；配置通过 `config/autoload/` 和环境变量提供，代码及响应不包含真实凭据。

## 接口、权限与数据

- 统一业务响应为 `{ code, message, data }`，由 [Result](../app/Http/Common/Result.php) 和 [ResultCode](../app/Http/Common/ResultCode.php) 定义；分页数据为 `{ list, total }`，见 `IRepository::handlePage()`。
- 前端契约对应 [ResponseStruct / PageList](../web/types/global.d.ts) 和 [前端 ResultCode](../web/src/utils/ResultCode.ts)。业务响应码和 HTTP 状态码分别检查，不能假定二者始终相同。
- 改动路由、字段、分页或错误码时，检查前端 API、调用页面、Schema 和相关测试；沿用既有契约，必要的兼容性变化须属于用户请求。
- 菜单与按钮权限码需协调后端 `Permission`、菜单种子及前端引用，沿用相邻模块的命名，例如 `permission:user:index`。 新增菜单使用管理功能或增量种子；[历史菜单种子](../databases/seeders/menu_seeder_20240926.php) 执行 `Menu::truncate()`，已有环境不能通过重跑全部种子注册一个新菜单。
- 数据结构变化新增 `databases/migrations/` 迁移，初始化数据放 `databases/seeders/`；不靠修改已执行的历史迁移更新现有环境。
- 用户、角色、组织或数据权限的写入发生变化时，检查关联关系和缓存失效行为，避免只更新单表而遗漏已有业务步骤。

## 前端开发

- 在 `web/` 执行前端命令，使用现有 pnpm 工具链。Node 版本同时满足 `web/package.json` 的 `engines` 和实际依赖要求；`.node-version` 的主版本提示不替代依赖兼容性检查。
- 使用 Vue 3 Composition API，沿用所在页面的 `<script setup lang="ts">` 或 `lang="tsx"`。保留现有自动导入机制，相关声明由工具生成。
- 业务代码放在对应 `modules/<模块>/`；API 请求集中在模块 `api/`，页面复用共享组件和 hooks，跨页面状态由现有 Pinia Store 管理。
- 请求通过 [useHttp](../web/src/hooks/auto-imports/useHttp.ts) 和 [共享 HTTP 客户端](../web/src/utils/http.ts) 发送，以复用令牌、刷新及错误处理；前端 API 类型使用 `ResponseStruct<T>` 和 `PageList<T>`。
- 导入别名为 `@/ → src/`、`#/ → types/`、`$/ → src/plugins/`、`~/ → src/modules/`。别名变更同时检查 TypeScript 和 Vite 配置。
- 文件使用 UTF-8、两空格缩进和 LF。Vue 区块顺序遵循 ESLint：`route → i18n → script → template → style`；其他格式与样式规则交给现有 ESLint / Stylelint 配置。
- 新增文案维护对应全局或模块语言文件；业务数据类型在已有定义附近补充，不通过全局放宽类型检查解决局部问题。
- 插件任务先查看后端 `mine.json`、`ConfigProvider.php` 或前端插件入口及装配逻辑，保持插件生命周期和主业务职责一致。

## 常用命令与验证条件

后端命令在仓库根目录、可用的 Linux / WSL / 容器环境执行；前端命令在 `web/` 执行。表中的 `<文件>`、`<路径>` 需替换为实际目标。

| 范围 | 命令 | 用途与条件 |
| --- | --- | --- |
| 后端 | `php -l <文件.php>` | 检查修改文件的 PHP 语法。 |
| 后端 | `vendor/bin/php-cs-fixer fix <路径> --dry-run --diff` | 只检查目标范围的格式。 |
| 后端 | `vendor/bin/php-cs-fixer fix <路径>` | 修复目标范围的格式，完成后复核差异。 |
| 后端 | `composer analyse` | PHPStan level 5，检查 `app/` 和 `config/`。 |
| 后端 | `composer test` | 先运行 migrations 分组，再运行其他测试；必须使用隔离数据库和 Redis。 |
| 后端 | `composer coverage` | 同样会执行 migrations 分组及数据测试，要求隔离环境。 |
| 后端 | `composer start` | 启动 Hyperf；仅在任务需要运行服务时使用。 |
| 前端 | `pnpm run dev` | 启动 Vite 开发服务，端口和代理由配置决定。 |
| 前端 | `pnpm run lint:tsc` | Vue / TypeScript 类型检查。 |
| 前端 | `pnpm exec eslint <文件>` | 对目标文件执行不带 `--fix` 的检查。 |
| 前端 | `pnpm exec stylelint <文件>` | 对目标样式或 Vue 文件执行不带 `--fix` 的检查。 |
| 前端 | `pnpm run lint` | 全量类型及代码检查；其 ESLint / Stylelint 子脚本带 `--fix`，会修改文件。 |
| 前端 | `pnpm run build` | 构建前端，适用于构建及集成受影响的改动。 |
| 前端 | `pnpm run test:e2e` | Playwright 测试；会按配置启动或复用开发服务，当前用例范围见上下文边界。 |

后端测试依据 [CONTRIBUTING.md](../CONTRIBUTING.md) 禁止在生产环境运行。[AbstractTestRepository](../tests/Feature/Repository/AbstractTestRepository.php) 使用 `forceDelete()` 清空数据；[ApplicationInstallCommandTest](../tests/Feature/Command/ApplicationInstallCommandTest.php) 执行迁移及种子。仅设置 `APP_ENV=test` 不代表隔离，执行前确认实际数据库、Redis 实例及用途。环境未经确认时，先完成语法、格式及静态检查，并说明剩余验证条件。

`composer install` 会调用 [安装脚本](../installer/Script.php)，可能改写 `.env`、入口和包定义，执行迁移 / 种子并清理安装器；`post-autoload-dump` 还会清理 `runtime/container`。它属于安装操作，不能当作普通只读验证。已有依赖的文档或局部修复任务无需默认重装。

`php bin/hyperf.php migrate` 只执行尚未运行的迁移，不负责恢复菜单。`php bin/hyperf.php db:seed` 会重跑种子，其中 [用户种子](../databases/seeders/user_seeder_20240926.php) 会清空用户和角色表。在当前 Hyperf 3.1 实现中，`db:seed --path=...` 将指定路径追加到已注册的种子目录，仍会执行默认目录中的种子，不能用它单独恢复菜单。相关源码依据见 [db-seed-001](../memory/pitfalls.md#db-seed-001)。

当前 Hyperf 的 `migrate --path=<迁移文件.php>` 替换默认迁移范围，并支持单个 PHP 文件，可用于本次功能的增量迁移。具体例子见 [账号登录设置的迁移](ACCOUNT_LOGIN_SETTINGS_DESIGN.md#迁移与生效)。

上游 PR 要求格式、静态分析和测试，见贡献说明。格式化先限定到本次改动，避免全量 `composer cs-fix` 或 `pnpm run lint` 混入其他文件的编辑。仅修改说明文件时，核对链接和事实即可。

## Git 提交规范

本项目日常开发的后端、前端、插件、迁移与文档统一使用 Conventional Commits。向 MineAdmin 上游贡献时，按本节末尾的上游要求调整格式。

### 提交信息格式

```text
type(scope): 简短说明

需要时说明变更原因、主要行为及兼容性影响。

Refs: #123
```

- `type` 必填，`scope` 推荐填写；两者使用小写英文，类型含义见下表。
- 标题只占一行，说明使用简明中文，以“新增、修复、调整、移除、补充”等具体动作描述结果；建议控制在 72 个字符内，省略 emoji 和句末标点。
- `scope` 表示受影响的业务模块，例如 `user / role / menu / passport / app-store`。工程配置可用 `web / db / ci / project`；同一业务的前后端改动使用同一业务范围。
- 简单改动只需标题。多步骤或兼容性变化在正文说明原因、结果、影响和必要验证，避免罗列无关文件或复制会话记录。
- 关联已有 Issue 时可使用 `Refs: #编号`；确实完成对应问题时使用 `Closes: #编号`。
- 不兼容变更使用 `type(scope)!: 说明`，并在 `BREAKING CHANGE:` 段写明受影响的接口、字段、配置或迁移步骤。接口、权限码和数据库的兼容性变化必须属于当前任务范围。

| 类型 | 使用场景 |
| --- | --- |
| `feat` | 新增功能或用户可见能力。 |
| `fix` | 修复缺陷。 |
| `docs` | 只修改说明文档。 |
| `style` | 格式、空白或排版调整，不改变代码行为。 |
| `refactor` | 重组实现，保持已有功能和行为。 |
| `perf` | 提升性能。 |
| `test` | 添加或调整测试。 |
| `build` | 构建工具、打包配置或依赖变更。 |
| `ci` | CI 工作流及相关脚本变更。 |
| `revert` | 回退指定提交，并在正文写明原提交及原因。 |
| `chore` | 不属于上述类型的维护工作。 |

类型来自 [前端提交提示配置](../web/.commitlintrc.js)。该配置的 `rules` 为空，类型提示本身不能证明已有强制提交校验；本文规定的是协作约定。

标题示例：

```text
docs(project): 补充 MineAdmin 架构与前后端开发流程
fix(user): 修复用户列表部门筛选
feat(role): 支持批量分配角色权限
test(passport): 覆盖禁用用户登录
build(web): 更新前端构建依赖
```

### 提交范围与流程

1. **确认任务与分支。** 先查看 `git status --short`，明确本次文件和已有工作。沿用适合的工作分支；需要新建分支时默认使用 `codex/<简短英文主题>`，例如 `codex/git-conventions`。
2. **组织完整的改动。** 一个提交对应一个目标。同一功能所需的 Controller、Service、Repository、迁移、菜单权限、前端 API、页面和测试可以一起提交；无关改动拆分，避免按文件数机械拆分同一功能。
3. **完成必要验证。** 按 [验证约定](#常用命令与验证条件) 执行与改动相关的检查。文档检查链接和事实；PHP、前端及数据变更执行各自所需的检查。数据库测试必须使用隔离环境，未执行的必要检查明确记录。
4. **限定暂存内容。** 用 `git add -- <明确文件>` 暂存本次文件；已跟踪文件中存在混合修改时，用 `git add -p -- <文件>` 选择区块。保留他人的暂存状态，并确保实际提交范围只包含本次任务。
5. **审阅将提交的内容。** 查看 `git diff --cached --stat`、`git diff --cached` 和 `git diff --cached --check`，确认业务、格式、迁移、权限和说明完整。检查是否混入运行产物、真实配置、凭据或无关编辑。
6. **按授权提交。** 用户要求提交后使用上述信息格式，不反复确认已授权的操作。提交完成后检查 `git show --stat --oneline HEAD` 与 `git status --short`，报告提交编号、范围和实际验证结果。推送、标签、发布和历史改写遵循各自的会话授权。

仓库没有 `HEAD` 时，普通 `git diff` 不展示未跟踪文件；应单独审阅本次新增文件并限定暂存清单。是否建立首个提交仍由用户的提交请求决定，不能从初始化文档或编写规范推导。

### 向 MineAdmin 上游贡献

[CONTRIBUTING.md](../CONTRIBUTING.md) 规定提交信息使用 `[File Name]: Info about commit`，例如 `README.md: Fix xxx bug`，并要求通过功能分支提交 PR。本项目日常约定用于当前项目开发；准备向上游贡献时遵循其格式、验证与 PR 要求，不以统一风格为由改写既有提交历史。

## 文档维护

长期文档只保留可核验的目录职责、契约和命令。业务能力、测试范围和运行环境不得从目录名称或依赖列表直接推断；现有边界记录在 [CONTEXT_BOUNDARIES.md](CONTEXT_BOUNDARIES.md)。
