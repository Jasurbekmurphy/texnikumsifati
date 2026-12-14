#!/usr/bin/env bash
# SIFAT — So'rovnomalar platformasi: serverga o'rnatuvchi (Ubuntu / Debian)
#
#   bash install.sh --tekshir        HECH NARSANI O'ZGARTIRMAYDI: nima qilinishini ko'rsatadi
#   bash install.sh                  o'rnatish (domensiz: http://SERVER_IP:8088)
#   bash install.sh sorovnoma.uz     domen bilan o'rnatish
#   PORT=9000 bash install.sh        boshqa port
#   bash install.sh --ochirish       faqat SIFAT yaratgan sozlama va fayllarni olib tashlaydi (baza saqlanadi)
#
# Xavfsizlik qoidalari:
#  * Faqat /var/www/sifat, /var/lib/sifat va bitta "sifat.conf" sozlama fayli yaratiladi.
#  * Boshqa saytlar, bazalar, papkalar va sozlamalarga TEGILMAYDI. Hech narsa o'chirilmaydi.
#  * Veb-server qayta ishga tushirilmaydi, faqat "reload" qilinadi (ishlayotgan saytlar uzilmaydi).
#  * Port yoki domen band bo'lsa, o'rnatish boshlanmasdan to'xtaydi.
#  * Sozlama tekshiruvdan o'tmasa, o'zgarish avtomatik bekor qilinadi.
set -euo pipefail

MODE=install; DOMAIN=""
for a in "$@"; do
  case "$a" in
    --tekshir|--check) MODE=check ;;
    --ochirish|--uninstall) MODE=uninstall ;;
    -*) echo "Nomaʼlum parametr: $a"; exit 1 ;;
    *) DOMAIN="$a" ;;
  esac
done
PORT="${PORT:-8088}"
APP_DIR="/var/www/sifat"
DATA_DIR="/var/lib/sifat"
ROOT="$(cd "$(dirname "$0")" && pwd)"
SRC="$ROOT/sifat"
MARK="$APP_DIR/.sifat"
HDR="# SIFAT so'rovnomalar platformasi (install.sh yaratgan)"

say()  { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
ok()   { printf '\033[1;32m    ✓ %s\033[0m\n' "$*"; }
info() { printf '    • %s\n' "$*"; }
warn() { printf '\033[1;33m    ! %s\033[0m\n' "$*"; }
die()  { printf '\n\033[1;31mTOʻXTATILDI: %s\033[0m\n    Serverda hech narsa oʻzgartirilmadi.\n' "$*" >&2; exit 1; }
svc()  { if command -v systemctl >/dev/null 2>&1 && systemctl list-units >/dev/null 2>&1; then systemctl "$1" "$2"; else service "$2" "$1"; fi; }
active() { (command -v systemctl >/dev/null 2>&1 && systemctl is-active --quiet "$1" 2>/dev/null) || pgrep -x "$1" >/dev/null 2>&1; }
installed() { dpkg -s "$1" >/dev/null 2>&1; }
ours() { [ -f "$1" ] && head -n1 "$1" | grep -qF "$HDR"; }

[ "$(id -u)" -eq 0 ] || { echo "root sifatida ishga tushiring:  sudo bash install.sh"; exit 1; }
command -v apt-get >/dev/null || die "Bu oʻrnatuvchi Ubuntu/Debian uchun."
[ -f "$SRC/index.html" ] && [ -f "$SRC/api.php" ] || die "sifat/ papkasi topilmadi. install.sh ni loyiha papkasi ichida ishga tushiring."
if [ -n "$DOMAIN" ] && ! [[ "$DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]]; then die "Domen nomi notoʻgʻri: $DOMAIN"; fi
[[ "$PORT" =~ ^[0-9]+$ ]] || die "PORT raqam boʻlishi kerak"

# ---------- Veb-serverni aniqlash ----------
WEB=""; NEW_WEB=0
if active nginx; then WEB=nginx
elif active apache2; then WEB=apache
elif [ -d /etc/nginx ]; then WEB=nginx
elif [ -d /etc/apache2 ]; then WEB=apache
else WEB=nginx; NEW_WEB=1; fi

if [ "$WEB" = nginx ]; then
  if [ -d /etc/nginx/sites-available ] && grep -qs "sites-enabled" /etc/nginx/nginx.conf; then
    CONF=/etc/nginx/sites-available/sifat.conf; LINK=/etc/nginx/sites-enabled/sifat.conf
  else CONF=/etc/nginx/conf.d/sifat.conf; LINK=""; fi
  [ "$NEW_WEB" = 1 ] && { CONF=/etc/nginx/sites-available/sifat.conf; LINK=/etc/nginx/sites-enabled/sifat.conf; }
else
  CONF=/etc/apache2/sites-available/sifat.conf; LINK=/etc/apache2/sites-enabled/sifat.conf
fi

reload_web() {
  if [ "$WEB" = nginx ]; then if active nginx; then svc reload nginx; else svc start nginx; fi
  else if active apache2; then svc reload apache2; else svc start apache2; fi; fi
}

# ---------- O'chirish rejimi ----------
if [ "$MODE" = uninstall ]; then
  say "SIFAT olib tashlanmoqda (faqat oʻzi yaratganlari)"
  if ours "$CONF"; then
    [ -n "$LINK" ] && rm -f "$LINK"; rm -f "$CONF"; ok "Sozlama olib tashlandi: $CONF"
    if [ "$WEB" = nginx ]; then nginx -t >/dev/null 2>&1 && reload_web; else apachectl configtest >/dev/null 2>&1 && reload_web; fi
  else info "SIFAT sozlamasi topilmadi"; fi
  if [ -f "$MARK" ]; then rm -rf "$APP_DIR"; ok "$APP_DIR olib tashlandi"; fi
  info "Maʼlumotlar bazasi saqlab qolindi: $DATA_DIR (kerak boʻlmasa qoʻlda oʻchirasiz)"
  exit 0
fi

# ---------- Oldindan tekshiruv (hech narsa o'zgarmaydi) ----------
say "Oldindan tekshiruv — serverda hali hech narsa oʻzgarmadi"
UPGRADE=0; { [ -f "$MARK" ] || grep -qs "SIFAT — So.rovnomalar platformasi" "$APP_DIR/config.php"; } && UPGRADE=1
if [ -d "$APP_DIR" ] && [ "$UPGRADE" = 0 ] && [ -n "$(ls -A "$APP_DIR" 2>/dev/null)" ]; then
  die "$APP_DIR papkasi mavjud va unda boshqa fayllar bor. Uni SIFAT yaratmagan, shuning uchun tegilmaydi."
fi
if [ -d "$DATA_DIR" ] && [ ! -f "$DATA_DIR/sifat.sqlite" ] && [ ! -f "$DATA_DIR/seed.json" ] && [ -n "$(ls -A "$DATA_DIR" 2>/dev/null)" ]; then
  die "$DATA_DIR papkasi boshqa maqsadda ishlatilmoqda. Tegilmaydi."
fi
if [ -e "$CONF" ] && ! ours "$CONF"; then die "$CONF fayli mavjud va uni SIFAT yaratmagan. Tegilmaydi."; fi

# Certbot HTTPS qo'shgan sozlamani qayta yozmaymiz (aks holda HTTPS o'chib qoladi)
KEEP_CONF=0
if ours "$CONF" && grep -qE '^[[:space:]]*ssl_certificate[[:space:]]' "$CONF"; then
  OLDNAME="$(grep -m1 -E '^[[:space:]]*server_name[[:space:]]' "$CONF" | sed -E 's/^[[:space:]]*server_name[[:space:]]+//; s/;.*//; s/[[:space:]].*//')"
  if [ -z "$DOMAIN" ] || [ "$DOMAIN" = "$OLDNAME" ]; then KEEP_CONF=1; DOMAIN="$OLDNAME"; LISTEN=80; fi
fi
if [ -n "$DOMAIN" ]; then LISTEN=80; else LISTEN="$PORT"; fi
if command -v ss >/dev/null; then
  HOLDER="$(ss -ltnpH "sport = :$LISTEN" 2>/dev/null | grep -o 'users:(("[^"]*' | head -n1 | sed 's/users:(("//' || true)"
  WEBPROC=$([ "$WEB" = nginx ] && echo nginx || echo apache2)
  if [ -n "$HOLDER" ] && [ "$HOLDER" != "$WEBPROC" ]; then
    die "$LISTEN-port «$HOLDER» dasturi tomonidan band. Boshqa port tanlang:  PORT=9000 bash install.sh"
  fi
fi
if [ -z "$DOMAIN" ]; then
  if [ "$WEB" = nginx ]; then USERS="$(grep -rlsE "(^|[{;[:space:]])listen[[:space:]]+([^;]*:)?$LISTEN([[:space:];]|\$)" /etc/nginx 2>/dev/null | grep -v "/sifat.conf$" || true)"
  else USERS="$(grep -rlsE "<VirtualHost[^>]*:$LISTEN>" /etc/apache2 2>/dev/null | grep -v "/sifat.conf$" || true)"; fi
  [ -z "$USERS" ] || die "$LISTEN-portni boshqa saytingiz ishlatyapti ($USERS). Boshqa port tanlang:  PORT=9000 bash install.sh"
fi
if [ -n "$DOMAIN" ]; then
  CLASH="$(grep -rlsE "(server_name|ServerName|ServerAlias)[^;#]*[[:space:]]${DOMAIN//./\\.}([[:space:];]|\$)" /etc/nginx /etc/apache2 2>/dev/null | grep -v "/sifat.conf$" || true)"
  [ -z "$CLASH" ] || die "$DOMAIN domeni boshqa sozlamada ishlatilmoqda: $CLASH"
fi

PKGS=""
if [ "$WEB" = nginx ]; then NEED="nginx php-fpm php-sqlite3 php-mbstring"; else NEED="php-fpm php-sqlite3 php-mbstring"; fi
for p in $NEED; do installed "$p" || PKGS="$PKGS $p"; done

ok "Veb-server: $WEB$([ "$NEW_WEB" = 1 ] && echo ' (topilmadi — oʻrnatiladi)')"
ok "Port: $LISTEN$([ -n "$DOMAIN" ] && echo " (domen: $DOMAIN)")$([ "$KEEP_CONF" = 1 ] && echo " — HTTPS sozlamasi saqlanadi") — boʻsh yoki mos"
info "Rejim: $([ "$UPGRADE" = 1 ] && echo 'YANGILASH (baza, parol va javoblar saqlanadi)' || echo 'yangi oʻrnatish')"
info "Oʻrnatiladigan paketlar:${PKGS:- yoʻq, hammasi bor}"
info "Yaratiladigan / yangilanadigan narsalar:"
info "   $APP_DIR      (sayt fayllari)"
info "   $DATA_DIR      (SIFAT bazasi)"
info "   $CONF"
info "Boshqa hech narsaga tegilmaydi; veb-server faqat reload qilinadi."
if [ "$MODE" = check ]; then printf '\n\033[1;32mTekshiruv tugadi. Oʻrnatish uchun:  bash install.sh %s\033[0m\n' "$DOMAIN"; exit 0; fi

# ---------- O'rnatish ----------
say "Kerakli paketlar"
export DEBIAN_FRONTEND=noninteractive
if [ -n "$PKGS" ]; then
  apt-get update -qq
  # shellcheck disable=SC2086
  apt-get install -y -qq --no-upgrade $PKGS >/dev/null
  ok "Oʻrnatildi:$PKGS"
else ok "Hammasi oldindan bor"; fi

# PHP-FPM: pdo_sqlite o'rnatilgan versiyani tanlaymiz
SOCK=""; FPMV=""
for s in $(ls -r /run/php/php*-fpm.sock 2>/dev/null); do
  v="$(basename "$s" | sed -E 's/php([0-9.]+)-fpm.sock/\1/')"
  if ls /etc/php/"$v"/mods-available/pdo_sqlite.ini >/dev/null 2>&1; then SOCK="$s"; FPMV="$v"; break; fi
done
if [ -z "$SOCK" ]; then
  FPMV="$(ls /etc/php | sort -V | tail -n1)"; SOCK="/run/php/php${FPMV}-fpm.sock"
  if active "php${FPMV}-fpm"; then svc reload "php${FPMV}-fpm"; else svc start "php${FPMV}-fpm"; fi
  sleep 1
fi
svc enable "php${FPMV}-fpm" >/dev/null 2>&1 || true
if ! pgrep -f "php-fpm: master process \(/etc/php/$FPMV/" >/dev/null 2>&1; then
  svc start "php${FPMV}-fpm" >/dev/null 2>&1 || true; sleep 1
fi
pgrep -f "php-fpm: master process \(/etc/php/$FPMV/" >/dev/null 2>&1 && [ -S "$SOCK" ] || die "PHP-FPM $FPMV ishga tushmadi. Tekshiring:  systemctl status php${FPMV}-fpm"
ok "PHP-FPM $FPMV (+ SQLite)"

say "Sayt fayllari"
mkdir -p "$APP_DIR" "$DATA_DIR"
install -m 644 "$SRC/index.html" "$APP_DIR/index.html"
install -m 644 "$SRC/api.php" "$APP_DIR/api.php"
PASS=""
if [ ! -f "$APP_DIR/config.php" ]; then
  PASS="$(tr -dc 'A-HJ-NP-Za-km-z2-9' </dev/urandom | head -c 12 || true)"
  sed -e "s|define('ADMIN_PAROL', '[^']*');|define('ADMIN_PAROL', '$PASS');|" \
      -e "s|define('DB_PATH', .*);|define('DB_PATH', '$DATA_DIR/sifat.sqlite');|" \
      "$SRC/config.php" > "$APP_DIR/config.php"
fi
date '+%F %T' > "$MARK"
NEWDB=0
if [ ! -f "$DATA_DIR/sifat.sqlite" ]; then
  NEWDB=1
  if [ -f "$SRC/data/sifat.sqlite" ]; then install -m 640 "$SRC/data/sifat.sqlite" "$DATA_DIR/sifat.sqlite"; ok "Baza sifat/data/sifat.sqlite faylidan olindi"
  else install -m 640 "$ROOT/seed/sorovnomalar.json" "$DATA_DIR/seed.json"; ok "Yangi baza: «Bitiruvchilarning kelajak rejalari» soʻrovnomasi tayyor"; fi
else
  BK="$DATA_DIR/zaxira-$(date +%Y%m%d-%H%M%S).sqlite"
  php -r '$d=new PDO("sqlite:".$argv[1]); $d->exec("VACUUM INTO ".$d->quote($argv[2]));' "$DATA_DIR/sifat.sqlite" "$BK" 2>/dev/null || cp -a "$DATA_DIR/sifat.sqlite" "$BK"
  ok "Mavjud baza saqlandi, zaxira nusxa: $BK"
fi
if [ -n "$PASS" ] && [ "$NEWDB" = 0 ] && php -r '$d=new PDO("sqlite:".$argv[1]); exit($d->query("SELECT COUNT(*) FROM sozlamalar WHERE k=\x27admin_hash\x27")->fetchColumn() ? 0 : 1);' "$DATA_DIR/sifat.sqlite" 2>/dev/null; then
  PASS="OLD"
fi
chown root:www-data "$APP_DIR"/*.php "$APP_DIR/index.html"; chmod 640 "$APP_DIR/config.php"
chown -R www-data:www-data "$DATA_DIR"; chmod 750 "$DATA_DIR"; chmod 640 "$DATA_DIR"/*.sqlite 2>/dev/null || true
ok "$APP_DIR va $DATA_DIR"

say "$WEB sozlamasi"
if [ -n "$DOMAIN" ]; then NAME="$DOMAIN"; else NAME="_"; fi
WWW=""; if [ -n "$DOMAIN" ] && [ "$(echo "$DOMAIN" | tr -cd '.' | wc -c)" = 1 ]; then WWW="www.$DOMAIN"; NAME="$DOMAIN $WWW"; fi
if [ "$KEEP_CONF" = 1 ]; then
  WWW=""; REDIR=0
  ok "HTTPS sozlamasi (Certbot) saqlab qolindi: $CONF"
else
BACKUP_CONF=""; [ -f "$CONF" ] && { BACKUP_CONF="$(mktemp)"; cp "$CONF" "$BACKUP_CONF"; }
REDIR=0
if [ -n "$DOMAIN" ] && [ "$WEB" = nginx ]; then
  OTHER="$(grep -rlsE "(^|[{;[:space:]])listen[[:space:]]+([^;]*:)?$PORT([[:space:];]|\$)" /etc/nginx 2>/dev/null | grep -v "/sifat.conf$" || true)"
  HOLD="$(ss -ltnpH "sport = :$PORT" 2>/dev/null | grep -o 'users:(("[^"]*' | head -n1 | sed 's/users:(("//' || true)"
  if [ -z "$OTHER" ] && { [ -z "$HOLD" ] || [ "$HOLD" = nginx ]; }; then REDIR=1; fi
fi
rollback() {
  if [ -n "$BACKUP_CONF" ]; then cp "$BACKUP_CONF" "$CONF"; else rm -f "$CONF"; [ -n "$LINK" ] && rm -f "$LINK"; fi
  [ "$WEB" = apache ] && [ "${LISTEN_ADDED:-0}" = 1 ] && sed -i "/^Listen $LISTEN\$/d" /etc/apache2/ports.conf
  die "$1 SIFAT sozlamasi bekor qilindi; boshqa saytlaringizga taʼsir qilmadi."
}
if [ "$WEB" = nginx ]; then
  cat > "$CONF" <<EOF
$HDR
server {
    listen $LISTEN;
    server_name $NAME;
    root $APP_DIR;
    index index.html;
    client_max_body_size 20m;
    add_header X-Content-Type-Options nosniff always;
    add_header Referrer-Policy same-origin always;

    location = /api.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root/api.php;
        fastcgi_pass unix:$SOCK;
        fastcgi_read_timeout 120;
    }
    location ~ \.(php|sqlite|md|sh)\$ { return 404; }
    location ~ /\. { return 404; }
    location / { try_files \$uri \$uri/ /index.html; }
}
EOF
  if [ -n "$DOMAIN" ] && [ "$REDIR" = 1 ]; then cat >> "$CONF" <<EOF

# Eski http://SERVER_IP:$PORT havolalari yangi domenga yo'naltiriladi
server {
    listen $PORT;
    server_name _;
    return 301 http://$DOMAIN\$request_uri;
}
EOF
  fi
  [ -n "$LINK" ] && ln -sf "$CONF" "$LINK"
  if ! NT="$(nginx -t 2>&1)"; then echo "$NT" | tail -n3; rollback "Nginx sozlama tekshiruvidan oʻtmadi."; fi
else
  a2enmod proxy proxy_fcgi setenvif headers >/dev/null
  LISTEN_ADDED=0
  if [ "$LISTEN" != 80 ] && ! grep -qsE "^Listen[[:space:]]+$LISTEN\$" /etc/apache2/ports.conf; then echo "Listen $LISTEN" >> /etc/apache2/ports.conf; LISTEN_ADDED=1; fi
  cat > "$CONF" <<EOF
$HDR
<VirtualHost *:$LISTEN>
    $( [ -n "$DOMAIN" ] && echo "ServerName $DOMAIN" )
    $( [ -n "$WWW" ] && echo "ServerAlias $WWW" )
    DocumentRoot $APP_DIR
    DirectoryIndex index.html
    <Directory $APP_DIR>
        Options -Indexes
        AllowOverride None
        Require all granted
        <FilesMatch "\.(php|sqlite|md|sh)$">
            Require all denied
        </FilesMatch>
        <Files "api.php">
            Require all granted
            SetHandler "proxy:unix:$SOCK|fcgi://localhost"
        </Files>
    </Directory>
    Header always set X-Content-Type-Options nosniff
</VirtualHost>
EOF
  a2ensite sifat >/dev/null
  if ! AT="$(apachectl configtest 2>&1)"; then echo "$AT" | tail -n3; rollback "Apache sozlama tekshiruvidan oʻtmadi."; fi
fi
fi
svc enable "$([ "$WEB" = nginx ] && echo nginx || echo apache2)" >/dev/null 2>&1 || true
reload_web
ok "$CONF (veb-server reload qilindi)"
if [ "${REDIR:-0}" = 1 ]; then ok "Eski :$PORT havolalari $DOMAIN ga yoʻnaltiriladi"; fi

if command -v ufw >/dev/null && ufw status 2>/dev/null | grep -q "Status: active"; then
  ufw allow "$LISTEN"/tcp >/dev/null && ok "UFW: $LISTEN-port ochildi"
fi

say "Tekshirilmoqda"
sleep 1
HOSTHDR="${DOMAIN:-localhost}"
if [ "$KEEP_CONF" = 1 ]; then CURL_T=(--noproxy '*' -k --resolve "$DOMAIN:443:127.0.0.1"); BASE="https://$DOMAIN"; else CURL_T=(--noproxy '*' -H "Host: $HOSTHDR"); BASE="http://127.0.0.1:$LISTEN"; fi
R="$(curl -s -m 10 "${CURL_T[@]}" -H 'Content-Type: application/json' -d '{"fn":"pub_list","args":[]}' "$BASE/api.php" || true)"
if echo "$R" | grep -q '"ok":true'; then ok "Sayt ishlayapti"; else warn "Sayt javobi kutilganidek emas: ${R:0:200}"; info "Jurnal: /var/log/$([ "$WEB" = nginx ] && echo nginx || echo apache2)/error.log"; fi
CODE="$(curl -s -o /dev/null -w '%{http_code}' -m 5 "${CURL_T[@]}" "$BASE/config.php" || true)"
if [ "$CODE" = 404 ] || [ "$CODE" = 403 ]; then ok "config.php tashqaridan yopiq ($CODE)"; else warn "config.php javobi: $CODE"; fi

IP="$(curl -s -m 5 https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')"
if [ "$KEEP_CONF" = 1 ]; then URL="https://$DOMAIN"; elif [ -n "$DOMAIN" ]; then URL="http://$DOMAIN"; else URL="http://$IP:$LISTEN"; fi
printf '\n\033[1;32m════════════════════════════════════════════════════════\033[0m\n'
printf '  SIFAT tayyor!\n\n'
printf '  Oʻquvchilar uchun sayt:  %s/\n' "$URL"
printf '  Boshqaruv paneli:        %s/?admin\n' "$URL"
if [ "$PASS" = OLD ]; then printf '  Admin paroli:            avval paneldan oʻrnatgan parolingiz\n'
elif [ -n "$PASS" ]; then printf '  Admin paroli:            \033[1m%s\033[0m   (yozib oling, keyin paneldan almashtiring)\n' "$PASS"
else printf '  Admin paroli:            oʻzgarmadi\n'; fi
printf '  Maʼlumotlar bazasi:      %s/sifat.sqlite\n' "$DATA_DIR"
if [ "$NEWDB" = 1 ] && [ ! -f "$SRC/data/sifat.sqlite" ]; then
  printf '\n  \033[1mKeyingi qadam:\033[0m panel → «Oʻquvchilar» → «Excel’dan import» → oʻquvchilar bazasi faylini tanlang.\n'
fi
if [ -n "$DOMAIN" ] && [ "$KEEP_CONF" = 0 ]; then
  printf '\n  HTTPS (tavsiya etiladi):\n    apt install -y certbot python3-certbot-%s && certbot --%s -d %s%s\n' "$WEB" "$WEB" "$DOMAIN" "$([ -n "$WWW" ] && echo " -d $WWW")"
fi
printf '\033[1;32m════════════════════════════════════════════════════════\033[0m\n'
