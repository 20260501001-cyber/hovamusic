<?php

return [
    'title' => 'Gelir paylaşımı',
    'intro' => 'Bir parçanın kazancını prodüktör, söz yazarı ya da featuring sanatçıyla yüzdeyle paylaş. Davet edilen kişinin ücretsiz bir Hova hesabı yeterli; payı her rapor onayında doğrudan onun bakiyesine yazılır ve plan gerekmeden çekilebilir.',
    'someone' => 'Davet edilen kişi',

    'statuses' => [
        'pending' => 'Yanıt bekleniyor',
        'accepted' => 'Aktif',
        'declined' => 'Reddedildi',
        'ended' => 'Bitti',
    ],

    'form' => [
        'title' => 'Gelir paylaşımı',
        'help' => 'Pay, kabul edildikten sonra onaylanan raporlara uygulanır; geçmiş kazançlar değişmez. Davet edilen kişiye e-posta gider.',
        'track' => 'Parça',
        'email' => 'E-posta',
        'share' => 'Pay (%)',
        'submit' => 'Davet gönder',
        'left' => 'Sende kalan: :pct',
    ],

    'index' => [
        'invites_title' => 'Sana gelen davetler',
        'invites_empty' => 'Bekleyen davetin yok.',
        'incoming_title' => 'Aldığın paylar',
        'incoming_empty' => 'Henüz sana ayrılmış bir pay yok.',
        'outgoing_title' => 'Verdiğin paylar',
        'outgoing_empty' => 'Henüz kimseyle paylaşım açmadın. Paylaşımı yayın sayfasından, parça bazında açarsın.',
        'from' => ':name, ":track" parçasının kazancından sana :pct pay ayırmak istiyor.',
        'from_short' => ':name · :release',
        'to' => 'Kime',
        'accept' => 'Kabul et',
        'decline' => 'Reddet',
        'end' => 'Bitir',
        'leave' => 'Paydan çık',
        'end_confirm' => 'Paylaşım bitirilsin mi? Sonraki raporlarda uygulanmaz.',
        'verify_first' => 'Daveti kabul etmek için önce e-posta adresini doğrula.',
    ],

    'flash' => [
        'invited' => 'Davet gönderildi.',
        'accepted' => 'Paylaşımı kabul ettin.',
        'declined' => 'Daveti reddettin.',
        'ended' => 'Paylaşım bitirildi.',
    ],

    'errors' => [
        'self' => 'Kendine pay ayıramazsın.',
        'duplicate' => 'Bu kişi bu parçada zaten davetli.',
        'over' => 'Bu parçada en fazla :left puanlık pay ayırabilirsin.',
        'too_many' => 'Bir parçada en fazla :max paylaşım olabilir.',
        'not_pending' => 'Bu davet artık geçerli değil.',
        'not_active' => 'Bu paylaşım zaten bitmiş.',
        'verify' => 'Daveti kabul etmek için önce e-posta adresini doğrula.',
    ],

    'mail' => [
        'invite_subject' => ':owner seninle gelir paylaşıyor',
        'invite_line' => ':owner, Hova Music\'te dağıtılan ":track" parçasının kazancından sana :pct pay ayırdı.',
        'invite_account' => 'Kabul etmek için bu e-posta adresiyle ücretsiz bir Hova hesabı açman ya da giriş yapman yeterli. Payın, rapor onaylandıkça bakiyene yazılır ve plan gerekmeden çekilebilir.',
        'invite_action' => 'Daveti gör',
    ],

    'notifications' => [
        'accepted' => [
            'title' => 'Paylaşım kabul edildi',
            'body' => ':name, ":track" için paylaşımı kabul etti.',
        ],
        'declined' => [
            'title' => 'Paylaşım reddedildi',
            'body' => ':name, ":track" için paylaşımı reddetti.',
        ],
    ],
];
