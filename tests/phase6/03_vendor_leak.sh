# Kebocoran KEDAI01 <-> KEDAI02: produk / kategori / variasi / gambar vendor lain
# -> 404 (mesej sama seperti id tiada), tiada data; import CSV tidak menyentuh
# data vendor lain walaupun barcode sama; vendor_id dalam input diabaikan.
source "$(dirname "$0")/lib.sh"
admin a1 ahmad@majujaya.test $O_HQ
admin a2 pakmat@selera.test $O_BGI
P1=$(pid $K1 'Burger'); P2=$(pid $K2 'Burger'); C2=$(db "select id from categories where vendor_id=$K2 limit 1")
db "update products set name='Rahsia KEDAI02' where id=$(pid $K2 'Kek Coklat')"
P2S=$(pid $K2 'Rahsia KEDAI02')
G2=$(db "select id from variation_groups where product_id=$P2 limit 1"); O2=$(db "select id from variation_options where group_id=$G2 limit 1")
MISSING=999999
php -r '$i=imagecreatetruecolor(8,8); imagepng($i,"'$TMPD'/ok.png");'

for dir in "a1:$K1:$P2:$C2" "a2:$K2:$P1:$(db "select id from categories where vendor_id=$K1 limit 1")"; do
  IFS=: read jar me other ocat <<< "$dir"
  echo "== $jar (vendor $me) cuba data vendor lain (produk $other, kategori $ocat)"
  r=$(get $jar "api/admin/product.php?id=$other"); check "$jar: product.php id vendor lain -> 404" "$(st $jar)" 404
  m1=$(echo $r | jget error); r=$(get $jar "api/admin/product.php?id=$MISSING"); check "$jar: mesej sama seperti id tiada" "$(echo $r | jget error)" "$m1"
  get $jar "admin/product-edit.php?id=$other" > $TMPD/miss.html; check "$jar: halaman sunting -> 404" "$(st $jar)" 404
  check "$jar: halaman 'Produk tidak dijumpai'" "$(grep -c 'Produk tidak dijumpai' $TMPD/miss.html | sed 's/[1-9][0-9]*/ada/')" ada
  check "$jar: tiada nama produk vendor lain dalam halaman" "$(grep -c 'Burger\|Rahsia' $TMPD/miss.html)" 0
  get $jar "admin/product-edit.php?id=$MISSING" > $TMPD/miss2.html
  check "$jar: halaman sama untuk id tiada" "$(diff <(grep -v csrf $TMPD/miss.html) <(grep -v csrf $TMPD/miss2.html) >/dev/null && echo sama)" sama
  get $jar "admin/variations.php?product=$other" >/dev/null; check "$jar: variations.php produk vendor lain -> 404" "$(st $jar)" 404
  r=$(get $jar "api/admin/variations.php?product_id=$other"); check "$jar: API variasi vendor lain -> 404" "$(st $jar)" 404
  before=$(db "select concat(name,price,ifnull(barcode,''),is_active) from products where id=$other")
  r=$(post $jar api/admin/product-save.php "{\"id\":$other,\"name\":\"Dirampas\",\"price\":\"0.01\"}"); check "$jar: simpan produk vendor lain -> 404" "$(st $jar)" 404
  r=$(post $jar api/admin/product-archive.php "{\"id\":$other}"); check "$jar: arkib produk vendor lain -> 404" "$(st $jar)" 404
  files0=$(ls ../../uploads/products/*/ 2>/dev/null | wc -l)
  r=$(upload $jar api/admin/product-image.php -F id=$other -F "image=@$TMPD/ok.png;type=image/png"); check "$jar: gambar produk vendor lain -> 404" "$(st $jar)" 404
  check "$jar: tiada fail baharu ditinggalkan dalam uploads/" "$(ls ../../uploads/products/*/ 2>/dev/null | wc -l)" "$files0"
  r=$(post $jar api/admin/variations-save.php "{\"product_id\":$other,\"groups\":[]}"); check "$jar: padam variasi vendor lain -> 404" "$(st $jar)" 404
  check "$jar: produk vendor lain tidak berubah" "$(db "select concat(name,price,ifnull(barcode,''),is_active) from products where id=$other")" "$before"
  r=$(post $jar api/admin/category-save.php "{\"id\":$ocat,\"name\":\"Dirampas\"}"); check "$jar: sunting kategori vendor lain -> 404" "$(st $jar)" 404
  r=$(post $jar api/admin/category-delete.php "{\"id\":$ocat}"); check "$jar: padam kategori vendor lain -> 404" "$(st $jar)" 404
  mine=$(db "select group_concat(id order by sort_order) from categories where vendor_id=$me")
  r=$(post $jar api/admin/category-reorder.php "{\"ids\":[$mine,$ocat]}"); check "$jar: susun dengan id kategori vendor lain -> 422" "$(st $jar)" 422
  r=$(post $jar api/admin/product-save.php "{\"name\":\"Bocor\",\"price\":\"1\",\"category_id\":$ocat}"); check "$jar: kategori vendor lain pada produk -> 422" "$(st $jar)" 422
done
check "kategori KEDAI02 tidak dinamakan semula" "$(db "select count(*) from categories where name='Dirampas'")" 0
check "tiada produk 'Bocor'" "$(db "select count(*) from products where name='Bocor'")" 0

echo "== Variasi: id kumpulan/pilihan vendor lain dalam muatan"
r=$(post a1 api/admin/variations-save.php "{\"product_id\":$P1,\"groups\":[{\"id\":$G2,\"name\":\"X\",\"type\":\"single\",\"options\":[{\"id\":$O2,\"label\":\"X\"}]}]}")
check "id kumpulan KEDAI02 -> 422" "$(st a1)" 422
check "kumpulan KEDAI02 tidak berubah" "$(db "select vendor_id from variation_groups where id=$G2")" $K2

echo "== Senarai KEDAI01 tidak nampak KEDAI02"
r=$(get a1 "api/admin/products.php?q=Rahsia"); check "carian 'Rahsia' oleh KEDAI01 kosong" "$(echo $r | jget data.total)" 0
get a1 admin/products.php > $TMPD/l1.html; check "halaman senarai KEDAI01 tiada 'Rahsia'" "$(grep -c Rahsia $TMPD/l1.html)" 0
get a1 admin/index.php > $TMPD/d1.html; check "dashboard KEDAI01 tiada 'Rahsia'" "$(grep -c Rahsia $TMPD/d1.html)" 0
get a1 admin/variations.php > $TMPD/v1.html; check "variasi KEDAI01 tiada 'Rahsia'" "$(grep -c Rahsia $TMPD/v1.html)" 0
r=$(get a1 api/admin/categories.php); check "kategori KEDAI01 sahaja" "$(echo $r | grep -o '"id":[0-9]*' | cut -d: -f2 | while read i; do db "select vendor_id from categories where id=$i"; done | sort -u)" $K1
r=$(get a2 "api/admin/products.php?q=Rahsia"); check "KEDAI02 nampak produknya sendiri" "$(echo $r | jget data.total)" 1

echo "== vendor_id / outlet_id dalam input"
r=$(post a1 api/admin/product-save.php "{\"vendor_id\":$K2,\"name\":\"Cubaan Vendor\",\"price\":\"1.00\"}")
check "vendor_id dalam badan diabaikan (produk milik KEDAI01)" "$(db "select vendor_id from products where name='Cubaan Vendor'")" $K1
r=$(post a1 api/admin/product-save.php "{\"name\":\"Cubaan Kedai\",\"price\":\"1.00\",\"outlets\":[{\"outlet_id\":$O_BGI,\"stock\":\"5\"}]}")
check "outlet_id vendor lain dalam outlets -> 422" "$(st a1)" 422
check "tiada baris product_outlets di kedai KEDAI02" "$(db "select count(*) from product_outlets po join products p on p.id=po.product_id where p.vendor_id=$K1 and po.outlet_id in ($O_BGI,$O_KJG)")" 0
r=$(get a1 "api/admin/products.php?vendor_id=$K2"); check "vendor_id dalam URL diabaikan" "$(echo $r | jget data.total)" "$(db "select count(*) from products where vendor_id=$K1")"

echo "== Import CSV tidak menyentuh data vendor lain"
BC2=$(db "select barcode from products where id=$P2")   # barcode Burger SAMA dalam dua vendor (seed)
cat > $TMPD/leak.csv <<CSV
nama,kategori,barcode,sku,harga,kos,unit,cukai,stok,stok_min
Burger Dirampas,Minuman,$BC2,,0.01,0.01,pcs,ya,5,
Barang Baharu K1,$(db "select name from categories where id=$C2"),9990000000001,,2.00,,pcs,ya,3,
CSV
before2=$(db "select concat(name,price) from products where id=$P2")
r=$(upload a1 api/admin/products-import.php -F "file=@$TMPD/leak.csv" -F mode=preview -F outlet_id=$O_BGI)
check "kedai stok = kedai KEDAI02 -> 404" "$(st a1)" 404
r=$(upload a1 api/admin/products-import.php -F "file=@$TMPD/leak.csv" -F mode=preview -F outlet_id=$O_HQ)
check "barcode sama dipadan dengan produk KEDAI01 sahaja" "$(echo $r | jget data.updates.0.id)" $P1
SUM=$(echo $r | jget data.checksum)
r=$(upload a1 api/admin/products-import.php -F "file=@$TMPD/leak.csv" -F mode=import -F outlet_id=$O_HQ -F checksum=$SUM)
check "import 200" "$(st a1)" 200
check "Burger KEDAI02 tidak berubah" "$(db "select concat(name,price) from products where id=$P2")" "$before2"
check "Burger KEDAI01 dikemas kini" "$(db "select name from products where id=$P1")" "Burger Dirampas"
check "produk baharu milik KEDAI01" "$(db "select vendor_id from products where barcode='9990000000001'")" $K1
check "kategori sama nama dicipta untuk KEDAI01, bukan guna id KEDAI02" "$(db "select p.category_id <> $C2 and c.vendor_id = $K1 from products p join categories c on c.id=p.category_id where p.barcode='9990000000001'")" 1
check "tiada pergerakan stok di kedai KEDAI02" "$(db "select count(*) from stock_movements where vendor_id=$K1 and outlet_id in ($O_BGI,$O_KJG)")" 0
r=$(upload a2 api/admin/products-import.php -F "file=@$TMPD/leak.csv" -F mode=preview -F outlet_id=$O_HQ)
check "KEDAI02 guna kedai KEDAI01 untuk import -> 404" "$(st a2)" 404

echo "Fasa 6 kebocoran: $PASS lulus, $FAIL gagal"
