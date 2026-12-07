<?php

namespace App\Http\Requests\Panel;

use App\Domain\Api\WebhookUrl;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SaveApiWebhookRequest extends FormRequest
{
    protected $errorBag = 'webhook';

    public function authorize(): bool
    {
        return $this->user()->hasApiAccess();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string', 'max:500', 'url:https', function (string $attribute, mixed $value, Closure $fail): void {
                if (! WebhookUrl::isPublic((string) $value)) {
                    $fail(__('api.webhook.private_url'));
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['url' => __('api.webhook.url')];
    }
}
