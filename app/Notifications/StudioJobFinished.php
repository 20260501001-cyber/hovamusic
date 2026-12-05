<?php

namespace App\Notifications;

use App\Enums\AudioJobStatus;
use App\Models\AudioJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Stüdyo işi bir sonuca ulaştığında: ön izleme hazır, tamamlandı ya da başarısız.
 */
class StudioJobFinished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly AudioJob $job) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->job->status === AudioJobStatus::Failed && $this->job->paid_at !== null ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->body())
            ->action(__('studio.notifications.action'), route('panel.studio.show', $this->job))
            ->salutation(__('notifications.salutation'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'studio_job',
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => route('panel.studio.show', $this->job),
        ];
    }

    private function title(): string
    {
        return __('studio.notifications.'.$this->job->status->value.'.title', ['kind' => $this->job->kind->label()]);
    }

    private function body(): string
    {
        return __('studio.notifications.'.$this->job->status->value.'.body', ['kind' => $this->job->kind->label()]);
    }
}
