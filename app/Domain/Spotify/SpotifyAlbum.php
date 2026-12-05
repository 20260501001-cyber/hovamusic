<?php

namespace App\Domain\Spotify;

final readonly class SpotifyAlbum
{
    public function __construct(
        public string $id,
        public string $name,
        public string $url,
        public ?string $upc = null,
        public ?string $imageUrl = null,
        public ?string $releaseDate = null,
        public ?string $type = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromApi(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            name: (string) $data['name'],
            url: (string) ($data['external_urls']['spotify'] ?? 'https://open.spotify.com/album/'.$data['id']),
            upc: isset($data['external_ids']['upc']) ? (string) $data['external_ids']['upc'] : null,
            imageUrl: $data['images'][1]['url'] ?? $data['images'][0]['url'] ?? null,
            releaseDate: isset($data['release_date']) ? (string) $data['release_date'] : null,
            type: isset($data['album_type']) ? (string) $data['album_type'] : null,
        );
    }

    /**
     * @return array{id: string, name: string, url: string, image: ?string, year: ?string, type: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'image' => $this->imageUrl,
            'year' => $this->releaseDate !== null ? substr($this->releaseDate, 0, 4) : null,
            'type' => $this->type,
        ];
    }
}
