source "$(dirname "$0")/lib.sh"
db "update users set failed_attempts=0, locked_until=null; delete from login_attempts; update terminals set device_token_hash=null, registered_at=null, registered_by=null; delete from shifts where status='open'; update vendors set status='active' where code in ('KEDAI01','KEDAI02');"
K1=$(db "select id from vendors where code='KEDAI01'"); K2=$(db "select id from vendors where code='KEDAI02'")
O_HQ=$(db "select id from outlets where vendor_id=$K1"); O_BGI=$(db "select id from outlets where vendor_id=$K2 and code='BGI'"); O_KJG=$(db "select id from outlets where vendor_id=$K2 and code='KJG'")
T_K1HQ=$(db "select id from terminals where outlet_id=$O_HQ and code='K1'"); T_BGI_K1=$(db "select id from terminals where outlet_id=$O_BGI and code='K1'"); T_BGI_W1=$(db "select id from terminals where outlet_id=$O_BGI and code='W1'")

echo "== Pemilih kedai & outlet_id vendor lain"
login a2 pakmat@selera.test
r=$(get a2 api/auth/outlets.php); echo "$r" | head -c 200; echo
check "KEDAI02 nampak 2 kedai" "$(echo $r | grep -o '"code"' | wc -l)" 2
r=$(get a2 admin/index.php); check "admin tanpa kedai -> redirect pemilih" "$(st a2)" 302
r=$(post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_HQ}"); echo "$r"
check "KEDAI02 pilih kedai KEDAI01 -> 404" "$(st a2)" 404
r=$(post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_KJG}"); check "KEDAI02 pilih Kajang" "$(st a2)" 200
get a2 admin/index.php > $J/a2.html; check "laman admin dipapar" "$(st a2)" 200
check "laman admin papar Cawangan Kajang" "$(grep -c 'Cawangan Kajang' $J/a2.html | head -1 | sed 's/[1-9][0-9]*/ada/')" ada
r=$(get a2 "api/devices/list.php?outlet_id=$O_HQ"); echo "$r"
check "senarai peranti kedai vendor lain -> 404" "$(st a2)" 404
r=$(post a2 api/devices/register.php "{\"outlet_id\":$O_HQ,\"terminal_id\":$T_K1HQ}"); echo "$r"
check "daftar peranti kedai vendor lain -> 404" "$(st a2)" 404
r=$(post a2 api/devices/register.php "{\"outlet_id\":$O_BGI,\"terminal_id\":$T_K1HQ}"); echo "$r"
check "daftar terminal vendor lain melalui kedai sendiri -> 404" "$(st a2)" 404
r=$(post a2 api/devices/revoke.php "{\"terminal_id\":$T_K1HQ}"); check "batal peranti vendor lain -> 404" "$(st a2)" 404
r=$(post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI,\"vendor_id\":$K1}"); check "vendor_id dalam input diabaikan (kedai sendiri ok)" "$(st a2)" 200

echo "== Modul: peranti waiter perlukan waiter_app"
login a1 ahmad@majujaya.test
r=$(post a1 api/devices/register.php "{\"outlet_id\":$O_HQ,\"terminal_id\":0,\"name\":\"Tablet\",\"type\":\"waiter\"}"); echo "$r"
check "KEDAI01 (Asas) daftar peranti waiter -> 403" "$(st a1)" 403
login a2 pakmat@selera.test; post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
r=$(post a2 api/devices/register.php "{\"outlet_id\":$O_BGI,\"terminal_id\":$T_BGI_W1}"); echo "$r"
check "KEDAI02 (Pro) daftar peranti waiter -> 200" "$(st a2)" 200
cp $J/a2 $J/devW   # kuki peranti waiter (sesi admin sudah ditamatkan)
check "kuki kp_device ditetapkan" "$(grep -c kp_device $J/devW)" 1
r=$(get devW admin/index.php); check "sesi admin tamat selepas daftar peranti" "$(st devW)" 302

echo "== PIN"
fresh_jar nodev cashier/login.php
uAli=$(db "select id from users where vendor_id=$K2 and outlet_id=$O_BGI and full_name='Ali'")
r=$(post nodev api/auth/pin-login.php "{\"user_id\":$uAli,\"pin\":\"1111\"}"); echo "$r"
check "PIN pada peranti belum daftar -> 403" "$(st nodev)" 403
r=$(get nodev api/auth/pin-staff.php); check "senarai nama tanpa peranti -> 403" "$(st nodev)" 403
# daftar kaunter BGI K1
login a2 pakmat@selera.test; post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
post a2 api/devices/register.php "{\"outlet_id\":$O_BGI,\"terminal_id\":$T_BGI_K1}" >/dev/null; cp $J/a2 $J/devK
check "hash token disimpan, bukan token mentah" "$(db "select length(device_token_hash) from terminals where id=$T_BGI_K1")" 64
tok=$(grep kp_device $J/devK | awk '{print $7}')
check "token kuki tidak sama dengan DB" "$(db "select count(*) from terminals where device_token_hash='$tok'")" 0
token devK cashier/login.php > $J/devK.tk
r=$(get devK api/auth/pin-staff.php); echo "$r" | head -c 300; echo
check "kaunter papar juruwang sahaja (Ali, Aisyah)" "$(echo $r | grep -o '"role":"cashier"' | wc -l)" 2
r=$(post devK api/auth/pin-login.php "{\"user_id\":$uAli,\"pin\":\"1111\"}"); echo "$r"
check "juruwang Ali log masuk PIN" "$(st devK)" 200
uKumar=$(db "select id from users where full_name='Kumar'")
check "Kumar (waiter) tiada e-mel" "$(db "select email is null from users where id=$uKumar")" 1
token devW cashier/login.php > $J/devW.tk
r=$(post devW api/auth/pin-login.php "{\"user_id\":$uKumar,\"pin\":\"3333\"}"); echo "$r"
check "waiter tanpa e-mel log masuk PIN" "$(st devW)" 200
r=$(get devW api/cashier/payment-methods.php); echo "$r"
check "waiter panggil endpoint bayaran -> 403" "$(st devW)" 403
r=$(get devW api/shift/current.php); check "waiter panggil endpoint syif -> 403" "$(st devW)" 403
r=$(get devK api/cashier/payment-methods.php); check "juruwang panggil endpoint bayaran -> 200" "$(st devK)" 200
check "kaedah bayaran KEDAI02 sahaja (3)" "$(echo $r | grep -o '"code"' | wc -l)" 3

echo "== PIN salah 3 kali"
uAisyah=$(db "select id from users where vendor_id=$K2 and full_name='Aisyah'")
rm -f $J/devK2*; grep kp_device $J/devK > $J/devK2; token devK2 cashier/login.php > $J/devK2.tk
for i in 1 2 3; do r=$(post devK2 api/auth/pin-login.php "{\"user_id\":$uAisyah,\"pin\":\"9999\"}"); echo "$(st devK2) $r"; done
r=$(post devK2 api/auth/pin-login.php "{\"user_id\":$uAisyah,\"pin\":\"2222\"}"); echo "$r"
check "PIN betul selepas 3 salah ditolak (423)" "$(st devK2)" 423
check "dikunci sehingga admin buka (9999)" "$(db "select year(locked_until) from users where id=$uAisyah")" 9999
check "cubaan PIN direkod" "$(db "select count(*) from login_attempts where email='pin#$uAisyah'")" 4
login a2 pakmat@selera.test; post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
r=$(get a2 "api/staff/locked.php?outlet_id=$O_BGI"); check "admin nampak Aisyah dikunci" "$(echo $r | grep -o Aisyah)" Aisyah
login a1 ahmad@majujaya.test
r=$(post a1 api/staff/unlock.php "{\"user_id\":$uAisyah}"); check "KEDAI01 buka kunci staf KEDAI02 -> 404" "$(st a1)" 404
r=$(post a2 api/staff/unlock.php "{\"user_id\":$uAisyah}"); check "admin KEDAI02 buka kunci" "$(st a2)" 200
r=$(post devK2 api/auth/pin-login.php "{\"user_id\":$uAisyah,\"pin\":\"2222\"}"); check "Aisyah boleh masuk selepas dibuka" "$(st devK2)" 200

echo "== Syif"
r=$(get devK api/shift/current.php); echo "$r"
r=$(post devK api/shift/open.php '{"opening_float":"150.00"}'); echo "$r"; check "buka syif" "$(st devK)" 200
SID=$(echo $r | grep -oP '"id":\K\d+')
r=$(post devK api/shift/open.php '{"opening_float":"150.00"}'); check "syif kedua pada kaunter sama -> 409" "$(st devK)" 409
check "business_day ikut BusinessDay" "$(db "select business_day from shifts where id=$SID")" "$(cd "$(dirname "$0")/../.." && php -r 'require "core/bootstrap.php"; echo BusinessDay::current('$K2','$O_BGI');')"
get devK cashier/shift.php > $J/shift.html; check "halaman tutup syif dipapar" "$(grep -c 'closeForm' $J/shift.html)" 1
r=$(post devK api/shift/close.php "{\"shift_id\":$SID,\"closing_cash\":\"148.00\",\"note\":\"\"}"); echo "$r"
check "beza tanpa catatan -> 422" "$(st devK)" 422
# juruwang KEDAI01 cuba tutup syif KEDAI02
login a1 ahmad@majujaya.test
post a1 api/devices/register.php "{\"outlet_id\":$O_HQ,\"terminal_id\":$T_K1HQ}" >/dev/null; cp $J/a1 $J/dev1; token dev1 cashier/login.php > $J/dev1.tk
uAli1=$(db "select id from users where vendor_id=$K1 and full_name='Ali'")
r=$(post dev1 api/auth/pin-login.php "{\"user_id\":$uAli,\"pin\":\"1111\"}"); check "PIN Ali KEDAI02 pada peranti KEDAI01 -> 404" "$(st dev1)" 404
r=$(post dev1 api/auth/pin-login.php "{\"user_id\":$uAli1,\"pin\":\"1111\"}"); check "Ali KEDAI01 log masuk" "$(st dev1)" 200
r=$(get dev1 "api/shift/report.php?shift_id=$SID"); echo "$r"; check "KEDAI01 baca laporan syif KEDAI02 -> 404" "$(st dev1)" 404
r=$(post dev1 api/shift/close.php "{\"shift_id\":$SID,\"closing_cash\":\"150.00\"}"); check "KEDAI01 tutup syif KEDAI02 -> 404" "$(st dev1)" 404
r=$(get dev1 api/cashier/payment-methods.php); check "KEDAI01 kaedah bayaran sendiri sahaja" "$(echo $r | grep -o "\"id\":[0-9]*" | sed 's/"id"://' | tr '\n' ',' )" "$(db "select group_concat(id order by sort_order separator ',') from payment_methods where vendor_id=$K1"),"
r=$(post devK api/shift/close.php "{\"shift_id\":$SID,\"closing_cash\":\"148.00\",\"note\":\"Ujian beza\"}"); echo "$r"
check "tutup syif dengan catatan" "$(st devK)" 200
check "variance -2.00 disimpan" "$(db "select variance from shifts where id=$SID")" "-2.00"

echo "== Batal peranti dari jauh"
r=$(get devW api/auth/pin-staff.php); check "sebelum batal: peranti waiter aktif" "$(st devW)" 200
login a2 pakmat@selera.test; post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
r=$(get devK api/cashier/payment-methods.php); check "sesi juruwang aktif sebelum batal" "$(st devK)" 200
r=$(post a2 api/devices/revoke.php "{\"terminal_id\":$T_BGI_K1}"); echo "$r"; check "admin batal kaunter" "$(st a2)" 200
r=$(get devK api/cashier/payment-methods.php); check "sesi PIN di peranti itu terus mati (401)" "$(st devK)" 401
r=$(get devK api/auth/pin-staff.php); check "skrin PIN tidak lagi tersedia" "$(st devK)" 403

echo "== Vendor digantung"
db "update vendors set status='suspended' where id=$K1"
r=$(get dev1 api/cashier/payment-methods.php); check "sesi juruwang KEDAI01 mati serta-merta" "$(st dev1)" 401
token dev1 cashier/login.php > $J/dev1.tk
r=$(post dev1 api/auth/pin-login.php "{\"user_id\":$uAli1,\"pin\":\"1111\"}"); echo "$r"; check "juruwang vendor digantung ditolak" "$(st dev1)" 403
fresh_jar s1; r=$(post s1 api/auth/login.php '{"email":"ahmad@majujaya.test","password":"demo12345"}'); echo "$r"
check "admin digantung masuk -> halaman langganan" "$(echo $r | grep -o subscription.php)" subscription.php
token s1 admin/subscription.php > $J/s1.tk
get s1 admin/subscription.php > $J/sub.html; check "halaman langganan dipapar" "$(st s1)" 200
r=$(get s1 api/auth/outlets.php); check "admin digantung panggil API -> 403" "$(st s1)" 403
r=$(get s1 admin/index.php); check "admin digantung buka laman admin -> redirect" "$(st s1)" 302
r=$(post s1 api/auth/logout.php '{}'); check "admin digantung boleh log keluar" "$(st s1)" 200
db "update vendors set status='active' where id=$K1"

echo "== Superadmin"
login sa superadmin@kedaipos.test
r=$(get sa api/auth/outlets.php); check "superadmin tidak boleh endpoint vendor" "$(st sa)" 403
get sa superadmin/index.php >/dev/null; check "panel superadmin" "$(st sa)" 200

echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
