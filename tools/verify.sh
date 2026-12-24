#!/bin/sh
# Everything that must be green before a new version goes out. A part that fails, or cannot run, ends with code 1.
#   sh tools/verify.sh              all parts
#   sh tools/verify.sh style php    only these
# Parts: style audit pages build php connector browser
# php needs the empty database of phpunit.xml. browser needs a running tool with the demonstration: E2E_URL (http://127.0.0.1:8090), and PLAYWRIGHT when it is not in node_modules.
set -u
cd "$(dirname "$0")/.."
bad=''
run() { name=$1; shift; echo "=== $name"; if "$@"; then echo "=== $name: ok"; else echo "=== $name: FAILED"; bad="$bad, $name"; fi; }
# The server has no Node, so the built files are in the repository and must fit the source.
same_build() { npx vite build >/dev/null && [ -z "$(git status --porcelain -- public/build)" ] || { git status --short -- public/build; return 1; }; }
connector() { (cd connector && go vet ./... && go test ./...); }
for part in ${*:-style audit pages build php connector browser}; do
    case $part in
        style) run 'PHP style' vendor/bin/pint --test ;;
        audit) run 'known holes, PHP' composer audit --no-interaction; run 'known holes, Node' npm audit --audit-level=high ;;
        pages) run 'types and page tests' npm test ;;
        build) run 'built files fit the source' same_build ;;
        php) run 'PHP tests' vendor/bin/phpunit ;;
        connector) run 'connector' connector ;;
        browser) run 'browser tests' node tests/e2e/run.mjs ;;
        *) echo "Unknown part: $part"; bad="$bad, $part" ;;
    esac
done
[ -z "$bad" ] && echo 'All green.' && exit 0
echo "FAILED: ${bad#, }"; exit 1
