# 问题经验

记录已确认、可复用的问题症状、根因和有效解决方法。维护方式见 [记忆索引](README.md#更新规则)；未经验证的诊断保留在当前会话。

## 已有结论入口

工程已经确认的实现限制与验证边界维护在 [已确认的能力边界](../docs/CONTEXT_BOUNDARIES.md#已确认的能力边界)，命令的执行条件维护在 [常用命令与验证条件](../docs/PROJECT_CONVENTIONS.md#常用命令与验证条件)。排错时先按主题读取这些章节，独立问题记录补充其根因和处理经验。

## db-seed-001

- 主题：`db:seed --path` 仍会执行默认种子。
- 确认日期：2026-11-29。
- 状态：有效。
- 适用范围：本工程当前 Hyperf 3.1 数据库种子命令及已注册的种子目录。
- 症状：传入单个菜单种子路径后，仍执行默认目录的全部种子，包括用户种子。
- 根因：`Hyperf\Database\Commands\Seeders\BaseCommand::getSeederPaths()` 合并 `Seed::paths()` 与指定路径；`Seed::getSeederFiles()` 收集、排序并执行合并后路径中的全部种子。`UserSeeder20240926::run()` 会对用户与角色执行 `truncate()`。
- 处理原则：按 [验证约定](../docs/PROJECT_CONVENTIONS.md#常用命令与验证条件) 区分迁移与种子；执行前核对实际种子列表并备份所有受影响的表。不能把 `--path` 当成限定执行范围的选项，已有环境的增量菜单更新应使用明确的数据写入流程。
- 验证：实际运行带单文件 `--path` 的命令，其输出仍包含默认目录全部五个种子；通过数据哈希确认用户与角色被重置。未将全量种子作为常规修复命令。
- 依据：[用户种子](../databases/seeders/user_seeder_20240926.php)、[菜单种子](../databases/seeders/menu_seeder_20240926.php)，以及依赖源码 `vendor/hyperf/database/src/Commands/Seeders/BaseCommand.php` 与 `vendor/hyperf/database/src/Seeders/Seed.php`。

## log-mine2-001

- 主题：MineAdmin 2.0 的 SQL 日志开关与日志配置组。
- 确认日期：2026-11-29。
- 状态：有效，限本次核对的参考项目实现。
- 适用范围：同级目录 `mine2` 的日志配置及当前安装的 `xmo/mine-core`、`xmo/mine-helpers`；不能据此推断本工程 `mine31` 已实现相同能力。
- 症状：关闭 `CONSOLE_SQL` 后，SQL 文件也停止写入；调用 `logger('sql')` 不会选择 SQL 文件。
- 根因：`DbQueryExecutedListener` 的控制台输出与文件 `info()` 调用均位于 `if (env('CONSOLE_SQL'))` 内。`LoggerFactory::get($name, $group = 'default')` 按第二个参数选择配置组，而公共 `logger($name)` 只传第一个参数。
- 处理原则：SQL 文件使用 `get('sql', 'sql')` 选择 `sql` 配置组；若需要分别控制文件与控制台输出，应在项目扩展中拆分条件，不能仅修改现有开关并假设文件仍会记录。
- 验证：静态追踪日志配置、SQL 执行监听器和公共函数；确认现有日志文件分别为 `debug/mine-YYYY-MM-DD.log` 与 `sql/sql-YYYY-MM-DD.log`，抽样元数据为 `mineAdmin.ERROR`、`sql.INFO`，两者均含 `request_id`、`coroutine_id`。未切换开关或重启服务验证。
- 依据：参考项目 [日志配置](../../mine2/config/autoload/logger.php)、[SQL 监听器](../../mine2/vendor/xmo/mine-core/src/Listener/DbQueryExecutedListener.php)、[公共日志函数](../../mine2/vendor/xmo/mine-helpers/src/functions.php)、[LoggerFactory](../../mine2/vendor/hyperf/logger/src/LoggerFactory.php)。这些依赖源码与同级项目链接需要在对应本地环境核对。

## log-query-io-001

- 主题：查询事件中的日志写入异常会影响已完成查询的返回。
- 确认日期：2026-11-29。
- 状态：有效；慢日志写入异常已隔离，修复验证通过。
- 适用范围：本工程的 `DbQueryExecutedListener`、当前 Hyperf 3.1 同步查询事件分发及 Monolog 文件处理器。
- 症状：修复前，慢日志路径无法打开时，达到慢查询阈值的 SQL 回调已经成功完成，但 `Connection::run()` 仍抛出 `UnexpectedValueException`，调用方无法正常取得查询结果。
- 根因：`Connection::run()` 在查询回调完成后调用 `logQuery()` 同步分发 `QueryExecuted`；修复前监听器直接执行慢日志 `warning()`，文件处理器的打开或写入异常未经隔离，会沿事件分发链传播到查询调用方。
- 解决方法：仅在慢日志 `warning()` 调用处捕获 `Throwable`，输出固定故障提示与异常类型到 stderr；降级输出本身的异常也捕获，避免再次阻断查询返回。全量 SQL 与 debug 控制台仍按原有分流逻辑执行。
- 验证：临时目录中使用真实 DI、LoggerFactory、Monolog 和 EventDispatcher，将慢日志父路径设为普通文件。测试连接的查询回调仅返回字符串，不访问 PDO；修复前 299ms 正常返回、300ms 抛出慢日志异常；修复后两种 debug 模式下 299 / 300ms 均正常返回，全量 SQL 记录和控制台次数正确，stderr 收到故障提示。关闭 stderr 后，300ms 查询仍正常返回。原有默认、自定义小数、0 关闭及空耗时的事件验证也通过。未连接实际数据库，未修改运行中的日志配置；临时产物已清理。
- 依据：[查询监听器](../app/Listener/DbQueryExecutedListener.php)，以及依赖源码 `vendor/hyperf/database/src/Connection.php`、`vendor/hyperf/event/src/EventDispatcher.php`、`vendor/monolog/monolog/src/Monolog/Handler/StreamHandler.php` 与本次隔离复现结果。

## 记录模板

新增记录时替换占位字段，使用稳定的模块与编号作为标题，并在 [记忆索引](README.md#记忆索引) 中添加入口。

```markdown
## 模块-编号

- 主题：具体问题。
- 确认日期：YYYY-MM-DD。
- 状态：有效 / 已替代 / 已失效。
- 适用范围：受影响的模块、版本或触发条件。
- 症状：可识别的现象。
- 根因：已通过源码或实际验证确认的原因。
- 解决方法：有效做法及其前提条件。
- 验证：实际执行的检查、结果和未覆盖范围。
- 依据：相关源码、文档、测试或脱敏后的必要证据。
- 替代关系：如有，记录失效原因及替代记录链接。
```
