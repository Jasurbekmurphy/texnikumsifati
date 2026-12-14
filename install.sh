#!/usr/bin/env bash
# SIFAT — So'rovnomalar platformasi: serverga o'rnatuvchi (Ubuntu / Debian)
#
# Ishlatish:
#   git clone https://github.com/Jasurbekmurphy/texnikumsifati && cd texnikumsifati
#   sudo bash install.sh                 -> http://SERVER_IP:8088 da ishlaydi (domen bo'lmasa)
#   sudo bash install.sh sorovnoma.uz    -> http://sorovnoma.uz da ishlaydi (domen serverga yo'naltirilgan bo'lsa)
#   PORT=9000 sudo bash install.sh       -> boshqa port
#
# Qayta ishga tushirilsa (yangilash): faqat sayt fayllari yangilanadi,
# ma'lumotlar bazasi, parol va sozlamalar saqlanib qoladi.
set -euo pipefail

DOMAIN="${1:-}"
PORT="${PORT:-8088}"
APP_DIR="/var/www/sifat"
DATA_DIR="/var/lib/sifat"
SRC="$(cd "$(dirname "$0")" && pwd)/sifat"

say()  { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
ok()   { printf '\033[1;32m    ✓ %s\033[0m\n' "$*"; }
die()  { printf '\n\033[1;31mXATO: %s\033[0m\n' "$*" >&2; exit 1; }
svc()  { # svc reload nginx
  if command -v systemctl >/dev/null 2>&1 && systemctl list-units >/dev/null 2>&1; then systemctl "$1" "$2"; else service "$2" "$1"; fi
}
active() { (command -v systemctl >/dev/null 2>&1 && systemctl is-active --quiet "$1" 2>/dev/null) || pgrep -x "$1" >/dev/null 2>&1; }

[ "$(id -u)" -eq 0 ] || die "root sifatida ishga tushiring:  sudo bash install.sh"
command -v apt-get >/dev/null || die "Bu oʻrnatuvchi Ubuntu/Debian uchun. Boshqa tizim uchun OQING.md dagi qoʻlda oʻrnatish boʻlimiga qarang."
[ -f "$SRC/index.html" ] && [ -f "$SRC/api.php" ] || die "sifat/ papkasi topilmadi. install.sh ni loyiha papkasi ichida ishga tushiring."
if [ -n "$DOMAIN" ] && ! [[ "$DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]]; then die "Domen nomi notoʻgʻri: $DOMAIN"; fi
[[ "$PORT" =~ ^[0-9]+$ ]] || die "PORT raqam boʻlishi kerak"

# ---------- 1. Veb-server ----------
say "Veb-server aniqlanmoqda"
WEB=""
if active nginx; then WEB=nginx
elif active apache2; then WEB=apache
elif [ -d /etc/nginx ]; then WEB=nginx
elif [ -d /etc/apache2 ]; then WEB=apache
else say "Veb-server topilmadi — Nginx oʻrnatiladi"; WEB=nginx; fi
ok "Veb-server: $WEB"

# ---------- 2. PHP ----------
say "PHP va SQLite oʻrnatilmoqda (bir necha daqiqa olishi mumkin)"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
if [ "$WEB" = nginx ]; then
  apt-get install -y -qq nginx php-fpm php-sqlite3 php-mbstring unzip >/dev/null
else
  apt-get install -y -qq apache2 libapache2-mod-php php-sqlite3 php-mbstring unzip >/dev/null
fi
PHPV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
php -m | grep -qi pdo_sqlite || die "pdo_sqlite kengaytmasi ishlamayapti"
ok "PHP $PHPV + SQLite tayyor"

# ---------- 3. Fayllar ----------
say "Sayt fayllari joylanmoqda: $APP_DIR"
mkdir -p "$APP_DIR" "$DATA_DIR"
UPGRADE=0; [ -f "$APP_DIR/config.php" ] && UPGRADE=1
install -m 644 "$SRC/index.html" "$APP_DIR/index.html"
install -m 644 "$SRC/api.php" "$APP_DIR/api.php"
PASS=""
if [ "$UPGRADE" -eq 0 ]; then
  PASS="$(tr -dc 'A-HJ-NP-Za-km-z2-9' </dev/urandom | head -c 12 || true)"
  sed -e "s|define('ADMIN_PAROL', '[^']*');|define('ADMIN_PAROL', '$PASS');|" \
      -e "s|define('DB_PATH', .*);|define('DB_PATH', '$DATA_DIR/sifat.sqlite');|" \
      "$SRC/config.php" > "$APP_DIR/config.php"
  chmod 640 "$APP_DIR/config.php"
  ok "Yangi oʻrnatish"
else
  ok "Yangilash rejimi: config.php, baza va parol saqlab qolindi"
fi
NEWDB=0
if [ ! -f "$DATA_DIR/sifat.sqlite" ]; then
  NEWDB=1
  if [ -f "$SRC/data/sifat.sqlite" ]; then
    install -m 640 "$SRC/data/sifat.sqlite" "$DATA_DIR/sifat.sqlite"
    ok "Baza sifat/data/sifat.sqlite faylidan oʻrnatildi"
  else
    install -m 640 "$(dirname "$SRC")/seed/sorovnomalar.json" "$DATA_DIR/seed.json"
    ok "Yangi baza: «Bitiruvchilarning kelajak rejalari» soʻrovnomasi tayyor (oʻquvchilarni paneldan import qilasiz)"
  fi
else
  BK="$DATA_DIR/zaxira-$(date +%Y%m%d-%H%M%S).sqlite"
  php -r '$d=new PDO("sqlite:".$argv[1]); $d->exec("VACUUM INTO ".$d->quote($argv[2]));' "$DATA_DIR/sifat.sqlite" "$BK" 2>/dev/null || cp -a "$DATA_DIR/sifat.sqlite" "$BK"
  ok "Mavjud baza saqlandi (zaxira nusxa olindi)"
fi
chown root:www-data "$APP_DIR"/*.php "$APP_DIR/index.html"
chown -R www-data:www-data "$DATA_DIR"
chmod 750 "$DATA_DIR"; chmod 640 "$DATA_DIR"/*.sqlite 2>/dev/null || true
rm -rf "$APP_DIR/data"   # baza veb-papka ichida turmasligi kerak

# ---------- 4. Veb-server sozlamasi ----------
say "$WEB sozlanmoqda"
if [ -n "$DOMAIN" ]; then LISTEN=80; NAME="$DOMAIN"; else LISTEN="$PORT"; NAME="_"; fi
if [ "$WEB" = nginx ]; then
  SOCK="$(ls /run/php/php*-fpm.sock 2>/dev/null | head -n1 || true)"
  [ -n "$SOCK" ] || SOCK="/run/php/php${PHPV}-fpm.sock"
  svc enable "php${PHPV}-fpm" >/dev/null 2>&1 || true
  svc restart "php${PHPV}-fpm" >/dev/null 2>&1 || true
  CONF_BODY="# SIFAT so'rovnomalar platformasi (install.sh yaratgan)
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
    location ~ \\.(php|sqlite|md|sh|htaccess)\$ { return 404; }
    location / { try_files \$uri \$uri/ /index.html; }
}"
  if [ -d /etc/nginx/sites-available ] && grep -qs "sites-enabled" /etc/nginx/nginx.conf; then
    echo "$CONF_BODY" > /etc/nginx/sites-available/sifat.conf
    ln -sf /etc/nginx/sites-available/sifat.conf /etc/nginx/sites-enabled/sifat.conf
    CONF=/etc/nginx/sites-available/sifat.conf
  else
    echo "$CONF_BODY" > /etc/nginx/conf.d/sifat.conf
    CONF=/etc/nginx/conf.d/sifat.conf
  fi
  if ! NT="$(nginx -t 2>&1)"; then echo "$NT" | tail -n3; die "Nginx sozlamasini tekshirish oʻtmadi. Yuqoridagi xabarni koʻring (fayl: $CONF)"; fi
  svc enable nginx >/dev/null 2>&1 || true
  if active nginx; then svc reload nginx; else svc start nginx; fi
else
  a2enmod headers >/dev/null 2>&1 || true
  if [ "$LISTEN" != 80 ] && ! grep -qs "^Listen $LISTEN\$" /etc/apache2/ports.conf; then echo "Listen $LISTEN" >> /etc/apache2/ports.conf; fi
  cat > /etc/apache2/sites-available/sifat.conf <<EOF
# SIFAT so'rovnomalar platformasi (install.sh yaratgan)
<VirtualHost *:$LISTEN>
    $( [ -n "$DOMAIN" ] && echo "ServerName $DOMAIN" )
    DocumentRoot $APP_DIR
    DirectoryIndex index.html
    <Directory $APP_DIR>
        Options -Indexes
        AllowOverride None
        Require all granted
        <FilesMatch "\.(sqlite|md|sh)$">
            Require all denied
        </FilesMatch>
        <FilesMatch "^config\.php$">
            Require all denied
        </FilesMatch>
    </Directory>
    Header always set X-Content-Type-Options nosniff
</VirtualHost>
EOF
  CONF=/etc/apache2/sites-available/sifat.conf
  a2ensite sifat >/dev/null
  if ! AT="$(apachectl configtest 2>&1)"; then echo "$AT" | tail -n3; die "Apache sozlamasini tekshirish oʻtmadi (fayl: $CONF)"; fi
  svc enable apache2 >/dev/null 2>&1 || true
  if active apache2; then svc reload apache2; else svc start apache2; fi
fi
ok "Sozlama: $CONF"

# ---------- 5. Xavfsizlik devori ----------
if command -v ufw >/dev/null && ufw status 2>/dev/null | grep -q "Status: active"; then
  ufw allow "$LISTEN"/tcp >/dev/null && ok "UFW: $LISTEN-port ochildi"
fi

# ---------- 6. Tekshiruv ----------
say "Tekshirilmoqda"
sleep 1
HOSTHDR="${DOMAIN:-localhost}"
R="$(curl -s -m 10 -H "Host: $HOSTHDR" -H 'Content-Type: application/json' -d '{"fn":"pub_list","args":[]}' "http://127.0.0.1:$LISTEN/api.php" || true)"
if echo "$R" | grep -q '"ok":true'; then ok "Sayt ishlayapti"; else
  printf '\033[1;33m    ! Sayt javobi kutilganidek emas: %s\033[0m\n' "${R:0:200}"
  echo "      Jurnal: /var/log/$WEB/error.log"
fi
CODE="$(curl -s -o /dev/null -w '%{http_code}' -m 5 -H "Host: $HOSTHDR" "http://127.0.0.1:$LISTEN/config.php" || true)"
if [ "$CODE" = 404 ] || [ "$CODE" = 403 ]; then ok "config.php tashqaridan yopiq ($CODE)"; fi

IP="$(curl -s -m 5 https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')"
if [ -n "$DOMAIN" ]; then URL="http://$DOMAIN"; else URL="http://$IP:$LISTEN"; fi

printf '\n\033[1;32m════════════════════════════════════════════════════════\033[0m\n'
printf '  SIFAT tayyor!\n\n'
printf '  Oʻquvchilar uchun sayt:  %s/\n' "$URL"
printf '  Boshqaruv paneli:        %s/?admin\n' "$URL"
if [ -n "$PASS" ]; then
  printf '  Admin paroli:            \033[1m%s\033[0m   (yozib oling, keyin paneldan almashtiring)\n' "$PASS"
else
  printf '  Admin paroli:            oʻzgarmadi\n'
fi
printf '  Maʼlumotlar bazasi:      %s/sifat.sqlite\n' "$DATA_DIR"
if [ "$NEWDB" = 1 ] && [ ! -f "$SRC/data/sifat.sqlite" ]; then
  printf '\n  \033[1mKeyingi qadam:\033[0m panel → «Oʻquvchilar» → «Excel’dan import» → oʻquvchilar bazasi faylini tanlang.\n'
fi
if [ -n "$DOMAIN" ]; then
  printf '\n  HTTPS (tavsiya etiladi):\n    apt install -y certbot python3-certbot-%s && certbot --%s -d %s\n' "$WEB" "$WEB" "$DOMAIN"
fi
printf '\033[1;32m════════════════════════════════════════════════════════\033[0m\n'
