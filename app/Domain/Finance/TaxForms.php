<?php

namespace App\Domain\Finance;

use App\Enums\EntityType;
use App\Enums\TaxFormType;
use App\Models\TaxForm;
use App\Models\User;
use App\Support\Locale\Countries;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Vergi mukimliği beyanı (bireysel ve şirket): profil bilgileriyle doldurulur,
 * kullanıcı adını yazıp beyanı onaylayarak elektronik olarak imzalar; beyan PDF
 * olarak saklanır. Yeni beyan öncekini geçersiz kılar. Beyan, imza yılından sonraki
 * üçüncü takvim yılının sonuna kadar geçerlidir. Mukimlik ülkesi ve anlaşma beyanı
 * para çekmedeki stopaj oranını belirler (bkz. Withholding).
 */
class TaxForms
{
    public const DISK = 'private';

    public function typeFor(User $user): TaxFormType
    {
        return ($user->profile?->entity_type ?? EntityType::Individual)->taxForm();
    }

    /**
     * Profil bilgilerinden ön doldurma.
     *
     * @return array<string, string|null>
     */
    public function prefill(User $user): array
    {
        $profile = $user->profile;

        return [
            'name' => $profile?->legal_name ?? $user->name,
            'organization_name' => $profile?->company_name,
            'registration_number' => null,
            'incorporation_country' => $profile?->country,
            'residence_country' => $profile?->country,
            'tax_id' => $profile?->tax_id,
            'address' => $profile?->address_line,
            'city' => trim(($profile?->city ?? '').' '.($profile?->postal_code ?? '')) ?: null,
            'country' => $profile?->country,
            'date_of_birth' => $profile?->date_of_birth,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  Doğrulanmış form alanları
     */
    public function sign(User $user, TaxFormType $type, array $data, string $signedName, ?string $capacity, Request $request): TaxForm
    {
        $signedAt = now();

        $form = new TaxForm([
            'form_type' => $type,
            'data' => $data,
            'signed_name' => trim($signedName),
            'signer_capacity' => $capacity !== null ? trim($capacity) : null,
            'signed_at' => $signedAt,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'status' => 'valid',
            'expires_at' => $signedAt->copy()->addYears(3)->endOfYear()->toDateString(),
        ]);
        $form->user()->associate($user);

        $pdf = $this->render($form, $user);
        $form->save();

        $path = "tax-forms/{$user->ulid}/{$form->ulid}.pdf";
        Storage::disk(self::DISK)->put($path, $pdf);

        DB::transaction(function () use ($user, $form, $path, $pdf): void {
            $user->taxForms()->whereKeyNot($form->id)->where('status', 'valid')->update(['status' => 'superseded']);
            $form->forceFill(['pdf_path' => $path, 'pdf_sha256' => hash('sha256', $pdf)])->save();
        });

        return $form;
    }

    public function render(TaxForm $form, User $user): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot(resource_path('views/pdf'));

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('pdf.tax-residence', [
            'form' => $form,
            'data' => $form->data,
            'user' => $user,
            'country' => fn (?string $code): string => $code ? Countries::name($code).' ('.$code.')' : '—',
        ])->render(), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
