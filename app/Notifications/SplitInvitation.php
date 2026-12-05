<?php

namespace App\Notifications;

use App\Models\TrackSplit;
use App\Support\Format;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Gelir paylaşımı daveti: davet edilen e-postaya gider (hesabı olmayabilir).
 */
class SplitInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly TrackSplit $split) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->split->loadMissing(['track.release', 'owner']);
        $params = [
            'owner' => $this->split->owner?->name,
            'track' => $this->split->track?->title,
            'pct' => Format::percent((string) $this->split->share_pct),
        ];

        return (new MailMessage)
            ->subject(__('splits.mail.invite_subject', $params))
            ->greeting(__('notifications.greeting_plain'))
            ->line(__('splits.mail.invite_line', $params))
            ->line(__('splits.mail.invite_account'))
            ->action(__('splits.mail.invite_action'), route('panel.splits.index'))
            ->salutation(__('notifications.salutation'));
    }
}
