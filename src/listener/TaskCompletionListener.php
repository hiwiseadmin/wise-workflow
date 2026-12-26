<?php
declare(strict_types=1);

namespace wise\workflow\listener;

use wise\workflow\exception\WorkflowException;
use wise\workflow\Workflow;
use wise\workflow\WorkflowEngine;
use wise\workflow\WorkflowRegistry;
use wise\workflow\event\TaskCompletedEvent;

/**
 * 任务完成监听器（Task Completion Listener）
 *
 * V2: 监听 workflow.task_completed 事件，
 * 将并行审批完成后的状态转换委托给 WorkflowEngine::apply()。
 *
 * 替代了原来 TaskManager → Engine::apply() 的直接调用，
 * 消除了循环依赖。
 *
 * 注册方式：
 * <pre>
 * $engine = new WorkflowEngine($markingStore, $eventService, ...);
 * $listener = new TaskCompletionListener($engine);
 * $eventService->listen('workflow.task_completed', [$listener, 'handle']);
 * </pre>
 *
 * @package wise\workflow
 */
class TaskCompletionListener
{
    /**
     * 工作流引擎
     * @var WorkflowEngine
     */
    protected $engine;

    /**
     * 构造函数
     */
    public function __construct(WorkflowEngine $engine)
    {
        $this->engine = $engine;
    }

    /**
     * 事件处理入口
     *
     * @param array $payload 事件载荷，第一个元素为 TaskCompletedEvent
     * @return void
     */
    public function handle(array $payload): void
    {
        $event = $payload[0] ?? null;

        if (!$event instanceof TaskCompletedEvent) {
            return;
        }

        $workflowName = (string) ($event->workflowName ?? '');
        if ($workflowName === '') {
            $workflowName = (string) ($event->context['workflow_name'] ?? '');
        }
        if ($workflowName === '') {
            $parts = explode(':', $event->subject, 2);
            $workflowName = $parts[0] ?? '';
        }

        if ($workflowName !== '' && !WorkflowRegistry::has($workflowName)) {
            try {
                if (class_exists(\wise\workflow\model\WorkflowDefinition::class)) {
                    WorkflowRegistry::loadFromDatabase();
                }
            } catch (\Throwable $e) {
            }
        }

        if (empty($workflowName) || !WorkflowRegistry::has($workflowName)) {
            throw new WorkflowException("工作流 [{$workflowName}] 未注册");
        }

        $workflow = WorkflowRegistry::get($workflowName);
        $context = $event->context;
        $context['remark'] = $context['remark'] ?? ($context['comment'] ?? '审批完成');
        $context['result'] = $event->result;

        $transitionName = $event->transitionName;
        if ($event->result === 'rejected') {
            $transitionName = $this->resolveRejectTransition($workflow, $transitionName, $context, $event->subject);
        }

        if (!isset($context['confirmed'])) {
            $context['confirmed'] = true;
        }

        $this->engine->apply(
            $workflow,
            $event->subject,
            $transitionName,
            $context
        );
    }

    /**
     * 解析驳回结果应执行的转换
     *
     * 优先级：context.reject_transition > 定义元数据 reject_transition >
     * {transition}_reject / reject_{transition} / reject（存在且可从当前状态进入）>
     * 任意名称含 reject 的可执行转换。
     */
    protected function resolveRejectTransition(
        Workflow $workflow,
        string $originalTransition,
        array $context,
        string $subject
    ): string {
        $candidates = [];
        if (!empty($context['reject_transition'])) {
            $candidates[] = (string) $context['reject_transition'];
        }
        $metaReject = $workflow->getMeta('reject_transition');
        if (is_string($metaReject) && $metaReject !== '') {
            $candidates[] = $metaReject;
        }
        $candidates[] = $originalTransition . '_reject';
        $candidates[] = 'reject_' . $originalTransition;
        $candidates[] = 'reject';

        $transitions = $workflow->getTransitions();
        $marking = [];
        try {
            $marking = $this->engine->getMarking($subject);
        } catch (\Throwable $e) {
            $marking = [];
        }

        $matchesMarking = static function ($transition) use ($marking): bool {
            if (empty($marking)) {
                return true;
            }
            if (!method_exists($transition, 'getFrom')) {
                return false;
            }
            foreach ($transition->getFrom() as $from) {
                if (isset($marking[$from])) {
                    return true;
                }
            }
            return false;
        };

        foreach ($candidates as $candidate) {
            if (isset($transitions[$candidate]) && $matchesMarking($transitions[$candidate])) {
                return $candidate;
            }
        }
        foreach ($transitions as $name => $transition) {
            if (stripos((string) $name, 'reject') !== false && $matchesMarking($transition)) {
                return (string) $name;
            }
        }

        throw new WorkflowException(
            "审批驳回但工作流 [{$workflow->getName()}] 未找到可用的驳回转换，请在 context.reject_transition 或元数据 reject_transition 中指定"
        );
    }
}
