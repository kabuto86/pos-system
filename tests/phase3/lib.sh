# Pembantu ujian Fasa 3 — guna semula lib.sh Fasa 2 (balang kuki, CSRF, check).
source "$(dirname "${BASH_SOURCE[0]}")/../phase2/lib.sh"

K1=$(db "select id from vendors where code='KEDAI01'"); K2=$(db "select id from vendors where code='KEDAI02'")
O_HQ=$(db "select id from outlets where vendor_id=$K1 and code='HQ'")
O_BGI=$(db "select id from outlets where vendor_id=$K2 and code='BGI'")
O_KJG=$(db "select id from outlets where vendor_id=$K2 and code='KJG'")
pid() { db "select id from products where vendor_id=$1 and name='$2'"; }            # pid VENDOR NAMA
oid() { db "select o.id from variation_options o join variation_groups g on g.id=o.group_id where g.product_id=$1 and g.code='$2' and o.code='$3'"; }
mid() { db "select id from payment_methods where vendor_id=$1 and code='$2'"; }
stock() { db "select stock from product_outlets where outlet_id=$1 and product_id=$2"; }
jget() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach(explode(".",$argv[1]) as $k){ $v=is_array($v)&&array_key_exists($k,$v)?$v[$k]:null; } echo is_array($v)?json_encode($v):(is_bool($v)?($v?"true":"false"):$v);' "$1"; }

# pos_device JAR ADMIN_EMEL OUTLET_ID TERMINAL_KOD NAMA PIN -> peranti berdaftar + PIN + syif terbuka
pos_device() {
  local jar=$1 email=$2 outlet=$3 tcode=$4 name=$5 pin=$6
  local term=$(db "select id from terminals where outlet_id=$outlet and code='$tcode'")
  local vendor=$(db "select vendor_id from outlets where id=$outlet")
  login $jar $email
  post $jar api/auth/select-outlet.php "{\"outlet_id\":$outlet}" >/dev/null
  post $jar api/devices/register.php "{\"outlet_id\":$outlet,\"terminal_id\":$term}" >/dev/null
  token $jar cashier/login.php > $J/$jar.tk
  local uid=$(db "select id from users where vendor_id=$vendor and outlet_id=$outlet and full_name='$name'")
  post $jar api/auth/pin-login.php "{\"user_id\":$uid,\"pin\":\"$pin\"}" >/dev/null
  post $jar api/shift/open.php '{"opening_float":"100.00"}' >/dev/null
  token $jar cashier/index.php > $J/$jar.tk
}
reset_state() {
  db "update users set failed_attempts=0, locked_until=null; delete from login_attempts; update vendors set status='active' where code in ('KEDAI01','KEDAI02'); delete from shifts where status='open' and not exists (select 1 from transactions t where t.shift_id=shifts.id);"
  db "update shifts set status='closed', closed_at=now() where status='open';"
}
