<?php

use App\Domain\Finance\Withdrawals;
use App\Enums\AdminRole;
use App\Enums\TaxFormType;
use App\Models\Admin;
use App\Models\TaxForm;
use App\Models\User;
use App\Support\Admin\AdminUrls;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    $this->user = User::factory()->create();
    $this->user->profile()->create([
        'entity_type' => 'individual',
        'legal_name' => 'Deniz Yılmaz',
        'country' => 'TR',
        'citizenship' => 'TR',
        'address_line' => 'Test Mah. 1',
        'city' => 'İstanbul',
        'postal_code' => '34000',
        'tax_id' => '12345678901',
        'date_of_birth' => '1990-01-01',
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function residenceData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Deniz Yılmaz',
        'date_of_birth' => '1990-01-01',
        'residence_country' => 'tr',
        'tax_id' => '12345678901',
        'address' => 'Test Mah. 1',
        'city' => 'İstanbul 34000',
        'country' => 'TR',
        'treaty_claim' => '1',
        'signed_name' => '  deniz   yılmaz ',
        'certify' => '1',
        'esign' => '1',
    ], $overrides);
}

it('signs a tax residence declaration, stores the PDF privately and makes it the valid form', function () {
    $this->actingAs($this->user)
        ->post(route('panel.tax-form.store'), residenceData())
        ->assertRedirect(route('panel.tax-form.create'))
        ->assertSessionHasNoErrors();

    $form = TaxForm::query()->sole();

    expect($form->form_type)->toBe(TaxFormType::ResidenceIndividual)
        ->and($form->status)->toBe('valid')
        ->and($form->data['residence_country'])->toBe('TR')
        ->and($form->data['treaty_claim'])->toBe('1')
        ->and($form->ip_address)->not->toBeNull()
        ->and($form->expires_at->toDateString())->toBe(now()->addYears(3)->endOfYear()->toDateString())
        ->and(Storage::disk('private')->get($form->pdf_path))->toStartWith('%PDF')
        ->and(hash('sha256', Storage::disk('private')->get($form->pdf_path)))->toBe($form->pdf_sha256)
        ->and(app(Withdrawals::class)->validTaxForm($this->user)?->is($form))->toBeTrue();
});

it('records a declaration without a treaty claim when the box is left empty', function () {
    $this->actingAs($this->user)->post(route('panel.tax-form.store'), residenceData(['treaty_claim' => null]))->assertSessionHasNoErrors();

    expect(TaxForm::query()->sole()->data['treaty_claim'])->toBeNull();
});

it('asks companies for their registration details', function () {
    $this->user->profile->update(['entity_type' => 'company', 'company_name' => 'Örnek Plak Ltd']);

    $this->actingAs($this->user)
        ->post(route('panel.tax-form.store'), residenceData())
        ->assertSessionHasErrors(['organization_name', 'registration_number', 'incorporation_country', 'signer_capacity']);

    $this->actingAs($this->user)
        ->post(route('panel.tax-form.store'), residenceData([
            'organization_name' => 'Örnek Plak Ltd',
            'registration_number' => '123456',
            'incorporation_country' => 'TR',
            'signer_capacity' => 'Müdür',
            'signed_name' => 'Deniz Yılmaz',
        ]))
        ->assertSessionHasNoErrors();

    expect(TaxForm::query()->sole()->form_type)->toBe(TaxFormType::ResidenceCompany);
});

it('requires the signature to match the name on the declaration', function () {
    $this->actingAs($this->user)
        ->post(route('panel.tax-form.store'), residenceData(['signed_name' => 'Başka Biri']))
        ->assertSessionHasErrors('signed_name');

    $this->actingAs($this->user)
        ->post(route('panel.tax-form.store'), residenceData(['certify' => null]))
        ->assertSessionHasErrors('certify');

    $this->actingAs($this->user)
        ->post(route('panel.tax-form.store'), residenceData(['tax_id' => '']))
        ->assertSessionHasErrors('tax_id');

    expect(TaxForm::query()->count())->toBe(0);
});

it('supersedes the previous declaration when a new one is signed', function () {
    $this->actingAs($this->user)->post(route('panel.tax-form.store'), residenceData());
    $this->actingAs($this->user)->post(route('panel.tax-form.store'), residenceData(['city' => 'Ankara']));

    $forms = TaxForm::query()->orderBy('id')->get();

    expect($forms->pluck('status')->all())->toBe(['superseded', 'valid'])
        ->and(app(Withdrawals::class)->validTaxForm($this->user)?->data['city'])->toBe('Ankara');
});

it('keeps accepting a W-8BEN signed before the change until it expires', function () {
    $legacy = new TaxForm([
        'form_type' => TaxFormType::W8Ben,
        'data' => ['name' => 'Deniz Yılmaz', 'country' => 'TR'],
        'signed_name' => 'Deniz Yılmaz',
        'signed_at' => now()->subYear(),
        'status' => 'valid',
        'expires_at' => now()->addYear()->toDateString(),
    ]);
    $legacy->user()->associate($this->user);
    $legacy->save();

    expect(app(Withdrawals::class)->validTaxForm($this->user)?->is($legacy))->toBeTrue();

    $legacy->update(['expires_at' => now()->subDay()->toDateString()]);

    expect(app(Withdrawals::class)->validTaxForm($this->user))->toBeNull();
});

it('lets only the owner and finance admins download the PDF', function () {
    $this->actingAs($this->user)->post(route('panel.tax-form.store'), residenceData());
    $form = TaxForm::query()->sole();

    $this->actingAs($this->user)
        ->get(route('panel.tax-form.download', $form))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs(User::factory()->create())
        ->get(route('panel.tax-form.download', $form))
        ->assertForbidden();

    $this->actingAs(Admin::factory()->withRole(AdminRole::Finance)->create(), 'admin')
        ->get(AdminUrls::taxForm($form))
        ->assertOk();

    $this->actingAs(Admin::factory()->withRole(AdminRole::ReviewEditor)->create(), 'admin')
        ->get(AdminUrls::taxForm($form))
        ->assertForbidden();
});

it('never exposes sequential ids in tax form links', function () {
    $this->actingAs($this->user)->post(route('panel.tax-form.store'), residenceData());
    $form = TaxForm::query()->sole();

    expect(route('panel.tax-form.download', $form))->toContain($form->ulid);

    $this->actingAs($this->user)->get('/panel/hesap/vergi-formu/'.$form->id.'/pdf')->assertNotFound();
});

it('asks for billing details before a declaration can be signed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('panel.tax-form.store'), residenceData())
        ->assertRedirect(route('panel.finance.profile'));

    expect(TaxForm::query()->count())->toBe(0);
});
