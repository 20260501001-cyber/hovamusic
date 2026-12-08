<?php

use App\Domain\Finance\Ledger;
use App\Domain\Finance\ReportApproval;
use App\Domain\Finance\ReportImporter;
use App\Domain\Finance\ReportUnreadable;
use App\Enums\AdminRole;
use App\Enums\LedgerBucket;
use App\Enums\ReleaseStatus;
use App\Enums\ReportImportStatus;
use App\Models\Admin;
use App\Models\Release;
use App\Models\ReportImport;
use App\Models\ReportMapping;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    Notification::fake();

    $this->admin = Admin::factory()->withRole(AdminRole::Finance)->create();
    $this->artist = User::factory()->create();
    planHistory($this->artist, '80.00', '2025-01-01');
    activePlan($this->artist);

    $this->release = Release::factory()->for($this->artist)->complete()->create();
    $this->release->forceFill(['title' => 'Yarımkesikler', 'status' => ReleaseStatus::Live])->save();
});

/**
 * Believe Backstage'in Türkçe CSV biçimi (noktalı virgül, ondalık virgül, GG/AA/YYYY).
 *
 * @param  list<array{0: string, 1: string, 2: string, 3: int}>  $rows  [platform, albüm, net, miktar]
 */
function backstageCsv(array $rows, string $month = '01/10/2026'): string
{
    $lines = ['"Rapor Ayı";"Satış Ayı";Platform;"Plak şirketi";"Albüm adı";"Net Gelir";Miktar;Label_Rate'];

    foreach ($rows as [$platform, $album, $net, $quantity]) {
        $lines[] = "{$month};{$month};\"{$platform}\";\"Hova Music\";\"{$album}\";{$net};{$quantity};90.00";
    }

    $path = tempnam(sys_get_temp_dir(), 'hm-bs-').'.csv';
    file_put_contents($path, implode("\n", $lines)."\n");

    return $path;
}

function uploadBackstage(string $path): ReportImport
{
    return app(ReportImporter::class)
        ->upload($path, 'backstage.csv', ReportMapping::query()->where('is_default', true)->firstOrFail(), 'USD', test()->admin)
        ->refresh();
}

it('reads the Turkish Backstage report and matches rows by album name', function () {
    $import = uploadBackstage(backstageCsv([
        ['YouTube Official Content', 'YARIMKESIKLER', '0,015204192732', 57],
        ['Apple Music', 'Yarımkesikler', '1,500000000000', 28],
        ['Spotify', 'Bilinmeyen Albüm', '2,000000000000', 10],
    ]));

    expect($import->status)->toBe(ReportImportStatus::Preview)
        ->and($import->mapping->name)->toBe('Believe Backstage (Türkçe CSV)')
        ->and($import->periods)->toBe(['2026-10'])
        ->and($import->matched_count)->toBe(2)
        ->and($import->unmatched_count)->toBe(1);

    $line = $import->lines()->where('match_status', 'matched')->orderBy('id')->first();
    expect((string) $line->net_amount)->toBe('0.0152041927')
        ->and($line->quantity)->toBe(57)
        ->and($line->release_id)->toBe($this->release->id)
        ->and($line->match_source)->toBe('album')
        ->and($line->track_id)->toBe($this->release->tracks()->first()->id);
});

it('leaves an album name shared by two releases for manual matching', function () {
    $other = Release::factory()->complete()->create();
    $other->forceFill(['title' => 'Yarımkesikler', 'status' => ReleaseStatus::Delivered])->save();

    $import = uploadBackstage(backstageCsv([['Spotify', 'Yarımkesikler', '1,00', 5]]));

    expect($import->matched_count)->toBe(0)->and($import->unmatched_count)->toBe(1);
});

it('skips rows that an approved report already contained and credits only new ones', function () {
    $october = backstageCsv([
        ['Apple Music', 'Yarımkesikler', '1,000000000000', 28],
        ['Spotify', 'Yarımkesikler', '2,000000000000', 40],
    ]);
    app(ReportApproval::class)->approve(uploadBackstage($october), $this->admin);
    $ledger = app(Ledger::class);
    expect((string) $ledger->balance($this->artist, LedgerBucket::Available))->toBe('2.400000');

    // Aynı satırlar + yeni ay: eski satırlar atlanır, yalnızca kasım işlenir.
    $path = backstageCsv([
        ['Apple Music', 'Yarımkesikler', '1,000000000000', 28],
        ['Spotify', 'Yarımkesikler', '2,000000000000', 40],
    ]);
    file_put_contents($path, implode("\n", array_slice(file(backstageCsv([['Spotify', 'Yarımkesikler', '5,000000000000', 90]], '01/11/2026'), FILE_IGNORE_NEW_LINES), 1))."\n", FILE_APPEND);

    $second = uploadBackstage($path);

    expect($second->lines()->where('match_status', 'duplicate')->count())->toBe(2)
        ->and($second->periods)->toBe(['2026-11'])
        ->and($second->warnings['blocking'])->toBe([])
        ->and($second->totals['duplicates'])->toBe(2);

    app(ReportApproval::class)->approve($second, $this->admin);

    expect((string) $ledger->balance($this->artist, LedgerBucket::Available))->toBe('6.400000');
});

it('still blocks a different report for an already approved month', function () {
    app(ReportApproval::class)->approve(uploadBackstage(backstageCsv([['Spotify', 'Yarımkesikler', '2,00', 40]])), $this->admin);

    $changed = uploadBackstage(backstageCsv([['Spotify', 'Yarımkesikler', '3,00', 41]]));

    expect($changed->warnings['blocking'])->not->toBe([]);
    expect(fn () => app(ReportApproval::class)->approve($changed, $this->admin))->toThrow(ReportUnreadable::class);
});

it('adds nothing when the same report is uploaded again as a new file', function () {
    $rows = [['Spotify', 'Yarımkesikler', '2,00', 40], ['Deezer', 'Yarımkesikler', '1,00', 4]];
    app(ReportApproval::class)->approve(uploadBackstage(backstageCsv($rows)), $this->admin);

    // İçerik aynı, dosya farklı (ör. yeniden indirilmiş): tüm satırlar atlanır.
    $copy = backstageCsv($rows);
    file_put_contents($copy, "\n", FILE_APPEND);
    $again = uploadBackstage($copy);

    expect($again->lines()->where('match_status', 'duplicate')->count())->toBe(2)
        ->and($again->matched_count)->toBe(0)
        ->and($again->warnings['blocking'])->toBe([]);

    app(ReportApproval::class)->approve($again, $this->admin);

    expect((string) app(Ledger::class)->balance($this->artist, LedgerBucket::Available))->toBe('2.400000');
});
