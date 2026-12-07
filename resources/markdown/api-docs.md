## Genel bakış

Hova Music API'si, yayınlarını kendi sitenden ya da uygulamandan yönetmeni sağlar: sanatçı profili oluşturur, yayın ve parça bilgilerini girer, ses ve kapak yükler, yayını incelemeye gönderir, durumunu ve mağaza linklerini takip eder, kazanç verini çekersin. API ile gönderilen yayınlar, paneldeki gibi Hova Music ekibinin incelemesinden geçer.

- **Temel adres:** `{{BASE_URL}}`
- **Biçim:** İstek ve yanıtlar JSON'dur (`Content-Type: application/json`). Kapak yüklemesi `multipart/form-data`, ses parçaları ham ikili veridir.
- **Kimlikler:** Tüm kayıtlar 26 karakterlik `id` (ULID) ile anılır. Tür, platform gibi sabit listeler sayı kimlik kullanır.
- **Tarihler:** `YYYY-MM-DD`; zaman damgaları ISO 8601.
- **Para:** Tutarlar USD, ondalık metin olarak döner (ör. `"12.5000"`).

## Kimlik doğrulama

API anahtarını **Panel → Ekstra hizmetler → API** sayfasında oluşturursun. Anahtar `{{KEY_PREFIX}}` ile başlar ve yalnızca oluşturulduğu anda gösterilir. Her isteğe ekle:

```
Authorization: Bearer {{KEY_PREFIX}}...
Accept: application/json
```

Anahtarı yalnızca sunucunda sakla; tarayıcıya, mobil uygulamaya ya da herkese açık bir depoya koyma. API eklentin sona ererse anahtarlar `403 api_inactive` döner; yeniden abone olunca aynı anahtarlar çalışır.

## Sınırlar ve hatalar

- Anahtar başına dakikada **120 istek**; ses parçası yükleme (`PATCH /uploads/{id}`) için dakikada **600 istek**. Aşılırsa `429` döner; `Retry-After` başlığındaki süre kadar bekle.
- Hatalar şu biçimdedir:

```json
{ "error": { "code": "not_editable", "message": "Yayın şu an düzenlenemez (durum: İncelemede)." } }
```

- Alan biçimi hataları `422` ile `{"message": "...", "errors": {"alan": ["..."]}}` döner.

| Kod | Anlamı |
|---|---|
| `401 unauthenticated` | Anahtar yok, geçersiz ya da iptal edilmiş |
| `403 api_inactive` | API eklentisi aktif değil |
| `404` | Kayıt yok ya da sana ait değil |
| `409 not_editable` | Yayın incelemede ya da onaylanmış; düzenlenemez |
| `422 submission_failed` | Gönderim için eksik var; `details` alanına bak |

## Yayın yükleme akışı

1. `GET /reference` ile tür, dil, ülke ve mağaza listelerini al.
2. `POST /artists` ile sanatçı profili oluştur (ya da `GET /artists` ile mevcutları listele).
3. `POST /releases` ile yayını oluştur.
4. Her parça için `POST /releases/{id}/tracks`, ardından ses dosyasını yükle.
5. `POST /releases/{id}/cover` ile kapağı yükle.
6. `GET /releases/{id}/validation` ile eksikleri kontrol et.
7. `POST /releases/{id}/submit` ile incelemeye gönder.
8. Durumu webhook ile ya da `GET /releases/{id}` ile takip et.

Taslak alanlar serbestçe kaydedilir; eksiklikler 6. adımda listelenir. Kaydedilemeyen değerler (ör. tanınmayan sanatçı) yanıttaki `warnings` alanında döner.

## Hesap ve başvuru listeleri

### `GET /me`
Hesap bilgisi ve API aboneliğinin durumu.

### `GET /reference`
`release_types`, `territory_modes`, `genres` (alt türleriyle), `languages` (ISO 639-1), `countries` (ISO 3166-1 alpha-2), `platforms` ve gönderimde onaylanması gereken `declarations` anahtarları.

## Sanatçılar

### `GET /artists` · `GET /artists/{id}`

### `POST /artists`

| Alan | Açıklama |
|---|---|
| `name` | Zorunlu, en fazla 150 karakter |
| `spotify` | Spotify sanatçı linki ya da kimliği. Boşsa Spotify'da yeni profil açılır |
| `apple` | Apple Music sanatçı linki ya da kimliği. Boşsa yeni profil açılır |

```bash
curl -X POST {{BASE_URL}}/artists \
  -H "Authorization: Bearer $HOVA_KEY" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"name":"Mavi Gökyüzü","spotify":"https://open.spotify.com/artist/6gK1Uct5FEdaUWRWpU4Cl2"}'
```

## Yayınlar

### `GET /releases`
Sayfalı liste. Parametreler: `status` (ör. `live`), `per_page` (en fazla 100).

### `POST /releases` · `PATCH /releases/{id}`
Yalnızca gönderdiğin alanlar değişir.

| Alan | Açıklama |
|---|---|
| `type` | `single`, `ep`, `album` |
| `title`, `version` | Yayın adı ve versiyon (ör. "Remix") |
| `primary_artists` | Ana sanatçı profil `id` listesi |
| `featuring` | `[{"artist":"<id>"}]` ya da konuk: `[{"name":"...","spotify":"...","apple":"..."}]` |
| `genre_id`, `subgenre_id` | `GET /reference` içinden |
| `language` | ISO 639-1, ör. `tr` |
| `release_date`, `original_release_date` | `YYYY-MM-DD` |
| `p_line`, `c_line` | ℗ ve © satırları |
| `upc` | Varsa; yoksa Hova atar |
| `explicit` | `true` / `false` |
| `platforms` | Mağaza `id` listesi ya da `"all"` (varsayılan: tümü) |
| `territory_mode`, `territories` | `worldwide`, ya da `include`/`exclude` ile ülke kodları |
| `label_name` | Yalnızca plak şirketi hesaplarında |

```bash
curl -X POST {{BASE_URL}}/releases \
  -H "Authorization: Bearer $HOVA_KEY" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"type":"single","title":"Gece","primary_artists":["01J..."],"genre_id":3,"language":"tr","release_date":"2027-01-15","p_line":"Mavi Gökyüzü","c_line":"Mavi Gökyüzü"}'
```

### `GET /releases/{id}`
Tüm alanlar, parçalar, kapak ve ses dosyalarının kontrol durumu, `status`, ret ya da düzeltme talebinde `review_note`, yayındaysa `store_links` ve `public_url`.

Durumlar: `draft`, `in_review`, `needs_changes`, `approved`, `delivered`, `live`, `rejected`, `takedown_requested`, `taken_down`. Yalnızca `draft` ve `needs_changes` durumlarında düzenlenebilir.

### `DELETE /releases/{id}`
Yalnızca taslaklar silinebilir.

### `POST /releases/{id}/cover`
`multipart/form-data`, alan adı `file`; JPG ya da PNG, RGB, 3000×3000 piksel kare, en fazla 20 MB. Kabul edilmezse `422 cover_rejected` ve `details` içinde sebepler döner.

```bash
curl -X POST {{BASE_URL}}/releases/01J.../cover -H "Authorization: Bearer $HOVA_KEY" -H "Accept: application/json" -F "file=@kapak.jpg"
```

### `GET /releases/{id}/validation`
`{"ready": true|false, "errors": {...}}`. `ready` true ise gönderebilirsin.

### `POST /releases/{id}/submit`
Hak beyanlarının her biri, sanatçının kendi beyanı olarak açıkça `true` gönderilmeli (anahtarlar `GET /reference` → `declarations`):

```json
{ "declarations": { "hak-beyani-haklar": true, "hak-beyani-icerik": true, "hak-beyani-bilgiler": true } }
```

Eksik varsa `422 submission_failed` ve `details` içinde alan bazında sebepler döner. Başarılıysa yayın `in_review` olur.

## Parçalar

### `POST /releases/{id}/tracks` · `PATCH /tracks/{id}` · `DELETE /tracks/{id}`

| Alan | Açıklama |
|---|---|
| `title`, `version` | Parça adı ve versiyon |
| `isrc` | Kendi ISRC kodun; boş bırakırsan gönderimde Hova atar |
| `explicit`, `language` | Açık içerik ve dil |
| `preview_start_sec` | Önizleme başlangıcı (saniye) |
| `lyrics` | Şarkı sözleri |
| `featuring` | Yayındaki biçimle aynı |
| `composers`, `lyricists`, `producers` | Ad listesi (ad ve soyad) |
| `position` | Sıra; diğer parçalar kendiliğinden kayar |

## Ses yükleme

Ses dosyası (WAV ya da FLAC) devam ettirilebilir, parçalı yüklemeyle gelir; bağlantı koparsa kaldığın yerden sürdürürsün.

1. Oturum aç: `POST /tracks/{id}/audio` ile `{"name":"gece.wav","size":52428800}`. Yanıtta `upload_url` ve `offset` döner.
2. Dosyayı en fazla **{{CHUNK_MB}} MB**'lık parçalar hâlinde gönder: `PATCH {upload_url}`, başlıkta `Upload-Offset: <şu ana kadar gönderilen bayt>`, gövdede ham veri (`Content-Type: application/octet-stream`).
3. Sunucudaki uzunlukla uyuşmazsa `409 offset_mismatch` ve doğru `offset` döner; oradan devam et.
4. Son parçadan sonra `status` `completed` olur ve dosya kontrol edilir. Sonucu `GET /uploads/{id}` ya da `GET /releases/{id}` içindeki `audio.status` (`pending`, `valid`, `invalid`) ile izle.

```bash
# 1) Oturum
curl -X POST {{BASE_URL}}/tracks/01J.../audio -H "Authorization: Bearer $HOVA_KEY" -H "Accept: application/json" \
  -H "Content-Type: application/json" -d '{"name":"gece.wav","size":52428800}'
# 2) İlk parça (0. bayttan)
curl -X PATCH "<upload_url>" -H "Authorization: Bearer $HOVA_KEY" -H "Accept: application/json" \
  -H "Upload-Offset: 0" -H "Content-Type: application/octet-stream" --data-binary @parca-1.bin
```

## Kazanç ve istatistik

### `GET /earnings/balance`
`available` (çekilebilir), `blocked`, `reserved` (çekim talebinde) bakiyeler.

### `GET /earnings/stats`
Onaylanmış raporlardan dinlenme ve gelir. Parametreler: `from`, `to` (`YYYY-MM`, en fazla 36 ay), `group_by` (`month`, `release`, `track`, `platform`, `country`), `release` (yayın `id`).

```json
{ "data": { "group_by": "platform", "currency": "USD", "rows": [ { "key": "Spotify", "streams": 125000, "revenue": "312.4500" } ] } }
```

## Webhook

**Panel → Ekstra hizmetler → API** sayfasında bir HTTPS adresi tanımlarsan, yayınının durumu her değiştiğinde bu adrese `POST` gönderilir:

```json
{
  "id": "evt_01j...",
  "type": "release.status_changed",
  "created_at": "2027-01-10T12:00:00+00:00",
  "data": { "from": "in_review", "to": "approved", "release": { "id": "01J...", "status": "approved", "...": "..." } }
}
```

Olaylar: `release.status_changed` ve panelden gönderilen test için `ping`.

- 2xx yanıt başarı sayılır. Başarısız gönderim 1 dk, 5 dk, 30 dk, 2 sa ve 6 sa sonra yeniden denenir. Art arda {{DISABLE_AFTER}} başarısız gönderimden sonra webhook kapanır; adresi yeniden kaydedince açılır.
- Aynı olay birden fazla gelebilir; `id` ile tekilleştir.

### İmza doğrulama
Her istekte `Hova-Signature: t=<zaman>,v1=<imza>` başlığı vardır. İmza, `<zaman>.<ham gövde>` metninin webhook sırrınla HMAC-SHA256 özetidir. Zaman 5 dakikadan eskiyse isteği reddet.

```php
$header = $_SERVER['HTTP_HOVA_SIGNATURE'] ?? '';
parse_str(str_replace(',', '&', $header), $parts);
$body = file_get_contents('php://input');
$expected = hash_hmac('sha256', $parts['t'].'.'.$body, getenv('HOVA_WEBHOOK_SECRET'));

if (! hash_equals($expected, $parts['v1'] ?? '') || abs(time() - (int) $parts['t']) > 300) {
    http_response_code(400);
    exit;
}
```

```js
import crypto from 'node:crypto';

function verify(rawBody, header, secret) {
  const parts = Object.fromEntries(header.split(',').map((p) => p.split('=')));
  const expected = crypto.createHmac('sha256', secret).update(`${parts.t}.${rawBody}`).digest('hex');
  const ok = parts.v1 && crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(parts.v1));
  return ok && Math.abs(Date.now() / 1000 - Number(parts.t)) <= 300;
}
```
