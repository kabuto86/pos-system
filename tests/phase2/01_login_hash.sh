source "$(dirname "$0")/lib.sh"
echo "== Log masuk e-mel"
fresh_jar a1
r=$(post a1 api/auth/login.php '{"email":"ahmad@majujaya.test","password":"demo12345"}'); echo "$r"
check "KEDAI01 admin log masuk" "$(st a1)" 200
check "satu kedai -> terus admin" "$(echo $r | grep -o 'admin/index.php')" "admin/index.php"
fresh_jar a2
r=$(post a2 api/auth/login.php '{"email":"pakmat@selera.test","password":"demo12345"}'); echo "$r"
check "KEDAI02 dua kedai -> pemilih" "$(echo $r | grep -o 'auth/outlet.php')" "auth/outlet.php"
fresh_jar x
r1=$(post x api/auth/login.php '{"email":"tiada@sesiapa.test","password":"demo12345"}'); s1=$(st x)
r2=$(post x api/auth/login.php '{"email":"ahmad@majujaya.test","password":"salah"}'); s2=$(st x)
echo "$r1"; echo "$r2"
check "mesej sama e-mel tiada vs kata laluan salah" "$r1" "$r2"
check "status sama" "$s1" "$s2"
fresh_jar nc
curl -s -o /dev/null -w "%{http_code}" -H "Content-Type: application/json" -X POST $BASE/api/auth/login.php -d '{"email":"a","password":"b"}' -b $J/nc > $J/nc.status
check "POST tanpa CSRF ditolak" "$(st nc)" 403
echo "== Hash"
h=$(db "select password_hash from users where email='ahmad@majujaya.test'")
check "hash bermula \$argon2id\$" "${h:0:10}" '$argon2id$'
check "parameter m=19456,t=2,p=1" "$(echo $h | grep -o 'm=19456,t=2,p=1')" "m=19456,t=2,p=1"
check "panjang hash <=255 (${#h})" "$([ ${#h} -le 255 ] && echo ok)" ok
check "lajur VARCHAR(255)" "$(db "select column_type from information_schema.columns where table_schema='pos_saas' and table_name='users' and column_name='password_hash'")" "varchar(255)"
p=$(db "select pin_hash from users where full_name='Kumar'")
check "PIN di-hash Argon2id, bukan teks" "${p:0:10}" '$argon2id$'
check "tiada PIN teks biasa" "$(db "select count(*) from users where pin_hash in ('1111','2222','3333','4444','1234')")" 0
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
