# Mine31 SQL、普通日志与慢查询记录

- 更新日期：2026-11-29。
- 状态：SQL 与普通日志分流、慢查询记录均已实施，完成静态检查与临时目录事件验证；尚未重启服务或执行数据库联调。
- 目标工程：mine31 后端 MineAdmin 3.1.0 / Hyperf 3.1。

## 当前行为

| APP_DEBUG | 完成查询的 SQL 输出 | 达到阈值的慢查询 | 普通日志 |
| --- | --- | --- | --- |
| `false` | 写 `runtime/logs/sql-YYYY-MM-DD.log`。 | 额外写 `runtime/logs/sql-slow-YYYY-MM-DD.log`。 | 沿用 `runtime/logs/debug-YYYY-MM-DD.log`。 |
| `true` | 写同一 SQL 日期文件，同时输出一次控制台。 | 额外写同一慢查询日期文件，控制台不重复输出。 | 沿用现有业务与异常记录方式。 |

SQL 文件与控制台均使用 Info 级别，慢查询文件使用 Warning 级别。消息沿用原订阅器的连接名、耗时及 SQL 展示方式；位置绑定参数沿用原替换逻辑，命名参数保留 SQL 模板。SQL 展示只处理一次，慢查询复用同一消息，额外记录 `duration_ms` 和 `threshold_ms` 上下文。三个日志组均使用日期轮转、现有格式和请求 ID 处理器。

查询事件覆盖完成查询，按应用侧耗时判断；失败查询沿用现有异常链路，依据见 [Connection](../vendor/hyperf/database/src/Connection.php)。数据库服务器慢日志、EXPLAIN、告警与管理页面未在本次范围内实现。

慢查询文件写入异常由监听器捕获，向 stderr 输出固定故障提示与异常类型；stderr 不可用时也继续执行，保证慢日志故障不阻断已完成查询的结果返回。

## 实现位置

生产代码累计涉及三个文件。慢查询在已有分流基础上只扩展监听器与 logger.php，沿用现有注册：

| 文件 | 职责 |
| --- | --- |
| [DbQueryExecutedListener.php](../app/Listener/DbQueryExecutedListener.php)（新增） | 实现 ListenerInterface，监听 QueryExecuted，通过 `get('sql', 'sql')` 始终写 SQL 文件；达到阈值时通过 `get('sql_slow', 'sql_slow')` 额外写慢查询；debug 配置为 true 时输出一次控制台。 |
| [listeners.php](../config/autoload/listeners.php) | 用项目监听器替换原 DbQueryExecutedSubscriber，保持唯一显式注册。 |
| [logger.php](../config/autoload/logger.php) | 保留 default / sql 配置数组，增加 sql_slow 配置组及阈值。 |

上一版按名称分流的回调已移除，SQL 监听器直接选择 sql / sql_slow 配置组。日志名称与配置组的区别见 [LoggerFactory](../vendor/hyperf/logger/src/LoggerFactory.php)。

原依赖中的 [SQL 订阅器](../vendor/mineadmin/core/Subscriber/DbQueryExecutedSubscriber.php) 是 final 类；项目监听器使用独立类。它没有 Listener 属性，注册由 listeners.php 提供，避免重复执行。

## 慢查询配置

默认阈值为 `300ms`，在 logger.php 的 `sql_slow.threshold_ms` 中通过 `SQL_SLOW_MS` 读取；可以在 `.env` 或进程环境中设置：

```dotenv
SQL_SLOW_MS=300
```

正数启用慢查询，支持小数；设为 `0` 时关闭慢查询记录，全量 SQL 日志继续写入。未设置环境变量时使用默认值，本次没有修改实际 `.env`。

[QueryExecuted](../vendor/hyperf/database/src/Events/QueryExecuted.php) 的 `time` 是可空浮点数，单位为毫秒。监听器判定为 `threshold_ms > 0 && time !== null && time >= threshold_ms`；耗时为空时只写全量 SQL 日志。

阈值在构造监听器时读取一次；更改环境配置后需要通过常驻服务正常重启加载。日志工厂继续读取 handler、formatter 和 processor，额外的 threshold_ms 字段由监听器读取；依据见 [LoggerFactory](../vendor/hyperf/logger/src/LoggerFactory.php)。

## 验证范围与生效方式

已执行：

1. 本轮修改的监听器与 logger.php 的 PHP 语法检查、限定文件的 PHP-CS-Fixer 检查和 PHPStan level 5 检查均通过；监听器注册沿用此前已验证的替换。
2. 在临时目录使用真实 DI 容器、LoggerFactory、ListenerProvider 和 EventDispatcher 验证：默认阈值 300ms 下的 299 / 300 / 301ms 与空耗时，阈值为 0 的关闭行为，以及自定义小数阈值 250.5ms 下的 250.49 / 250.5ms 边界。
3. 核对环境变量的默认、自定义与 0 值解析；两种 debug 模式中，全量 SQL 每条写一次，慢查询额外写一次 Warning，只有 debug 模式输出一次 Info 控制台。
4. 核对原订阅器已退出项目注册、新监听器只注册一次；普通日志没有混入 SQL，日期文件、消息格式、慢查询上下文及请求 ID 继续生效，非查询事件不写日志。
5. 将慢日志父路径设为普通文件，在两种 debug 模式下验证 299 / 300ms 查询正常返回、全量 SQL 记录和控制台次数正确，并确认 stderr 收到故障提示；关闭 stderr 后，慢查询仍正常返回。
6. 临时日志已清理。验证仅构造查询事件与延迟连接，不执行真实数据库查询。

常驻服务需通过正常重启流程加载本次变更。本轮未重启服务或执行数据库联调；后续真实查询联调在明确隔离的环境进行，遵循 [验证约定](PROJECT_CONVENTIONS.md#常用命令与验证条件)。
