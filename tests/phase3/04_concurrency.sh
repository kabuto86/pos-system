# SELECT ... FOR UPDATE: dua kaunter jual item terakhir serentak -> satu berjaya, satu 409.
source "$(dirname "$0")/lib.sh"
reset_state
pos_device c2 pakmat@selera.test $O_BGI K1 Ali 1111
# Kaunter kedua di Bangi (K2) untuk jualan serentak
login a2 pakmat@selera.test; post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
r=$(post a2 api/devices/register.php "{\"outlet_id\":$O_BGI,\"terminal_id\":$(db "select coalesce((select id from terminals where outlet_id=$O_BGI and code='K2'),0)"),\"name\":\"Kaunter 2\",\"type\":\"cashier\"}")
cp $J/a2 $J/c3; token c3 cashier/login.php > $J/c3.tk
post c3 api/auth/pin-login.php "{\"user_id\":$(db "select id from users where vendor_id=$K2 and outlet_id=$O_BGI and full_name='Aisyah'"),\"pin\":\"2222\"}" >/dev/null
post c3 api/shift/open.php '{"opening_float":"50.00"}' >/dev/null; token c3 cashier/index.php > $J/c3.tk

DN=$(pid $K2 'Donut'); CASH=$(mid $K2 cash)
db "update product_outlets set stock=1 where outlet_id=$O_BGI and product_id=$DN"
BODY="{\"items\":[{\"product_id\":$DN,\"qty\":1}],\"payment_method_id\":$CASH,\"cash_received\":\"10\"}"
for i in 1 2 3 4 5; do
  db "update product_outlets set stock=1 where outlet_id=$O_BGI and product_id=$DN"
  post c2 api/cashier/checkout.php "$BODY" >/dev/null & post c3 api/cashier/checkout.php "$BODY" >/dev/null & wait
  codes=$(echo "$(st c2) $(st c3)" | tr ' ' '\n' | sort | tr '\n' ' ')
  check "pusingan $i: satu 200, satu 409" "$codes" "200 409 "
  check "pusingan $i: stok tidak negatif (0)" "$(stock $O_BGI $DN)" 0.00
done
AM=$(pid $K2 'Air Mineral')
BODY2="{\"items\":[{\"product_id\":$AM,\"qty\":1}],\"payment_method_id\":$CASH,\"cash_received\":\"5\"}"
for i in 1 2 3 4 5; do
  post c2 api/cashier/checkout.php "$BODY2" >/dev/null & post c3 api/cashier/checkout.php "$BODY2" >/dev/null & wait
  check "serentak tanpa konflik stok $i: kedua-dua 200" "$(st c2) $(st c3)" "200 200"
done
check "nombor pesanan harian Bangi unik" "$(db "select count(*) - count(distinct order_no) from orders where outlet_id=$O_BGI and business_day=(select max(business_day) from orders where outlet_id=$O_BGI)")" 0
check "resit Bangi unik (tiada pendua)" "$(db "select count(*) - count(distinct receipt_no) from transactions where outlet_id=$O_BGI")" 0
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
