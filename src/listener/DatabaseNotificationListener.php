<?php
declare(strict_types=1);

namespace wise\workflow\listener;

/**
 * 默认数据库通知监听器
 *
 * 将通知写入 wise-notification 的 user_notifications 表（表不存在时静默跳过）。
 */
class DatabaseNotificationListener extends NotificationListener
{
    /**
     * 供 CLI 等非事件场景直接投递通知（如 SLA 超时通知）
     */
    public function notify(string $message, array $data): void
    {
        $this->sendNotification($message, (string) ($this->config['channel'] ?? 'database'), $data);
    }

    protected function sendNotification(string $message, string $channel, array $data): void
    {
        try {
            $targetUser = $data['target_user'] ?? 0;
            if ($targetUser <= 0) {
                return;
            }

            \think\facade\Db::name('user_notifications')->insert([
                'user_id'     => $targetUser,
                'title'       => $data['workflow'] ?? '工作流通知',
                'content'     => $message,
                'type'        => 'workflow',
                'data'        => json_encode($data, JSON_UNESCAPED_UNICODE),
                'is_read'     => 0,
                'create_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
        }
    }
}
