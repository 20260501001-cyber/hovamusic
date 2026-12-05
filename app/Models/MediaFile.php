<?php

namespace App\Models;

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Format;
use Database\Factories\MediaFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'kind', 'disk', 'path', 'original_name', 'mime', 'size', 'sha256', 'format', 'width', 'height', 'color_space',
    'codec', 'sample_rate', 'bit_depth', 'channels', 'duration_ms', 'loudness_lufs', 'loudness_range_lu', 'true_peak_dbtp',
    'validation_status', 'validation_errors', 'analyzed_at',
])]
class MediaFile extends Model
{
    /** @use HasFactory<MediaFileFactory> */
    use HasFactory, HasPublicUlid;

    protected $attributes = [
        'validation_status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'validation_status' => MediaStatus::class,
            'validation_errors' => 'array',
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'sample_rate' => 'integer',
            'bit_depth' => 'integer',
            'channels' => 'integer',
            'duration_ms' => 'integer',
            'loudness_lufs' => 'decimal:1',
            'loudness_range_lu' => 'decimal:1',
            'true_peak_dbtp' => 'decimal:1',
            'analyzed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isValid(): bool
    {
        return $this->validation_status === MediaStatus::Valid;
    }

    public function isPending(): bool
    {
        return $this->validation_status === MediaStatus::Pending;
    }

    /**
     * Ses dosyasının ölçülen değerleri: "WAV · 24 bit · 44,1 kHz · stereo · 3:42".
     */
    public function audioSummary(): string
    {
        return collect([
            strtoupper((string) $this->format),
            $this->bit_depth ? $this->bit_depth.' bit' : null,
            $this->sample_rate ? Format::kiloHertz($this->sample_rate) : null,
            $this->channels ? trans_choice('media.audio.channels', $this->channels) : null,
            $this->duration_ms ? Format::duration($this->duration_ms) : null,
        ])->filter()->implode(' · ');
    }

    /**
     * Ses yüksekliği özeti: "-9,8 LUFS · gerçek tepe -0,4 dBTP · aralık 5,2 LU".
     */
    public function loudnessSummary(): ?string
    {
        if ($this->loudness_lufs === null) {
            return null;
        }

        return collect([
            __('media.loudness.integrated', ['value' => self::decimal($this->loudness_lufs)]),
            $this->true_peak_dbtp !== null ? __('media.loudness.true_peak', ['value' => self::decimal($this->true_peak_dbtp)]) : null,
            $this->loudness_range_lu !== null ? __('media.loudness.range', ['value' => self::decimal($this->loudness_range_lu)]) : null,
        ])->filter()->implode(' · ');
    }

    /**
     * Ses kalitesi uyarıları. Yayını engellemez; mağazaların ses yüksekliği
     * dengelemesi (Spotify için yaklaşık -14 LUFS) ve kodlama sonrası bozulma
     * riskine göre öneri verir.
     *
     * @return list<string>
     */
    public function loudnessNotes(): array
    {
        if ($this->loudness_lufs === null) {
            return [];
        }

        $notes = [];
        $lufs = (float) $this->loudness_lufs;
        $peak = $this->true_peak_dbtp !== null ? (float) $this->true_peak_dbtp : null;

        if ($peak !== null && $peak >= 0.0) {
            $notes[] = __('media.loudness.clipping', ['value' => self::decimal($this->true_peak_dbtp)]);
        } elseif ($peak !== null && $peak > -1.0) {
            $notes[] = __('media.loudness.peak_high', ['value' => self::decimal($this->true_peak_dbtp)]);
        }

        if ($lufs > -8.0) {
            $notes[] = __('media.loudness.too_loud', ['value' => self::decimal($this->loudness_lufs)]);
        } elseif ($lufs < -20.0) {
            $notes[] = __('media.loudness.too_quiet', ['value' => self::decimal($this->loudness_lufs)]);
        }

        return $notes;
    }

    private static function decimal(string|int|float $value): string
    {
        return str_replace('.', ',', (string) $value);
    }

    public function absolutePath(): string
    {
        return Storage::disk($this->disk)->path($this->path);
    }

    public function deleteWithFile(): void
    {
        Storage::disk($this->disk)->delete($this->path);
        $this->delete();
    }
}
