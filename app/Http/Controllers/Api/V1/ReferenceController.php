<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReleaseType;
use App\Enums\TerritoryMode;
use App\Http\Controllers\Controller;
use App\Models\Genre;
use App\Models\Platform;
use App\Support\Locale\Countries;
use App\Support\Locale\Languages;
use Illuminate\Http\JsonResponse;

/**
 * Yayın alanlarında kullanılan sabit listeler (tür, dil, ülke, mağaza, beyanlar).
 */
class ReferenceController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => [
            'release_types' => array_map(fn (ReleaseType $type): array => ['value' => $type->value, 'label' => $type->label()], ReleaseType::cases()),
            'territory_modes' => array_map(fn (TerritoryMode $mode): string => $mode->value, TerritoryMode::cases()),
            'genres' => Genre::query()->active()->topLevel()->with(['children' => fn ($q) => $q->active()->orderBy('sort')->orderBy('name')])
                ->orderBy('sort')->orderBy('name')->get()
                ->map(fn (Genre $genre): array => [
                    'id' => $genre->id,
                    'name' => $genre->name,
                    'subgenres' => $genre->children->map(fn (Genre $sub): array => ['id' => $sub->id, 'name' => $sub->name])->values()->all(),
                ])->all(),
            'languages' => Languages::codes(),
            'countries' => Countries::codes(),
            'platforms' => Platform::query()->active()->orderBy('name')->get(['id', 'name'])->map(fn (Platform $p): array => ['id' => $p->id, 'name' => $p->name])->all(),
            'declarations' => array_keys((array) config('hova.consents.release')),
        ]]);
    }
}
