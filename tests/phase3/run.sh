#!/usr/bin/env bash
# Ujian Fasa 3 (POS kaunter) melalui curl.
# Prasyarat sama seperti tests/phase2/run.sh: `php database/migrate.php fresh --demo`,
# `php -S 127.0.0.1:8080` di akar projek, klien `mysql` ke pos_saas (MYSQL_ARGS).
# MENGUBAH data demo (02 memadam sejarah HQ & Bangi): jalankan `fresh --demo` selepas itu.
cd "$(dirname "$0")"
for t in 0*.sh; do echo "### $t"; bash "$t"; done
