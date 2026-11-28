source "$(dirname "$0")/lib.sh"
db "update users set failed_attempts=0, locked_until=null; delete from login_attempts;"
echo "== Kunci selepas 5 gagal"
fresh_jar l
for i in 1 2 3 4 5 6; do post l api/auth/login.php '{"email":"ahmad@majujaya.test","password":"salah"}' > /dev/null; echo -n "$(st l) "; done; echo
r=$(post l api/auth/login.php '{"email":"ahmad@majujaya.test","password":"demo12345"}'); echo "$r"
check "cubaan ke-7 kata laluan betul ditolak" "$(st l)" 429
check "locked_until ditetapkan ~15 minit" "$(db "select timestampdiff(minute, now(), locked_until) between 13 and 15 from users where email='ahmad@majujaya.test'")" 1
check "setiap cubaan direkod + IP" "$(db "select count(*) from login_attempts where email='ahmad@majujaya.test' and ip_address='127.0.0.1'")" 7
echo "-- e-mel tidak wujud juga dikunci selepas 5 (tiada bocoran akaun)"
for i in 1 2 3 4 5; do post l api/auth/login.php '{"email":"hantu@x.test","password":"a"}' >/dev/null; done
r=$(post l api/auth/login.php '{"email":"hantu@x.test","password":"a"}'); echo "$r"
check "e-mel tiada -> mesej dikunci sama" "$(st l)" 429
db "update users set failed_attempts=0, locked_until=null; delete from login_attempts;"

echo "== password_needs_rehash"
old=$(php -r 'echo password_hash("demo12345", PASSWORD_ARGON2ID, ["memory_cost"=>8192,"time_cost"=>1,"threads"=>1]);')
db "update users set password_hash='$old' where email='kakani@dapurkakani.test'"
login k3 kakani@dapurkakani.test
check "hash lama dinaik taraf ke m=19456" "$(db "select password_hash like '%m=19456,t=2,p=1%' from users where email='kakani@dapurkakani.test'")" 1

echo "== Kebocoran e-mel: e-mel sama dua vendor"
r=$(db "insert into users (vendor_id,email,full_name,role) values ((select id from vendors where code='KEDAI02'),'ahmad@majujaya.test','Klon','admin')" 2>&1)
check "UNIQUE email global menolak vendor kedua" "$(echo "$r" | grep -o 'Duplicate entry')" "Duplicate entry"
echo; echo "JUMLAH: $PASS lulus, $FAIL gagal"
