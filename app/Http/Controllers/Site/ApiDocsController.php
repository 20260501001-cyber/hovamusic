<?php

namespace App\Http\Controllers\Site;

use App\Domain\Media\ChunkedUploads;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\ApiWebhook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

class ApiDocsController extends Controller
{
    public function __invoke(): View
    {
        $markdown = strtr((string) file_get_contents(resource_path('markdown/api-docs.md')), [
            '{{BASE_URL}}' => url('/api/v1'),
            '{{KEY_PREFIX}}' => ApiKey::PREFIX,
            '{{CHUNK_MB}}' => (string) intdiv(ChunkedUploads::MAX_CHUNK_SIZE, 1024 * 1024),
            '{{DISABLE_AFTER}}' => (string) ApiWebhook::DISABLE_AFTER_FAILURES,
        ]);

        return view('site.api-docs', [
            'html' => Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]),
        ]);
    }
}
