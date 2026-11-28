# Pembantu ujian Fasa 6 — guna semula lib.sh Fasa 3 (login, post, get, check, pid ...).
source "$(dirname "${BASH_SOURCE[0]}")/../phase3/lib.sh"
db() { mysql -N --default-character-set=utf8mb4 ${MYSQL_ARGS:-} pos_saas -e "SET time_zone='+08:00'; $1"; }
# upload JAR URL [curl -F ...] -> body; status dalam $J/JAR.status (multipart + CSRF)
upload() { local jar=$1 url=$2; shift 2; local tk; tk=$(cat $J/$jar.tk 2>/dev/null); curl -s -c $J/$jar -b $J/$jar -o $J/$jar.body -w "%{http_code}" -H "X-CSRF-Token: $tk" "$@" "$BASE/$url" > $J/$jar.status; cat $J/$jar.body; }
# admin JAR EMEL OUTLET_ID -> sesi admin dengan kedai dipilih + token CSRF halaman admin
admin() { login $1 $2; post $1 api/auth/select-outlet.php "{\"outlet_id\":$3}" >/dev/null; token $1 admin/products.php > $J/$1.tk; }
TMPD=${TMPD:-/tmp/kp-phase6}; mkdir -p $TMPD
