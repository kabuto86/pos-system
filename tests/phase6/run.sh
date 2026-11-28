#!/usr/bin/env bash
# Ujian Fasa 6 (admin kedai: katalog) melalui curl.
# Prasyarat: `php database/migrate.php fresh --demo`, pelayan
# `PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8080` di akar projek, klien `mysql`.
# Mengubah data demo: jalankan `fresh --demo` selepas itu. Pelayar: node tests/phase6/browser.js
cd "$(dirname "$0")"
for t in 0*.sh; do echo "### $t"; bash "$t"; done
