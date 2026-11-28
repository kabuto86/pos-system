# Pembantu ujian curl: balang kuki per "pelayar", token CSRF dari <meta>, semakan LULUS/GAGAL.
BASE=${BASE:-http://127.0.0.1:8080}
J=${JARS:-/tmp/kp-test-jars}
mkdir -p $J
PASS=0; FAIL=0
db() { mysql -N ${MYSQL_ARGS:-} pos_saas -e "SET time_zone='+08:00'; $1"; }
page() { curl -s -c $J/$1 -b $J/$1 "$BASE/$2"; }
token() { page $1 "${2:-auth/login.php}" | grep -oP 'name="csrf-token" content="\K[^"]+'; }
# post JAR URL JSON -> body; status in $J/$1.status
post() { local tk; tk=$(cat $J/$1.tk 2>/dev/null); curl -s -c $J/$1 -b $J/$1 -o $J/$1.body -w "%{http_code}" -H "Content-Type: application/json" -H "X-CSRF-Token: $tk" -X POST "$BASE/$2" -d "$3" > $J/$1.status; cat $J/$1.body; }
get() { curl -s -c $J/$1 -b $J/$1 -o $J/$1.body -w "%{http_code}" "$BASE/$2" > $J/$1.status; cat $J/$1.body; }
st() { cat $J/$1.status; }
fresh_jar() { rm -f $J/$1 $J/$1.*; token $1 "${2:-auth/login.php}" > $J/$1.tk; }
check() { # check "nama" actual expected
  if [ "$2" == "$3" ]; then PASS=$((PASS+1)); echo "  LULUS  $1"; else FAIL=$((FAIL+1)); echo "  GAGAL  $1 (dapat '$2', jangka '$3')"; fi; }
login() { fresh_jar $1; post $1 api/auth/login.php "{\"email\":\"$2\",\"password\":\"${3:-demo12345}\"}" >/dev/null; token $1 auth/outlet.php > $J/$1.tk 2>/dev/null; }
