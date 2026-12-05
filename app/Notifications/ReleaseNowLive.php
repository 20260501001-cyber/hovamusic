<?php

namespace App\Notifications;

use App\Models\Release;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Yayın sayfasından "haber ver" diyen dinleyiciye, yayın yayına girdiğinde tek seferlik e-posta.
 */
class ReleaseNowLive extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Release $release) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $release = $this->release->loadMissing('artists');
        $replace = ['title' => $release->displayTitle(), 'artist' => $release->artistLine()];

        return (new MailMessage)
            ->subject(__('notifications.release_page.live.subject', $replace))
            ->greeting(__('notifications.greeting_plain'))
            ->line(__('notifications.release_page.live.line', $replace))
            ->action(__('notifications.release_page.live.action'), route('release-page.show', $release))
            ->line(__('notifications.release_page.live.footer'))
            ->salutation(__('notifications.salutation'));
    }
}
