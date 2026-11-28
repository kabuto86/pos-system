# Kebocoran KEDAI01 <-> KEDAI02: barcode sama dua vendor, produk eksklusif,
# vendor_id/outlet_id dalam input diabaikan, kedai sama vendor (Bangi/Kajang)
source "$(dirname "$0")/lib.sh"
reset_state
pos_device c1 ahmad@majujaya.test $O_HQ K1 Ali 1111
pos_device bg pakmat@selera.test $O_BGI K1 Ali 1111
pos_device kj pakmat@selera.test $O_KJG K1 Hafiz 1111

AM1=$(pid $K1 'Air Mineral'); AM2=$(pid $K2 'Air Mineral')
B=$(bc $AM1)

echo "== Barcode sama wujud dalam dua vendor"
check "barcode Air Mineral sama di KEDAI01 & KEDAI02" "$(bc $AM2)" "$B"
check "dua baris products dengan barcode itu" "$(db "select count(*) from products where barcode='$B'")" 2
r=$(get c1 "api/cashier/barcode.php?code=$B"); check "KEDAI01 jumpa produknya sendiri" "$(echo "$r" | jget data.product.id)" $AM1
r=$(get bg "api/cashier/barcode.php?code=$B"); check "KEDAI02 jumpa produknya sendiri" "$(echo "$r" | jget data.product.id)" $AM2
r=$(get c1 "api/cashier/search.php?q=$B"); check "carian KEDAI01: hanya id sendiri" "$(echo "$r" | php -r 'echo implode(",", array_column(json_decode(stream_get_contents(STDIN),true)["data"]["products"],"id"));')" $AM1
r=$(get bg "api/cashier/search.php?q=$B"); check "carian KEDAI02: hanya id sendiri" "$(echo "$r" | php -r 'echo implode(",", array_column(json_decode(stream_get_contents(STDIN),true)["data"]["products"],"id"));')" $AM2

echo "== Produk eksklusif setiap vendor"
CAT1=$(db "select id from categories where vendor_id=$K1 limit 1"); CAT2=$(db "select id from categories where vendor_id=$K2 limit 1")
db "insert into products (vendor_id, category_id, name, barcode, sku, price, is_active) values ($K1, $CAT1, 'Rahsia Maju Jaya', '9990000000011', 'RHS-K1', 9.90, 1);
    insert into product_outlets (vendor_id, outlet_id, product_id, stock, min_stock, is_available) values ($K1, $O_HQ, last_insert_id(), 10, 0, 1)"
db "insert into products (vendor_id, category_id, name, barcode, sku, price, is_active) values ($K2, $CAT2, 'Rahsia Selera', '9990000000028', 'RHS-K2', 8.80, 1);
    insert into product_outlets (vendor_id, outlet_id, product_id, stock, min_stock, is_available) values ($K2, $O_BGI, last_insert_id(), 10, 0, 1)"
r=$(get c1 "api/cashier/barcode.php?code=9990000000028"); check "KEDAI01 imbas barcode KEDAI02 -> 404" "$(st c1)" 404
check "mesej sama seperti barcode tiada" "$(echo "$r" | jget error)" "Barcode tidak dijumpai: 9990000000028"
check "tiada data produk dalam jawapan" "$(echo "$r" | grep -c 'Rahsia')" 0
r=$(get bg "api/cashier/barcode.php?code=9990000000011"); check "KEDAI02 imbas barcode KEDAI01 -> 404" "$(st bg)" 404
check "tiada data produk KEDAI01" "$(echo "$r" | grep -c 'Rahsia')" 0
r=$(get c1 "api/cashier/search.php?q=Rahsia"); check "carian KEDAI01 'Rahsia': hanya miliknya" "$(echo "$r" | names)" "Rahsia Maju Jaya"
r=$(get bg "api/cashier/search.php?q=Rahsia"); check "carian KEDAI02 'Rahsia': hanya miliknya" "$(echo "$r" | names)" "Rahsia Selera"
r=$(get c1 "api/cashier/search.php?q=RHS-K2"); check "KEDAI01 cari SKU KEDAI02 -> kosong" "$(echo "$r" | count)" 0
r=$(get bg "api/cashier/search.php?q=RHS-K1"); check "KEDAI02 cari SKU KEDAI01 -> kosong" "$(echo "$r" | count)" 0

echo "== vendor_id / outlet_id dalam URL diabaikan"
r=$(get bg "api/cashier/barcode.php?code=9990000000011&outlet_id=$O_HQ"); check "KEDAI02 + outlet_id HQ -> masih 404" "$(st bg)" 404
r=$(get bg "api/cashier/search.php?q=Rahsia&outlet_id=$O_HQ"); check "carian + outlet_id HQ -> milik KEDAI02 sahaja" "$(echo "$r" | names)" "Rahsia Selera"
r=$(get bg "api/cashier/barcode.php?code=$B&vendor_id=$K1"); check "KEDAI02 + vendor_id KEDAI01 -> produk KEDAI02" "$(echo "$r" | jget data.product.id)" $AM2

echo "== Kedai sama vendor: ketersediaan per kedai"
R2=$(pid $K2 'Rahsia Selera')
r=$(get kj "api/cashier/barcode.php?code=9990000000028"); check "Kajang: produk tiada di product_outlets Kajang -> 404" "$(st kj)" 404
r=$(get bg "api/cashier/barcode.php?code=9990000000028"); check "Bangi: tersedia -> 200" "$(echo "$r" | jget data.product.id)" $R2
db "insert into product_outlets (vendor_id, outlet_id, product_id, stock, min_stock, is_available) values ($K2, $O_KJG, $R2, 3, 0, 0)"
r=$(get kj "api/cashier/barcode.php?code=9990000000028"); check "Kajang is_available=0 -> 404" "$(st kj)" 404
r=$(get kj "api/cashier/search.php?q=Rahsia"); check "Kajang carian -> kosong" "$(echo "$r" | count)" 0

echo "== Troli: produk vendor lain dari imbasan tidak boleh dijual"
R1=$(pid $K1 'Rahsia Maju Jaya')
r=$(post bg api/cashier/cart.php "{\"items\":[{\"product_id\":$R1,\"qty\":1}]}"); check "KEDAI02 troli dengan id produk KEDAI01 -> 404" "$(st bg)" 404

db "delete from products where name like 'Rahsia %'"
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
