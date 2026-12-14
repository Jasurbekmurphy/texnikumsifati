#!/usr/bin/env bash
# Serverda qaysi portda qaysi sayt/dastur ishlayotganini ko'rsatadi. HECH NARSANI O'ZGARTIRMAYDI.
#   bash tools/portlar.sh
b() { printf '\n\033[1;34m== %s ==\033[0m\n' "$*"; }

b "1. Band portlar va ularni ishlatayotgan dasturlar"
printf '%-8s %-24s %s\n' PORT MANZIL DASTUR
ss -ltnpH 2>/dev/null | awk '{a=$4; p=a; sub(/.*:/,"",p); prog=$0; if (match(prog,/users:\(\("[^"]+/)) prog=substr(prog,RSTART+9,RLENGTH-9); else prog="?"; print p, a, prog}' \
  | sort -n -u | awk '{loc=($2 ~ /^127\.|^\[::1\]/) ? "  (faqat server ichida)" : ""; printf "%-8s %-24s %s%s\n", $1, $2, $3, loc}'

if command -v nginx >/dev/null 2>&1; then
  b "2. Nginx saytlari"
  printf '%-18s %-30s %-32s %s\n' PORT DOMEN PAPKA/YO\'NALTIRISH SOZLAMA_FAYLI
  nginx -T 2>/dev/null | awk '
    /^# configuration file /{f=$4; sub(":$","",f)}
    /^[[:space:]]*server[[:space:]]*\{/{if(l!="")p(); l="";n="";r="";px="";fl=f}
    /^[[:space:]]*listen[[:space:]]/{x=$2; sub(";","",x); l=(l?l",":"") x}
    /^[[:space:]]*server_name[[:space:]]/{$1=""; n=$0; sub(";","",n); gsub(/^ +/,"",n)}
    /^[[:space:]]*root[[:space:]]/{if(r=="") {r=$2; sub(";","",r)}}
    /^[[:space:]]*proxy_pass[[:space:]]/{if(px=="") {px=$2; sub(";","",px)}}
    function p(){printf "%-18s %-30s %-32s %s\n", l, (n?n:"_ (istalgan)"), (r?r:(px?"-> "px:"-")), fl}
    END{if(l!="")p()}' | sort -n
fi

if command -v apache2ctl >/dev/null 2>&1 && pgrep -x apache2 >/dev/null; then
  b "3. Apache saytlari"; apache2ctl -S 2>/dev/null | grep -E "port|namevhost|\*:" 
fi

if command -v docker >/dev/null 2>&1; then
  b "4. Docker konteynerlari"; docker ps --format 'table {{.Names}}\t{{.Ports}}\t{{.Image}}' 2>/dev/null
fi
echo
