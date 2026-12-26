<x-filament-panels::page>
    <form wire:submit="save" class="grid gap-6">
        <x-filament::section heading="Yayın bilgileri ve kapak">
            @if ($hasCover)
                <p class="mb-4 text-sm text-gray-500 dark:text-gray-400">Kapak yüklü. Yeni dosya seçersen eskisinin yerine geçer.</p>
            @endif
            {{ $this->form }}
        </x-filament::section>

        <x-filament::section heading="Parçalar">
            <div class="grid gap-6">
                @forelse ($trackModels as $track)
                    @php
                        $audio = $track->audio;
                        $status = $audio?->validation_status;
                    @endphp
                    <div class="grid gap-4 rounded-xl border border-gray-200 p-4 dark:border-white/10" wire:key="track-{{ $track->ulid }}">
                        <div class="flex items-center justify-between gap-3">
                            <p class="font-semibold">{{ $track->position }}. parça</p>
                            <x-filament::button color="danger" size="sm" outlined icon="lucide-trash-2" wire:click="removeTrack('{{ $track->ulid }}')" wire:confirm="Bu parça silinsin mi?">Sil</x-filament::button>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2">
                            @foreach ([['title', 'Parça adı'], ['version', 'Versiyon'], ['composers', 'Besteciler (virgülle)'], ['lyricists', 'Söz yazarları (virgülle, enstrümantalse boş)']] as [$field, $label])
                                <label class="grid gap-1 text-sm">
                                    <span class="font-medium">{{ $label }}</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="tracks.{{ $track->ulid }}.{{ $field }}" maxlength="200" />
                                    </x-filament::input.wrapper>
                                </label>
                            @endforeach

                            <label class="grid gap-1 text-sm">
                                <span class="font-medium">Dil</span>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select wire:model="tracks.{{ $track->ulid }}.language">
                                        <option value="">Seç</option>
                                        @foreach ($languages as $code => $name)
                                            <option value="{{ $code }}">{{ $name }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </label>

                            <label class="grid gap-1 text-sm">
                                <span class="font-medium">ISRC</span>
                                <x-filament::input.wrapper :disabled="$track->isrc_source === \App\Enums\IsrcSource::Hova">
                                    <x-filament::input type="text" wire:model="tracks.{{ $track->ulid }}.isrc" maxlength="15" placeholder="Boşsa onayda Hova Music atar" :disabled="$track->isrc_source === \App\Enums\IsrcSource::Hova" />
                                </x-filament::input.wrapper>
                            </label>

                            <label class="flex items-center gap-2 text-sm">
                                <x-filament::input.checkbox wire:model="tracks.{{ $track->ulid }}.explicit" />
                                <span>Açık içerik (explicit)</span>
                            </label>
                        </div>

                        <div class="grid gap-2 text-sm"
                            x-data="hmAudioUploader({ startUrl: @js(route('admin.release-uploads.store')), track: @js($track->ulid), maxBytes: {{ $audioMax }}, messages: @js($uploadMessages) })">
                            <span class="font-medium">Ses dosyası (WAV ya da FLAC, en fazla {{ $audioMaxText }})</span>

                            @if ($audio && $status === $validStatus)
                                <p class="text-success-600 dark:text-success-400">{{ $audio->original_name }} — {{ $audio->audioSummary() }}</p>
                            @elseif ($audio && $status !== null && $status->value === 'pending')
                                <p class="text-gray-500 dark:text-gray-400">{{ $audio->original_name }}: kontrol ediliyor…
                                    <button type="button" class="underline" wire:click="refreshAudio">Yenile</button></p>
                            @elseif ($audio)
                                <p class="text-danger-600 dark:text-danger-400">{{ $audio->original_name }}: dosya kontrolden geçmedi{{ $audio->validation_errors ? ' ('.implode(' ', (array) $audio->validation_errors).')' : '' }}. Yeni dosya yükle.</p>
                            @endif

                            <div x-show="state === 'uploading' || state === 'retrying' || state === 'processing'" x-cloak>
                                <p><span x-text="fileName"></span> — <span x-text="progress + '%'"></span>
                                    <span x-show="state === 'retrying'">(bağlantı koptu, sürdürülüyor)</span>
                                    <span x-show="state === 'processing'">(kontrol ediliyor)</span></p>
                                <div class="h-2 w-full overflow-hidden rounded bg-gray-200 dark:bg-white/10">
                                    <div class="h-2 bg-primary-600" :style="'width: ' + progress + '%'"></div>
                                </div>
                                <button type="button" class="mt-1 underline" x-show="state !== 'processing'" x-on:click="cancel()">Yüklemeyi durdur</button>
                            </div>
                            <p class="text-danger-600 dark:text-danger-400" role="alert" x-show="state === 'error'" x-text="error" x-cloak></p>
                            <input type="file" accept=".wav,.flac,audio/wav,audio/flac" x-show="state === 'idle' || state === 'error'" x-on:change="pick($event.target.files[0]); $event.target.value = ''" class="text-sm">
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">Henüz parça yok.</p>
                @endforelse

                <div>
                    <x-filament::button color="gray" icon="lucide-plus" wire:click="addTrack">Parça ekle</x-filament::button>
                </div>
            </div>
        </x-filament::section>

        @if ($issues !== [])
            <x-filament::section heading="Onay için eksikler">
                <ul class="list-disc space-y-1 ps-5 text-sm text-danger-600 dark:text-danger-400">
                    @foreach ($issues as $issue)
                        <li>{{ $issue }}</li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif

        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" color="gray" icon="lucide-save">Kaydet</x-filament::button>
            <x-filament::button type="button" icon="lucide-check" wire:click="approve" wire:confirm="Yayın kontrol edilip onaylansın mı? Kullanıcıya bildirim gider.">Kaydet ve onayla</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
