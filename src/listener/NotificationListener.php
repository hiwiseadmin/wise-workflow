<?php
declare(strict_types=1);

namespace wise\workflow\listener;

use wise\workflow\Workflow;
use wise\workflow\model\Transition;

/**
 * 通知监听器基类（Notification Listener）
 *
 * 提供工作流事件到通知系统的桥梁
 * 业务层继承此类实现具体的通知发送逻辑
 *
 * 使用方式：
 * 1. 继承此类覆盖 sendNotification() 方法
 * 2. 在事件系统中注册监听：
 *    Event::listen('workflow.*', [$listener, 'handle']);
 * 3. 或调用 NotificationListener::register() 注册默认数据库通知监听器
 *
 * @package wise\workflow
 */
abstract class NotificationListener
{
    /**
     * 通知配置
     * @var array
     */
    protected $config;

    public function __construct()
    {
        $this->config = config('wise-workflow.notification', []);
    }

    /**
     * 事件处理入口
     *
     * @param array $payload 事件载荷
     * @return void
     */
    public function handle(array $payload): void
    {
        if (empty($this->config['enabled'])) {
            return;
        }

        $workflow   = $payload['workflow'] ?? null;
        $transition = $payload['transition'] ?? null;
        $subject    = $payload['subject'] ?? '';
        $context    = $payload['context'] ?? [];
        $eventName  = (string) ($payload['event_name'] ?? '');

        if (!$workflow) {
            return;
        }

        if (isset($payload['from_user']) && !isset($context['from_user'])) {
            $context['from_user'] = $payload['from_user'];
        }
        if (isset($payload['to_user']) && !isset($context['to_user'])) {
            $context['to_user'] = $payload['to_user'];
        }

        if (strpos($eventName, '.delegate') !== false) {
            $this->handleDelegateEvent($eventName, $workflow, $subject, $context);
            return;
        }

        if (strpos($eventName, '.enter.') !== false) {
            $this->handleEnterEvent($eventName, $workflow, $subject, $context);
            return;
        }
        if (strpos($eventName, '.leave.') !== false) {
            $this->handleLeaveEvent($eventName, $workflow, $subject, $context);
            return;
        }
        if (strpos($eventName, '.guard_failed') !== false) {
            $this->handleGuardFailed($eventName, $workflow, $subject, $context);
            return;
        }
        if (strpos($eventName, '.completed') !== false) {
            $this->handleCompleted($eventName, $workflow, $subject, $context);
            return;
        }

        if (!$transition) {
            return;
        }
        $this->handleTransitionEvent($eventName, $workflow, $transition, $subject, $context);
    }

    /**
     * 处理状态转换通知
     */
    protected function handleTransitionEvent(
        string $eventName,
        Workflow $workflow,
        Transition $transition,
        string $subject,
        array $context
    ): void {
        $template = $this->config['templates']['transition'] ??
            '工作流 [{workflow}] 状态由 [{from}] 变更为 [{to}]';

        $fromPlaces = implode(',', $transition->getFrom());
        $toPlaces   = implode(',', $transition->getTo());
        $message    = str_replace(
            ['{workflow}', '{transition}', '{from}', '{to}', '{subject}'],
            [$workflow->getName(), $transition->getName(), $fromPlaces, $toPlaces, $subject],
            $template
        );

        $targetUser = (int) ($context['to_user'] ?? $context['assigned_to'] ?? $context['user_id'] ?? 0);

        $this->sendNotification($message, $this->config['channel'] ?? 'database', [
            'workflow'    => $workflow->getName(),
            'transition'  => $transition->getName(),
            'subject'     => $subject,
            'from'        => $fromPlaces,
            'to'          => $toPlaces,
            'target_user' => $targetUser,
            'context'     => $context,
        ]);
    }

    /**
     * 处理委托通知
     */
    protected function handleDelegateEvent(
        string $eventName,
        Workflow $workflow,
        string $subject,
        array $context
    ): void {
        $template = $this->config['templates']['delegate'] ??
            '工作流 [{workflow}] 已由 [{from_user}] 委托给您处理';

        $message = str_replace(
            ['{workflow}', '{subject}', '{from_user}', '{from_user_id}', '{to_user}'],
            [$workflow->getName(), $subject, $context['from_user'] ?? '', $context['from_user'] ?? '', $context['to_user'] ?? ''],
            $template
        );

        $targetUser = (int) ($context['to_user'] ?? 0);

        $this->sendNotification($message, $this->config['channel'] ?? 'database', [
            'workflow'    => $workflow->getName(),
            'subject'     => $subject,
            'target_user' => $targetUser,
            'context'     => $context,
        ]);
    }

    /**
     * 处理进入状态事件
     */
    protected function handleEnterEvent(
        string $eventName,
        Workflow $workflow,
        string $subject,
        array $context
    ): void {
    }

    /**
     * 处理离开状态事件
     */
    protected function handleLeaveEvent(
        string $eventName,
        Workflow $workflow,
        string $subject,
        array $context
    ): void {
    }

    /**
     * 处理守卫失败
     */
    protected function handleGuardFailed(
        string $eventName,
        Workflow $workflow,
        string $subject,
        array $context
    ): void {
    }

    /**
     * 处理工作流完成
     */
    protected function handleCompleted(
        string $eventName,
        Workflow $workflow,
        string $subject,
        array $context
    ): void {
    }

    /**
     * 发送通知（抽象方法，由子类实现）
     *
     * @param string $message 通知消息
     * @param string $channel 通知渠道（内置仅 database；其它由子类实现）
     * @param array  $data    附加数据
     * @return void
     */
    abstract protected function sendNotification(string $message, string $channel, array $data): void;

    /**
     * 快速注册工作流事件监听（默认使用 DatabaseNotificationListener）
     *
     * @param callable|null $listener 自定义监听器（默认数据库通知监听器）
     * @return void
     */
    public static function register(?callable $listener = null): void
    {
        try {
            if (!class_exists(\think\facade\Event::class)) {
                return;
            }
            $listener = $listener ?? [new DatabaseNotificationListener(), 'handle'];
            \think\facade\Event::listen('workflow.*', $listener);
        } catch (\Throwable $e) {
        }
    }
}

