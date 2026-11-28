# Import CSV: pratonton tidak menyimpan apa-apa, barcode sedia ada dikemas kini
# (lalai) atau dilangkau, stok hanya untuk produk baharu, kategori baharu dicipta
# automatik, checksum mesti sepadan, ralat setiap baris.
source "$(dirname "$0")/lib.sh"
admin a1 ahmad@majujaya.test $O_HQ
BC_AIR=$(db "select barcode from products where vendor_id=$K1 and name='Air Mineral'")
BC_JUS=$(db "select barcode from products where vendor_id=$K1 and name='Jus Oren'")
STOCK_AIR=$(db "select stock from product_outlets po join products p on p.id=po.product_id where p.vendor_id=$K1 and p.name='Air Mineral'")
CSV=$TMPD/import.csv
printf '\xEF\xBB\xBF' > $CSV
cat >> $CSV <<CSV
nama,kategori,barcode,sku,harga,kos,unit,cukai,stok,stok_min
Beras Super 5kg,Barang Kering,9556123400028,BRS-005,13.00,11.50,beg,tidak,22,10
"Minyak Masak, 2kg",Barang Kering,9556777100012,MYK-002,12.50,11.20,botol,tidak,6,10
Air Mineral 1.5L,Minuman,$BC_AIR,,1.30,0.60,botol,tidak,999,
Jus Oren,Minuman,$BC_JUS,,3.00,1.60,botol,ya,,
Kicap Manis 340ml,Barang Kering,9556100000018,,,2.00,botol,ya,10,
Sardin Tin 425g,Barang Kering,9556100200425,,6.50,,tin,ya,5,
Sardin Tin 425g (Pedas),Barang Kering,9556100200425,,6.90,,tin,ya,5,
Teh Celup 100 Uncang,Minuman Panas,,TEH-100,"RM3,50",,kotak,ya,,

Ubat Nyamuk Lingkar,Kebersihan,,UBN-001,4.90,,kotak,Y,,
,Kebersihan,,,1.00,,,,,
Serbuk Kopi 200g,Minuman Panas,,KOPI-200,8.90,7.00,pek,ya,30,12
CSV
PRODUCTS0=$(db "select count(*) from products where vendor_id=$K1")
CATS0=$(db "select count(*) from categories where vendor_id=$K1")

echo "== Pratonton: tiada apa disimpan"
r=$(upload a1 api/admin/products-import.php -F "file=@$CSV;type=text/csv" -F mode=preview -F dup=update -F outlet_id=$O_HQ)
check "pratonton 200" "$(st a1)" 200
check "baharu = 3 (Beras, Minyak, Kopi)" "$(echo $r | jget data.counts.new)" 3
check "dikemas kini = 1 (Air Mineral)" "$(echo $r | jget data.counts.update)" 1
check "tiada perubahan = 1 (Jus Oren)" "$(echo $r | jget data.counts.unchanged)" 1
check "ralat = 6" "$(echo $r | jget data.counts.errors)" 6
check "perubahan Air Mineral: nama, harga, kos" "$(echo $r | jget data.updates.0.changes | php -r 'echo implode(",",array_column(json_decode(stream_get_contents(STDIN),true),"field"));')" "name,price,cost"
check "ralat baris 6: harga kosong" "$(echo $r | jget data.errors.0.line):$(echo $r | jget data.errors.0.problem)" "6:Harga kosong"
check "ralat barcode berulang 7 -> 8" "$(echo $r | jget data.errors.1.problem)" "Barcode 9556100200425 berulang di baris 8"
check "ralat barcode berulang 8 -> 7" "$(echo $r | jget data.errors.2.problem)" "Barcode 9556100200425 berulang di baris 7"
check "ralat harga RM3,50" "$(echo $r | jget data.errors.3.problem)" "Harga bukan nombor: RM3,50"
check "baris kosong dilangkau; cukai Y (baris 11)" "$(echo $r | jget data.errors.4.line):$(echo $r | jget data.errors.4.problem)" "11:Lajur cukai mesti ya atau tidak, dapat Y"
check "nama kosong (baris 12)" "$(echo $r | jget data.errors.5.problem)" "Nama produk kosong"
check "kategori baharu: Barang Kering, Minuman Panas" "$(echo $r | jget data.new_categories | php -r 'echo implode(",",array_map(fn($c)=>$c["name"].":".$c["count"],json_decode(stream_get_contents(STDIN),true)));')" "Barang Kering:2,Minuman Panas:1"
check "koma dalam petikan: tiada ralat untuk baris 3" "$(echo $r | jget data.errors | grep -c "\"line\":3,")" 0
check "pratonton: bilangan produk tidak berubah" "$(db "select count(*) from products where vendor_id=$K1")" $PRODUCTS0
check "pratonton: tiada kategori dicipta" "$(db "select count(*) from categories where vendor_id=$K1")" $CATS0
SUM=$(echo $r | jget data.checksum)

echo "== Langkau"
r=$(upload a1 api/admin/products-import.php -F "file=@$CSV" -F mode=preview -F dup=skip -F outlet_id=$O_HQ)
check "langkau: 0 dikemas kini, 2 dilangkau" "$(echo $r | jget data.counts.update):$(echo $r | jget data.counts.skipped)" "0:2"

echo "== Import: checksum mesti sepadan"
r=$(upload a1 api/admin/products-import.php -F "file=@$CSV" -F mode=import -F dup=update -F outlet_id=$O_HQ -F checksum=abc)
check "checksum salah -> 409" "$(st a1)" 409
check "tiada apa disimpan" "$(db "select count(*) from products where vendor_id=$K1")" $PRODUCTS0
r=$(upload a1 api/admin/products-import.php -F "file=@$CSV" -F mode=import -F dup=update -F outlet_id=$O_HQ -F checksum=$SUM)
check "import 200" "$(st a1)" 200
check "hasil: 3 baharu, 1 dikemas kini, 2 kategori" "$(echo $r | jget data.result.created):$(echo $r | jget data.result.updated):$(echo $r | jget data.result.categories_created)" "3:1:2"
check "produk +3" "$(db "select count(*) from products where vendor_id=$K1")" $((PRODUCTS0+3))
check "kategori Barang Kering dicipta untuk KEDAI01" "$(db "select count(*) from categories where vendor_id=$K1 and name='Barang Kering'")" 1
check "Air Mineral dinamakan semula + harga 1.30" "$(db "select concat(name,'|',price,'|',cost_price) from products where vendor_id=$K1 and barcode='$BC_AIR'")" "Air Mineral 1.5L|1.30|0.60"
check "stok Air Mineral TIDAK ditindih (999 diabaikan)" "$(db "select stock from product_outlets po join products p on p.id=po.product_id where p.vendor_id=$K1 and p.barcode='$BC_AIR'")" $STOCK_AIR
BR=$(db "select id from products where vendor_id=$K1 and barcode='9556123400028'")
check "stok baharu Beras 22 di HQ" "$(db "select concat(stock,'/',min_stock) from product_outlets where product_id=$BR and outlet_id=$O_HQ")" "22.00/10.00"
check "pergerakan stok jenis import" "$(db "select concat(type,':',qty_change) from stock_movements where product_id=$BR")" "import:22.00"
check "cukai tidak -> dikecualikan" "$(db "select is_tax_exempt from products where id=$BR")" 1
check "cukai ya -> bercukai (Kopi)" "$(db "select is_tax_exempt from products where vendor_id=$K1 and sku='KOPI-200'")" 0
check "Minyak Masak, 2kg (koma) disimpan utuh" "$(db "select count(*) from products where vendor_id=$K1 and name='Minyak Masak, 2kg'")" 1
check "baris ralat tidak diimport (Sardin)" "$(db "select count(*) from products where vendor_id=$K1 and name like 'Sardin%'")" 0
check "log product.import" "$(db "select count(*) from activity_logs where vendor_id=$K1 and action='product.import'")" 1

echo "== Import kali kedua (fail sama) -> tiada produk berganda"
r=$(upload a1 api/admin/products-import.php -F "file=@$CSV" -F mode=preview -F dup=update -F outlet_id=$O_HQ)
check "ulang: 0 baharu" "$(echo $r | jget data.counts.new)" 0

echo "== Fail tidak sah"
php -r '$i=imagecreatetruecolor(4,4); imagepng($i,"'$TMPD'/x.png");'
r=$(upload a1 api/admin/products-import.php -F "file=@$TMPD/x.png;filename=x.csv" -F mode=preview -F outlet_id=$O_HQ)
check "PNG dinamakan .csv ditolak" "$(echo $r | jget fields.file)" "Fail ini bukan CSV."
printf 'name;price\nRoti Ban;1.20\n' > $TMPD/semi.csv
r=$(upload a1 api/admin/products-import.php -F "file=@$TMPD/semi.csv" -F mode=preview -F outlet_id=$O_HQ)
check "pemisah ; + lajur Inggeris diterima" "$(echo $r | jget data.counts.new)" 1
printf 'produk,kos\nX,1\n' > $TMPD/bad.csv
r=$(upload a1 api/admin/products-import.php -F "file=@$TMPD/bad.csv" -F mode=preview -F outlet_id=$O_HQ)
check "lajur wajib tiada" "$(echo $r | jget fields.file | grep -c 'nama, harga')" 1
r=$(upload a1 api/admin/products-import.php -F mode=preview -F outlet_id=$O_HQ)
check "tiada fail -> 422" "$(st a1)" 422
get a1 "admin/products-import.php?template=1" > $TMPD/tpl.csv
check "templat dimuat turun" "$(sed -n 1p $TMPD/tpl.csv | tr -d '\r' | sed 's/^\xEF\xBB\xBF//')" "nama,kategori,barcode,sku,harga,kos,unit,cukai,stok,stok_min"

echo "Fasa 6 import: $PASS lulus, $FAIL gagal"
