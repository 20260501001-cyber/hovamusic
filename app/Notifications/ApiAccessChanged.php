<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * API eklentisi açıldı ya da sona erdi.
 */
class ApiAccessChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly bool $active) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = $this->active ? 'activated' : 'ended';

        return (new MailMessage)
            ->subject(__('api.notifications.'.$key.'.title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('api.notifications.'.$key.'.body'))
            ->action(__('api.notifications.action'), route('panel.extras.api'))
            ->salutation(__('notifications.salutation'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $key = $this->active ? 'activated' : 'ended';

        return [
            'kind' => 'api_access',
            'title' => __('api.notifications.'.$key.'.title'),
            'body' => __('api.notifications.'.$key.'.body'),
            'url' => route('panel.extras.api'),
        ];
    }
}
