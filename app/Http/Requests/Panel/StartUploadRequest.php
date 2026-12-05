<?php

namespace App\Http\Requests\Panel;

use App\Enums\AudioJobStatus;
use App\Models\AudioJob;
use App\Models\Track;
use Illuminate\Foundation\Http\FormRequest;

class StartUploadRequest extends FormRequest
{
    private ?Track $resolvedTrack = null;

    private ?AudioJob $resolvedJob = null;

    /**
     * Parça kullanıcının düzenleyebildiği bir yayına ait olmalı.
     */
    public function authorize(): bool
    {
        if ($this->filled('job')) {
            $job = $this->job();

            return $job !== null && $job->user_id === $this->user()->id && $job->status === AudioJobStatus::Draft;
        }

        $track = $this->track();

        return $track !== null && $this->user()->can('update', $track->release);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'track' => ['required_without:job', 'nullable', 'string', 'size:26'],
            'job' => ['required_without:track', 'nullable', 'string', 'size:26'],
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
            'fingerprint' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * Stüdyo mix işi: kanal (stem) yüklemesi.
     */
    public function job(): ?AudioJob
    {
        if ($this->resolvedJob === null && is_string($this->input('job'))) {
            $this->resolvedJob = AudioJob::query()->where('ulid', $this->input('job'))->first();
        }

        return $this->resolvedJob;
    }

    public function track(): ?Track
    {
        if ($this->resolvedTrack === null && is_string($this->input('track'))) {
            $this->resolvedTrack = Track::query()->with('release')->where('ulid', $this->input('track'))->first();
        }

        return $this->resolvedTrack;
    }
}
