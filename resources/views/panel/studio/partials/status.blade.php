@php
    $tone = match ($status) {
        \App\Enums\AudioJobStatus::Done => 'success',
        \App\Enums\AudioJobStatus::PreviewReady => 'accent',
        \App\Enums\AudioJobStatus::Failed => 'danger',
        \App\Enums\AudioJobStatus::Draft => 'info',
        default => 'info',
    };
@endphp
<span @class(['hm-badge', 'hm-badge--'.$tone, 'hm-badge--hollow' => $status === \App\Enums\AudioJobStatus::Draft])><span class="hm-badge__dot" aria-hidden="true"></span>{{ $status->label() }}</span>
