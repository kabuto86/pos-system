# Pembantu ujian Fasa 5 — guna semula lib.sh Fasa 3 (pos_device, jget, pid, oid ...).
source "$(dirname "${BASH_SOURCE[0]}")/../phase3/lib.sh"
# Klien mysql dengan utf8mb4 supaya nama produk beremoji tidak rosak (PELAN.md 15.1)
db() { mysql -N --default-character-set=utf8mb4 ${MYSQL_ARGS:-} pos_saas -e "SET time_zone='+08:00'; $1"; }
# prn JAR TX_ID [QUERY_TAMBAHAN] -> HTML print/receipt.php; status dalam $J/JAR.status
prn() { get $1 "print/receipt.php?id=$2${3:-}"; }
has() { grep -cF -- "$1" <<< "$2"; }                                         # has TEKS HTML -> bilangan baris
emoji_bytes() { LC_ALL=C grep -c $'\xF0\x9F' <<< "$1"; }                     # bait F0 9F dalam HTML
pcount() { db "select print_count from transactions where id=$1"; }
# sale JAR VENDOR JSON_ITEMS -> id transaksi (tunai 100.00)
sale() { post $1 api/cashier/checkout.php "{\"items\":$3,\"payment_method_id\":$(mid $2 cash),\"cash_received\":\"100.00\"}" | jget data.id; }
