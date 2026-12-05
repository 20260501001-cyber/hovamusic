<?php

namespace App\Models;

use App\Enums\AudioJobKind;
use App\Enums\AudioJobStatus;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stüdyo işi: temel (ffmpeg) ya da yapay zekâ (RoEx) mastering, yapay zekâ mix.
 * Durum ve sonuç dosyaları yalnızca StudioJobs ve ProcessAudioJob ile değişir.
 */
#[Fillable(['track_id', 'kind', 'status', 'musical_style', 'loudness', 'input_media_id'])]
class AudioJob extends Model
{
    use HasPublicUlid;

    protected function casts(): array
    {
        return [
            'kind' => AudioJobKind::class,
            'status' => AudioJobStatus::class,
            'poll_attempts' => 'integer',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * @return BelongsTo<MediaFile, $this>
     */
    public function input(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'input_media_id');
    }

    /**
     * @return BelongsTo<MediaFile, $this>
     */
    public function preview(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'preview_media_id');
    }

    /**
     * @return BelongsTo<MediaFile, $this>
     */
    public function result(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'result_media_id');
    }

    /**
     * @return HasMany<AudioJobStem, $this>
     */
    public function stems(): HasMany
    {
        return $this->hasMany(AudioJobStem::class)->orderBy('position');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
