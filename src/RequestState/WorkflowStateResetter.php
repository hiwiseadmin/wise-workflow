<?php
declare(strict_types=1);

namespace wise\workflow\RequestState;

use think\App;
use wise\support\contracts\RequestStateResetterInterface;
use wise\workflow\TransitionPipeline;
use wise\workflow\WorkflowEngine;
use wise\workflow\WorkflowRegistry;
use wise\workflow\task\TaskManager;

/**
 * wise-workflow 请求级状态重置器
 *
 * 由 wise-support 的 RequestStateRegistry 在请求边界统一调度：
 * 清理容器内缓存的请求级工作流实例（引擎 / 任务管理器 / 管道），
 * 并失效从数据库装载的临时定义，避免常驻运行时跨请求共享可变状态。
 */
final class WorkflowStateResetter implements RequestStateResetterInterface
{
    public function resetRequestState(): void
    {
        WorkflowRegistry::clearDatabaseDefinitions();

        if (!function_exists('app')) {
            return;
        }
        try {
            $container = app();
        } catch (\Throwable $e) {
            return;
        }
        if (!$container instanceof App) {
            return;
        }

        foreach ([
            TaskManager::class,
            TransitionPipeline::class,
            WorkflowEngine::class,
        ] as $abstract) {
            try {
                $container->delete($abstract);
            } catch (\Throwable $e) {
            }
        }
    }
}
