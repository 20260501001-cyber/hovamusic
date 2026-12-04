<?php

use App\Models\Faq;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\Post;
use Database\Seeders\SiteContentSeeder;

it('adds blog posts and first legal versions without touching existing content', function () {
    $kvkk = LegalDocument::query()->where('slug', 'kvkk-aydinlatma-metni')->firstOrFail();
    LegalDocumentVersion::query()->create(['legal_document_id' => $kvkk->id, 'version' => 3, 'body' => 'Panelden girilen metin', 'published_at' => now()->subDay()]);
    Post::query()->create(['locale' => 'tr', 'title' => 'Kendi yazım', 'slug' => 'isrc-ve-upc-nedir', 'body' => 'Benim metnim', 'status' => 'published', 'published_at' => now()->subDay()]);
    $faq = Faq::query()->create(['locale' => 'tr', 'group' => 'Kazanç', 'question' => 'Kazancımı ne zaman görürüm?', 'answer' => 'Süre: [ONAY BEKLİYOR: rapor gecikmesi].', 'is_published' => true, 'show_on_home' => false, 'sort' => 1]);

    $this->seed(SiteContentSeeder::class);
    $this->seed(SiteContentSeeder::class);

    expect(Post::query()->count())->toBe(6)
        ->and(Post::query()->where('slug', 'isrc-ve-upc-nedir')->value('body'))->toBe('Benim metnim')
        ->and($kvkk->versions()->count())->toBe(1)
        ->and($kvkk->versions()->value('body'))->toBe('Panelden girilen metin')
        ->and(LegalDocumentVersion::query()->count())->toBe(LegalDocument::query()->count())
        ->and($faq->fresh()->answer)->not->toContain('ONAY BEKLİYOR');

    $body = LegalDocument::query()->where('slug', 'uyelik-sozlesmesi')->firstOrFail()->currentVersion->body;
    expect($body)->toContain('Hova Network Ltd')->toContain('17257347')->not->toContain('{{');

    $this->get(route('legal.show', 'uyelik-sozlesmesi'))->assertOk()->assertSee('Brayford Square');
    $this->get(route('blog.show', 'muzik-dagitimi-nedir-nasil-calisir'))->assertOk()->assertSee('Dağıtımcı ne yapar?');
    $this->get(route('home'))->assertOk()->assertSee('Yayın öncesi bilmen gerekenler')->assertSee('Hova Network Ltd');
});

it('remembers the chosen theme from the cookie and defaults to dark', function () {
    $this->get(route('home'))->assertSee('data-theme="dark"', false);
    $this->withUnencryptedCookie('hm_theme', 'light')->get(route('home'))->assertSee('data-theme="light"', false);
});
