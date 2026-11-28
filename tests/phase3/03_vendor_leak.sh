# Kebocoran KEDAI01 <-> KEDAI02 (PROGRES: ujian setiap fasa). Dua arah.
source "$(dirname "$0")/lib.sh"
reset_state
pos_device c1 ahmad@majujaya.test $O_HQ K1 Ali 1111
pos_device c2 pakmat@selera.test $O_BGI K1 Ali 1111
pos_device kj pakmat@selera.test $O_KJG K1 Hafiz 1111

echo "== KEDAI01 cipta data"
AM1=$(pid $K1 'Air Mineral'); NL1=$(pid $K1 'Nasi Lemak'); R1=$(oid $NL1 lauk rendang); E1=$(oid $NL1 pedas extra)
r=$(post c1 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM1,\"qty\":1,\"note\":\"RAHSIA-K1\"}],\"payment_method_id\":$(mid $K1 cash),\"cash_received\":\"2\"}")
TX1=$(echo "$r" | jget data.id); RN1=$(echo "$r" | jget data.receipt_no); check "KEDAI01 jualan" "$(st c1)" 200
echo "== KEDAI02 cipta data"
AM2=$(pid $K2 'Air Mineral'); NL2=$(pid $K2 'Nasi Lemak'); B2=$(oid $NL2 lauk biasa); S2=$(oid $NL2 pedas sederhana)
r=$(post c2 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM2,\"qty\":1}],\"payment_method_id\":$(mid $K2 cash),\"cash_received\":\"2\"}")
TX2=$(echo "$r" | jget data.id); check "KEDAI02 jualan" "$(st c2)" 200

echo "== KEDAI02 tidak nampak / capai data KEDAI01"
r=$(get c2 api/cashier/products.php)
check "katalog KEDAI02 tiada id produk KEDAI01" "$(echo "$r" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo in_array('$AM1', array_column($d["data"]["products"],"id")) ? "bocor":"ok";')" ok
r=$(get c2 api/cashier/transactions.php); check "sejarah KEDAI02 tiada resit KEDAI01" "$(echo "$r" | grep -c "\"id\":$TX1,")" 0
r=$(get c2 "api/cashier/receipt.php?id=$TX1"); check "resit KEDAI01 melalui KEDAI02 -> 404" "$(st c2)" 404
check "tiada data dalam jawapan 404" "$(echo "$r" | grep -c "$RN1\|RAHSIA")" 0
r=$(post c2 api/cashier/cart.php "{\"items\":[{\"product_id\":$AM1,\"qty\":1}]}"); check "troli dengan produk KEDAI01 -> 404" "$(st c2)" 404
r=$(post c2 api/cashier/cart.php "{\"items\":[{\"product_id\":$NL2,\"qty\":1,\"option_ids\":[$R1,$E1]}]}"); check "pilihan variasi KEDAI01 pada produk KEDAI02 -> 422" "$(st c2)" 422
s=$(stock $O_HQ $AM1)
r=$(post c2 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM1,\"qty\":1}],\"payment_method_id\":$(mid $K2 cash),\"cash_received\":\"5\"}")
check "jual produk KEDAI01 dari KEDAI02 -> 404" "$(st c2)" 404
check "stok KEDAI01 tidak berubah" "$(stock $O_HQ $AM1)" "$s"
r=$(post c2 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM2,\"qty\":1}],\"payment_method_id\":$(mid $K1 cash),\"cash_received\":\"5\"}")
check "kaedah bayaran KEDAI01 -> 422" "$(st c2)" 422
r=$(post c2 api/cashier/checkout.php "{\"vendor_id\":$K1,\"outlet_id\":$O_HQ,\"terminal_id\":1,\"items\":[{\"product_id\":$AM2,\"qty\":1}],\"payment_method_id\":$(mid $K2 cash),\"cash_received\":\"5\"}")
TXI=$(echo "$r" | jget data.id)
check "vendor_id/outlet_id dalam input diabaikan" "$(db "select concat(vendor_id,'/',outlet_id) from transactions where id=$TXI")" "$K2/$O_BGI"

echo "== Arah sebaliknya: KEDAI01 -> KEDAI02"
r=$(get c1 "api/cashier/receipt.php?id=$TX2"); check "resit KEDAI02 melalui KEDAI01 -> 404" "$(st c1)" 404
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$NL2,\"qty\":1,\"option_ids\":[$B2,$S2]}]}"); check "troli produk KEDAI02 -> 404" "$(st c1)" 404
r=$(get c1 api/cashier/transactions.php); check "sejarah KEDAI01 tiada resit KEDAI02" "$(echo "$r" | grep -c "\"id\":$TX2,")" 0

echo "== Dua kedai satu vendor: Kajang tidak nampak resit Bangi"
r=$(get kj "api/cashier/receipt.php?id=$TX2"); check "resit Bangi dari peranti Kajang -> 404" "$(st kj)" 404
r=$(get kj api/cashier/transactions.php); check "sejarah Kajang tiada resit Bangi" "$(echo "$r" | grep -c "\"id\":$TX2,")" 0

echo "== Waiter: endpoint bayaran -> 403"
db "update terminals set device_token_hash=null where outlet_id=$O_BGI and code='W1'"
login a2 pakmat@selera.test; post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
post a2 api/devices/register.php "{\"outlet_id\":$O_BGI,\"terminal_id\":$(db "select id from terminals where outlet_id=$O_BGI and code='W1'")}" >/dev/null
cp $J/a2 $J/w; token w cashier/login.php > $J/w.tk
post w api/auth/pin-login.php "{\"user_id\":$(db "select id from users where full_name='Kumar'"),\"pin\":\"3333\"}" >/dev/null
r=$(post w api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM2,\"qty\":1}],\"payment_method_id\":$(mid $K2 cash),\"cash_received\":\"5\"}"); check "waiter checkout -> 403" "$(st w)" 403
r=$(post w api/cashier/cart.php "{\"items\":[{\"product_id\":$AM2,\"qty\":1}]}"); check "waiter kira troli kaunter -> 403" "$(st w)" 403
r=$(get w "api/cashier/receipt.php?id=$TX2"); check "waiter baca resit -> 403" "$(st w)" 403
r=$(get w api/cashier/transactions.php); check "waiter sejarah transaksi -> 403" "$(st w)" 403

echo "== Audit kod: tiada SQL dalam api/, setiap pertanyaan job Fasa 3 menapis vendor_id"
check "tiada SELECT/INSERT/UPDATE dalam api/" "$(grep -rliE '\b(select|insert|update|delete)\b.*\b(from|into|set)\b' ../../api | wc -l)" 0
check "tiada \$_POST/\$_GET vendor_id dalam api/ & jobs/" "$(grep -rn "_POST\['vendor_id'\]\|_GET\['vendor_id'\]" ../../api ../../jobs | wc -l)" 0
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
