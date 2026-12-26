<?php
declare(strict_types=1);

namespace wise\workflow\facade;

use think\Facade;
use wise\workflow\Workflow as WorkflowDefinition;
use wise\workflow\WorkflowRegistry;

/**
 * 工作流引擎门面（Workflow Engine Facade）
 *
 * 提供静态调用方式访问 WorkflowEngine；需要工作流对象的方法同时支持传入
 * 工作流名称字符串（自动从 WorkflowRegistry 解析）或 Workflow 对象。
 *
 * @package wise\workflow\facade
 *
 * @method static array  getMarking(string $subject)
 * @method static void   setMarking(string $subject, array $marking, array $context = [])
 * @method static array  getHistory(string $subject, int $limit = 50)
 * @method static void   setPrincipalResolver(?\wise\workflow\contract\PrincipalResolverInterface $resolver)
 * @method static void   setOwnershipService(?\wise\workflow\contract\SubjectOwnershipInterface $ownership)
 * @method static void   checkSubjectAccess(string $subject)
 */
class Workflow extends Facade
{
    protected static function getFacadeClass(): string
    {
        return \wise\workflow\WorkflowEngine::class;
    }

    /**
     * @param WorkflowDefinition|string $workflow
     */
    protected static function resolveWorkflow($workflow): WorkflowDefinition
    {
        if ($workflow instanceof WorkflowDefinition) {
            return $workflow;
        }
        if (is_string($workflow)) {
            if (!WorkflowRegistry::has($workflow)) {
                try {
                    WorkflowRegistry::loadFromDatabase();
                } catch (\Throwable $e) {
                }
            }
            return WorkflowRegistry::get($workflow);
        }
        throw new \InvalidArgumentException('workflow 必须是工作流名称字符串或 Workflow 实例');
    }

    public static function init($workflow, string $subject, array $context = []): void
    {
        static::createFacade()->init(static::resolveWorkflow($workflow), $subject, $context);
    }

    public static function apply($workflow, string $subject, string $transitionName, array $context = [], ?string $systemTrigger = null): array
    {
        return static::createFacade()->apply(static::resolveWorkflow($workflow), $subject, $transitionName, $context, $systemTrigger);
    }

    public static function can($workflow, string $subject, string $transitionName, array $context = []): bool
    {
        return static::createFacade()->can(static::resolveWorkflow($workflow), $subject, $transitionName, $context);
    }

    public static function canAny($workflow, string $subject, array $context = []): array
    {
        return static::createFacade()->canAny(static::resolveWorkflow($workflow), $subject, $context);
    }

    public static function dryRun($workflow, string $subject, string $transitionName, array $context = []): array
    {
        return static::createFacade()->dryRun(static::resolveWorkflow($workflow), $subject, $transitionName, $context);
    }

    public static function rollback($workflow, string $subject, array $context = []): array
    {
        return static::createFacade()->rollback(static::resolveWorkflow($workflow), $subject, $context);
    }

    public static function delegate($workflow, string $subject, int $toUserId, array $context = []): void
    {
        static::createFacade()->delegate(static::resolveWorkflow($workflow), $subject, $toUserId, $context);
    }

    public static function getEnabledTransitions($workflow, string $subject): array
    {
        return static::createFacade()->getEnabledTransitions(static::resolveWorkflow($workflow), $subject);
    }
}
