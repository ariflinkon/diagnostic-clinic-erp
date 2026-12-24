#!/bin/sh
# Looks at the running site from outside. Changes nothing.   sh deploy/check.sh https://geckox.net/diagnostic
U=${1:-https://geckox.net/diagnostic}
bad=0
code() { curl -s -m 20 -o /dev/null -w '%{http_code}' "$@"; }
expect() { # path, wanted status (one or more with |), wanted type
    got=$(curl -s -m 20 -o /dev/null -w '%{http_code} %{content_type}' "$U$1")
    if echo "$got" | grep -qE "^($2) .*$3"; then echo "ok    $1  $got"; else echo "WRONG $1  $got, wanted $2 $3"; bad=1; fi
}
expect /up 200
expect /desk/reception '302|401'
expect /sw.js 200 javascript
expect /manifest.json 200 json
expect /fonts/anek-bangla.woff2 200
expect /connector/version.json 200 json
expect /no-such-page 404
expect /api/patients '302|401'
echo '--- closed things'
expect '/demo/owner' 404
for path in /.env /.diagnostic /.git/config /storage/logs/laravel.log /storage/app/private/ /composer.json /vendor/autoload.php; do expect "$path" '403|404'; done
[ "$(code -X POST -H 'Content-Type: application/json' -d '{}' "$U/site/setup")" = 200 ] && { echo 'WRONG an unsigned call of the website is taken'; bad=1; }
echo '--- headers'
head=$(curl -s -m 20 -D - -o /dev/null "$U/")
for name in content-security-policy x-content-type-options referrer-policy; do echo "$head" | grep -qi "^$name:" && echo "ok    $name" || { echo "WRONG no $name"; bad=1; }; done
echo "$head" | grep -qi '^x-powered-by' && echo 'note  the server tells its PHP version (expose_php)'
[ $bad = 0 ] && echo 'All as expected.' || echo 'Something is wrong, see above.'
exit $bad
