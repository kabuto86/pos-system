source "$(dirname "$0")/lib.sh"
K2=$(db "select id from vendors where code='KEDAI02'"); O_BGI=$(db "select id from outlets where vendor_id=$K2 and code='BGI'")
T_W1=$(db "select id from terminals where outlet_id=$O_BGI and code='W1'")
login a2 pakmat@selera.test
post a2 api/devices/register.php "{\"outlet_id\":$O_BGI,\"terminal_id\":$T_W1}" >/dev/null; rm -f $J/w*; grep kp_device $J/a2 > $J/w; token w cashier/login.php > $J/w.tk
uKumar=$(db "select id from users where full_name='Kumar'")
post w api/auth/pin-login.php "{\"user_id\":$uKumar,\"pin\":\"3333\"}" >/dev/null; check "waiter masuk (Pro)" "$(st w)" 200
get w waiter/index.php >/dev/null; check "halaman waiter (Pro)" "$(st w)" 200
PRO=$(db "select plan_id from subscriptions where vendor_id=$K2 order by id desc limit 1"); BASIC=$(db "select id from plans where code='basic'")
db "update subscriptions set plan_id=$BASIC where vendor_id=$K2"
get w waiter/index.php >/dev/null; check "turun pelan: halaman waiter -> 403 serta-merta" "$(st w)" 403
rm -f $J/w2*; grep kp_device $J/w > $J/w2; token w2 cashier/login.php > $J/w2.tk
r=$(post w2 api/auth/pin-login.php "{\"user_id\":$uKumar,\"pin\":\"3333\"}"); echo "$r"; check "tanpa waiter_app: waiter tidak boleh log masuk" "$(st w2)" 403
r=$(get w2 api/auth/pin-staff.php); check "tanpa waiter_app: senarai nama waiter kosong" "$(echo $r | grep -o '"staff":\[\]')" '"staff":[]'
db "update subscriptions set plan_id=$PRO where vendor_id=$K2"
echo "JUMLAH: $PASS lulus, $FAIL gagal"
