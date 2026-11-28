#!/usr/bin/env bash
# Ujian Fasa 2 (auth, peranti, PIN, syif, kebocoran vendor) melalui curl.
# Prasyarat: `php database/migrate.php fresh --demo`, pelayan `php -S 127.0.0.1:8080`
# di akar projek, dan klien `mysql` yang boleh capai pos_saas (MYSQL_ARGS="-u.. -p..").
# Skrip ini MENGUBAH data demo (kunci, syif, peranti): jalankan pada DB local sahaja.
cd "$(dirname "$0")"
for t in 0*.sh; do echo "### $t"; bash "$t"; done
