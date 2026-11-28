# Katalog kedai, CalculateCartJob (susunan 7.5, discount_tax_mode, variasi), harga pelayar diabaikan
source "$(dirname "$0")/lib.sh"
reset_state
pos_device c1 ahmad@majujaya.test $O_HQ K1 Ali 1111
pos_device kj pakmat@selera.test $O_KJG K1 Hafiz 1111

echo "== Katalog"
r=$(get c1 api/cashier/products.php)
check "KEDAI01 katalog 200" "$(st c1)" 200
check "KEDAI01 18 produk" "$(echo "$r" | jget data.products | php -r 'echo count(json_decode(stream_get_contents(STDIN)));')" 18
check "Nasi Lemak ada 3 kumpulan variasi" "$(echo "$r" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["data"]["products"] as $p) if($p["name"]=="Nasi Lemak") echo count($p["variations"]);')" 3
r=$(get kj api/cashier/products.php)
check "Kajang: harga Nasi Lemak ditindih 5.00" "$(echo "$r" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["data"]["products"] as $p) if($p["name"]=="Nasi Lemak") echo $p["price"];')" 5.00

NL=$(pid $K1 'Nasi Lemak'); AM=$(pid $K1 'Air Mineral'); TT=$(pid $K1 'Teh Tarik'); KO=$(pid $K1 'Kopi O')
REND=$(oid $NL lauk rendang); EXTRA=$(oid $NL pedas extra); TELUR=$(oid $NL tambah_nl telur); SAMBAL=$(oid $NL tambah_nl sambal); KURANG=$(oid $NL pedas kurang)
SAIZ_B=$(oid $TT saiz besar); AIS=$(oid $TT suhu ais); TANPA=$(oid $TT tambah_tt tanpa_ais); KO_KECIL=$(oid $KO saiz kecil)

echo "== Langkah 1: harga unit = asas + delta (calcUnitPrice)"
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$NL,\"qty\":2,\"option_ids\":[$REND,$EXTRA,$TELUR],\"price\":\"0.01\",\"unit_price\":\"0.01\"}]}")
check "unit 4.50+4.50+0.30+1.50 = 10.80" "$(echo "$r" | jget data.lines.0.unit_price)" 10.80
check "line 2 x 10.80 = 21.60 (harga pelayar diabaikan)" "$(echo "$r" | jget data.lines.0.line_total)" 21.60
check "label variasi" "$(echo "$r" | jget data.lines.0.variant_label)" "Rendang daging, Extra pedas, Telur mata"
check "cukai 6% = 1.30" "$(echo "$r" | jget data.tax)" 1.30
check "jumlah 22.90" "$(echo "$r" | jget data.total)" 22.90
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$TT,\"qty\":1,\"option_ids\":[$(oid $TT saiz kecil),$(oid $TT suhu panas),$TANPA]}]}")
check "delta negatif: 2.20-0.20 = 2.00" "$(echo "$r" | jget data.lines.0.unit_price)" 2.00

echo "== makeLineId: pilihan sama (susunan berbeza) digabung"
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$NL,\"qty\":1,\"option_ids\":[$TELUR,$REND,$EXTRA]},{\"product_id\":$NL,\"qty\":2,\"option_ids\":[$EXTRA,$REND,$TELUR]},{\"product_id\":$NL,\"qty\":1,\"option_ids\":[$REND,$EXTRA]}]}")
check "3 baris -> 2 baris" "$(echo "$r" | jget data.lines | php -r 'echo count(json_decode(stream_get_contents(STDIN)));')" 2
check "baris digabung qty 3" "$(echo "$r" | jget data.lines.0.qty)" 3

echo "== Pengesahan variasi"
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$NL,\"qty\":1,\"option_ids\":[$EXTRA]}]}"); check "kumpulan wajib tiada -> 422" "$(st c1)" 422
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$NL,\"qty\":1,\"option_ids\":[$REND,$EXTRA,$KURANG]}]}"); check "dua pilihan dalam kumpulan single -> 422" "$(st c1)" 422
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$NL,\"qty\":1,\"option_ids\":[$REND,$EXTRA,$SAIZ_B]}]}"); check "pilihan milik produk lain -> 422" "$(st c1)" 422
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$AM,\"qty\":0}]}"); check "qty 0 -> 422" "$(st c1)" 422
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$AM,\"qty\":-1}]}"); check "qty negatif -> 422" "$(st c1)" 422
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":999999,\"qty\":1}]}"); check "produk tidak wujud -> 404" "$(st c1)" 404

echo "== Cukai: is_tax_exempt"
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$AM,\"qty\":5},{\"product_id\":$KO,\"qty\":1,\"option_ids\":[$KO_KECIL,$(oid $KO gula normal)]}]}")
check "subjumlah 6.00 + 1.80 = 7.80" "$(echo "$r" | jget data.subtotal)" 7.80
check "cukai hanya Kopi O: 0.11" "$(echo "$r" | jget data.tax)" 0.11

echo "== Langkah 4: diskaun manual (after_tax lalai)"
ITEMS="[{\"product_id\":$NL,\"qty\":2,\"option_ids\":[$REND,$EXTRA]}]"   # 2 x 9.30 = 18.60, cukai 1.12
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS,\"discount\":{\"type\":\"amount\",\"value\":\"2.00\"}}")
check "after_tax: cukai kekal penuh 1.12" "$(echo "$r" | jget data.tax)" 1.12
check "after_tax: jumlah 18.60-2.00+1.12 = 17.72" "$(echo "$r" | jget data.total)" 17.72
check "manual_discount 2.00" "$(echo "$r" | jget data.manual_discount)" 2.00
check "mod disalin dalam jawapan" "$(echo "$r" | jget data.discount_tax_mode)" after_tax
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS,\"discount\":{\"type\":\"percent\",\"value\":\"10\"}}")
check "10% daripada 18.60 = 1.86" "$(echo "$r" | jget data.manual_discount)" 1.86
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS,\"discount\":{\"type\":\"amount\",\"value\":\"500\"}}")
check "diskaun dihadkan kepada subjumlah" "$(echo "$r" | jget data.manual_discount)" 18.60
check "jumlah tidak negatif (cukai sahaja)" "$(echo "$r" | jget data.total)" 1.12
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS,\"discount\":{\"type\":\"percent\",\"value\":\"150\"}}"); check "peratus > 100 -> 422" "$(st c1)" 422
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS,\"discount\":{\"type\":\"amount\",\"value\":\"abc\"}}"); check "diskaun bukan nombor -> 422" "$(st c1)" 422

echo "== discount_tax_mode = before_tax (dibaca dari tetapan)"
db "update settings set setting_value='before_tax' where vendor_id=$K1 and outlet_id is null and setting_key='discount_tax_mode'"
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS,\"discount\":{\"type\":\"amount\",\"value\":\"2.00\"}}")
check "before_tax: cukai (18.60-2.00)x6% = 1.00" "$(echo "$r" | jget data.tax)" 1.00
check "before_tax: jumlah 17.60" "$(echo "$r" | jget data.total)" 17.60
r=$(post c1 api/cashier/cart.php "{\"items\":[{\"product_id\":$AM,\"qty\":10},{\"product_id\":$KO,\"qty\":5,\"option_ids\":[$KO_KECIL,$(oid $KO gula normal)]}],\"discount\":{\"type\":\"amount\",\"value\":\"3.00\"}}")
# 12.00 dikecualikan + 9.00 bercukai = 21.00; diskaun bercukai = 3.00 x 9/21 = 1.29 -> asas 7.71 -> cukai 0.46
check "before_tax: diskaun diagih ikut bahagian bercukai" "$(echo "$r" | jget data.tax)" 0.46
db "update settings set setting_value='after_tax' where vendor_id=$K1 and outlet_id is null and setting_key='discount_tax_mode'"

echo "== Kawalan diskaun manual (7.8)"
db "update settings set setting_value='10' where vendor_id=$K1 and outlet_id is null and setting_key='manual_discount_max_percent'"
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS,\"discount\":{\"type\":\"percent\",\"value\":\"15\"}}"); check "melebihi had 10% -> 422" "$(st c1)" 422
check "ralat pada medan diskaun" "$(echo "$r" | jget fields.discount | grep -c 10%)" 1
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS,\"discount\":{\"type\":\"percent\",\"value\":\"10\"}}"); check "dalam had 10% -> 200" "$(st c1)" 200
db "update settings set setting_value='0' where vendor_id=$K1 and outlet_id is null and setting_key='manual_discount_max_percent'"
db "update settings set setting_value='1' where vendor_id=$K1 and outlet_id is null and setting_key='manual_discount_needs_approval'"
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS,\"discount\":{\"type\":\"amount\",\"value\":\"1\"}}"); check "perlu kelulusan -> 403" "$(st c1)" 403
r=$(post c1 api/cashier/cart.php "{\"items\":$ITEMS}"); check "tanpa diskaun masih boleh" "$(st c1)" 200
db "update settings set setting_value='0' where vendor_id=$K1 and outlet_id is null and setting_key='manual_discount_needs_approval'"

echo "== Tetapan per kedai: cukai Kajang ditindih"
NL2=$(pid $K2 'Nasi Lemak'); B2=$(oid $NL2 lauk biasa); S2=$(oid $NL2 pedas sederhana)
db "insert into settings (vendor_id, outlet_id, setting_key, setting_value) values ($K2, $O_KJG, 'tax_rate', '0.08')"
r=$(post kj api/cashier/cart.php "{\"items\":[{\"product_id\":$NL2,\"qty\":1,\"option_ids\":[$B2,$S2]}]}")
check "Kajang: harga 5.00, cukai 8% = 0.40" "$(echo "$r" | jget data.subtotal)/$(echo "$r" | jget data.tax)" "5.00/0.40"
db "delete from settings where vendor_id=$K2 and outlet_id=$O_KJG and setting_key='tax_rate'"

echo "== Lubang promosi"
check "ApplyPromotionsJob wujud & dipanggil" "$(grep -c 'new ApplyPromotionsJob' ../../jobs/Cart/CalculateCartJob.php)" 1
check "tiada promosi: bill_promotions kosong" "$(post c1 api/cashier/cart.php "{\"items\":$ITEMS}" | jget data.bill_promotions)" "[]"

echo "== Peranan"
fresh_jar nobody cashier/login.php
r=$(post nobody api/cashier/cart.php "{\"items\":$ITEMS}"); check "tanpa sesi -> 401" "$(st nobody)" 401
r=$(curl -s -o /dev/null -w "%{http_code}" -b $J/c1 -H "Content-Type: application/json" -X POST "$BASE/api/cashier/cart.php" -d "{\"items\":$ITEMS}"); check "tanpa token CSRF -> 403" "$r" 403
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
