#!/bin/sh
# Builds the Windows connector into public/connector. sh connector/build.sh 1.0.0 /safe/place/connector.key
# The key signs new versions. It is made the first time, is never committed, and never lies on the server: without it no computer of a laboratory takes a new version.
set -eu
[ $# -eq 2 ] || { echo "build.sh <version> <key file>"; exit 1; }
cd "$(dirname "$0")"
case "$(realpath -m "$2")" in "$(realpath ..)"/*) echo "Keep the key outside of the repository."; exit 1;; esac
[ -f "$2" ] || (umask 077; go run ./sign new > "$2")
out=../public/connector; mkdir -p "$out"
go test ./...
go run github.com/akavel/rsrc@v0.10.2 -manifest admin.manifest -arch amd64 -o admin_windows_amd64.syso
CGO_ENABLED=0 GOOS=windows GOARCH=amd64 go build -trimpath -ldflags "-s -w -X main.version=$1 -X main.updateKey=$(go run ./sign public "$2")" -o "$out/lab-connector.exe" .
go run ./sign release "$2" "$1" "$out/lab-connector.exe" > "$out/version.json"
(cd "$out" && rm -f lab-connector.zip && cp ../../connector/README.txt . && zip -qX lab-connector.zip lab-connector.exe README.txt && rm README.txt)
cat "$out/version.json"; ls -l "$out"
