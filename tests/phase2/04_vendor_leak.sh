source "$(dirname "$0")/lib.sh"
db "update users set failed_attempts=0, locked_until=null; delete from login_attempts; delete from shifts where status='open'; update vendors set status='active';"
K1=$(db "select id from vendors where code='KEDAI01'"); K2=$(db "select id from vendors where code='KEDAI02'")
O_HQ=$(db "select id from outlets where vendor_id=$K1"); O_BGI=$(db "select id from outlets where vendor_id=$K2 and code='BGI'")
echo "== KEDAI01 cipta data"
login a1 ahmad@majujaya.test
r=$(post a1 api/devices/register.php "{\"outlet_id\":$O_HQ,\"terminal_id\":0,\"name\":\"Kaunter Rahsia KEDAI01\",\"type\":\"cashier\"}"); echo "$r"
check "KEDAI01 cipta peranti baharu K2" "$(echo $r | grep -o '"code":"K2"')" '"code":"K2"'
TNEW=$(echo $r | grep -oP '"id":\K\d+' | head -1); cp $J/a1 $J/d1; token d1 cashier/login.php > $J/d1.tk
uAli1=$(db "select id from users where vendor_id=$K1 and full_name='Ali'")
post d1 api/auth/pin-login.php "{\"user_id\":$uAli1,\"pin\":\"1111\"}" >/dev/null
r=$(post d1 api/shift/open.php '{"opening_float":"88.00"}'); S1=$(echo $r | grep -oP '"id":\K\d+'); check "KEDAI01 buka syif" "$(st d1)" 200
login a1 ahmad@majujaya.test
r=$(post a1 api/devices/register.php "{\"outlet_id\":$O_HQ,\"terminal_id\":0,\"name\":\"Lebih had\",\"type\":\"cashier\"}"); echo "$r"
check "had 2 kaunter pelan Asas" "$(st a1)" 422
echo "== KEDAI02 tidak nampak data KEDAI01"
login a2 pakmat@selera.test; post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
r=$(get a2 "api/devices/list.php?outlet_id=$O_BGI"); check "senarai peranti KEDAI02 tiada 'Rahsia'" "$(echo $r | grep -c Rahsia)" 0
r=$(get a2 "api/devices/list.php"); check "senarai lalai (kedai sesi) tiada 'Rahsia'" "$(echo $r | grep -c Rahsia)" 0
get a2 admin/index.php > $J/a2.html; check "laman admin KEDAI02 tiada 'Rahsia'" "$(grep -c Rahsia $J/a2.html)" 0
r=$(post a2 api/devices/revoke.php "{\"terminal_id\":$TNEW}"); check "KEDAI02 batal peranti id KEDAI01 -> 404" "$(st a2)" 404
r=$(post a2 api/staff/unlock.php "{\"user_id\":$uAli1}"); check "KEDAI02 buka kunci Ali KEDAI01 -> 404" "$(st a2)" 404
r=$(get a2 "api/staff/locked.php?outlet_id=$O_HQ"); check "KEDAI02 senarai kunci kedai KEDAI01 -> 404" "$(st a2)" 404
T_BGI_K1=$(db "select id from terminals where outlet_id=$O_BGI and code='K1'")
post a2 api/devices/register.php "{\"outlet_id\":$O_BGI,\"terminal_id\":$T_BGI_K1}" >/dev/null; cp $J/a2 $J/d2; token d2 cashier/login.php > $J/d2.tk
uHafiz=$(db "select id from users where full_name='Hafiz'")
r=$(post d2 api/auth/pin-login.php "{\"user_id\":$uHafiz,\"pin\":\"1111\"}"); check "Hafiz (Kajang) pada peranti Bangi -> 404" "$(st d2)" 404
uAli2=$(db "select id from users where vendor_id=$K2 and outlet_id=$O_BGI and full_name='Ali'")
r=$(post d2 api/auth/pin-login.php "{\"user_id\":$uAli2,\"pin\":\"9999\"}"); echo "$r"
check "mesej PIN salah papar baki cubaan" "$(echo $r | grep -o '2 cubaan lagi')" "2 cubaan lagi"
r=$(post d2 api/auth/pin-login.php "{\"user_id\":$uAli2,\"pin\":\"1111\"}")
r=$(get d2 "api/shift/report.php?shift_id=$S1"); check "KEDAI02 baca syif KEDAI01 -> 404" "$(st d2)" 404
r=$(post d2 api/shift/close.php "{\"shift_id\":$S1,\"closing_cash\":\"88.00\"}"); check "KEDAI02 tutup syif KEDAI01 -> 404" "$(st d2)" 404
check "syif KEDAI01 masih terbuka" "$(db "select status from shifts where id=$S1")" open
r=$(get d2 api/shift/current.php); check "KEDAI02 syif semasa tidak nampak syif KEDAI01" "$(echo $r | grep -o '"shift":null')" '"shift":null'
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
