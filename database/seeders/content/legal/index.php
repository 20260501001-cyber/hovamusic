<?php

// Yasal metinler: adres (slug) => başlık, onay türü, sıra. Gövdeler <slug>.md dosyalarındadır.
// Adresler ve onay türleri, yasal metin tablosunu oluşturan migration ile aynıdır.
return [
    'kvkk-aydinlatma-metni' => ['title' => 'KVKK Aydınlatma Metni', 'consent_type' => 'kvkk-aydinlatma', 'sort' => 0],
    'acik-riza-metni' => ['title' => 'Açık Rıza Metni', 'consent_type' => 'acik-riza', 'sort' => 1],
    'uyelik-sozlesmesi' => ['title' => 'Üyelik Sözleşmesi', 'consent_type' => 'uyelik-sozlesmesi', 'sort' => 2],
    'gizlilik-politikasi' => ['title' => 'Gizlilik Politikası', 'consent_type' => null, 'sort' => 3],
    'cerez-politikasi' => ['title' => 'Çerez Politikası', 'consent_type' => 'cerez', 'sort' => 4],
    'mesafeli-satis-sozlesmesi' => ['title' => 'Mesafeli Satış Sözleşmesi', 'consent_type' => 'mesafeli-satis', 'sort' => 5],
    'on-bilgilendirme-formu' => ['title' => 'Ön Bilgilendirme Formu', 'consent_type' => 'on-bilgilendirme', 'sort' => 6],
];
