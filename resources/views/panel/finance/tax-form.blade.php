@use('App\Support\Format')

<x-layouts.panel :title="__('finance.tax_form_page.title')">
    <div class="hm-page-head">
        <p class="hm-eyebrow">{{ $type->label() }}</p>
        <h1 class="hm-h1">{{ __('finance.tax_form_page.title') }}</h1>
        <p class="hm-muted m-0">{{ __('finance.tax_form_page.lead') }}</p>
    </div>

    @if ($current)
        <x-ui.alert tone="success" :title="__('finance.tax_form_page.current')">
            {{ __('finance.tax_form_page.signed_on', ['date' => Format::shortDate($current->signed_at->timezone(config('hova.display_timezone'))), 'expires' => Format::shortDate($current->expires_at)]) }}
            <x-slot:action>
                <x-ui.button :href="route('panel.tax-form.download', $current)" size="s" variant="secondary" icon="download">{{ __('finance.tax_form_page.download') }}</x-ui.button>
            </x-slot:action>
        </x-ui.alert>
    @endif

    @if (! $profileComplete)
        <x-ui.alert tone="warning" :title="__('finance.tax_form_page.profile_missing')">
            <x-slot:action>
                <x-ui.button :href="route('panel.finance.profile')" size="s" variant="primary">{{ __('finance.profile.title') }}</x-ui.button>
            </x-slot:action>
        </x-ui.alert>
    @else
        @php
            $countryOptions = ['' => '—'] + $countries;
            $company = $type->isCompany();
        @endphp

        <section class="hm-card">
            <form method="POST" action="{{ route('panel.tax-form.store') }}" class="hm-card__body" novalidate>
                @csrf

                <fieldset class="hm-fieldset">
                    <legend>{{ __('finance.tax_form_page.section_identity') }}</legend>
                    <div class="hm-form-grid hm-form-grid--2">
                        @if ($company)
                            <x-ui.field name="organization_name" :label="__('finance.tax_form_page.organization_name')" :value="$prefill['organization_name']" required />
                            <x-ui.field name="registration_number" :label="__('finance.tax_form_page.registration_number')" :value="$prefill['registration_number']" mono required />
                            <x-ui.select name="incorporation_country" :label="__('finance.tax_form_page.incorporation_country')" :options="$countryOptions" :selected="$prefill['incorporation_country']" required />
                        @else
                            <x-ui.field name="name" :label="__('finance.tax_form_page.name')" :value="$prefill['name']" autocomplete="name" required />
                            <x-ui.field name="date_of_birth" type="date" :label="__('finance.tax_form_page.date_of_birth')" :value="$prefill['date_of_birth']" required />
                        @endif
                    </div>
                </fieldset>

                <fieldset class="hm-fieldset">
                    <legend>{{ __('finance.tax_form_page.section_address') }}</legend>
                    <x-ui.field name="address" :label="__('finance.tax_form_page.address')" :value="$prefill['address']" required />
                    <div class="hm-form-grid hm-form-grid--2">
                        <x-ui.field name="city" :label="__('finance.tax_form_page.city')" :value="$prefill['city']" required />
                        <x-ui.select name="country" :label="__('finance.tax_form_page.country')" :options="$countryOptions" :selected="$prefill['country']" required />
                    </div>
                </fieldset>

                <fieldset class="hm-fieldset">
                    <legend>{{ __('finance.tax_form_page.section_tax') }}</legend>
                    <div class="hm-form-grid hm-form-grid--2">
                        <x-ui.select name="residence_country" :label="__('finance.tax_form_page.residence_country')" :options="$countryOptions" :selected="$prefill['residence_country']" :help="__('finance.tax_form_page.residence_help')" required />
                        <x-ui.field name="tax_id" :label="__('finance.tax_form_page.tax_id')" :value="$prefill['tax_id']" :help="__('finance.tax_form_page.tax_id_help')" mono required />
                    </div>
                    <x-ui.checkbox name="treaty_claim" value="1">{{ __('finance.tax_form_page.treaty_claim') }}</x-ui.checkbox>
                    <p class="hm-field__help m-0">{{ __('finance.tax_form_page.treaty_help') }}</p>
                </fieldset>

                <fieldset class="hm-fieldset">
                    <legend>{{ __('finance.tax_form_page.section_sign') }}</legend>
                    <div class="hm-form-grid hm-form-grid--2">
                        <x-ui.field name="signed_name" :label="__('finance.tax_form_page.signed_name')" autocomplete="off" required />
                        @if ($company)
                            <x-ui.field name="signer_capacity" :label="__('finance.tax_form_page.signer_capacity')" required />
                        @endif
                    </div>
                    <x-ui.checkbox name="certify" required>{{ __('finance.tax_form_page.certify') }}</x-ui.checkbox>
                    <x-ui.checkbox name="esign" required>{{ __('finance.tax_form_page.esign') }}</x-ui.checkbox>
                </fieldset>

                <div><x-ui.button type="submit" variant="primary" icon="file-pen-line">{{ __('finance.tax_form_page.submit') }}</x-ui.button></div>
            </form>
        </section>
    @endif
</x-layouts.panel>
