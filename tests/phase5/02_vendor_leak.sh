# Kebocoran KEDAI01 <-> KEDAI02 melalui print/receipt.php?id=… — id dalam URL,
# sasaran kebocoran paling jelas. Vendor lain / kedai lain -> 404 dengan mesej sama
# seperti id tidak wujud; kiraan cetak & activity_logs tidak disentuh;
# vendor_id / outlet_id dalam URL diabaikan.
source "$(dirname "$0")/lib.sh"
ROOT="$(dirname "$0")/../.."
reset_state
pos_device c1 ahmad@majujaya.test $O_HQ K1 Ali 1111
pos_device bg pakmat@selera.test $O_BGI K1 Ali 1111
pos_device kj pakmat@selera.test $O_KJG K1 Hafiz 1111

AM1=$(pid $K1 'Air Mineral'); AM2=$(pid $K2 'Air Mineral')
TX1=$(sale c1 $K1 "[{\"product_id\":$AM1,\"qty\":1}]"); RN1=$(db "select receipt_no from transactions where id=$TX1")
TX2=$(sale bg $K2 "[{\"product_id\":$AM2,\"qty\":1}]"); RN2=$(db "select receipt_no from transactions where id=$TX2")
TX3=$(sale kj $K2 "[{\"product_id\":$AM2,\"qty\":1}]")
db "update products set name='RAHSIA Maju Jaya' where id=$AM1; update transaction_items set product_name='RAHSIA Maju Jaya' where transaction_id=$TX1"
NF=$(prn c1 999999)
logs=$(db "select count(*) from activity_logs where action='receipt.reprint'")

echo "== KEDAI02 buka resit KEDAI01 melalui URL"
h=$(prn bg $TX1); check "KEDAI02 Bangi -> resit KEDAI01: 404" "$(st bg)" 404
check "mesej sama seperti id tidak wujud" "$h" "$NF"
check "tiada data KEDAI01 (nama produk / kedai)" "$(grep -c 'RAHSIA\|Maju Jaya\|Jalan Pahang' <<< "$h")" 0
h=$(prn kj $TX1); check "KEDAI02 Kajang -> resit KEDAI01: 404" "$(st kj)" 404
check "print_count KEDAI01 tidak berubah (0)" "$(pcount $TX1)" 0
prn bg $TX1 "&vendor_id=$K1&outlet_id=$O_HQ" >/dev/null; check "+ vendor_id/outlet_id KEDAI01 dalam URL -> masih 404" "$(st bg)" 404
check "print_count KEDAI01 masih 0" "$(pcount $TX1)" 0

echo "== KEDAI01 buka resit KEDAI02"
h=$(prn c1 $TX2); check "KEDAI01 -> resit KEDAI02 Bangi: 404" "$(st c1)" 404
check "tiada data KEDAI02" "$(grep -c "Selera\|Bangi\|$RN2" <<< "$h")" 0
prn c1 $TX3 >/dev/null; check "KEDAI01 -> resit KEDAI02 Kajang: 404" "$(st c1)" 404
prn c1 $TX2 "&vendor_id=$K2" >/dev/null; check "+ vendor_id KEDAI02 -> masih 404" "$(st c1)" 404
check "print_count KEDAI02 tidak berubah" "$(pcount $TX2)/$(pcount $TX3)" "0/0"

echo "== Kedai sama vendor: Kajang tidak cetak resit Bangi"
prn kj $TX2 >/dev/null; check "Kajang -> resit Bangi: 404" "$(st kj)" 404
prn kj $TX2 "&outlet_id=$O_BGI" >/dev/null; check "+ outlet_id Bangi -> masih 404" "$(st kj)" 404
check "print_count Bangi masih 0" "$(pcount $TX2)" 0

echo "== Admin (sesi e-mel) vendor lain"
login a2 pakmat@selera.test; post a2 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
prn a2 $TX1 >/dev/null; check "admin KEDAI02 -> resit KEDAI01: 404" "$(st a2)" 404
prn a2 $TX2 >/dev/null; check "admin KEDAI02 -> resit Bangi sendiri: 200" "$(st a2)" 200
login a1 ahmad@majujaya.test; post a1 api/auth/select-outlet.php "{\"outlet_id\":$O_HQ}" >/dev/null
prn a1 $TX2 >/dev/null; check "admin KEDAI01 -> resit KEDAI02: 404" "$(st a1)" 404
post a1 api/auth/select-outlet.php "{\"outlet_id\":$O_BGI}" >/dev/null
prn a1 $TX2 >/dev/null; check "admin KEDAI01 pilih outlet KEDAI02 (ditolak) -> resit KEDAI02 masih 404" "$(st a1)" 404

echo "== Pemilik sendiri berjaya, tiada log palsu"
prn c1 $TX1 >/dev/null; check "KEDAI01 cetak resit sendiri: 200" "$(st c1)" 200
check "print_count KEDAI01 = 1 (hanya cetakan sah)" "$(pcount $TX1)" 1
check "tiada activity_logs dari cubaan gagal" "$(db "select count(*) from activity_logs where action='receipt.reprint'")" "$logs"
check "log cetak semula hanya bervendor pemilik" "$(prn c1 $TX1 >/dev/null; db "select vendor_id from activity_logs where action='receipt.reprint' and entity_id=$TX1")" "$K1"

echo "== Audit kod"
check "print/receipt.php tiada SQL" "$(grep -ciE '\b(select|insert|update)\b.*\b(from|into|set)\b' $ROOT/print/receipt.php)" 0
check "tiada \$_GET/\$_POST vendor_id dalam print/ & jobs/Transaction" "$(grep -rn "_POST\['vendor_id'\]\|_GET\['vendor_id'\]\|Request::int('vendor_id')" $ROOT/print $ROOT/jobs/Transaction | wc -l)" 0
check "GetReceiptJob & RecordReceiptPrintJob menapis vendor_id" "$(grep -c 'vendor_id = ?' $ROOT/jobs/Transaction/RecordReceiptPrintJob.php)/$(grep -c 'tx.vendor_id = ?' $ROOT/jobs/Transaction/GetReceiptJob.php)" "1/1"

db "update products set name='Air Mineral' where id=$AM1"
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
