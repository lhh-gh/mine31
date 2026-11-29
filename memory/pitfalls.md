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
