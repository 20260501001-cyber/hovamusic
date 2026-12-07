<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Api\WebhookDispatcher;
use App\Domain\Billing\BillingUnavailable;
use App\Domain\Billing\PolarClient;
use App\Domain\Users\Impersonation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\SaveApiWebhookRequest;
use App\Http\Requests\Panel\StoreApiKeyRequest;
use App\Models\ApiKey;
use App\Models\ApiWebhook;
use App\Models\ApiWebhookDelivery;
use App\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Ekstra hizmetler: stüdyo ve API eklentisi (abonelik, anahtarlar, webhook).
 */
class ExtrasController extends Controller
{
    public function index(Request $request, Settings $settings): View
    {
        return view('panel.extras.index', [
            'apiActive' => $request->user()->hasApiAccess(),
            'apiPrice' => $this->apiPrice($settings),
        ]);
    }

    public function api(Request $request, Settings $settings): View
    {
        $user = $request->user();

        return view('panel.extras.api', [
            'active' => $user->hasApiAccess(),
            'subscription' => $user->apiSubscriptions()->first(),
            'available' => $this->productId($settings) !== '',
            'price' => $this->apiPrice($settings),
            'portalAvailable' => $user->polarCustomer()->exists(),
            'keys' => $user->apiKeys()->whereNull('revoked_at')->get(),
            'newKey' => session('api_new_key'),
            'webhook' => $user->apiWebhook()->first(),
            'newSecret' => session('api_new_secret'),
            'deliveries' => ApiWebhookDelivery::query()->where('user_id', $user->id)->latest('id')->limit(15)->get(),
            'baseUrl' => url('/api/v1'),
        ]);
    }

    public function subscribe(Request $request, Settings $settings, PolarClient $polar, Impersonation $impersonation): RedirectResponse
    {
        $user = $request->user();
        $product = $this->productId($settings);

        if ($impersonation->active()) {
            return back()->with('flash', __('panel.impersonation.blocked'));
        }

        if ($product === '' || $user->hasApiAccess()) {
            return back();
        }

        try {
            $checkout = $polar->createProductCheckout($product, $user, route('panel.extras.api').'?odeme=1', ['api' => '1', 'user' => $user->ulid]);
        } catch (BillingUnavailable $e) {
            return back()->withErrors(['api' => $e->getMessage()], 'api');
        }

        return redirect()->away($checkout['url']);
    }

    public function storeKey(StoreApiKeyRequest $request, Impersonation $impersonation): RedirectResponse
    {
        if ($impersonation->active()) {
            return back()->with('flash', __('panel.impersonation.blocked'));
        }

        if ($request->user()->apiKeys()->whereNull('revoked_at')->count() >= 10) {
            return back()->withErrors(['name' => __('api.keys.too_many', ['max' => 10])], 'apiKey');
        }

        [, $plain] = ApiKey::issue($request->user(), $request->string('name')->toString());

        return back()->with('api_new_key', $plain);
    }

    public function revokeKey(Request $request, ApiKey $key): RedirectResponse
    {
        abort_unless($key->user_id === $request->user()->id, 404);

        $key->forceFill(['revoked_at' => now()])->save();

        return back()->with('flash', __('api.keys.revoked'));
    }

    public function saveWebhook(SaveApiWebhookRequest $request, Impersonation $impersonation): RedirectResponse
    {
        if ($impersonation->active()) {
            return back()->with('flash', __('panel.impersonation.blocked'));
        }

        $user = $request->user();
        $webhook = $user->apiWebhook()->first() ?? new ApiWebhook;
        $isNew = ! $webhook->exists;

        $webhook->user()->associate($user);
        $webhook->url = $request->string('url')->toString();
        $webhook->forceFill(['is_active' => true, 'consecutive_failures' => 0, 'disabled_at' => null]);

        if ($isNew) {
            $secret = 'whsec_'.Str::random(40);
            $webhook->secret = $secret;
        }

        $webhook->save();

        return back()->with(['flash' => __('api.webhook.saved')] + ($isNew ? ['api_new_secret' => $secret] : []));
    }

    public function rotateSecret(Request $request): RedirectResponse
    {
        $webhook = $request->user()->apiWebhook()->first();
        abort_if($webhook === null, 404);

        $secret = 'whsec_'.Str::random(40);
        $webhook->forceFill(['secret' => $secret])->save();

        return back()->with('api_new_secret', $secret);
    }

    public function deleteWebhook(Request $request): RedirectResponse
    {
        $request->user()->apiWebhook()->delete();

        return back()->with('flash', __('api.webhook.deleted'));
    }

    public function testWebhook(Request $request, WebhookDispatcher $webhooks): RedirectResponse
    {
        abort_if(! $request->user()->apiWebhook()->exists(), 404);

        $webhooks->dispatch($request->user(), 'ping', ['message' => 'Hova Music webhook testi']);

        return back()->with('flash', __('api.webhook.test_sent'));
    }

    private function productId(Settings $settings): string
    {
        return trim((string) $settings->get('api_polar_product_id'));
    }

    private function apiPrice(Settings $settings): ?string
    {
        $price = trim((string) $settings->get('api_price'));

        return $price !== '' ? $price : null;
    }
}
