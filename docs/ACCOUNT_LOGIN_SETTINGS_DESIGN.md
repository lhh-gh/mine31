# 账号多设备登录设置

更新日期：2026-11-29。状态：代码已实施，已完成隔离测试与静态验证；上线按“迁移与生效”一节操作，真实浏览器与 MySQL 多进程联调尚未完成。

## 登录规则

开关位于用户中心的“账号设置 → 允许多设备登录”，每个账号独立设置，默认开启。

| 操作 / 状态 | 结果 |
| --- | --- |
| 开启 | 同一账号的多个独立登录会话可以同时使用。 |
| 关闭 | 保留提交设置的当前会话，立即撤销该账号的其他会话。 |
| 关闭后再次成功登录 | 保留新登录，撤销此前的登录；密码错误或账号停用不会替换原登录。 |
| 重新开启 | 当前登录继续有效，允许新增登录，已经撤销的会话不会恢复。 |
| 刷新令牌 | 保持原会话标识，只能延长仍有效的已有会话。 |
| 退出登录 | 撤销当前会话的访问与刷新资格，不影响其他会话。 |
| 修改账号 A 的开关 | 只影响账号 A。 |

“设备”按独立登录会话识别，不使用 IP 或硬件指纹。同一浏览器配置下的同源标签页通常共享前端令牌；不同浏览器、浏览器配置、隐私窗口或电脑可以产生独立会话。

“立即撤销”指后续访问令牌鉴权和刷新请求均被拒绝。已经通过鉴权的在途请求可能完成；页面在下一次请求时清理登录，不依赖实时推送。

## 页面与接口

[用户中心](../web/src/modules/base/views/uc/index.vue) 复用现有账号设置行，并补齐英文、简体与繁体中文文案。

进入账号设置时重新读取服务端值；加载及保存期间禁用开关，并阻止重复读取，避免切换标签页产生交错响应。关闭前弹出确认，取消不提交。保存成功使用响应值更新页面。保存失败后结束保存状态，再重新读取实际设置；读取失败时保持禁用并提供重试，避免将本地旧值当成实际结果。

账号设置通过 [PermissionController](../app/Http/Admin/Controller/PermissionController.php) 的两个访问令牌保护接口读写，沿用 Result 响应：

| 接口 | 请求 | 成功响应的 data |
| --- | --- | --- |
| GET /admin/permission/login-settings | 无 | `{ allow_multi_device_login: boolean }` |
| PUT /admin/permission/login-settings | `{ allow_multi_device_login: boolean }` | `{ allow_multi_device_login: boolean }` |

账号 ID 和保留会话标识均来自当前已验证令牌，客户端不能指定其他账号或会话。普通账号和超级管理员均只操作自己；停用账号拒绝读写。

[LoginSettingsRequest](../app/Http/Admin/Request/Permission/LoginSettingsRequest.php) 要求实际 JSON 布尔值，缺失、null、字符串及数字拒绝。未知字段不进入 validated() 的写入数据。没有新增菜单或管理他人账号的权限。

错误沿用现有异常处理：无效或已撤销令牌为 401，字段校验失败为 422，停用账号为 423；数据库和 Redis 故障走现有服务异常处理，不新增 reason 字段或业务码。

## 数据字段与认证接入

[迁移](../databases/migrations/2026_11_29_000001_add_allow_multi_device_login_to_user.php) 在 user 表增加非空布尔字段 allow_multi_device_login，默认 true；down() 删除该字段。无需索引或种子。

[User](../app/Model/Permission/User.php) 增加 boolean cast，但该安全字段不加入 fillable。专属设置直接写入该字段，不参与 backend_setting 的主题配置回写，也不能通过普通用户资料请求顺带修改。

[UserRepository](../app/Repository/Permission/UserRepository.php) 从主库读取设置，为登录和设置更新提供同账号行锁事务。安全策略不依赖现有用户信息缓存。

[LoginSessionService](../app/Service/LoginSessionService.php) 集中登记、校验、刷新、撤销会话及修改设置。[PassportService](../app/Service/PassportService.php) 保留密码、用户状态、用户信息与令牌响应职责，接入该服务。登录成功事件在会话登记和数据库事务完成后触发。

访问与刷新中间件已共同调用 CheckTokenInterface::checkJwt()，依赖绑定仍指向 PassportService；两条现有链路统一增加会话校验，无需修改中间件或 vendor 源码。

### JWT 与 Redis

| 项目 | 当前实现 |
| --- | --- |
| jti | 保持用户 ID 含义，兼容 CurrentUser。 |
| sid | 每次密码登录生成 16 字节安全随机量的 32 位十六进制标识；访问与刷新令牌共享，刷新保持不变。 |
| nonce | 每次构建令牌增加随机 claim，避免同一秒签发相同令牌。 |
| 会话键 | `passport:{default:用户ID}:sessions`，Redis sorted set，sid 为成员，最晚接受时间为 score。 |
| 操作序号键 | `passport:{default:用户ID}:sequence`，递增且不随会话过期，用于拒绝延迟到达的旧登录或设置脚本。 |

使用项目 default Redis 连接及其配置的键前缀，不保存完整令牌。数据库保存模式，Redis 保存有效会话及操作序号。

会话有效期覆盖本项目 JWT 解析器的实际 leeway：
`max(访问 exp + ttl, 刷新 exp + refresh_ttl) + 1 秒`。刷新只延长已有会话；会话键 TTL 覆盖其中最晚的有效期，不缩短其他登录的接受窗口。

只有成功密码登录能新建会话。缺少 sid、会话键丢失、sid 已撤销或过期时，访问与刷新均拒绝，不能用旧令牌补建登记。

## 并发与失败边界

登录和设置更新在同账号数据库行锁内执行；模式及状态使用主库数据。调用 Redis 会话变更前取得递增操作序号，单个 Lua 脚本检查序号仍为当前值后执行变更。这样即使旧调用超时、释放数据库锁后才到达 Redis，也不能覆盖已取得新序号的后续操作。

Lua 脚本统一处理校验、登录、设置、刷新及退出。关闭开关在一个脚本中验证当前会话并只保留它；刷新只能更新仍存在且有效的 sid，退出只删除自己的 sid。刷新与撤销发生交错时，已经撤销的会话不能重新出现，旧退出请求也不会删除后来的新登录。

数据库事务无法回滚已完成的 Redis 撤销。数据库或 Redis 操作失败时不返回成功；数据库按事务规则回滚，已撤销会话保持撤销。可能出现设置仍开启但其他登录已经失效的情况，页面重新读取实际值后再操作。Redis 故障不绕过鉴权。

现有完整令牌黑名单继续使用，会话登记额外控制整组访问与刷新资格。刷新沿用原有黑名单机制，不新增刷新摘要、CAS、409 冲突协议或跨标签页刷新协调。

[User Store](../web/src/store/modules/useUserStore.ts) 的显式 signOut() 先调用服务端退出，并在 finally 中清理尚未退出的本地登录；服务端请求失败时仍清理本地凭据，随后提示会话撤销尚未确认。工具栏退出入口使用它。鉴权失败继续使用本地 logout()，signOut() 不重复已完成的清理，避免退出过程中再次请求认证接口。

[HTTP 客户端](../web/src/utils/http.ts) 在刷新失败或缺少刷新令牌时拒绝所有等待请求并复位刷新状态；退出过程中新到达的等待请求也会被拒绝，退出后的请求不会进入悬挂队列。

## 迁移与生效

在 WSL / Linux 项目根目录执行本次单文件迁移：

```bash
cd /home/phpgo/www/mine31
php bin/hyperf.php migrate --path=databases/migrations/2026_11_29_000001_add_allow_multi_device_login_to_user.php
```

已核对当前 Hyperf 的 BaseCommand::getMigrationPaths() 与 Migrator::getMigrationFiles()：migrate 的 --path 替换默认迁移范围，且接受单个 PHP 文件。命令只运行该文件尚未执行的迁移，不需要运行 db:seed。生产模式若出现框架确认提示，按实际环境确认后执行。

迁移完成后按现有进程管理方式重启后端，并发布前端更新。多个后端实例需统一使用会话校验版本。已有无 sid 的令牌不能通过新版鉴权，首次上线后所有用户需要重新登录一次。

默认 true 保留原先允许多处登录的行为；无需修改 JWT 密钥、Composer 依赖或环境变量。

回退旧认证代码可能重新接受尚未过期的旧令牌，回退版本应保留会话校验。恢复旧 Redis 会话快照也可能恢复撤销前状态，恢复时应清空对应会话命名空间并要求重新登录。

## 验证

后端使用 [独立 PHPUnit 配置](../phpunit.login-settings.xml) 与 [隔离测试](../tests/Isolated/LoginSettingsTest.php)：

```bash
php vendor/bin/phpunit -c phpunit.login-settings.xml
```

测试只加载自动加载器，使用内存 SQLite、测试专用 SQLite 语法适配，以及自行创建的临时 Redis 进程。Redis 仅监听 Unix socket，TCP 端口为 0；不加载项目 .env 或连接业务数据库、Redis。环境需提供 PDO SQLite、Redis 扩展与 redis-server。

已通过 12 个测试、61 个断言，覆盖登录模式、重新开启、账号隔离、错误密码及停用、严格布尔值、退出与旧退出、访问及刷新中间件、刷新撤销交错、延迟脚本序号、Redis 故障、有效期与迁移 up/down/default。测试检查了 MySQL 主库与 FOR UPDATE 查询生成；SQLite 不验证真实 MySQL 多进程行锁。

前端 [测试](../web/tests/login-settings.test.mjs) 使用 Node 自带测试框架，执行转译后的实际页面及 HTTP 客户端源码：

```bash
cd web
node --test tests/login-settings.test.mjs
```

已通过 12 个测试，覆盖加载、关闭取消、保存、失败复读，以及刷新成功、刷新失败、缺少刷新令牌及异步退出时的等待队列。回归测试还覆盖退出超时 / 500 后的本地清理与提示、正常退出、鉴权拦截器已退出时不重复清理，以及加载或保存期间切换标签页不重复读取。依赖使用已有 TypeScript 与 Vue 编译器，不安装额外测试框架。

| 检查 | 结果 |
| --- | --- |
| 修改 PHP 文件的语法与限定范围格式检查 | 通过。 |
| 修改生产 PHP 的 PHPStan level 5 | 通过。 |
| 前端构建 | 通过，保留既有构建提示。 |
| Vue / TypeScript | 与原文件基线比较均为 100 个既有错误，无新增错误。 |
| 目标生产前端文件 ESLint | 与基线比较均为 17 个既有错误；账号设置页面及 API 无错误。测试文件检查通过。 |
| Stylelint | 现有安装缺少 postcss-html，未完成；本次没有修改样式区。 |
| 真实 MySQL 多进程锁、浏览器与运行中后端联调 | 尚未执行。 |

上述隔离验证不代替实际环境上线验收。
