#!/bin/sh
# Sprint 013 Phase 2 - HTTP smoke test for the new company-profile endpoints.
# Runs INSIDE the api container (curl against http://localhost).
# Uses a fixture company + fixture user so real data is never touched.
# Usage: sh /var/www/html/tests/http-company-profile-360.sh <session_id> <company_id>

SID="$1"
CID="$2"
BASE="http://localhost/api/company"
PASS=0
FAIL=0

req() { # method url body -> prints "STATUS\nBODY"
  if [ -n "$3" ]; then
    curl -s -w "\n%{http_code}" -X "$1" -H "Cookie: PHPSESSID=$SID" -H 'Content-Type: application/json' \
      -d "$3" "$2"
  else
    curl -s -w "\n%{http_code}" -X "$1" -H "Cookie: PHPSESSID=$SID" "$2"
  fi
}

status() { echo "$1" | tail -1; }
body()   { echo "$1" | sed '$d'; }

check() { # name expected actual
  if [ "$2" = "$3" ]; then
    PASS=$((PASS+1)); echo "  [PASS] $1"
  else
    FAIL=$((FAIL+1)); echo "  [FAIL] $1 -- expected $2, got $3"
  fi
}

echo "== HTTP smoke: company profile 360 (company $CID) =="

R=$(req GET "$BASE/queries/get-profile.php?id=$CID" "")
check "get-profile returns 200" 200 "$(status "$R")"
B=$(body "$R")
echo "$B" | grep -q '"completeness"' && P=1 || P=0
check "get-profile carries completeness" 1 "$P"
echo "$B" | grep -q '"offerings"' && P=1 || P=0
check "get-profile carries offerings" 1 "$P"

R=$(req GET "$BASE/queries/get-profile.php?id=999999" "")
# 403, not 400: the company-access check runs BEFORE the existence check, so
# a caller cannot probe which company ids exist.
check "get-profile on another company returns 403" 403 "$(status "$R")"

R=$(req GET "$BASE/queries/get-overview.php?id=$CID" "")
check "get-overview returns 200" 200 "$(status "$R")"
echo "$(body "$R")" | grep -q '"profileCompleteness"' && P=1 || P=0
check "get-overview carries profileCompleteness" 1 "$P"

R=$(req POST "$BASE/commands/create-product-service.php?id=$CID" '{"kind":"product","name":"CP360 test burger","unit_price":45.00,"price_basis":"unit"}')
check "create-product-service returns 200" 200 "$(status "$R")"
NEWID=$(echo "$(body "$R")" | sed -n 's/.*"id":\([0-9]*\).*/\1/p' | head -1)
echo "  created offering id=$NEWID"

R=$(req POST "$BASE/commands/create-product-service.php?id=$CID" '{"kind":"service","name":"CP360 bad custom","price_basis":"custom"}')
check "custom basis without notes returns 400" 400 "$(status "$R")"
echo "$(body "$R")" | grep -q 'price_notes' && P=1 || P=0
check "the 400 names the price_notes field" 1 "$P"

R=$(req POST "$BASE/commands/create-product-service.php?id=$CID" '{"kind":"product","name":"CP360 negative","unit_price":-5}')
check "a negative price returns 400" 400 "$(status "$R")"

R=$(req POST "$BASE/commands/update-product-service.php?id=$CID" "{\"product_service_id\":$NEWID,\"name\":\"CP360 renamed burger\"}")
check "update-product-service returns 200" 200 "$(status "$R")"
echo "$(body "$R")" | grep -q 'CP360 renamed burger' && P=1 || P=0
check "the offering was renamed" 1 "$P"

R=$(req POST "$BASE/commands/reorder-product-services.php?id=$CID" "{\"ordered_ids\":[$NEWID]}")
check "reorder-product-services returns 200" 200 "$(status "$R")"

R=$(req POST "$BASE/commands/deactivate-product-service.php?id=$CID" "{\"product_service_id\":$NEWID}")
check "deactivate-product-service returns 200" 200 "$(status "$R")"
echo "$(body "$R")" | grep -q '"isActive":false' && P=1 || P=0
check "the offering is now inactive" 1 "$P"

R=$(req POST "$BASE/commands/update-profile.php?id=$CID" '{"description":"A CP360 test description that is comfortably long enough to satisfy the completeness minimum length rule.","buyer_type":"b2c","website":"https://example.co.za","founded_year":2019}')
check "update-profile returns 200" 200 "$(status "$R")"
echo "$(body "$R")" | grep -q '"buyer_type":"b2c"' && P=1 || P=0
check "buyer_type was written" 1 "$P"
echo "$(body "$R")" | grep -q '"founded_year":2019' && P=1 || P=0
check "founded_year was written" 1 "$P"

R=$(req POST "$BASE/commands/update-profile.php?id=$CID" '{"buyer_type":"wholesale"}')
check "an invalid buyer type returns 400" 400 "$(status "$R")"
echo "$(body "$R")" | grep -q 'buyer_type' && P=1 || P=0
check "the 400 names the buyer_type field" 1 "$P"

R=$(req POST "$BASE/commands/update-profile.php?id=$CID" '{"website":"not-a-url"}')
check "an invalid website returns 400" 400 "$(status "$R")"

R=$(req POST "$BASE/commands/update-profile.php?id=$CID" '{"clear_fields":["description"]}')
check "clearing description returns 200" 200 "$(status "$R")"
echo "$(body "$R")" | grep -q '"description":null' && P=1 || P=0
check "description was cleared" 1 "$P"

R=$(req POST "$BASE/commands/update-profile.php?id=$CID" '{"clear_fields":["name"]}')
check "clearing name returns 400" 400 "$(status "$R")"

echo ""
echo "  PASS: $PASS  FAIL: $FAIL"
[ "$FAIL" -eq 0 ] || exit 1
exit 0
