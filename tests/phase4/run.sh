#!/usr/bin/env bash
# Ujian Fasa 4 (barcode & carian) melalui curl.
# Prasyarat sama seperti tests/phase3/run.sh: `php database/migrate.php fresh --demo`,
# pelayan `PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8080` di akar projek, klien `mysql`.
# Mengubah data demo (syif, peranti, produk ujian): jalankan `fresh --demo` selepas itu.
# Aliran pelayar: node tests/phase4/browser.js
cd "$(dirname "$0")"
for t in 0*.sh; do echo "### $t"; bash "$t"; done
