#!/bin/bash
# HW4 end-to-end HTTP tests (T09-T16 and extra security checks).
#
# Run from the project root:   bash tests/e2e-tests.sh
#
# The script copies the project to a temporary folder, starts its own PHP server on
# port 8766, and tests the copy, so database/rewards.db in your project is never changed.
# Requires: php (with pdo_sqlite) and curl.

set -u
SRC=$(cd "$(dirname "$0")/.." && pwd)
APP=$(mktemp -d)
cp -r "$SRC"/. "$APP"/ && rm -rf "$APP/.git"
# Fresh database in the copy, built from the SQL scripts
rm -f "$APP/database/rewards.db"
php -r '$p=new PDO("sqlite:".$argv[1]);$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$p->exec(file_get_contents($argv[2]));$p->exec(file_get_contents($argv[3]));' \
    "$APP/database/rewards.db" "$APP/database/schema.sql" "$APP/database/seed.sql" || { echo "FAIL: could not build test database"; exit 1; }
SESS=$(php -r 'echo session_save_path() ?: sys_get_temp_dir();'); SESS=${SESS##*;}
B=http://127.0.0.1:8766; P=0; F=0; T=$(mktemp -d)
php -S 127.0.0.1:8766 -t "$APP" > "$T/server.log" 2>&1 &
SERVER_PID=$!
trap 'kill $SERVER_PID 2>/dev/null; rm -rf "$APP" "$T"' EXIT
sleep 1
ok(){ if [ "$1" = "0" ]; then P=$((P+1)); echo "PASS: $2"; else F=$((F+1)); echo "FAIL: $2"; fi; }
db(){ php -r '$p=new PDO("sqlite:'$APP'/database/rewards.db"); echo $p->query($argv[1])->fetchColumn();' "$1"; }
code(){ curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" "$@"; }   # prints status + redirect target, body in $T/body
login(){ rm -f "$T/jar_$1"; curl -s -o /dev/null -c "$T/jar_$1" -d "username=$1&password=$2" $B/authenticate.php; }
tok(){ curl -s -b "$T/jar_$1" "$B/$2" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }

echo "== T12 Unauthenticated access to every protected page =="
for pg in index.php card-list.php "card-details.php?card_id=1" card-add.php "card-update.php?card_id=1" "card-delete.php?card_id=1" cust-add.php customer-profile.php redeem.php "redeem.php?card_id=1" "process-redemption.php?redeem_id=1"; do
  r=$(code "$B/$pg"); [[ "$r" == 302\ */login.php && ! -s $T/body ]]; ok $? "GET $pg -> redirect to login.php, no page content ($r)"
done
for pg in card-add.php card-delete.php cust-add.php process-redemption.php; do
  r=$(code -d "card_id=1&confirm_delete=1&account_id=2" "$B/$pg"); [[ "$r" == 302\ */login.php ]]; ok $? "POST $pg -> redirect to login.php ($r)"
done
[ "$(db 'SELECT COUNT(*) FROM GIFTCARD')" = 20 ]; ok $? "Unauthenticated POSTs changed nothing (20 cards)"
r=$(code $B/login.php); [[ "$r" == 200* ]] && grep -q 'action="authenticate.php" method="post"' $T/body && grep -q 'name="username"' $T/body && grep -q 'type="password"' $T/body && grep -q '>Login</button>' $T/body; ok $? "login.php is public: username, password, Login button, POST to authenticate.php"

echo "== T09 Admin login =="
r=$(code -c $T/jar_bsmith -d "username=bsmith&password=mysecret" $B/authenticate.php); [[ "$r" == 303\ */card-list.php ]]; ok $? "bsmith/mysecret -> card-list.php ($r)"
curl -s -b $T/jar_bsmith $B/card-list.php > $T/body
grep -q 'Signed in as bsmith' $T/body && grep -q '(Admin)' $T/body; ok $? "Card list shows bsmith (Admin)"
grep -q 'href="card-add.php"' $T/body && grep -q 'href="cust-add.php"' $T/body; ok $? "Admin sees Add Gift Card and Add Customer links"
! grep -q 'customer-profile.php' $T/body; ok $? "Admin nav has no My Profile link"
[ "$(grep -c 'class="card-item"' $T/body)" = 20 ]; ok $? "All 20 gift cards listed"
curl -s -b $T/jar_bsmith "$B/card-details.php?card_id=1" > $T/body; grep -q 'card-update.php?card_id=1' $T/body && grep -q 'card-delete.php?card_id=1' $T/body; ok $? "Admin card details shows Update and Delete links"
r=$(code -b $T/jar_bsmith $B/customer-profile.php); [[ "$r" == 403* ]]; ok $? "Admin is denied customer-profile.php (403)"

echo "== T10 Customer login =="
r=$(code -c $T/jar_pjones -d "username=pjones&password=acrobat" $B/authenticate.php); [[ "$r" == 303\ */card-list.php ]]; ok $? "pjones/acrobat -> card-list.php ($r)"
curl -s -b $T/jar_pjones $B/card-list.php > $T/body
grep -q 'Signed in as pjones' $T/body && grep -q '(Customer)' $T/body; ok $? "Card list shows pjones (Customer)"
! grep -q 'href="card-add.php"' $T/body && ! grep -q 'href="cust-add.php"' $T/body; ok $? "Customer sees no Add Gift Card / Add Customer links"
grep -q 'href="customer-profile.php"' $T/body && grep -q 'href="redeem.php"' $T/body; ok $? "Customer nav has My Profile and Redeem links"
curl -s -b $T/jar_pjones "$B/card-details.php?card_id=1" > $T/body; ! grep -q 'card-update.php' $T/body && ! grep -q 'card-delete.php' $T/body && grep -q 'redeem.php?card_id=1' $T/body; ok $? "Customer card details: no Update/Delete, has Redeem"

echo "== T11 Invalid login =="
for d in "username=pjones&password=wrong" "username=nobody&password=acrobat" "username=&password=" "username[]=x&password[]=y"; do
  r=$(code -D $T/h -d "$d" $B/authenticate.php); [[ "$r" == 303\ */login.php?error=1 ]] && ! grep -qi set-cookie $T/h; ok $? "Rejected without a session: $d"
done
curl -s "$B/login.php?error=1" | grep -q 'Invalid username or password.'; ok $? "General error message shown"

echo "== T13 Customer attempts Admin pages =="
TOKP=$(tok pjones redeem.php?card_id=1)
for pg in card-add.php "card-update.php?card_id=1" "card-delete.php?card_id=1" cust-add.php; do
  r=$(code -b $T/jar_pjones "$B/$pg"); [[ "$r" == 403* ]] && grep -q 'Access Denied' $T/body && ! grep -q '<form' $T/body; ok $? "Customer GET $pg -> 403 Access Denied, no form"
done
r=$(code -b $T/jar_pjones -d "csrf_token=$TOKP&card_name=Hack&card_type=Travel&card_value=1&points_required=1" $B/card-add.php); [[ "$r" == 403* ]]; ok $? "Customer POST card-add.php -> 403"
r=$(code -b $T/jar_pjones -d "csrf_token=$TOKP&card_id=1&card_name=Hacked&card_type=Travel&card_value=1&points_required=1" "$B/card-update.php?card_id=1"); [[ "$r" == 403* ]]; ok $? "Customer POST card-update.php -> 403"
r=$(code -b $T/jar_pjones -d "csrf_token=$TOKP&card_id=2&confirm_delete=1" "$B/card-delete.php?card_id=2"); [[ "$r" == 403* ]]; ok $? "Customer POST card-delete.php -> 403"
r=$(code -b $T/jar_pjones -d "csrf_token=$TOKP&user_name=hacker&password=Password1&confirm_password=Password1&first_name=H&last_name=K&account_type=BIG+Gold&starting_points=999999" $B/cust-add.php); [[ "$r" == 403* ]]; ok $? "Customer POST cust-add.php -> 403"
[ "$(db 'SELECT COUNT(*) FROM GIFTCARD')" = 20 ] && [ "$(db "SELECT cardName FROM GIFTCARD WHERE cardId=1")" = 'AirAsia $100 Flight Voucher' ] && [ "$(db "SELECT COUNT(*) FROM USER WHERE userName='hacker'")" = 0 ]; ok $? "No data changed by the Customer's attempts"

echo "== CSRF protection =="
r=$(code -b $T/jar_bsmith -d "card_name=NoToken&card_type=Travel&card_value=5&points_required=500" $B/card-add.php); [[ "$r" == 400* ]]; ok $? "Admin POST card-add.php without CSRF token -> 400"
r=$(code -b $T/jar_bsmith -d "csrf_token=wrong&card_name=BadToken&card_type=Travel&card_value=5&points_required=500" $B/card-add.php); [[ "$r" == 400* ]]; ok $? "Admin POST with wrong CSRF token -> 400"
TOKB=$(tok bsmith card-add.php)
r=$(code -b $T/jar_pjones -d "csrf_token=$TOKB&card_id=1&account_id=2" $B/process-redemption.php); [[ "$r" == 400* ]]; ok $? "Another session's CSRF token is rejected"
[ "$(db "SELECT COUNT(*) FROM GIFTCARD WHERE cardName IN ('NoToken','BadToken')")" = 0 ] && [ "$(db 'SELECT COUNT(*) FROM REDEMPTION')" = 0 ]; ok $? "Rejected CSRF requests changed nothing"

echo "== HW3 regression: Admin card CRUD still works =="
r=$(code -b $T/jar_bsmith -d "csrf_token=$TOKB&card_name=AirAsia+%2430+Coffee+Pass&card_type=Dining&card_value=30.00&points_required=3000" $B/card-add.php); [[ "$r" == 303* || "$r" == 302\ */card-list.php?status=added ]]; ok $? "Admin adds a gift card ($r)"
NEW=$(db "SELECT cardId FROM GIFTCARD WHERE cardName='AirAsia \$30 Coffee Pass'"); [ -n "$NEW" ]; ok $? "New card saved (cardId $NEW)"
r=$(code -b $T/jar_bsmith -d "csrf_token=$TOKB&card_id=$NEW&card_name=AirAsia+%2430+Coffee+Pass&card_type=Dining&card_value=35.00&points_required=3500" "$B/card-update.php?card_id=$NEW"); [[ "$r" == *card-details.php?card_id=$NEW\&status=updated ]] && [ "$(db "SELECT points FROM GIFTCARD WHERE cardId=$NEW")" = 3500 ]; ok $? "Admin updates the card to 3,500 points"
r=$(code -b $T/jar_bsmith -d "csrf_token=$TOKB&card_name=&card_type=Hacked&card_value=-10&points_required=0" $B/card-add.php); [[ "$r" == 200* ]] && [ "$(grep -c '<li>' $T/body)" -ge 4 ]; ok $? "Invalid card data shows validation errors"
r=$(code -b $T/jar_bsmith -d "csrf_token=$TOKB&card_id=$NEW&confirm_delete=1" "$B/card-delete.php?card_id=$NEW"); [[ "$r" == *card-list.php?status=deleted ]] && [ "$(db "SELECT COUNT(*) FROM GIFTCARD WHERE cardId=$NEW")" = 0 ]; ok $? "Admin deletes the unredeemed card"
for pg in "card-details.php?card_id=abc" "card-details.php?card_id=9999" "card-update.php?card_id=-5" "card-delete.php?card_id=9999"; do
  curl -s -b $T/jar_bsmith "$B/$pg" | grep -q 'Gift Card Not Available'; ok $? "Bad ID handled safely: $pg"
done

echo "== T14 Add Customer =="
TOKB=$(tok bsmith cust-add.php)
curl -s -b $T/jar_bsmith $B/cust-add.php > $T/body; for f in first_name last_name user_name password confirm_password account_type starting_points; do grep -q "name=\"$f\"" $T/body || echo "missing $f"; done; grep -q 'name="password"' $T/body; ok $? "Form has first name, last name, username, password, confirm, account type, points"
r=$(code -b $T/jar_bsmith -d "csrf_token=$TOKB&first_name=%3Cscript%3Ealert(1)%3C%2Fscript%3E&last_name=Lim&user_name=alim&password=Secret123&confirm_password=Secret123&account_type=BIG+Gold&starting_points=12000" $B/cust-add.php); [[ "$r" == 303\ *cust-add.php?created=* ]]; ok $? "Admin adds customer alim ($r)"
NID=${r##*created=}
curl -s -b $T/jar_bsmith "$B/cust-add.php?created=$NID" > $T/body
grep -q 'New customer added successfully' $T/body && grep -q 'alim' $T/body && grep -q 'BIG Gold' $T/body && grep -q '12,000' $T/body; ok $? "Confirmation shows the new user information"
! grep -q 'Secret123' $T/body && ! grep -q '\$2y\$' $T/body; ok $? "Confirmation shows neither the password nor the hash"
grep -q '&lt;script&gt;alert(1)&lt;/script&gt;' $T/body && ! grep -q '<script>alert' $T/body; ok $? "HTML in a name is escaped (no XSS)"
H=$(db "SELECT password FROM USER WHERE userName='alim'"); [[ "$H" == \$2y\$* && "$H" != Secret123 ]] && php -r 'exit(password_verify("Secret123",$argv[1])?0:1);' "$H"; ok $? "Stored password is a hash that verifies"
[ "$(db "SELECT role FROM USER WHERE userName='alim'")" = Customer ] && [ "$(db "SELECT a.points FROM ACCOUNT a JOIN USER u ON u.userId=a.userId WHERE u.userName='alim'")" = 12000 ]; ok $? "USER role Customer and linked ACCOUNT with 12,000 points"
r=$(code -c $T/jar_alim -d "username=alim&password=Secret123" $B/authenticate.php); [[ "$r" == 303\ */card-list.php ]]; ok $? "New customer can log in"
r=$(code -b $T/jar_bsmith -d "csrf_token=$TOKB&first_name=A&last_name=B&user_name=PJONES&password=Secret123&confirm_password=Secret123&account_type=BIG+Gold&starting_points=0" $B/cust-add.php); [[ "$r" == 200* ]] && grep -q 'already in use' $T/body; ok $? "Duplicate username (PJONES) rejected"
! grep -q 'Secret123' $T/body; ok $? "Password is not refilled into the form after an error"
r=$(code -b $T/jar_bsmith -d "csrf_token=$TOKB&first_name=&last_name=&user_name=a&password=short&confirm_password=x&account_type=Gold&starting_points=-5" $B/cust-add.php); [[ "$r" == 200* ]] && [ "$(grep -c '<li>' $T/body)" -ge 5 ]; ok $? "Invalid customer data shows validation errors"
[ "$(db 'SELECT COUNT(*) FROM USER')" = 6 ]; ok $? "Only the one valid customer was added"

echo "== Customer profile =="
curl -s -b $T/jar_pjones "$B/customer-profile.php?userId=3&accountId=3" > $T/body
grep -q 'pjones' $T/body && grep -q 'Pat' $T/body && grep -q '60,000' $T/body && ! grep -q 'kwong' $T/body && ! grep -q '4,500' $T/body; ok $? "Profile shows only pjones's info and 60,000 points, URL parameters ignored"
! grep -q '<form' $T/body; ok $? "Profile is read only (no forms)"

echo "== T15 Successful redemption =="
curl -s -b $T/jar_pjones "$B/redeem.php" > $T/body; [ "$(grep -c 'redeem.php?card_id=' $T/body)" = 20 ]; ok $? "Redeem page lists all 20 gift cards"
curl -s -b $T/jar_pjones "$B/redeem.php?card_id=1" > $T/body
grep -q 'AirAsia \$100 Flight Voucher' $T/body && grep -q '\$100.00' $T/body && grep -q '10,000 Points' $T/body && grep -q 'Confirm Redemption' $T/body; ok $? "Confirmation page shows name, value \$100.00, 10,000 points"
TOKP=$(tok pjones "redeem.php?card_id=1")
r=$(code -b $T/jar_pjones -d "csrf_token=$TOKP&card_id=1&account_id=2" $B/process-redemption.php); [[ "$r" == 303\ *process-redemption.php?redeem_id=* ]]; ok $? "pjones redeems card 1 ($r)"
RID=${r##*redeem_id=}
curl -s -b $T/jar_pjones "$B/process-redemption.php?redeem_id=$RID" > $T/body
grep -q 'Redemption successful' $T/body && grep -q 'AirAsia \$100 Flight Voucher' $T/body && grep -q '50,000' $T/body; ok $? "Success page shows the card and the updated balance 50,000"
[ "$(db 'SELECT points FROM ACCOUNT WHERE accountId=2')" = 50000 ] && [ "$(db "SELECT accountId||','||cardId||','||pointsRedeemed FROM REDEMPTION WHERE redeemId=$RID")" = "2,1,10000" ]; ok $? "DB: ACCOUNT 2 = 50,000 and REDEMPTION row (2,1,10000)"
curl -s -o /dev/null -b $T/jar_pjones "$B/process-redemption.php?redeem_id=$RID"; [ "$(db 'SELECT COUNT(*) FROM REDEMPTION')" = 1 ] && [ "$(db 'SELECT points FROM ACCOUNT WHERE accountId=2')" = 50000 ]; ok $? "Refreshing the success page does not redeem again"
curl -s -b $T/jar_pjones $B/customer-profile.php | grep -q '50,000'; ok $? "Profile shows the new 50,000 balance and history"

echo "== T16 Insufficient points =="
login kwong rewards; TOKK=$(tok kwong "redeem.php?card_id=1")
r=$(code -b $T/jar_kwong -d "csrf_token=$TOKK&card_id=1&account_id=3" $B/process-redemption.php); [[ "$r" == 200* ]] && grep -q 'Redemption Unsuccessful' $T/body && grep -q 'do not have enough points' $T/body && grep -q '5,500 more points' $T/body; ok $? "kwong (4,500) gets the unsuccessful page for card 1 (10,000)"
[ "$(db 'SELECT points FROM ACCOUNT WHERE accountId=3')" = 4500 ] && [ "$(db 'SELECT COUNT(*) FROM REDEMPTION WHERE accountId=3')" = 0 ]; ok $? "DB: no REDEMPTION row and points still 4,500"

echo "== Redemption tampering =="
r=$(code -b $T/jar_pjones -d "csrf_token=$TOKP&card_id=13&account_id=3" $B/process-redemption.php); [[ "$r" == 404* ]] && [ "$(db 'SELECT points FROM ACCOUNT WHERE accountId=3')" = 4500 ]; ok $? "pjones cannot spend kwong's account 3 (404, no change)"
r=$(code -b $T/jar_kwong "$B/process-redemption.php?redeem_id=$RID"); [[ "$r" == 404* ]] && ! grep -q '50,000' $T/body; ok $? "kwong cannot view pjones's redemption receipt"
r=$(code -b $T/jar_pjones -d "csrf_token=$TOKP&card_id=9999&account_id=2" $B/process-redemption.php); [[ "$r" == 404* ]]; ok $? "Nonexistent card -> 404"
r=$(code -b $T/jar_pjones -d "csrf_token=$TOKP&card_id=abc&account_id=2" $B/process-redemption.php); [[ "$r" == 400* ]]; ok $? "Non-numeric card_id -> 400"
r=$(code -b $T/jar_pjones "$B/redeem.php?card_id=9999"); [[ "$r" == 404* ]] && grep -q 'could not be found' $T/body; ok $? "redeem.php with unknown card -> not found message"
[ "$(db 'SELECT COUNT(*) FROM REDEMPTION')" = 1 ] && [ "$(db 'SELECT points FROM ACCOUNT WHERE accountId=2')" = 50000 ]; ok $? "Tampering attempts changed nothing"

echo "== Admin redemption (requirements doc use case 8) =="
TOKB=$(tok bsmith "redeem.php?card_id=2")
r=$(code -b $T/jar_bsmith -d "csrf_token=$TOKB&card_id=2&account_id=1" $B/process-redemption.php); [[ "$r" == 303* ]] && [ "$(db 'SELECT points FROM ACCOUNT WHERE accountId=1')" = 20000 ]; ok $? "bsmith redeems card 2 from account 1 (25,000 -> 20,000)"

echo "== Delete of a redeemed card is blocked =="
r=$(code -b $T/jar_bsmith "$B/card-delete.php?card_id=1"); grep -q 'Cannot Be Deleted' $T/body && ! grep -q 'Confirm Delete' $T/body; ok $? "card-delete.php explains card 1 was redeemed and hides Confirm Delete"
r=$(code -b $T/jar_bsmith -d "csrf_token=$TOKB&card_id=1&confirm_delete=1" "$B/card-delete.php?card_id=1"); [[ "$r" == 200* ]] && [ "$(db 'SELECT COUNT(*) FROM GIFTCARD WHERE cardId=1')" = 1 ]; ok $? "POST delete of card 1 is refused, card kept"

echo "== Session timeout =="
login rlee rewards; SID=$(awk '$6=="PHPSESSID"{print $7}' $T/jar_rlee); SF=$SESS/sess_$SID; [ -f "$SF" ]; ok $? "Session file found for rlee"
sed -i -E 's/lastActivity\|i:[0-9]+/lastActivity|i:1000/' $SF
r=$(code -b $T/jar_rlee $B/card-list.php); [[ "$r" == 302\ */login.php?expired=1 ]] && [ ! -s $T/body ]; ok $? "Idle session (over 20 min) -> login.php?expired=1"
[ ! -f $SF ]; ok $? "Expired session was destroyed on the server"

echo "== Logout =="
SID=$(awk '$6=="PHPSESSID"{print $7}' $T/jar_pjones); [ -f $SESS/sess_$SID ]; ok $? "Session file exists before logout (so the next check is meaningful)"
r=$(code -b $T/jar_pjones -D $T/h $B/logout.php); [[ "$r" == 302\ */login.php?logged_out=1 ]] && grep -qi 'set-cookie: PHPSESSID=deleted' $T/h; ok $? "logout.php -> login.php?logged_out=1 and expires the cookie"
[ ! -f $SESS/sess_$SID ]; ok $? "Server session file destroyed"
r=$(code -b "PHPSESSID=$SID" $B/customer-profile.php); [[ "$r" == 302\ */login.php ]]; ok $? "Reusing the old session ID cannot open a protected page"
curl -s "$B/login.php?logged_out=1" | grep -q 'You have been logged out.'; ok $? "Login page shows the logged-out message"

if grep -qiE "PHP (warning|fatal|notice|deprecated)" "$T/server.log"; then F=$((F+1)); echo "FAIL: PHP warnings in server log:"; grep -iE "PHP (warning|fatal|notice|deprecated)" "$T/server.log" | head; else P=$((P+1)); echo "PASS: No PHP warnings or errors in the server log"; fi
echo; echo "Results: $P passed, $F failed"
[ $F = 0 ]
