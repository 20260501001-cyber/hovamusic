<?php

namespace App\Http\Requests\Panel;

use App\Models\Track;
use Illuminate\Foundation\Http\FormRequest;

class StoreTrackSplitRequest extends FormRequest
{
    protected $errorBag = 'split';

    private ?Track $resolvedTrack = null;

    /**
     * Paylaşımı yalnızca yayının sahibi açar.
     */
    public function authorize(): bool
    {
        $track = $this->track();

        return $track !== null && $track->release?->user_id === $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'track' => ['required', 'string', 'size:26'],
            'email' => ['required', 'string', 'email', 'max:191'],
            'share_pct' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email' => __('splits.form.email'),
            'share_pct' => __('splits.form.share'),
        ];
    }

    public function track(): ?Track
    {
        if ($this->resolvedTrack === null && is_string($this->input('track'))) {
            $this->resolvedTrack = Track::query()->where('ulid', $this->input('track'))->with('release')->first();
        }

        return $this->resolvedTrack;
    }
}
