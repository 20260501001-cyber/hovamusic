#!/usr/bin/env bash
#
# Hova Music — yeni ana sayfa, içerik ve Instagram akışı kurulumu
#
# GitHub'a yüklenen yeni kodu sunucuya alır ve içeriği ekler:
#   1. update.sh: yedek, bakım modu, kod, composer, ön yüz derlemesi, migrate
#   2. Blog yazıları, yasal metinler ve SSS yer tutucuları (yalnızca eksik olanlar)
#   3. Instagram token'ı girildiyse ilk gönderi çekimi
#
# Panel verisine (kullanıcılar, yayınlar, bakiyeler, ayarlar, panelden girilmiş
# yazılar ve yasal metin sürümleri) dokunmaz; veritabanı sıfırlanmaz.
#
# Kullanım (root olarak):
#   sudo bash /var/www/hovamusic/hova-kur.sh

set -Eeuo pipefail

readonly APP_DIR=/var/www/hovamusic
readonly APP_USER=deploy

if [[ -t 1 ]]; then
    C_BLUE=$'\e[1;34m' C_GREEN=$'\e[1;32m' C_YELLOW=$'\e[1;33m' C_RED=$'\e[1;31m' C_OFF=$'\e[0m'
else
    C_BLUE='' C_GREEN='' C_YELLOW='' C_RED='' C_OFF=''
fi

step() { printf '\n%s==> %s%s\n' "$C_BLUE" "$1" "$C_OFF"; }
ok() { printf '    %s✓ %s%s\n' "$C_GREEN" "$*" "$C_OFF"; }
warn() { printf '    %s! %s%s\n' "$C_YELLOW" "$*" "$C_OFF"; }
die() { printf '\n%s✗ %s%s\n' "$C_RED" "$*" "$C_OFF" >&2; exit 1; }

artisan() {
    sudo -u "$APP_USER" -H -- bash -c 'cd "$0" && exec php artisan "$@"' "$APP_DIR" "$@"
}

[[ $EUID -eq 0 ]] || die 'Betiği root olarak çalıştır: sudo bash hova-kur.sh'
[[ -f $APP_DIR/update.sh && -f $APP_DIR/.env ]] || die "$APP_DIR altında kurulu Hova Music bulunamadı."

step 'Kod güncellemesi (update.sh)'
bash "$APP_DIR/update.sh"

[[ -f $APP_DIR/database/seeders/SiteContentSeeder.php ]] \
    || die 'Yeni dosyalar sunucuya gelmedi. Değişikliklerin GitHub deposunda (main dalı) olduğundan emin ol.'

step 'Site içeriği'
artisan db:seed --class=SiteContentSeeder --force
ok 'Blog yazıları, yasal metinler ve SSS yer tutucuları tamamlandı (mevcut içerik korundu)'

step 'Görseller için depolama bağlantısı'
if [[ -e $APP_DIR/public/storage ]]; then
    ok 'public/storage zaten var'
else
    artisan storage:link
    ok 'public/storage bağlantısı oluşturuldu'
fi

step 'Instagram'
if grep -qE '^INSTAGRAM_ACCESS_TOKEN=.+' "$APP_DIR/.env"; then
    if artisan hova:instagram-sync; then
        ok 'Gönderiler çekildi; bundan sonra her saat otomatik güncellenir'
    else
        warn "Gönderiler çekilemedi. Token'ı ve hesabın profesyonel hesap olduğunu kontrol et: $APP_DIR/storage/logs"
    fi
else
    warn "INSTAGRAM_ACCESS_TOKEN tanımlı değil; Instagram bölümü token eklenene kadar görünmez."
    warn "Eklemek için: sudo nano $APP_DIR/.env  →  INSTAGRAM_ACCESS_TOKEN=... satırını yaz"
    warn "Sonra: sudo -u $APP_USER php $APP_DIR/artisan config:cache && sudo -u $APP_USER php $APP_DIR/artisan hova:instagram-sync"
fi

artisan optimize >/dev/null

printf '\n%s==> Kurulum tamamlandı. Siteyi tarayıcıda yenileyerek kontrol et.%s\n\n' "$C_GREEN" "$C_OFF"
