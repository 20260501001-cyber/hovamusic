<?php

namespace App\Http\Requests\Panel;

use App\Domain\Finance\TaxForms;
use App\Enums\TaxFormType;
use App\Support\Locale\Countries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SignTaxFormRequest extends FormRequest
{
    private const COUNTRY_FIELDS = ['residence_country', 'incorporation_country', 'country'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function formType(): TaxFormType
    {
        return app(TaxForms::class)->typeFor($this->user());
    }

    protected function prepareForValidation(): void
    {
        foreach (self::COUNTRY_FIELDS as $field) {
            if ($this->filled($field)) {
                $this->merge([$field => strtoupper((string) $this->input($field))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $countries = Rule::in(Countries::codes());
        $common = [
            'residence_country' => ['required', $countries],
            'tax_id' => ['required', 'string', 'max:40'],
            'address' => ['required', 'string', 'max:300'],
            'city' => ['required', 'string', 'max:160'],
            'country' => ['required', $countries],
            'treaty_claim' => ['nullable', 'boolean'],
            'signed_name' => ['required', 'string', 'max:200'],
            'certify' => ['accepted'],
            'esign' => ['accepted'],
        ];

        if ($this->formType()->isCompany()) {
            return [
                ...$common,
                'organization_name' => ['required', 'string', 'max:200'],
                'registration_number' => ['required', 'string', 'max:60'],
                'incorporation_country' => ['required', $countries],
                'signer_capacity' => ['required', 'string', 'max:120'],
            ];
        }

        return [
            ...$common,
            'name' => ['required', 'string', 'max:200'],
            'date_of_birth' => ['required', 'date', 'before:today'],
        ];
    }

    /**
     * Bireysel beyanda imza, beyandaki adla aynı olmalı.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->formType()->isCompany() || $validator->errors()->hasAny(['name', 'signed_name'])) {
                    return;
                }

                $normalize = fn (?string $value): string => Str::lower((string) preg_replace('/\s+/u', ' ', trim((string) $value)));

                if ($normalize($this->input('signed_name')) !== $normalize($this->input('name'))) {
                    $validator->errors()->add('signed_name', __('finance.tax_form_page.name_mismatch', ['name' => trim((string) $this->input('name'))]));
                }
            },
        ];
    }

    /**
     * Beyana yazılacak alanlar (imza ve onay kutuları hariç).
     *
     * @return array<string, string|null>
     */
    public function formData(): array
    {
        $keys = $this->formType()->isCompany()
            ? ['organization_name', 'registration_number', 'incorporation_country', 'residence_country', 'tax_id', 'address', 'city', 'country']
            : ['name', 'date_of_birth', 'residence_country', 'tax_id', 'address', 'city', 'country'];

        return collect($this->validated())
            ->only($keys)
            ->map(fn ($value): ?string => $value === null || $value === '' ? null : trim((string) $value))
            ->put('treaty_claim', $this->boolean('treaty_claim') ? '1' : null)
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return collect(['name', 'organization_name', 'registration_number', 'incorporation_country', 'residence_country', 'tax_id', 'address', 'city', 'country', 'date_of_birth', 'treaty_claim', 'signed_name', 'signer_capacity', 'certify', 'esign'])
            ->mapWithKeys(fn (string $field): array => [$field => __('finance.tax_form_page.'.$field)])
            ->all();
    }
}
