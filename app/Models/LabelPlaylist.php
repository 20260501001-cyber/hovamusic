<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hova'nın Spotify hesabındaki, kendiliğinden güncellenen playlist. Tür seçilmezse
 * tüm katalogdan, seçilirse o tür ve alt türlerinden en yeni parçaları içerir.
 */
#[Fillable(['name', 'description', 'genre_id', 'max_tracks', 'max_per_artist', 'auto_cover', 'is_active'])]
class LabelPlaylist extends Model
{
    use HasPublicUlid;

    protected function casts(): array
    {
        return [
            'auto_cover' => 'boolean',
            'is_active' => 'boolean',
            'max_tracks' => 'integer',
            'max_per_artist' => 'integer',
            'synced_at' => 'datetime',
            'cover_updated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Genre, $this>
     */
    public function genre(): BelongsTo
    {
        return $this->belongsTo(Genre::class);
    }

    public function spotifyUrl(): ?string
    {
        return $this->spotify_playlist_id ? 'https://open.spotify.com/playlist/'.$this->spotify_playlist_id : null;
    }
}
