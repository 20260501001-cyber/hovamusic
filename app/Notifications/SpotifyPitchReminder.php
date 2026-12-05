<?php

namespace App\Notifications;

use App\Models\Release;
use App\Support\Format;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Yayın tarihine en az 7 gün kala Spotify for Artists'ten editör listelerine
 * öneri (pitch) yapma hatırlatması.
 */
class SpotifyPitchReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Release $release) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replace = $this->replace();

        return (new MailMessage)
            ->subject(__('notifications.pitch.subject', $replace))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.pitch.line', $replace))
            ->line(__('notifications.pitch.steps'))
            ->line(__('notifications.pitch.tip'))
            ->action(__('notifications.pitch.action'), 'https://artists.spotify.com')
            ->salutation(__('notifications.salutation'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'pitch_reminder',
            'title' => __('notifications.pitch.subject', $this->replace()),
            'body' => __('notifications.pitch.line', $this->replace()),
            'url' => route('panel.releases.show', $this->release),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function replace(): array
    {
        return [
            'title' => $this->release->displayTitle(),
            'date' => Format::longDate($this->release->release_date),
            'deadline' => Format::longDate($this->release->release_date?->copy()->subDays(7)),
        ];
    }
}
