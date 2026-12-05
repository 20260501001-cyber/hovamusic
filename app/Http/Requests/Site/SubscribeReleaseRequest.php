<?php

namespace App\Http\Requests\Site;

use App\Support\Security\Turnstile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SubscribeReleaseRequest extends FormRequest
{
    protected $errorBag = 'subscribe';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:191'],
            'consent' => ['accepted'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! app(Turnstile::class)->verify($this->input('cf-turnstile-response'), $this->ip())) {
                    $validator->errors()->add('turnstile', __('auth.turnstile_failed'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email' => __('site.release_page.email'),
            'consent' => __('site.release_page.consent_attribute'),
        ];
    }
}
