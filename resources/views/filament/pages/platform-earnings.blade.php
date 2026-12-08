@php use App\Support\Format; @endphp
<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-3">
        <label for="platform-year" class="text-sm text-gray-500 dark:text-gray-400">Yıl</label>
        <x-filament::input.wrapper>
            <x-filament::input.select id="platform-year" wire:model.live="year">
                <option value="">Tümü</option>
                @foreach ($years as $option)
                    <option value="{{ $option }}">{{ $option }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['Rapordaki gelir', $total['gross'], 'Onaylanmış raporların USD toplamı'],
            ['Ana dağıtıcı payı', $total['distributor'], 'Believe\'in aldığı'],
            ['Kullanıcı payları', $total['users'], 'Bakiyelere yazılan'],
            ['Platforma kalan', $total['platform'], 'Dağıtıcı ve kullanıcı payları düştükten sonra'],
        ] as [$label, $value, $hint])
            <x-filament::section>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ Format::money($value) }}</p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $hint }}</p>
            </x-filament::section>
        @endforeach
    </div>

    @if (\Brick\Math\BigDecimal::of($total['unmatched'])->isPositive())
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Eşleşmeyen satırlarda dağıtıcı payı sonrası {{ Format::money($total['unmatched']) }} kimseye yazılmadı; bu tutar platforma kalan tutara dahil değil.
        </p>
    @endif

    <x-filament::section heading="Aylara göre (satış ayı)">
        @if ($months === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">Henüz onaylanmış rapor yok.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                        <tr>
                            <th class="py-2 pe-4 font-medium">Ay</th>
                            <th class="py-2 pe-4 text-end font-medium">Rapordaki gelir</th>
                            <th class="py-2 pe-4 text-end font-medium">Ana dağıtıcı</th>
                            <th class="py-2 pe-4 text-end font-medium">Kullanıcılar</th>
                            <th class="py-2 pe-4 text-end font-medium">Eşleşmeyen</th>
                            <th class="py-2 text-end font-medium">Platforma kalan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($months as $row)
                            <tr>
                                <td class="py-2 pe-4">{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $row['month'])->locale('tr')->translatedFormat('F Y') }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ Format::money($row['gross']) }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ Format::money($row['distributor']) }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ Format::money($row['users']) }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ Format::money($row['unmatched']) }}</td>
                                <td class="py-2 text-end font-medium tabular-nums">{{ Format::money($row['platform']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
