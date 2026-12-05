<?php

/*
 * Yayımlanmış içerikte cümle düzeyinde düzeltmeler. Eski cümle hâlâ duruyorsa
 * yenisiyle değiştirilir; panelden değiştirilmiş metne dokunulmaz. Yasal metinlerde
 * değişiklik yeni sürüm olarak yayımlanır.
 */

$withholding = ' Birleşik Krallık mevzuatı gereği gerekli olduğu hâllerde ödemeden gelir vergisi kesintisi (stopaj) yapılır ve Hova Network Ltd tarafından HMRC\'ye ödenir; kesinti oranı Kullanıcının vergi mukimliği beyanına ve varsa çifte vergilendirmeyi önleme anlaşmasına göre belirlenir.';

return [
    // Her yasal metin düzeltmesi ayrı bir sürüm olarak, sırayla uygulanır.
    'legal' => [
        [
            'slug' => 'uyelik-sozlesmesi',
            'note' => 'Vergi formu yerine vergi mukimliği beyanı; stopaj hükmü',
            'replace' => [
                'İlk talepten önce fatura bilgileri, ödeme bilgileri ve vergi formu (W-8BEN veya W-8BEN-E) tamamlanmalıdır. Ödemeler Wise ile gönderilir; transfer ücreti çekilen tutardan düşer.' => 'İlk talepten önce fatura bilgileri, ödeme bilgileri ve vergi mukimliği beyanı tamamlanmalıdır. Ödemeler Wise ile gönderilir; transfer ücreti çekilen tutardan düşer.'.$withholding,
            ],
        ],
        [
            'slug' => 'kvkk-aydinlatma-metni',
            'note' => 'Vergi formu yerine vergi mukimliği beyanı',
            'replace' => [
                '- **Kimlik:** Ad, soyad, sanatçı adı, doğum tarihi (vergi formu için).' => '- **Kimlik:** Ad, soyad, sanatçı adı, doğum tarihi (vergi mukimliği beyanı için).',
                '- **Vergi:** W-8BEN / W-8BEN-E formunda yer alan bilgiler, vergi kimlik numarası, vergi mukimi olunan ülke.' => '- **Vergi:** Vergi mukimliği beyanında yer alan bilgiler: vergi mukimi olunan ülke, vergi kimlik numarası, çifte vergilendirmeyi önleme anlaşması beyanı; ödemelerden yapılan vergi kesintileri.',
                '| Vergi mevzuatına uyum (ABD vergi formları dahil) |' => '| Vergi mevzuatına uyum (Birleşik Krallık gelir vergisi kesintisi ve HMRC bildirimleri dahil) |',
            ],
        ],
        [
            'slug' => 'gizlilik-politikasi',
            'note' => 'Vergi formu yerine vergi mukimliği beyanı',
            'replace' => [
                'banka bilgileri, vergi formu bilgileri,' => 'banka bilgileri, vergi mukimliği beyanı bilgileri,',
                '| Yetkili makamlar | Yasal zorunluluk olduğunda |' => '| Yetkili makamlar (ör. HMRC) | Yasal zorunluluk olduğunda; vergi kesintisi bildirimleri |',
            ],
        ],
        [
            'slug' => 'gizlilik-politikasi',
            'note' => 'Yayın sayfası bildirimleri',
            'replace' => [
                'yüklediğiniz ses kayıtları ve kapak görselleri, destek yazışmaları.' => 'yüklediğiniz ses kayıtları ve kapak görselleri, destek yazışmaları. Yayın sayfalarında "yayınlanınca haber ver" diyen dinleyicilerin e-posta adresi yalnızca o tek bildirim için kullanılır, şifreli saklanır ve bildirim gönderildiğinde silinir.',
            ],
        ],
        [
            'slug' => 'gizlilik-politikasi',
            'note' => 'Stüdyo hizmetleri',
            'replace' => [
                '| Polar | Abonelik ödemelerini almak |' => '| Polar | Abonelik ve stüdyo hizmeti ödemelerini almak |',
                '| Cloudflare | Formları botlardan korumak |' => '| Cloudflare | Formları botlardan korumak |'."\n".'| RoEx Audio | Yalnızca yapay zekâ mastering ya da mix istediğinizde, seçtiğiniz ses dosyalarını işlemek |',
            ],
        ],
        [
            'slug' => 'gizlilik-politikasi',
            'note' => 'Gelir paylaşımı davetleri',
            'replace' => [
                'şifreli saklanır ve bildirim gönderildiğinde silinir.' => 'şifreli saklanır ve bildirim gönderildiğinde silinir. Gelir paylaşımı için davet ettiğiniz kişinin e-posta adresi, daveti iletmek ve onun hesabıyla eşleştirmek için şifreli saklanır.',
            ],
        ],
        [
            'slug' => 'kvkk-aydinlatma-metni',
            'note' => 'Stüdyo hizmetleri',
            'replace' => [
                '- **Altyapı hizmet sağlayıcıları:** Sunucu, e-posta gönderimi (Resend) ve bot koruması (Cloudflare) hizmetleri.' => '- **Altyapı hizmet sağlayıcıları:** Sunucu, e-posta gönderimi (Resend) ve bot koruması (Cloudflare) hizmetleri.'."\n".'- **Ses işleme hizmet sağlayıcısı:** Yalnızca yapay zekâ mastering ya da mix hizmetini talep ettiğinizde, seçtiğiniz ses dosyaları işlenmek üzere RoEx Audio\'ya (Birleşik Krallık) aktarılır.',
            ],
        ],
    ],

    'posts' => [
        'dijital-muzikten-kazanc-nasil-hesaplanir' => [
            'İlk talepten önce fatura bilgilerini, ödeme bilgilerini ve vergi formunu (bireyler için W-8BEN, şirketler için W-8BEN-E) tamamlarsın.' => 'İlk talepten önce fatura bilgilerini, ödeme bilgilerini ve vergi mukimliği beyanını tamamlarsın. Hova Network Ltd Birleşik Krallık\'ta kayıtlı olduğu için bu beyanda hangi ülkenin vergi mukimi olduğunu belirtirsin; Birleşik Krallık mevzuatı gerektirirse ödemeden vergi kesintisi yapılır ve bu kesinti hesap hareketlerinde ayrı satır olarak görünür.',
        ],
    ],

    'faqs' => [
        'Para çekmek için ne gerekir?' => [
            'Çekilebilir bakiyenin en az 20 USD olması, fatura bilgilerin, ödeme bilgilerin ve vergi formunun (W-8BEN ya da W-8BEN-E) tamamlanmış olması gerekir.' => 'Çekilebilir bakiyenin en az 20 USD olması, fatura bilgilerin, ödeme bilgilerin ve vergi mukimliği beyanının tamamlanmış olması gerekir.',
        ],
        'Neden ABD vergi formu istiyorsunuz?' => [
            '__question' => 'Neden vergi mukimliği beyanı istiyorsunuz?',
            'Ödemelerde ABD vergi mevzuatına uyum için bireysel hesaplarda W-8BEN, şirketlerde W-8BEN-E formu gerekir. Form fatura bilgilerinle doldurulur; sen kontrol edip elektronik olarak imzalarsın.' => 'Hova Network Ltd Birleşik Krallık\'ta kayıtlı bir şirket. Ödemeleri doğru yapabilmek için hangi ülkenin vergi mukimi olduğunu ve vergi numaranı bilmemiz gerekir; Birleşik Krallık mevzuatı gerektirirse ödemeden vergi kesintisi yapılır ve Türkiye gibi anlaşmalı ülkelerde indirimli oran uygulanır. Beyan fatura bilgilerinle doldurulur; sen kontrol edip elektronik olarak imzalarsın.',
        ],
    ],
];
