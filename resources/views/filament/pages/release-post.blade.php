<x-filament-panels::page>
    {{ $this->form }}

    @if ($selected === null)
        <x-filament::section>
            <p class="text-sm text-gray-500 dark:text-gray-400">Bir yayın seç; kapağı, adı ve sanatçısıyla paylaşım görseli burada oluşur.</p>
        </x-filament::section>
    @else
        <x-filament::section>
            <div class="grid gap-6 lg:grid-cols-[minmax(0,32rem)_1fr]">
                <img src="{{ $imageUrl }}" alt="{{ $selected->title }} paylaşım görseli" wire:key="{{ $imageUrl }}"
                    class="w-full rounded-lg border border-gray-200 dark:border-white/10" loading="lazy">

                <div class="grid content-start gap-4">
                    <div>
                        <p class="text-lg font-semibold">{{ $selected->title }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $selected->artistLine() }}</p>
                    </div>

                    @unless ($hasCover)
                        <p class="text-sm text-warning-600 dark:text-warning-400">Bu yayının geçerli bir kapağı yok; görselde kapak yerine düz bir alan var.</p>
                    @endunless

                    <div>
                        <x-filament::button tag="a" :href="$downloadUrl" icon="lucide-download">PNG indir</x-filament::button>
                    </div>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Görsel Instagram ölçüsünde PNG olarak iner; doğrudan paylaşabilirsin.</p>
                </div>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
