# Halaman cetak print/receipt.php: satu CSS ikut paper_width, tanpa Bootstrap,
# asal -> SALINAN dikira pelayan, emoji dibuang, BATAL / PEMULANGAN, jenis pesanan,
# tanda * bercukai, bahasa vendor, ralat 401/403/404, @media print lama dibuang.
source "$(dirname "$0")/lib.sh"
ROOT="$(dirname "$0")/../.."
reset_state
pos_device c1 ahmad@majujaya.test $O_HQ K1 Ali 1111
pos_device bg pakmat@selera.test $O_BGI K1 Ali 1111
pos_device kj pakmat@selera.test $O_KJG K1 Hafiz 1111

NL=$(pid $K1 'Nasi Lemak'); AM=$(pid $K1 'Air Mineral')
REND=$(oid $NL lauk rendang); EXTRA=$(oid $NL pedas extra)
TX=$(sale c1 $K1 "[{\"product_id\":$NL,\"qty\":2,\"option_ids\":[$REND,$EXTRA]},{\"product_id\":$AM,\"qty\":3}]")
RN=$(db "select receipt_no from transactions where id=$TX")

echo "== Halaman cetak 58mm (KEDAI01, lalai vendor)"
h=$(prn c1 $TX)
check "200" "$(st c1)" 200
check "tepat SATU lembaran gaya" "$(grep -c '<link rel="stylesheet"' <<< "$h")" 1
check "lembaran gaya receipt-58mm.css" "$(has 'href="../css/receipt-58mm.css"' "$h")" 1
check "tiada Bootstrap / theme.css / skrip" "$(grep -ciE 'bootstrap|theme\.css|<script|navbar|modal' <<< "$h")" 0
check "tiada atribut style (tiada inline CSS)" "$(grep -c 'style=' <<< "$h")" 0
check "data-paper 58" "$(has 'data-paper="58"' "$h")" 1
check "nama kedai dari settings vendor" "$(has '<div class="r-shop">Kedai Runcit Maju Jaya</div>' "$h")" 1
check "nama kedai + alamat + tel" "$(has 'Kedai Utama<br>22, Jalan Pahang, 53000 Kuala Lumpur<br>Tel 03-4021 5566' "$h")" 1
check "No. Resit" "$(has "<span>No. Resit</span><span>$RN</span>" "$h")" 1
check "juruwang" "$(has '<span>Juruwang</span><span>Ali</span>' "$h")" 1
check "kaunter" "$(has '<span>Kaunter</span><span>Kaunter 1</span>' "$h")" 1
check "kaunter runcit: tiada baris Jenis" "$(has '<span>Jenis</span>' "$h")" 0
check "baris item: nama xQty + tanda * bercukai" "$(has '<span>Nasi Lemak x2 *</span><span>18.60</span>' "$h")" 1
check "Air Mineral dikecualikan: tiada *" "$(has '<span>Air Mineral x3</span><span>3.60</span>' "$h")" 1
check "variasi di baris bawah" "$(has '<div class="r-sub">Rendang daging, Extra pedas</div>' "$h")" 1
check "SST 6% (*)" "$(has '<span>SST 6% (*)</span><span>1.12</span>' "$h")" 1
check "nota * barang bercukai + footer" "$(has '* barang bercukai<br>Terima kasih, datang lagi' "$h")" 1
check "JUMLAH" "$(has '<div class="r-row r-total"><span>JUMLAH</span><span>23.32</span></div>' "$h")" 1
check "Tunai + Baki" "$(has '<span>Tunai</span><span>100.00</span>' "$h")/$(has '<span>Baki</span><span>76.68</span>' "$h")" "1/1"
check "kaunter tiada caj perkhidmatan" "$(has 'Caj perkhidmatan' "$h")" 0
check "cetakan pertama: ASAL (tiada SALINAN)" "$(has 'SALINAN' "$h")/$(has 'data-copy="0"' "$h")" "0/1"
check "print_count = 1, printed_at diisi" "$(db "select concat(print_count,'/',printed_at is not null) from transactions where id=$TX")" "1/1"
check "Cache-Control no-store" "$(curl -s -o /dev/null -D - -b $J/c1 "$BASE/print/receipt.php?id=$TX" | grep -ci '^cache-control: no-store')" 1

echo "== Cetakan kedua = SALINAN (keputusan pelayan, bukan URL)"
h=$(prn c1 $TX "&copy=0&print_count=0")
check "cetakan ke-3 (curl -D di atas = ke-2): data-copy 1" "$(has 'data-copy="1"' "$h")" 1
check "dua kotak SALINAN" "$(grep -o 'r-mark">SALINAN' <<< "$h" | wc -l)" 2
check "nota dicetak semula oleh juruwang & kaunter" "$(has '<br>oleh Ali, Kaunter 1</div>' "$h")" 1
check "print_count = 3" "$(pcount $TX)" 3
check "activity_logs: 2 cetakan semula direkod" "$(db "select count(*) from activity_logs where vendor_id=$K1 and action='receipt.reprint' and entity_id=$TX")" 2
check "pratonton API tidak dikira sebagai cetakan" "$(get c1 "api/cashier/receipt.php?id=$TX" >/dev/null; pcount $TX)" 3
check "API pratonton: printed=true" "$(get c1 "api/cashier/receipt.php?id=$TX" | jget data.printed)" true
HIST=$(db "select id from transactions where outlet_id=$O_HQ and status='paid' and business_day < curdate() order by id limit 1")
check "resit sejarah (sudah dicetak semasa jualan) -> cetak semula SALINAN" "$(has 'r-mark">SALINAN' "$(prn c1 $HIST)")" 2

echo "== Emoji dibuang dari resit bercetak, kekal pada skrin"
CAT=$(db "select id from categories where vendor_id=$K1 limit 1")
db "insert into products (vendor_id, category_id, name, icon, barcode, sku, price, is_active) values ($K1, $CAT, '🍛 Nasi Goreng  Kampung 🌶️', '🍛', '9995000000011', 'EMJ-1', 6.50, 1);
    insert into product_outlets (vendor_id, outlet_id, product_id, stock, min_stock, is_available) values ($K1, $O_HQ, last_insert_id(), 50, 0, 1);
    insert into products (vendor_id, category_id, name, icon, barcode, sku, price, is_active) values ($K1, $CAT, '🍔🍟', '🍔', '9995000000028', 'EMJ-2', 4.00, 1);
    insert into product_outlets (vendor_id, outlet_id, product_id, stock, min_stock, is_available) values ($K1, $O_HQ, last_insert_id(), 50, 0, 1)"
E1=$(pid $K1 '🍛 Nasi Goreng  Kampung 🌶️'); E2=$(pid $K1 '🍔🍟')
TXE=$(sale c1 $K1 "[{\"product_id\":$E1,\"qty\":1,\"note\":\"🔥 pedas  sikit 🔥\"},{\"product_id\":$E2,\"qty\":1,\"note\":\"🥡\"}]")
h=$(prn c1 $TXE)
check "tiada bait F0 9F dalam HTML resit" "$(emoji_bytes "$h")" 0
check "'🍛 Nasi Goreng  Kampung 🌶️' -> 'Nasi Goreng Kampung' (tiada ruang depan/berganda)" "$(has '<span>Nasi Goreng Kampung x1</span>' "$h")" 1
check "nama emoji sahaja -> 'Barang', bukan baris tanpa nama" "$(has '<span>Barang x1</span>' "$h")" 1
check "nota dibersihkan" "$(has '<div class="r-sub">pedas sikit</div>' "$h")" 1
check "nota emoji sahaja tidak tinggal baris kosong" "$(grep -c '<div class="r-sub"></div>' <<< "$h")" 0
check "pemilih variasi FE0F juga dibuang" "$(LC_ALL=C grep -c $'\xEF\xB8\x8F' <<< "$h")" 0
check "skrin (API) kekal papar emoji" "$(get c1 "api/cashier/receipt.php?id=$TXE" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["data"]["items"][0]["product_name"];')" "🍛 Nasi Goreng  Kampung 🌶️"
check "DB kekal emoji (gambaran asal tidak diubah)" "$(db "select product_name from transaction_items where transaction_id=$TXE order by id limit 1")" "🍛 Nasi Goreng  Kampung 🌶️"

echo "== Lebar ikut tetapan paper_width (tanpa ubah kod)"
NL2=$(pid $K2 'Nasi Lemak'); TB=$(oid $NL2 lauk rendang); PX=$(oid $NL2 pedas extra); TM=$(oid $NL2 tambah_nl telur); SB=$(oid $NL2 tambah_nl sambal)
TXB=$(sale bg $K2 "[{\"product_id\":$NL2,\"qty\":1,\"option_ids\":[$(oid $NL2 lauk biasa),$(oid $NL2 pedas sederhana)]}]")
TXK=$(sale kj $K2 "[{\"product_id\":$NL2,\"qty\":2,\"option_ids\":[$TB,$PX,$TM,$SB]}]")
h=$(prn bg $TXB); check "KEDAI02 Bangi (lalai vendor 58) -> receipt-58mm.css" "$(has 'receipt-58mm.css' "$h")/$(has 'data-paper="58"' "$h")" "1/1"
h=$(prn kj $TXK); check "KEDAI02 Kajang (tindih 80) -> receipt-80mm.css" "$(has 'receipt-80mm.css' "$h")/$(has 'data-paper="80"' "$h")" "1/1"
check "Kajang: alamat tindihan kedai" "$(has 'Cawangan Kajang<br>Lot 4, Jalan Reko, 43000 Kajang, Selangor' "$h")" 1
check "kes terburuk: 4 pilihan dalam satu baris variasi" "$(php -r '$h=stream_get_contents(STDIN); preg_match("~<div class=\"r-sub\">([^<]+)</div>~", $h, $m); $ok=true; foreach (["Rendang daging","Extra pedas","Telur mata","Sambal extra"] as $o) $ok = $ok && str_contains($m[1], $o); echo $ok ? "ya" : $m[1];' <<< "$h")" ya
check "variasi panjang tidak dipotong (≥ 48 aksara)" "$(php -r '$h=stream_get_contents(STDIN); preg_match("~<div class=\"r-sub\">([^<]+)</div>~", $h, $m); echo mb_strlen($m[1]) >= 48 ? "ya" : $m[1];' <<< "$h")" ya
check "API pratonton Kajang: paper_width 80" "$(get kj "api/cashier/receipt.php?id=$TXK" | jget data.paper_width)" 80
db "update settings set setting_value='100' where vendor_id=$K2 and outlet_id=$O_KJG and setting_key='paper_width'"
check "nilai selain 58/80 -> jatuh ke 58" "$(has 'receipt-58mm.css' "$(prn kj $TXK)")" 1
db "update settings set setting_value='80' where vendor_id=$K2 and outlet_id is null and setting_key='paper_width'; delete from settings where vendor_id=$K2 and outlet_id=$O_KJG and setting_key='paper_width'"
check "lalai vendor 80 -> Bangi 80" "$(has 'receipt-80mm.css' "$(prn bg $TXB)")" 1
check "tiada tindihan Kajang -> ikut lalai vendor 80" "$(has 'receipt-80mm.css' "$(prn kj $TXK)")" 1
db "update settings set setting_value='58' where vendor_id=$K2 and outlet_id is null and setting_key='paper_width';
    insert into settings (vendor_id, outlet_id, setting_key, setting_value) values ($K2, $O_KJG, 'paper_width', '80')"
check "KEDAI01 tidak terjejas oleh tetapan KEDAI02" "$(has 'receipt-58mm.css' "$(prn c1 $TX)")" 1

echo "== Jenis pesanan: dine-in meja / take away"
db "update transactions set order_type='dine_in', table_label='Meja 5' where id=$TXK"
h=$(prn kj $TXK)
check "Jenis: Dine-in - Meja 5" "$(has '<span>Jenis</span><span>Dine-in - Meja 5</span>' "$h")" 1
check "dine-in: Caj perkhidmatan dipapar (0.00)" "$(has '<span>Caj perkhidmatan</span><span>0.00</span>' "$h")" 1
db "update transactions set order_type='takeaway', table_label=null, takeaway_no=12 where id=$TXK"
check "Jenis: Take away 012" "$(has '<span>Jenis</span><span>Take away 012</span>' "$(prn kj $TXK)")" 1
db "update transactions set order_type='counter', takeaway_no=null where id=$TXK"

echo "== BATAL (bukan VOID)"
db "update transactions set status='void', void_reason='Salah imbas barang', voided_at=now(), voided_by=user_id where id=$TXE"
h=$(prn c1 $TXE)
check "kotak BATAL" "$(has '<div class="r-mark">BATAL</div>' "$h")" 1
check "tiada perkataan VOID" "$(grep -c 'VOID' <<< "$h")" 0
check "Dibatalkan HH:MM oleh Ali" "$(grep -cE '<div>Dibatalkan [0-9]{2}:[0-9]{2} oleh Ali</div>' <<< "$h")" 1
check "Sebab" "$(has '<div>Sebab: Salah imbas barang</div>' "$h")" 1
check "BUKAN RESIT JUALAN" "$(has 'BUKAN RESIT JUALAN' "$h")" 1
check "tiada baris bayaran / baki" "$(has '<span>Baki</span>' "$h")/$(has '<span>Tunai</span>' "$h")" "0/0"
check "resit batal dicetak semula: BATAL sahaja, bukan SALINAN" "$(has 'SALINAN' "$h")" 0
check "API pratonton: mark void, label BATAL" "$(get c1 "api/cashier/receipt.php?id=$TXE" | jget data.mark)/$(get c1 "api/cashier/receipt.php?id=$TXE" | jget data.labels.void)" "void/BATAL"

echo "== PEMULANGAN (refund; aliran penuh Fasa 11)"
db "insert into transactions (vendor_id, outlet_id, receipt_no, business_day, type, ref_transaction_id, terminal_id, shift_id, user_id, order_type,
      subtotal, tax_rate, tax, total, payment_method_id, cash_received, status)
    select vendor_id, outlet_id, 'K1-9001', business_day, 'refund', id, terminal_id, shift_id, user_id, 'counter', 3.60, 0.06, 0, 3.60, payment_method_id, 3.60, 'paid'
      from transactions where id=$TX;
    insert into transaction_items (vendor_id, transaction_id, product_id, product_name, base_price, unit_price, qty, line_total, is_tax_exempt)
    values ($K1, last_insert_id(), $AM, 'Air Mineral', 1.20, 1.20, 3, 3.60, 1)"
TXR=$(db "select id from transactions where receipt_no='K1-9001' and outlet_id=$O_HQ")
h=$(prn c1 $TXR)
check "kotak PEMULANGAN" "$(has '<div class="r-mark">PEMULANGAN</div>' "$h")" 1
check "Resit asal" "$(has "<span>Resit asal</span><span>$RN</span>" "$h")" 1
check "baris item negatif" "$(has '<span>Air Mineral x3</span><span>-3.60</span>' "$h")" 1
check "DIPULANGKAN" "$(has '<span>DIPULANGKAN</span><span>3.60</span>' "$h")" 1
check "tiada Baki pada pemulangan" "$(has '<span>Baki</span>' "$h")" 0
db "delete from transaction_items where transaction_id=$TXR; delete from transactions where id=$TXR"

echo "== Bahasa resit = bahasa VENDOR"
db "update settings set setting_value='en' where vendor_id=$K1 and outlet_id is null and setting_key='default_language'"
h=$(prn c1 $TX)
check "lang=en, Receipt No., TOTAL, COPY" "$(has '<html lang="en">' "$h")/$(has '<span>Receipt No.</span>' "$h")/$(has '<span>TOTAL</span>' "$h")/$(has 'r-mark">COPY' "$h")" "1/1/1/2"
db "update settings set setting_value='ms' where vendor_id=$K1 and outlet_id is null and setting_key='default_language'"

echo "== Ralat: tanpa sesi, waiter, laman lain, id tiada"
h=$(curl -s -o $J/anon.body -w '%{http_code}' "$BASE/print/receipt.php?id=$TX"); check "tanpa sesi -> 401" "$h" 401
check "401: tiada data resit" "$(grep -c "$RN\|Maju Jaya" $J/anon.body)" 0
db "update terminals set device_token_hash=null where outlet_id=$O_BGI and code='W1'"
login a2 pakmat@selera.test; post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
post a2 api/devices/register.php "{\"outlet_id\":$O_BGI,\"terminal_id\":$(db "select id from terminals where outlet_id=$O_BGI and code='W1'")}" >/dev/null
cp $J/a2 $J/w; token w cashier/login.php > $J/w.tk
post w api/auth/pin-login.php "{\"user_id\":$(db "select id from users where full_name='Kumar'"),\"pin\":\"3333\"}" >/dev/null
before=$(pcount $TXB)
prn w $TXB >/dev/null; check "waiter -> 403" "$(st w)" 403
check "waiter: kiraan cetak tidak berubah" "$(pcount $TXB)" "$before"
code=$(curl -s -o /dev/null -w '%{http_code}' -b $J/c1 -H 'Sec-Fetch-Site: cross-site' "$BASE/print/receipt.php?id=$TX"); check "Sec-Fetch-Site cross-site -> 403" "$code" 403
code=$(curl -s -o /dev/null -w '%{http_code}' -b $J/c1 -H 'Sec-Fetch-Site: same-origin' "$BASE/print/receipt.php?id=$TX"); check "Sec-Fetch-Site same-origin -> 200" "$code" 200
prn c1 999999 >/dev/null; check "id tidak wujud -> 404" "$(st c1)" 404
prn c1 abc >/dev/null; check "id bukan nombor -> 404" "$(st c1)" 404

echo "== Cara lama dibuang"
check "tiada @media print dalam css/style.css" "$(grep -c '@media print' $ROOT/css/style.css)" 0
check "tiada @media print dalam css/receipt.css" "$(grep -c '@media print' $ROOT/css/receipt.css)" 0
check "tiada #printArea / window.print() di skrin juruwang" "$(grep -rn 'printArea\|window.print' $ROOT/cashier | wc -l)" 0
check "@page 58mm" "$(grep -c '@page { size: 58mm auto; margin: 0; }' $ROOT/css/receipt-58mm.css)" 1
check "@page 80mm" "$(grep -c '@page { size: 80mm auto; margin: 0; }' $ROOT/css/receipt-80mm.css)" 1
check "58mm 9pt / 80mm 10pt monospace" "$(grep -c 'font-size: 9pt' $ROOT/css/receipt-58mm.css)/$(grep -c 'font-size: 10pt' $ROOT/css/receipt-80mm.css)/$(grep -c monospace $ROOT/css/receipt-80mm.css)" "1/1/1"

db "delete from products where sku in ('EMJ-1','EMJ-2') and vendor_id=$K1 and not exists (select 1 from transaction_items ti where ti.product_id=products.id)"
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
