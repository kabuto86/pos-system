# Pembantu ujian Fasa 4 — guna semula lib.sh Fasa 3 (pos_device, jget, pid ...).
source "$(dirname "${BASH_SOURCE[0]}")/../phase3/lib.sh"
bc() { db "select barcode from products where id=$1"; }                     # bc PRODUCT_ID
count() { php -r 'echo count(json_decode(stream_get_contents(STDIN), true)["data"]["products"] ?? []);'; }
names() { php -r 'echo implode(",", array_column(json_decode(stream_get_contents(STDIN), true)["data"]["products"] ?? [], "name"));'; }
enc() { php -r 'echo rawurlencode($argv[1]);' "$1"; }
