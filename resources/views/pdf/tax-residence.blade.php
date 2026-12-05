{{-- Vergi mukimliği beyanı (Hova Network Ltd, Birleşik Krallık). PDF olarak saklanır. --}}
@php
    $isCompany = $form->form_type->isCompany();
    $v = fn (string $key): string => filled($data[$key] ?? null) ? (string) $data[$key] : '—';
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title>Vergi mukimliği beyanı / Tax residence self-certification</title>
<style>
    @page { margin: 28px 34px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: black; line-height: 1.45; }
    h1 { font-size: 15px; margin: 0 0 2px; }
    h2 { font-size: 11px; margin: 14px 0 4px; padding: 3px 6px; background: black; color: white; }
    .muted { color: dimgray; }
    table { width: 100%; border-collapse: collapse; }
    td { border: 1px solid gray; padding: 4px 6px; vertical-align: top; }
    td.label { width: 42%; color: dimgray; }
    .box { border: 1px solid black; padding: 8px; margin-top: 8px; }
    ol { margin: 4px 0 0 16px; padding: 0; }
    li { margin-bottom: 3px; }
</style>
</head>
<body>
    <h1>Vergi mukimliği beyanı / Tax residence self-certification</h1>
    <div class="muted">
        {{ $isCompany ? 'Şirket / Entity' : 'Bireysel / Individual' }}
        · Alıcı / Recipient: Hova Network Ltd (Company no. 17257347, England and Wales)
        · Referans / Reference: {{ $form->ulid }}
    </div>

    <h2>1 — Kimlik / Identification</h2>
    <table>
        @if ($isCompany)
            <tr><td class="label">Şirket unvanı / Legal name of entity</td><td>{{ $v('organization_name') }}</td></tr>
            <tr><td class="label">Sicil numarası / Registration number</td><td>{{ $v('registration_number') }}</td></tr>
            <tr><td class="label">Kuruluş ülkesi / Country of incorporation</td><td>{{ $country($data['incorporation_country'] ?? null) }}</td></tr>
        @else
            <tr><td class="label">Ad soyad / Full name</td><td>{{ $v('name') }}</td></tr>
            <tr><td class="label">Doğum tarihi / Date of birth</td><td>{{ $v('date_of_birth') }}</td></tr>
        @endif
        <tr><td class="label">Daimi adres / Permanent address</td><td>{{ $v('address') }}<br>{{ $v('city') }}<br>{{ $country($data['country'] ?? null) }}</td></tr>
    </table>

    <h2>2 — Vergi mukimliği / Tax residence</h2>
    <table>
        <tr><td class="label">Vergi mukimi olunan ülke / Country of tax residence</td><td>{{ $country($data['residence_country'] ?? null) }}</td></tr>
        <tr><td class="label">Vergi kimlik numarası / Tax identification number</td><td>{{ $v('tax_id') }}</td></tr>
        <tr><td class="label">Çifte vergilendirme anlaşması beyanı / Treaty claim</td><td>{{ filled($data['treaty_claim'] ?? null) ? 'Evet / Yes' : 'Hayır / No' }}</td></tr>
    </table>

    <h2>3 — Beyan / Declaration</h2>
    <div class="box">
        <ol>
            <li>Yukarıdaki bilgilerin doğru ve eksiksiz olduğunu; Hova Network Ltd'den alacağım ödemelerin gerçek hak sahibi olduğumu beyan ederim. / I declare that the information above is true and complete and that I am the beneficial owner of the payments I receive from Hova Network Ltd.</li>
            @if (filled($data['treaty_claim'] ?? null))
                <li>Yukarıda belirttiğim ülkenin vergi mukimi olduğumu ve bu ülke ile Birleşik Krallık arasındaki çifte vergilendirmeyi önleme anlaşmasından yararlanma hakkım bulunduğunu beyan ederim. / I declare that I am resident for tax purposes in the country stated above and entitled to relief under the double taxation agreement between that country and the United Kingdom.</li>
            @endif
            <li>Bilgilerimde değişiklik olursa 30 gün içinde yeni beyan imzalayacağımı kabul ederim. / I will sign a new declaration within 30 days if any of this information changes.</li>
            <li>Kazancımdan doğan vergisel yükümlülüklerin bana ait olduğunu kabul ederim. / I acknowledge that I am responsible for my own tax obligations on these payments.</li>
        </ol>
    </div>

    <h2>4 — İmza / Signature</h2>
    <table>
        <tr><td class="label">Elektronik imza (yazılan ad) / Electronic signature</td><td>{{ $form->signed_name }}</td></tr>
        @if ($isCompany)
            <tr><td class="label">Unvan / Capacity</td><td>{{ $form->signer_capacity ?? '—' }}</td></tr>
        @endif
        <tr><td class="label">Tarih / Date (UTC)</td><td>{{ $form->signed_at?->copy()->utc()->format('Y-m-d H:i') }}</td></tr>
        <tr><td class="label">IP adresi / IP address</td><td>{{ $form->ip_address ?? '—' }}</td></tr>
        <tr><td class="label">Geçerlilik / Valid until</td><td>{{ $form->expires_at?->format('Y-m-d') ?? '—' }}</td></tr>
    </table>
    <p class="muted">Hesap / Account: {{ $user->email }}</p>
</body>
</html>
