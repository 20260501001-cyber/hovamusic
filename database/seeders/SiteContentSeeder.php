<?php

namespace Database\Seeders;

use App\Domain\Legal\LegalDocuments;
use App\Enums\PostStatus;
use App\Models\Faq;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\Post;
use App\Models\PostCategory;
use App\Support\Content\ContentCache;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Herkese açık sitenin başlangıç içeriği: blog yazıları ve yasal metinler.
 * Her çalıştırmada yalnızca eksik olanı ekler:
 *  - Aynı adresli (slug) yazı varsa dokunmaz.
 *  - Yasal metnin hiç sürümü yoksa 1. sürümü yayımlar; admin panelinden girilmiş
 *    bir sürüm varsa dokunmaz.
 *  - SSS'de yalnızca hâlâ "[ONAY BEKLİYOR" yer tutucusu taşıyan cevabı doldurur.
 *  - content/revisions.php'deki cümle düzeltmelerini, eski cümle hâlâ duruyorsa
 *    uygular; yasal metinde bu yeni sürüm olarak yayımlanır.
 * Metinler database/seeders/content altındaki Markdown dosyalarındadır.
 */
class SiteContentSeeder extends Seeder
{
    private const CONTENT = __DIR__.'/content';

    public function run(): void
    {
        $replacements = $this->replacements();

        $this->seedPosts($replacements);
        $this->seedLegal($replacements);
        $this->fillFaqPlaceholders();
        $this->applyRevisions();

        LegalDocuments::forget();
        ContentCache::flush();
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function seedPosts(array $replacements): void
    {
        /** @var list<array{slug: string, title: string, excerpt: string, category: string, days_ago: int}> $posts */
        $posts = require self::CONTENT.'/blog/index.php';
        $categories = [];

        foreach ($posts as $sort => $item) {
            if (Post::query()->where('slug', $item['slug'])->exists()) {
                continue;
            }

            $categories[$item['category']] ??= PostCategory::query()->firstOrCreate(
                ['slug' => str($item['category'])->slug()->toString()],
                ['name' => $item['category'], 'sort' => $sort],
            );

            Post::query()->create([
                'post_category_id' => $categories[$item['category']]->id,
                'locale' => 'tr',
                'title' => $item['title'],
                'slug' => $item['slug'],
                'excerpt' => $item['excerpt'],
                'body' => strtr($this->read("blog/{$item['slug']}.md"), $replacements),
                'author_name' => 'Hova Music Ekibi',
                'status' => PostStatus::Published,
                'published_at' => Carbon::now()->subDays($item['days_ago'])->setTime(10, 0),
                'seo_title' => $item['title'],
                'seo_description' => $item['excerpt'],
            ]);
        }
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function seedLegal(array $replacements): void
    {
        /** @var array<string, array{title: string, consent_type: ?string, sort: int}> $documents */
        $documents = require self::CONTENT.'/legal/index.php';

        foreach ($documents as $slug => $meta) {
            $document = LegalDocument::query()->firstOrCreate(
                ['slug' => $slug],
                ['title' => $meta['title'], 'consent_type' => $meta['consent_type'], 'is_public' => true, 'sort' => $meta['sort']],
            );

            if (LegalDocumentVersion::query()->where('legal_document_id', $document->id)->exists()) {
                continue;
            }

            LegalDocumentVersion::query()->create([
                'legal_document_id' => $document->id,
                'version' => 1,
                'body' => strtr($this->read("legal/{$slug}.md"), $replacements),
                'change_note' => 'İlk sürüm',
                'published_at' => Carbon::now(),
            ]);
        }
    }

    private function fillFaqPlaceholders(): void
    {
        $answers = [
            'ISRC ya da UPC kodum yoksa ne olur?' => 'İkisi için de endişelenmene gerek yok. Parçalarda "ISRC kodum yok" seçeneğini işaretlersen her parçaya kod atanır. UPC alanını boş bırakırsan yayın mağazalara iletilirken yayına bir UPC atanır. Daha önce başka bir dağıtımcıyla yayımladığın bir yayını taşıyorsan eski ISRC ve UPC kodlarını gir; böylece dinlenme sayıların ve çalma listesi yerleşimlerin korunur.',
            'Kazancımı ne zaman görürüm?' => 'Mağazalar satış raporlarını genellikle ilgili ayın bitiminden iki-üç ay sonra gönderir. Rapor bize ulaştığında işlenir ve payın bakiyene yazılır; dökümünü platform, ülke ve parça bazında panelde görürsün.',
        ];

        foreach ($answers as $question => $answer) {
            Faq::query()
                ->where('question', $question)
                ->where('answer', 'like', '%[ONAY BEKLİYOR%')
                ->update(['answer' => $answer]);
        }
    }

    private function applyRevisions(): void
    {
        /** @var array{legal: list<array{slug: string, note: string, replace: array<string, string>}>, posts: array<string, array<string, string>>, faqs: array<string, array<string, string>>} $revisions */
        $revisions = require self::CONTENT.'/revisions.php';

        foreach ($revisions['legal'] as $revision) {
            $document = LegalDocument::query()->where('slug', $revision['slug'])->with('currentVersion')->first();
            $current = $document?->currentVersion;

            if ($current === null) {
                continue;
            }

            $body = self::revise($current->body, $revision['replace']);

            if ($body === $current->body) {
                continue;
            }

            LegalDocumentVersion::query()->create([
                'legal_document_id' => $document->id,
                'version' => (int) LegalDocumentVersion::query()->where('legal_document_id', $document->id)->max('version') + 1,
                'body' => $body,
                'change_note' => $revision['note'],
                'published_at' => Carbon::now(),
            ]);
        }

        foreach ($revisions['posts'] as $slug => $replace) {
            $post = Post::query()->where('slug', $slug)->first();

            if ($post !== null && ($body = self::revise($post->body, $replace)) !== $post->body) {
                $post->update(['body' => $body]);
            }
        }

        foreach ($revisions['faqs'] as $question => $replace) {
            $faq = Faq::query()->where('question', $question)->first();

            if ($faq === null) {
                continue;
            }

            $newQuestion = $replace['__question'] ?? null;
            unset($replace['__question']);
            $answer = self::revise($faq->answer, $replace);

            if ($answer === $faq->answer) {
                continue;
            }

            $faq->answer = $answer;

            if ($newQuestion !== null && ! Faq::query()->where('question', $newQuestion)->exists()) {
                $faq->question = $newQuestion;
            }

            $faq->save();
        }
    }

    /**
     * Eski cümleyi yenisiyle değiştirir; yeni metin zaten varsa (yeni metin eskisini
     * içerse bile) bir daha uygulamaz.
     *
     * @param  array<string, string>  $replace
     */
    private static function revise(string $text, array $replace): string
    {
        foreach ($replace as $old => $new) {
            if (! str_contains($text, $new) && str_contains($text, $old)) {
                $text = str_replace($old, $new, $text);
            }
        }

        return $text;
    }

    /**
     * @return array<string, string>
     */
    private function replacements(): array
    {
        $email = trim((string) app(Settings::class)->get('contact_email'));

        return [
            '{{email}}' => $email !== '' ? $email : (string) config('mail.from.address'),
            '{{site}}' => rtrim((string) config('app.url'), '/'),
            '{{tarih}}' => Carbon::now()->locale('tr')->translatedFormat('j F Y'),
        ];
    }

    private function read(string $path): string
    {
        return trim((string) file_get_contents(self::CONTENT.'/'.$path))."\n";
    }
}
