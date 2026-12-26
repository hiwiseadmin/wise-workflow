<?php
/**
 * WiseWorkflow 配置文件
 *
 * 通过 config('wise-workflow.xxx') 读取配置项。
 */
return [
    // 缓存配置：数据库工作流定义缓存
    'cache'       => [
        'enabled' => true,
        'ttl'     => 3600,
    ],

    // 通知配置
    'notification' => [
        'enabled'   => false,
        // 通知渠道：内置仅实现 database（站内信）；其它渠道请继承 NotificationListener 实现
        'channel'   => 'database',
        'templates' => [
            'transition' => '工作流 [{workflow}] 状态由 [{from}] 变更为 [{to}]',
            'delegate'   => '工作流 [{workflow}] 已由 [{from_user}] 委托给您处理',
            'sla_alert'  => '工作流 [{workflow}] 在 [{place}] 状态已超时 [{duration}]',
        ],
    ],

    // SLA 超时配置
    'sla'          => [
        // 总开关：false 时 SLA 检查不扫描、不执行任何动作（可用 --force 强制）
        'enabled'         => false,
        // 状态未单独配置 timeout 时使用的默认超时（秒）
        'default_timeout' => 86400,
        // 状态未单独配置 action 时使用的默认动作：notify / auto_reject / escalate
        'default_action'  => 'notify',
    ],

    // 乐观锁配置：开启后 apply 基于版本号 + 自动重试
    'lock'         => [
        'enabled'      => true,
        'max_retries'  => 3,
    ],

    // 版本管理默认策略：strict / migrate / legacy（strict 由引擎强制校验；migrate/legacy 由业务层兼容）
    'version_policy' => 'strict',

    // ───────────────────── Pipeline 管道配置 ─────────────────────

    // 管道工序列表（按执行顺序排列）
    // 支持三种场景管道：default / approval / simple
    'pipelines' => [
        // 默认管道（所有工作流共享，13 步标准流程）
        //
        // OptimisticLockSavePipe 必须排在 RecordHistoryPipe 与 DispatchAfterEventsPipe 之前：
        // 该工序先落库、再执行后续工序，乐观锁冲突会在落库时抛出，
        // 此时尚未写入历史/触发事件，重试不会重复执行副作用。
        'default' => [
            wise\workflow\pipes\FindTransitionPipe::class,
            wise\workflow\pipes\CheckPendingTasksPipe::class,
            wise\workflow\pipes\LoadMarkingPipe::class,
            wise\workflow\pipes\VerifyVersionPipe::class,
            wise\workflow\pipes\DispatchBeforeEventPipe::class,
            wise\workflow\pipes\CheckPermissionPipe::class,
            wise\workflow\pipes\EvaluateGuardsPipe::class,
            wise\workflow\pipes\ValidateFromPlacesPipe::class,
            // 二次确认：转换声明 confirm=true 时要求 context.confirmed === true。
            wise\workflow\pipes\CheckConfirmPipe::class,
            wise\workflow\pipes\TransitionStatePipe::class,
            // 落库必须在副作用工序之前
            wise\workflow\pipes\OptimisticLockSavePipe::class,
            wise\workflow\pipes\RecordHistoryPipe::class,
            wise\workflow\pipes\DispatchAfterEventsPipe::class,
        ],

        // 审批类工作流（null = 继承 default）
        'approval' => null,

        // 精简管道（无并行审批检查、无事件、无权限——适合简单状态机）
        'simple' => [
            wise\workflow\pipes\FindTransitionPipe::class,
            wise\workflow\pipes\LoadMarkingPipe::class,
            wise\workflow\pipes\ValidateFromPlacesPipe::class,
            wise\workflow\pipes\CheckConfirmPipe::class,
            wise\workflow\pipes\TransitionStatePipe::class,
            wise\workflow\pipes\OptimisticLockSavePipe::class,
            wise\workflow\pipes\RecordHistoryPipe::class,
        ],
    ],

    // 命名插槽（供插件注册自定义 Pipe）
    // 插槽名规则：{before|after}_{PipeBaseName}
    // 例：'after_VerifyVersion' = 在 VerifyVersionPipe 之后执行
    'pipe_slots' => [
        'before_LoadMarking'       => [],  // 状态加载前
        'after_VerifyVersion'      => [],  // 版本校验后
        'before_CheckPermission'   => [],  // 权限检查前
        'after_CheckPermission'    => [],  // 权限检查后
        'before_EvaluateGuards'    => [],  // 守卫检查前
        'after_EvaluateGuards'     => [],  // 守卫检查后
        'before_CheckConfirm'      => [],  // 二次确认前
        'after_CheckConfirm'       => [],  // 二次确认后
        'before_TransitionState'   => [],  // 状态转换前
        'after_TransitionState'    => [],  // 状态转换后
        'before_OptimisticLockSave'=> [],  // 保存前
        'after_OptimisticLockSave' => [],  // 保存后
        'before_RecordHistory'     => [],  // 历史记录前
        'after_DispatchAfterEvents'=> [],  // 事件触发后
    ],

    // 权限服务装配策略
    // CheckPermissionPipe 从容器标识 'permission' 取权限服务。
    'permission' => [
        // 未注入权限服务时是否放行。
        //   false（默认）= 拒绝（fail-closed）：没有权限系统就拒绝转换，而不是静默放行。
        //   true          = 放行：仅当你明确决定不要权限系统时设置，风险自负。
        'allow_all' => false,
    ],

    // HTTP 响应字段裁剪
    'response' => [
        // 命中这些键名的字段不会出现在任何成功响应中（递归匹配）。
        // 默认剔除内部策略字段（守卫表达式、SLA 配置）与操作者痕迹（IP/UA）。
        'sensitive_fields' => ['guard_expression', 'sla_config', 'ip', 'user_agent'],

        // true = 完全不裁剪（不推荐）。
        // 如需「管理员可见、普通用户不可见」，请在自己的中间件中按请求覆写本配置。
        'reveal_sensitive_fields' => false,
    ],

    // 并行审批任务配置
    'task' => [
        // 单请求允许的审批人基数上限（去重后），超出抛出异常（HTTP 返回 422）
        'max_assignees' => 50,
    ],

    // 守卫表达式求值策略
    'expression' => [
        // 严格模式：表达式出现无法识别的标识符时直接报错。
        //   true （默认）—— 防止「漏写 context. 前缀导致条件恒为真」这类 fail-open。
        //   false         —— 未识别标识符按 false 处理（仍然 fail-closed，但不报错）。
        'strict' => true,

        // 守卫可读取的 context 顶层键白名单。
        //   null  = 不限制（兼容模式，不推荐）
        //   数组  = 白名单：未列出的键在守卫中解析为 null（条件为假），并记录一条告警日志
        //
        // 业务若在自己的 guard_expression 中读取自定义 context 键（如 amount、department_id），
        // 必须显式加入本列表，否则该守卫会恒假（fail-closed）。
        'allowed_context_keys' => [
            'transition_name',
            'workflow_name',
            'definition_version',
            'auto_sla',
            'operator',
            'subject',
            'user_id',
            'remark',
            'assigned_to',
            'to_user',
            'result',
            'confirmed',
        ],
    ],

    // 会话主体键：SessionPrincipalResolver 与 GuardListener 兼容旧逻辑时读取
    'user_session_key' => 'user.id',

    // ================================================================
    //  Web 路由（配置驱动，由 RouteRegistrar 读取）
    // ================================================================
    'web' => [
        // 总开关：false 时本包不注册任何 HTTP 路由。
        //
        // 本包自带状态变更 HTTP 接口，默认关闭（opt-in）：
        // 需要 HTTP 接口时，请在宿主 config/wise-workflow.php 显式开启并声明认证。
        'enable' => false,
        // 默认路由前缀（分组级 prefix 可覆盖）
        'prefix' => 'api/workflow',
        // 全局默认中间件（所有分组生效）
        'middleware' => [],
        // 显式允许「无认证中间件」的匿名模式（fail-closed 的逃生阀）。
        //   false（默认）—— 分组未声明任何中间件时拒绝注册该路由组，避免匿名暴露状态变更接口。
        //   true          —— 照原样注册并打告警；仅当由上游网关统一鉴权时才开启。
        'allow_anonymous' => false,
        // 分组配置：key 对应 RouteRegistrar::define() 中的 group('key', ...)
        'groups' => [
            'workflow' => [
                'enable'     => true,
                'middleware' => [],
            ],
        ],
    ],
];
