# Jualan kaunter penuh: orders -> order_items -> transactions -> stock_movements,
# nombor resit per kedai, stok kekal berkurang, rollback bila gagal.
source "$(dirname "$0")/lib.sh"
reset_state
# Kosongkan sejarah demo HQ & BGI supaya nombor resit bermula dari awal (data demo; fresh --demo memulihkannya)
for O in $O_HQ $O_BGI; do
  db "delete sm from stock_movements sm where sm.outlet_id=$O; update transactions set ref_transaction_id=null where outlet_id=$O; delete from transactions where outlet_id=$O; delete from orders where outlet_id=$O; delete from shifts where outlet_id=$O;"
done
pos_device c1 ahmad@majujaya.test $O_HQ K1 Ali 1111
pos_device c2 pakmat@selera.test $O_BGI K1 Ali 1111

CASH1=$(mid $K1 cash); CARD1=$(mid $K1 card); CASH2=$(mid $K2 cash)
NL=$(pid $K1 'Nasi Lemak'); AM=$(pid $K1 'Air Mineral'); MS=$(pid $K1 'Milkshake'); BU=$(pid $K1 'Burger')
REND=$(oid $NL lauk rendang); EXTRA=$(oid $NL pedas extra)
NL2=$(pid $K2 'Nasi Lemak'); B2=$(oid $NL2 lauk biasa); S2=$(oid $NL2 pedas sederhana)

echo "== Nombor resit per kedai: KEDAI01 dan KEDAI02 kedua-duanya 0001"
s_nl=$(stock $O_HQ $NL); s_am=$(stock $O_HQ $AM)
r=$(post c1 api/cashier/checkout.php "{\"items\":[{\"product_id\":$NL,\"qty\":2,\"option_ids\":[$REND,$EXTRA],\"note\":\"bungkus asing\"},{\"product_id\":$AM,\"qty\":3,\"price\":\"0.01\"}],\"discount\":{\"type\":\"amount\",\"value\":\"1.00\"},\"payment_method_id\":$CASH1,\"cash_received\":\"30.00\",\"total\":\"0.01\"}")
echo "$r"
check "KEDAI01 jualan 200" "$(st c1)" 200
check "KEDAI01 resit K1-0001" "$(echo "$r" | jget data.receipt_no)" K1-0001
TX1=$(echo "$r" | jget data.id); OR1=$(echo "$r" | jget data.order_id)
# 2 x 9.30 + 3 x 1.20 = 18.60 + 3.60 = 22.20; cukai 18.60 x 6% = 1.12; diskaun 1.00 -> 22.32
check "jumlah dikira pelayan 22.32 (bukan 0.01 dari pelayar)" "$(echo "$r" | jget data.total)" 22.32
check "baki 30.00 - 22.32 = 7.68" "$(echo "$r" | jget data.change_amount)" 7.68
r=$(post c2 api/cashier/checkout.php "{\"items\":[{\"product_id\":$NL2,\"qty\":1,\"option_ids\":[$B2,$S2]}],\"payment_method_id\":$CASH2,\"cash_received\":\"5.00\"}")
check "KEDAI02 resit juga K1-0001 (per kedai, bukan global)" "$(echo "$r" | jget data.receipt_no)" K1-0001
TX2=$(echo "$r" | jget data.id)
r=$(post c1 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM,\"qty\":1}],\"payment_method_id\":$CARD1}")
check "KEDAI01 jualan kedua K1-0002" "$(echo "$r" | jget data.receipt_no)" K1-0002
check "kad: tiada wang diterima/baki" "$(echo "$r" | jget data.change_amount)" ""
check "nombor pesanan harian 0002" "$(echo "$r" | jget data.order_no)" 0002

echo "== Baris masuk ke 5 jadual dengan vendor_id betul"
check "orders: counter, paid, vendor KEDAI01" "$(db "select concat(vendor_id,'/',order_type,'/',status,'/',outlet_id) from orders where id=$OR1")" "$K1/counter/paid/$O_HQ"
check "orders.closed_at diisi" "$(db "select closed_at is not null from orders where id=$OR1")" 1
check "order_items: 2 baris, vendor KEDAI01" "$(db "select count(*) from order_items where order_id=$OR1 and vendor_id=$K1")" 2
check "order_items.paid_qty = qty" "$(db "select count(*) from order_items where order_id=$OR1 and paid_qty=qty")" 2
check "order_items nota disimpan" "$(db "select note from order_items where order_id=$OR1 and product_id=$NL")" "bungkus asing"
check "order_item_options: 2 pilihan" "$(db "select count(*) from order_item_options oio join order_items oi on oi.id=oio.order_item_id where oi.order_id=$OR1 and oio.vendor_id=$K1")" 2
check "transactions: vendor, kedai, syif, kaunter" "$(db "select concat(t.vendor_id,'/',t.outlet_id,'/',(t.shift_id=s.id),'/',t.terminal_id=s.terminal_id) from transactions t join shifts s on s.status='open' and s.outlet_id=t.outlet_id where t.id=$TX1")" "$K1/$O_HQ/1/1"
check "transactions: subjumlah/diskaun/cukai/jumlah" "$(db "select concat(subtotal,'/',manual_discount,'/',discount,'/',tax,'/',total,'/',discount_tax_mode) from transactions where id=$TX1")" "22.20/1.00/1.00/1.12/22.32/after_tax"
check "transaction_items: 2 baris, vendor KEDAI01" "$(db "select count(*) from transaction_items where transaction_id=$TX1 and vendor_id=$K1")" 2
check "transaction_items dirujuk ke order_items" "$(db "select count(*) from transaction_items where transaction_id=$TX1 and order_item_id is not null")" 2
check "transaction_items gambaran nama + harga unit" "$(db "select concat(product_name,'@',unit_price,'x',cast(qty as unsigned)) from transaction_items where transaction_id=$TX1 and product_id=$NL")" "Nasi Lemak@9.30x2"
check "transaction_item_options: 2, vendor KEDAI01" "$(db "select count(*) from transaction_item_options o join transaction_items i on i.id=o.item_id where i.transaction_id=$TX1 and o.vendor_id=$K1")" 2
check "transaction_orders menghubung pesanan" "$(db "select count(*) from transaction_orders where transaction_id=$TX1 and order_id=$OR1 and vendor_id=$K1")" 1
check "stock_movements: 2 baris jualan, vendor KEDAI01" "$(db "select count(*) from stock_movements where ref_order_id=$OR1 and vendor_id=$K1 and outlet_id=$O_HQ and type='sale'")" 2
check "stock_movements dirujuk ke resit" "$(db "select count(*) from stock_movements where ref_order_id=$OR1 and ref_transaction_id=$TX1")" 2
check "stock_movements balance_after betul" "$(db "select balance_after from stock_movements where ref_order_id=$OR1 and product_id=$NL")" "$(php -r "printf('%.2f', $s_nl-2);")"
check "KEDAI02 transaksi bervendor KEDAI02" "$(db "select vendor_id from transactions where id=$TX2")" "$K2"
check "KEDAI02 stock_movements bervendor KEDAI02" "$(db "select count(*) from stock_movements where ref_transaction_id=$TX2 and vendor_id=$K2 and outlet_id=$O_BGI")" 1

echo "== Stok kekal berkurang selepas muat semula"
check "stok Nasi Lemak HQ -2" "$(stock $O_HQ $NL)" "$(php -r "printf('%.2f', $s_nl-2);")"
check "stok Air Mineral HQ -4" "$(stock $O_HQ $AM)" "$(php -r "printf('%.2f', $s_am-4);")"
fresh=$(get c1 api/cashier/products.php | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["data"]["products"] as $p) if($p["name"]=="Air Mineral") echo $p["stock"];')
check "katalog baharu (refresh) papar stok berkurang" "$fresh" "$(php -r "printf('%.2f', $s_am-4);")"
check "stok KEDAI02 Bangi tidak terjejas oleh jualan KEDAI01" "$(stock $O_BGI $NL2)" "$(db "select stock from product_outlets where outlet_id=$O_BGI and product_id=$NL2")"

echo "== Gagal = tiada apa ditulis (DB transaction)"
before=$(db "select concat((select count(*) from orders where outlet_id=$O_HQ),'/',(select count(*) from transactions where outlet_id=$O_HQ),'/',(select count(*) from stock_movements where outlet_id=$O_HQ))")
s_bu=$(stock $O_HQ $BU)
r=$(post c1 api/cashier/checkout.php "{\"items\":[{\"product_id\":$BU,\"qty\":1,\"option_ids\":[$(oid $BU patty ayam)]},{\"product_id\":$MS,\"qty\":1}],\"payment_method_id\":$CASH1,\"cash_received\":\"50\"}")
echo "$r"
check "Milkshake stok 0 -> 409" "$(st c1)" 409
check "stok Burger tidak ditolak (rollback)" "$(stock $O_HQ $BU)" "$s_bu"
r=$(post c1 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM,\"qty\":1}],\"payment_method_id\":$CASH1,\"cash_received\":\"1.00\"}")
check "tunai kurang -> 422" "$(st c1)" 422
r=$(post c1 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM,\"qty\":1}],\"payment_method_id\":$CASH1}")
check "tunai tanpa amaun -> 422" "$(st c1)" 422
r=$(post c1 api/cashier/checkout.php "{\"items\":[],\"payment_method_id\":$CASH1,\"cash_received\":\"5\"}")
check "troli kosong -> 422" "$(st c1)" 422
check "tiada pesanan/transaksi/pergerakan separuh jalan" "$(db "select concat((select count(*) from orders where outlet_id=$O_HQ),'/',(select count(*) from transactions where outlet_id=$O_HQ),'/',(select count(*) from stock_movements where outlet_id=$O_HQ))")" "$before"
r=$(post c1 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM,\"qty\":1}],\"payment_method_id\":$CASH1,\"cash_received\":\"2.00\"}")
check "selepas gagal, nombor resit tidak melompat: K1-0003" "$(echo "$r" | jget data.receipt_no)" K1-0003

echo "== Resit & sejarah"
r=$(get c1 "api/cashier/receipt.php?id=$TX1")
check "resit 200" "$(st c1)" 200
check "resit kedai & juruwang" "$(echo "$r" | jget data.shop_name)/$(echo "$r" | jget data.cashier_name)" "Kedai Runcit Maju Jaya/Ali"
check "resit 2 item, baki 7.68" "$(echo "$r" | jget data.items | php -r 'echo count(json_decode(stream_get_contents(STDIN)));')/$(echo "$r" | jget data.change_amount)" "2/7.68"
check "label resit dalam bahasa vendor (ms)" "$(echo "$r" | jget data.labels.total)" JUMLAH
db "update settings set setting_value='en' where vendor_id=$K1 and outlet_id is null and setting_key='default_language'"
check "vendor tukar bahasa en -> label resit en" "$(get c1 "api/cashier/receipt.php?id=$TX1" | jget data.labels.total)" TOTAL
db "update settings set setting_value='ms' where vendor_id=$K1 and outlet_id is null and setting_key='default_language'"
r=$(get c1 "api/cashier/transactions.php")
check "sejarah syif: 3 resit" "$(echo "$r" | jget data.summary.count)" 3
check "sejarah terbaru dahulu" "$(echo "$r" | jget data.rows.0.receipt_no)" K1-0003
check "carian no resit" "$(get c1 'api/cashier/transactions.php?q=0001' | jget data.rows | php -r 'echo count(json_decode(stream_get_contents(STDIN)));')" 1
check "tapis void: kosong" "$(get c1 'api/cashier/transactions.php?status=void' | jget data.rows)" "[]"

echo "== Syif: laporan tutup syif termasuk jualan"
S=$(db "select id from shifts where outlet_id=$O_HQ and status='open'")
r=$(get c1 "api/shift/report.php?shift_id=$S")
check "laporan syif 3 transaksi" "$(echo "$r" | jget data.transactions)" 3
check "tunai sepatutnya 100 + 22.32 + 1.20 = 123.52" "$(echo "$r" | jget data.expected_cash)" 123.52

echo "== Tanpa syif / peranan"
r=$(post c1 api/shift/close.php "{\"shift_id\":$S,\"closing_cash\":\"123.52\"}"); check "tutup syif" "$(st c1)" 200
r=$(post c1 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM,\"qty\":1}],\"payment_method_id\":$CASH1,\"cash_received\":\"2\"}")
check "jual tanpa syif terbuka -> 409" "$(st c1)" 409
check "sejarah tanpa syif: kosong" "$(get c1 api/cashier/transactions.php | jget data.summary.count)" 0
r=$(get c1 cashier/index.php); check "skrin jualan tanpa syif -> ke shift.php" "$(st c1)" 302
login a1 ahmad@majujaya.test; post a1 api/auth/select-outlet.php "{\"outlet_id\":$O_HQ}" >/dev/null
r=$(post a1 api/cashier/checkout.php "{\"items\":[{\"product_id\":$AM,\"qty\":1}],\"payment_method_id\":$CASH1,\"cash_received\":\"2\"}")
check "admin tanpa peranti kaunter -> 409" "$(st a1)" 409
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
