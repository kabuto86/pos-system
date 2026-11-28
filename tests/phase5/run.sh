#!/usr/bin/env bash
# Ujian Fasa 5 (resit termal: print/receipt.php) melalui curl.
# Prasyarat sama seperti tests/phase3/run.sh: `php database/migrate.php fresh --demo`,
# pelayan `PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8080` di akar projek, klien `mysql`.
# Mengubah data demo (syif, peranti, transaksi ujian): jalankan `fresh --demo` selepas itu.
# Aliran pelayar + PDF 58/80mm: node tests/phase5/browser.js
cd "$(dirname "$0")"
for t in 0*.sh; do echo "### $t"; bash "$t"; done
