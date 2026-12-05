<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Yapay zekâ mix için bir kanal (stem): ses dosyası, enstrüman grubu ve öne çıkma ayarı.
 */
#[Fillable(['audio_job_id', 'media_file_id', 'instrument_group', 'presence', 'position'])]
class AudioJobStem extends Model
{
    public const GROUPS = [
        'VOCAL_GROUP', 'BACKING_VOX_GROUP', 'DRUMS_GROUP', 'KICK_GROUP', 'SNARE_GROUP', 'PERCS_GROUP', 'BASS_GROUP',
        'ELECTRONIC_BASS_GROUP', 'E_GUITAR_GROUP', 'ACOUSTIC_GUITAR_GROUP', 'KEYS_GROUP', 'SYNTH_GROUP', 'PADS_GROUP',
        'STRINGS_GROUP', 'BRASS_GROUP', 'FX_GROUP', 'BACKING_TRACK_GROUP', 'UNKNOWN_GROUP',
    ];

    public const PRESENCE = ['LEAD', 'NORMAL', 'BACKGROUND'];

    /**
     * @return BelongsTo<AudioJob, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(AudioJob::class, 'audio_job_id');
    }

    /**
     * @return BelongsTo<MediaFile, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'media_file_id');
    }
}
