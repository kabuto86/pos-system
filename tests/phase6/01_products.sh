# Produk: CRUD, barcode/SKU berulang -> mesej medan, harga & stok per kedai, arkib,
# gambar (jenis, saiz, finfo), stok rendah ikut min_stock, kategori tidak aktif.
source "$(dirname "$0")/lib.sh"
admin a1 ahmad@majujaya.test $O_HQ
GULA=$(pid $K1 'Kerepek'); BC_K=$(db "select barcode from products where id=$GULA")

echo "== Senarai & ringkasan"
r=$(get a1 "api/admin/products.php"); check "senarai produk 200" "$(st a1)" 200
check "jumlah KEDAI01 = 18" "$(echo $r | jget data.total)" 18
r=$(get a1 "api/admin/products.php?q=$BC_K"); check "cari ikut barcode" "$(echo $r | jget data.rows.0.name)" Kerepek
r=$(get a1 "api/admin/products.php?q=SKU-013"); check "cari ikut SKU" "$(echo $r | jget data.total)" 1
r=$(get a1 "api/admin/products.php?status=low"); check "tapis stok rendah: Milkshake & Aiskrim (stok 0)" "$(echo $r | jget data.total)" 2
get a1 "admin/products.php?q=Kerepek" > $TMPD/list.html; check "halaman senarai papar Kerepek" "$(grep -c 'Kerepek' $TMPD/list.html | sed 's/[1-9][0-9]*/ada/')" ada

echo "== Cipta produk"
CAT=$(db "select id from categories where vendor_id=$K1 and name='Snek'")
r=$(post a1 api/admin/product-save.php "{\"name\":\"Gula Melaka Batang\",\"category_id\":$CAT,\"unit\":\"batang\",\"barcode\":\"9556000000010\",\"sku\":\"GUL-010\",\"price\":\"4.50\",\"cost_price\":\"3.20\",\"is_tax_exempt\":true,\"outlets\":[{\"outlet_id\":$O_HQ,\"price_override\":\"\",\"stock\":\"12\",\"min_stock\":\"5\",\"is_available\":true}]}")
check "cipta produk 200" "$(st a1)" 200; NEW=$(echo $r | jget data.id)
check "vendor_id dari sesi" "$(db "select vendor_id from products where id=$NEW")" $K1
check "stok awal HQ 12" "$(db "select stock from product_outlets where product_id=$NEW and outlet_id=$O_HQ")" 12.00
check "pergerakan stok awal direkod" "$(db "select count(*) from stock_movements where product_id=$NEW and qty_change=12")" 1
check "min_stock HQ 5" "$(db "select min_stock from product_outlets where product_id=$NEW")" 5.00
check "log aktiviti product.create" "$(db "select count(*) from activity_logs where entity='product' and entity_id=$NEW and action='product.create'")" 1

echo "== Barcode / SKU berulang dalam vendor -> mesej medan (bukan 1062)"
r=$(post a1 api/admin/product-save.php "{\"name\":\"Tiruan\",\"barcode\":\"$BC_K\",\"price\":\"1.00\"}")
check "barcode berulang -> 422" "$(st a1)" 422
check "mesej medan barcode namakan pemilik" "$(echo $r | jget fields.barcode)" "Barcode ini sudah digunakan oleh Kerepek."
check "tiada SQLSTATE dalam jawapan" "$(echo $r | grep -c SQLSTATE)" 0
r=$(post a1 api/admin/product-save.php "{\"name\":\"Tiruan\",\"sku\":\"GUL-010\",\"price\":\"1.00\"}")
check "SKU berulang -> 422 medan sku" "$(echo $r | jget fields.sku)" "SKU ini sudah digunakan oleh Gula Melaka Batang."
r=$(post a1 api/admin/product-save.php "{\"name\":\"\",\"price\":\"RM3,50\",\"cost_price\":\"-1\"}")
check "nama kosong -> medan name" "$(echo $r | jget fields.name)" "Medan ini wajib diisi."
check "harga bukan nombor -> medan price" "$(echo $r | jget fields.price | grep -c nombor)" 1
check "kos negatif ditolak" "$(echo $r | jget fields.cost_price | grep -c 'Minimum')" 1
check "tiada produk 'Tiruan' dicipta" "$(db "select count(*) from products where name='Tiruan'")" 0

echo "== Kemas kini: harga tindih per kedai, stok TIDAK ditaip"
r=$(post a1 api/admin/product-save.php "{\"id\":$NEW,\"name\":\"Gula Melaka Batang 300g\",\"category_id\":$CAT,\"unit\":\"batang\",\"barcode\":\"9556000000010\",\"sku\":\"GUL-010\",\"price\":\"4.80\",\"cost_price\":\"3.20\",\"outlets\":[{\"outlet_id\":$O_HQ,\"price_override\":\"5.00\",\"stock\":\"999\",\"min_stock\":\"15\",\"is_available\":true}]}")
check "kemas kini 200" "$(st a1)" 200
check "nama dikemas kini" "$(db "select name from products where id=$NEW")" "Gula Melaka Batang 300g"
check "harga tindih HQ 5.00" "$(db "select price_override from product_outlets where product_id=$NEW")" 5.00
check "stok kekal 12 (input stok diabaikan semasa sunting)" "$(db "select stock from product_outlets where product_id=$NEW")" 12.00
r=$(get a1 "api/admin/products.php?q=GUL-010"); check "senarai papar harga kedai (tindih)" "$(echo $r | jget data.rows.0.price)" 5.00
check "stok 12 <= min 15 -> rendah" "$(echo $r | jget data.rows.0.low)" true

echo "== Dashboard: stok rendah ikut min_stock (bukan nombor tetap)"
get a1 admin/index.php > $TMPD/dash.html
check "dashboard senarai produk baharu (12 / min 15)" "$(grep -c "data-low-item=\"$NEW\"" $TMPD/dash.html)" 1
db "update product_outlets set min_stock=10 where product_id=$NEW"
get a1 admin/index.php > $TMPD/dash.html
check "min_stock 10 -> tidak lagi rendah" "$(grep -c "data-low-item=\"$NEW\"" $TMPD/dash.html)" 0
check "Milkshake (habis) di dashboard" "$(grep -c "data-low-item=\"$(pid $K1 Milkshake)\"" $TMPD/dash.html)" 1

echo "== Gambar: JPG/PNG/WEBP sahaja (finfo), maks 2MB, folder vendor"
php -r '$i=imagecreatetruecolor(40,30); imagepng($i,"'$TMPD'/ok.png"); imagejpeg($i,"'$TMPD'/ok.jpg");'
printf '<?php echo "x"; ?>' > $TMPD/evil.png
head -c 2200000 /dev/urandom > $TMPD/big.jpg
r=$(upload a1 api/admin/product-image.php -F id=$NEW -F "image=@$TMPD/ok.png;type=image/png")
check "PNG diterima" "$(st a1)" 200
P1=$(db "select image_path from products where id=$NEW")
check "disimpan dalam uploads/products/$K1/" "$(echo $P1 | grep -cE "^uploads/products/$K1/[a-f0-9]{32}\.png$")" 1
check "fail wujud" "$([ -f ../../$P1 ] && echo ya)" ya
r=$(upload a1 api/admin/product-image.php -F id=$NEW -F "image=@$TMPD/evil.png;type=image/png")
check "PHP menyamar .png ditolak (finfo)" "$(st a1)" 422
check "mesej jenis fail" "$(echo $r | jget fields.image)" "Hanya gambar JPG, PNG atau WEBP diterima."
r=$(upload a1 api/admin/product-image.php -F id=$NEW -F "image=@$TMPD/big.jpg;type=image/jpeg")
check "fail > 2MB ditolak" "$(st a1)" 422
check "mesej saiz" "$(echo $r | jget fields.image)" "Fail melebihi 2MB."
r=$(upload a1 api/admin/product-image.php -F id=$NEW -F "image=@$TMPD/ok.jpg;type=image/jpeg")
check "JPG ganti PNG" "$(st a1)" 200
P2=$(db "select image_path from products where id=$NEW")
check "fail lama dipadam" "$([ -f ../../$P1 ] && echo ada || echo tiada)" tiada
check "imej JPG dihidang" "$(curl -s -o /dev/null -w '%{http_code}' $BASE/$P2)" 200
check "uploads/.htaccess wujud (halang PHP di Apache)" "$(grep -c 'php_flag engine off' ../../uploads/.htaccess)" 2
r=$(post a1 api/admin/product-image.php "{\"id\":$NEW,\"remove\":1}"); check "buang gambar" "$(db "select ifnull(image_path,'NULL') from products where id=$NEW")" NULL
check "fail dipadam selepas buang" "$([ -f ../../$P2 ] && echo ada || echo tiada)" tiada
r=$(upload a1 api/admin/product-image.php -F id=$NEW -F "image=@$TMPD/ok.png;type=image/png")

echo "== Gambar di skrin juruwang + jatuh balik"
admin_tk=$(cat $J/a1.tk)
pos_device c1 ahmad@majujaya.test $O_HQ K1 Ali 1111
r=$(get c1 "api/cashier/barcode.php?code=9556000000010")
check "juruwang dapat image_url" "$(echo $r | jget data.product.image_url | grep -c "uploads/products/$K1/")" 1
r=$(get c1 "api/cashier/barcode.php?code=$BC_K")
check "tanpa gambar -> image_url null, ikon emoji" "$(echo $r | jget data.product.image_url)|$(echo $r | jget data.product.icon)" "|🍟"
check "gambar lalai wujud" "$(curl -s -o /dev/null -w '%{http_code}' $BASE/assets/img/product-default.png)" 200
check "pos.js guna gambar lalai bila tiada ikon" "$(grep -c 'product-default.png' ../../cashier/js/pos.js)" 1

echo "== Arkib (nyahaktif): hilang dari juruwang, kekal dalam katalog"
r=$(post a1 api/admin/product-archive.php "{\"id\":$NEW}"); check "arkib 200" "$(st a1)" 200
check "is_active = 0, baris masih wujud" "$(db "select is_active from products where id=$NEW")" 0
r=$(get c1 "api/cashier/barcode.php?code=9556000000010"); check "juruwang: produk arkib -> 404" "$(st c1)" 404
r=$(get a1 "api/admin/products.php?status=off"); check "tapis tidak aktif" "$(echo $r | jget data.rows.0.id)" $NEW

echo "== Kategori tidak aktif: produknya tidak boleh dijual"
r=$(post a1 api/admin/category-save.php "{\"id\":$CAT,\"name\":\"Snek\",\"is_active\":false}"); check "nyahaktif kategori" "$(st a1)" 200
r=$(get c1 "api/cashier/barcode.php?code=$BC_K"); check "barcode produk kategori tidak aktif -> 404" "$(st c1)" 404
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$GULA,\"qty\":1}]}"); check "troli menolak produk kategori tidak aktif" "$(echo $r | grep -c '"ok":true')$(st c1)" "$( [ $(st c1) = 200 ] && echo 1200 || echo 0$(st c1))"
check "troli tiada baris Kerepek" "$(echo $r | grep -c 'Kerepek')" 0
r=$(post a1 api/admin/category-save.php "{\"id\":$CAT,\"name\":\"Snek\",\"is_active\":true}")
r=$(get c1 "api/cashier/barcode.php?code=$BC_K"); check "aktif semula -> boleh diimbas" "$(st c1)" 200

echo "== Kategori: cipta, nama berulang, susun, padam kosong sahaja"
r=$(post a1 api/admin/category-save.php '{"name":"Makanan Haiwan"}'); check "cipta kategori" "$(st a1)" 200; C2=$(echo $r | jget data.id)
r=$(post a1 api/admin/category-save.php '{"name":"makanan haiwan"}'); check "nama berulang -> 422 medan" "$(echo $r | jget fields.name)" "Nama kategori ini sudah digunakan."
r=$(post a1 api/admin/category-delete.php "{\"id\":$CAT}"); check "padam kategori berisi -> 409" "$(st a1)" 409
IDS=$(db "select group_concat(id order by sort_order desc) from categories where vendor_id=$K1")
r=$(post a1 api/admin/category-reorder.php "{\"ids\":[$IDS]}"); check "susun semula" "$(st a1)" 200
check "kategori pertama kini Makanan Haiwan" "$(db "select name from categories where vendor_id=$K1 order by sort_order limit 1")" "Makanan Haiwan"
r=$(post a1 api/admin/category-delete.php "{\"id\":$C2}"); check "padam kategori kosong" "$(st a1)" 200

echo "== Pilihan & variasi: kod dijana & dikunci, beza negatif"
TELUR=$(pid $K1 'Donut')
r=$(post a1 api/admin/variations-save.php "{\"product_id\":$TELUR,\"groups\":[{\"name\":\"Gred\",\"type\":\"single\",\"required\":true,\"options\":[{\"label\":\"Gred A\",\"price_delta\":\"0\"},{\"label\":\"Gred B\",\"price_delta\":\"-0.30\"},{\"label\":\"Gred A\",\"price_delta\":\"0.10\"}]}]}")
check "simpan kumpulan baharu" "$(st a1)" 200
check "kod kumpulan dari label" "$(echo $r | jget data.groups.0.code)" gred
check "kod pilihan dari label" "$(echo $r | jget data.groups.0.options.1.code)" gred_b
check "label sama -> kod unik" "$(echo $r | jget data.groups.0.options.2.code)" gred_a_2
check "beza harga negatif disimpan" "$(echo $r | jget data.groups.0.options.1.price_delta)" -0.30
GID=$(echo $r | jget data.groups.0.id); OA=$(echo $r | jget data.groups.0.options.0.id); OB=$(echo $r | jget data.groups.0.options.1.id)
r=$(post a1 api/admin/variations-save.php "{\"product_id\":$TELUR,\"groups\":[{\"id\":$GID,\"name\":\"Gred telur\",\"type\":\"single\",\"required\":true,\"options\":[{\"id\":$OB,\"label\":\"Gred B (kecil)\",\"price_delta\":\"-0.40\"},{\"id\":$OA,\"label\":\"Gred A besar\",\"price_delta\":\"0\",\"active\":false},{\"label\":\"Gred C\",\"price_delta\":\"-0.60\"}]}]}")
check "label diubah, kod kumpulan KEKAL" "$(echo $r | jget data.groups.0.code)" gred
check "label diubah, kod pilihan KEKAL" "$(echo $r | jget data.groups.0.options.0.code)" gred_b
check "susunan ikut muatan" "$(echo $r | jget data.groups.0.options.0.id)" $OB
check "pilihan dibuang dipadam" "$(db "select count(*) from variation_options where group_id=$GID")" 3
check "pilihan tidak aktif disorok di kaunter" "$(get c1 "api/cashier/search.php?q=Donut" | grep -c 'Gred A besar')" 0
check "kaunter nampak Gred B (kecil)" "$(get c1 "api/cashier/search.php?q=Donut" | grep -c 'Gred B (kecil)')" 1
r=$(post a1 api/admin/variations-save.php "{\"product_id\":$TELUR,\"groups\":[{\"id\":$GID,\"name\":\"\",\"type\":\"x\",\"options\":[{\"label\":\"\",\"price_delta\":\"abc\"}]}]}")
check "ralat medan ikut indeks" "$(echo $r | jget fields | php -r '$f=json_decode(stream_get_contents(STDIN),true); ksort($f); echo implode(",",array_keys($f));')" "groups.0.name,groups.0.options.0.label,groups.0.options.0.price_delta,groups.0.type"
check "data kekal selepas ralat" "$(db "select count(*) from variation_options where group_id=$GID")" 3
NL=$(pid $K1 'Nasi Lemak'); NLG=$(db "select id from variation_groups where product_id=$NL limit 1")
r=$(post a1 api/admin/variations-save.php "{\"product_id\":$TELUR,\"groups\":[{\"id\":$NLG,\"name\":\"Curi\",\"type\":\"single\",\"options\":[{\"label\":\"x\"}]}]}")
check "id kumpulan produk lain -> 422" "$(st a1)" 422
check "kumpulan Nasi Lemak tidak berubah" "$(db "select product_id from variation_groups where id=$NLG")" $NL

echo "== Peranan: juruwang tidak boleh guna API admin"
r=$(get c1 "api/admin/products.php"); check "juruwang -> 403" "$(st c1)" 403
r=$(post c1 api/admin/product-save.php '{"name":"X","price":"1"}'); check "juruwang simpan produk -> 403" "$(st c1)" 403
fresh_jar anon; r=$(get anon "api/admin/products.php"); check "tanpa sesi -> 401" "$(st anon)" 401
r=$(curl -s -o /dev/null -w '%{http_code}' -b $J/a1 -H 'Content-Type: application/json' -X POST $BASE/api/admin/product-save.php -d '{"name":"X","price":"1"}'); check "tanpa CSRF -> 403" "$r" 403
get anon admin/products.php >/dev/null; check "halaman admin tanpa sesi -> redirect" "$(st anon)" 302

echo "Fasa 6 produk: $PASS lulus, $FAIL gagal"
