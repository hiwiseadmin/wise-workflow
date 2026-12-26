# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [1.0.4] - 2026-12-26

### 修复
- 修复数据库装载工作流定义与 SLA 扫描对已解码 JSON 字段二次 `json_decode()` 导致的 `TypeError`。
- 修复并行审批 `any`/`ratio`/`count` 与驳回自动流转被待办闸门阻断、驳回误走通过转换的问题；剩余待办自动取消，支持 `reject_transition` 与任务 `workflow_name`。
- 修复通知链路事件载荷与监听器字段错位及 `NotificationListener::register()` 空实现。
- 修复非 `apply` 接口绕过身份解析、`GuardListener` fail-open 与非转换授权上下文 `user_id` 可由调用方伪造的问题。
- 修复 HTTP subject 含冒号路由不匹配及默认 `allowCrossDomain()` 反射任意 Origin 的问题。
- `apply`/`rollback` 写入纳入事务（默认存储），乐观锁重试不再重复触发 before 事件；`rollback` 重试重新读取当前状态。
- 修复 `registerPipe()` 优先级排序、`registerPipeFor()`/`registerPipeline()` 未接入执行链路；修复 SLA 按 `workflow_name` 过滤、`escalate_to` 写入处理人、动作失败不更新 `last_sla_at`。

### 变更
- 新增 `workflow_marking` / `workflow_history` / `workflow_task` 的 `workflow_name` 列及 `workflow_task.task_key` 唯一索引迁移，升级后需执行迁移。

## [1.0.3] - 2026-11-25

### Changed
- 审批身份只认登录主体，不再接受请求体中的 `user_id` / `from_user`；未登录返回 401。
- 权限判定改为默认拒绝；`rollback` / `delegate` / `cancelTasks` 纳入统一授权，HTTP 路由默认关闭，需显式开启并配置认证（网关鉴权场景可设 `web.allow_anonymous`）。
- SLA 开关真正生效；系统触发标记与 `auto_sla` 由引擎写入，调用方不可伪造。
- 响应默认裁剪敏感字段；守卫表达式启用严格模式，未知键不再恒真。
- 转换确认改为服务端强制二次确认；`confirm=true` 的转换需显式传 `confirmed`。
- 写入纳入事务，乐观锁冲突不再重复写历史或触发事件。

### Fixed
- 修复模型 `$schema` 声明导致工作流不可用、状态二次解码、SLA 幂等字段缺失、通知监听器无法加载等问题。
- 修复任务归属/会签判定、HTTP 路径归属校验失效，以及常驻运行时并发串扰。

## [1.0.0] - 2024-01-01

- Initial v2.0 release

[1.0.0]: https://github.com/hiwiseadmin/wise-workflow/releases/tag/v1.0.0

[1.0.3]: https://github.com/hiwiseadmin/wise-workflow/releases/tag/v1.0.3

[Unreleased]: https://github.com/hiwiseadmin/wise-workflow/compare/v1.0.4...HEAD
[1.0.4]: https://github.com/hiwiseadmin/wise-workflow/releases/tag/v1.0.4
