<?php

namespace App\Notifications;

use App\Models\TrackSplit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Yayın sahibine: davet kabul ya da reddedildi.
 */
class SplitAnswered extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly TrackSplit $split, public readonly bool $accepted) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->split->loadMissing(['track', 'recipient']);
        $key = $this->accepted ? 'accepted' : 'declined';
        $params = ['track' => (string) $this->split->track?->title, 'name' => (string) ($this->split->recipient?->name ?? __('splits.someone'))];

        return [
            'kind' => 'split_'.$key,
            'title' => __('splits.notifications.'.$key.'.title', $params),
            'body' => __('splits.notifications.'.$key.'.body', $params),
            'url' => route('panel.splits.index'),
        ];
    }
}
