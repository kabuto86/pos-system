# FindByBarcodeJob & SearchProductsJob: padanan tepat, variasi, 404, pengesahan, carian, had
source "$(dirname "$0")/lib.sh"
reset_state
pos_device c1 ahmad@majujaya.test $O_HQ K1 Ali 1111
pos_device kj pakmat@selera.test $O_KJG K1 Hafiz 1111

AM=$(pid $K1 'Air Mineral'); NL=$(pid $K1 'Nasi Lemak'); MS=$(pid $K1 'Milkshake'); KO=$(pid $K1 'Kopi O')

echo "== Imbas barcode (padanan tepat)"
r=$(get c1 "api/cashier/barcode.php?code=$(bc $AM)")
check "barcode Air Mineral -> 200" "$(st c1)" 200
check "produk betul" "$(echo "$r" | jget data.product.id)" $AM
check "harga kedai 1.20" "$(echo "$r" | jget data.product.price)" 1.20
check "stok kedai dipulangkan" "$(echo "$r" | jget data.product.stock)" "$(stock $O_HQ $AM)"
check "tiada variasi" "$(echo "$r" | jget data.product.variations)" "[]"
r=$(get c1 "api/cashier/barcode.php?code=%20$(bc $AM)%20%0A")
check "ruang / baris baharu dari pengimbas dibuang" "$(echo "$r" | jget data.product.id)" $AM
r=$(get c1 "api/cashier/barcode.php?code=$(bc $NL)")
check "produk bervariasi: 3 kumpulan dipulangkan (pelayar buka modal)" "$(echo "$r" | jget data.product.variations | php -r 'echo count(json_decode(stream_get_contents(STDIN)));')" 3
r=$(get c1 "api/cashier/barcode.php?code=$(bc $MS)")
check "stok 0 masih dijumpai (pelayar tolak tambah)" "$(echo "$r" | jget data.product.stock)" 0.00

echo "== Barcode tidak dijumpai / tidak sah"
r=$(get c1 "api/cashier/barcode.php?code=9551234000999"); check "barcode tiada -> 404" "$(st c1)" 404
check "mesej menyebut barcode" "$(echo "$r" | jget error)" "Barcode tidak dijumpai: 9551234000999"
B=$(bc $AM)
r=$(get c1 "api/cashier/barcode.php?code=${B:0:8}"); check "separuh barcode -> 404 (tepat sahaja)" "$(st c1)" 404
r=$(get c1 "api/cashier/barcode.php?code=SKU-011"); check "SKU bukan barcode -> 404" "$(st c1)" 404
r=$(get c1 "api/cashier/barcode.php?code="); check "kosong -> 422" "$(st c1)" 422
r=$(get c1 "api/cashier/barcode.php"); check "tiada parameter -> 422" "$(st c1)" 422
r=$(get c1 "api/cashier/barcode.php?code[]=1"); check "tatasusunan -> 422 (bukan 500)" "$(st c1)" 422
r=$(get c1 "api/cashier/barcode.php?code=$(printf '9%.0s' {1..65})"); check "65 aksara -> 422" "$(st c1)" 422
db "update product_outlets set is_available=0 where outlet_id=$O_HQ and product_id=$AM"
r=$(get c1 "api/cashier/barcode.php?code=$B"); check "tidak tersedia di kedai -> 404" "$(st c1)" 404
db "update product_outlets set is_available=1 where outlet_id=$O_HQ and product_id=$AM; update products set is_active=0 where id=$AM"
r=$(get c1 "api/cashier/barcode.php?code=$B"); check "produk tidak aktif -> 404" "$(st c1)" 404
db "update products set is_active=1 where id=$AM"

echo "== Harga kedai (price_override) ikut kedai peranti"
r=$(get kj "api/cashier/barcode.php?code=$(bc $(pid $K2 'Nasi Lemak'))")
check "Kajang: Nasi Lemak 5.00" "$(echo "$r" | jget data.product.price)" 5.00

echo "== Carian pantas: nama / barcode / SKU"
r=$(get c1 "api/cashier/search.php?q=nasi"); check "nama 'nasi' -> 200" "$(st c1)" 200
check "nama: Nasi Lemak" "$(echo "$r" | names)" "Nasi Lemak"
r=$(get c1 "api/cashier/search.php?q=KOPI"); check "tidak peka huruf besar" "$(echo "$r" | names)" "Kopi O"
check "variasi disertakan dalam hasil" "$(echo "$r" | jget data.products.0.variations | php -r 'echo count(json_decode(stream_get_contents(STDIN)));')" 2
r=$(get c1 "api/cashier/search.php?q=sku-011"); check "SKU tepat di atas" "$(echo "$r" | jget data.products.0.name)" "Air Mineral"
r=$(get c1 "api/cashier/search.php?q=${B:0:12}"); check "awalan barcode" "$(echo "$r" | names)" "Air Mineral"
r=$(get c1 "api/cashier/search.php?q=$(enc 'mee   goreng')"); check "ruang berganda dirapikan" "$(echo "$r" | names)" "Mee Goreng"
r=$(get c1 "api/cashier/search.php?q=milk"); check "stok habis tetap dipapar" "$(echo "$r" | jget data.products.0.stock)" 0.00
r=$(get c1 "api/cashier/search.php?q=ko"); check "nama bermula dengan teks di atas (Kopi O sebelum Kek Coklat)" "$(echo "$r" | jget data.products.0.name)" "Kopi O"
r=$(get c1 "api/cashier/search.php?q=%25"); check "'%' bukan kad bebas" "$(echo "$r" | count)" 0
r=$(get c1 "api/cashier/search.php?q=_"); check "'_' bukan kad bebas" "$(echo "$r" | count)" 0
r=$(get c1 "api/cashier/search.php?q=zzzz"); check "tiada padanan -> 200, senarai kosong" "$(st c1)/$(echo "$r" | count)" "200/0"
r=$(get c1 "api/cashier/search.php?q=%20"); check "kosong -> 422" "$(st c1)" 422
r=$(get c1 "api/cashier/search.php?q[]=a"); check "tatasusunan -> 422" "$(st c1)" 422
r=$(get c1 "api/cashier/search.php?q=$(printf 'a%.0s' {1..65})"); check "65 aksara -> 422" "$(st c1)" 422

echo "== Had 20 hasil + tanda 'more'"
CAT=$(db "select id from categories where vendor_id=$K1 limit 1")
for n in $(seq 1 25); do
  db "insert into products (vendor_id, category_id, name, price, is_active) values ($K1, $CAT, 'Ujian Had $n', 1.00, 1);
      insert into product_outlets (vendor_id, outlet_id, product_id, stock, min_stock, is_available) values ($K1, $O_HQ, last_insert_id(), 5, 0, 1)"
done
r=$(get c1 "api/cashier/search.php?q=$(enc 'Ujian Had')")
check "20 hasil sahaja" "$(echo "$r" | count)" 20
check "more = true" "$(echo "$r" | jget data.more)" true
r=$(get c1 "api/cashier/search.php?q=nasi"); check "more = false bila sedikit" "$(echo "$r" | jget data.more)" false
db "delete from product_outlets where product_id in (select id from products where vendor_id=$K1 and name like 'Ujian Had %'); delete from products where vendor_id=$K1 and name like 'Ujian Had %'"

echo "== Imbas sama dua kali -> satu baris kuantiti 2 (pelayan menggabung kunci sama)"
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$AM,\"qty\":1,\"option_ids\":[]},{\"product_id\":$AM,\"qty\":1,\"option_ids\":[]}]}")
check "1 baris" "$(echo "$r" | jget data.lines | php -r 'echo count(json_decode(stream_get_contents(STDIN)));')" 1
check "kuantiti 2" "$(echo "$r" | jget data.lines.0.qty)" 2

echo "== Sesi & peranan"
fresh_jar anon cashier/login.php
r=$(get anon "api/cashier/barcode.php?code=$B"); check "tanpa log masuk barcode -> 401" "$(st anon)" 401
r=$(get anon "api/cashier/search.php?q=nasi"); check "tanpa log masuk carian -> 401" "$(st anon)" 401

echo "== Mod skrin ikut business_type vendor"
p=$(page c1 cashier/index.php)
check "KEDAI01 (runcit): medan imbas ada" "$(echo "$p" | grep -c 'id="scanInput"')" 1
check "KEDAI01 (runcit): tiada grid jubin" "$(echo "$p" | grep -c 'id="productGrid"')" 0
check "KEDAI01: scan.js dimuat" "$(echo "$p" | grep -c 'js/scan.js')" 1
p=$(page kj cashier/index.php)
check "KEDAI02 (kedai makan): tiada medan imbas" "$(echo "$p" | grep -c 'id="scanInput"')" 0
check "KEDAI02: grid jubin kekal" "$(echo "$p" | grep -c 'id="productGrid"')" 1
check "tiada atribut style dalam halaman runcit" "$(page c1 cashier/index.php | grep -c ' style=')" 0

echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
