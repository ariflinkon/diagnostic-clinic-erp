// Makes the key of the connector and signs a version with it. Used by build.sh.
package main

import (
	"crypto/ed25519"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"os"
	"strings"
)

func main() {
	text := base64.StdEncoding.EncodeToString
	if len(os.Args) == 2 && os.Args[1] == "new" {
		_, private, err := ed25519.GenerateKey(nil)
		must(err)
		fmt.Println(text(private.Seed()))
		return
	}
	data, err := os.ReadFile(os.Args[2])
	must(err)
	seed, err := base64.StdEncoding.DecodeString(strings.TrimSpace(string(data)))
	must(err)
	if len(seed) != ed25519.SeedSize {
		must(fmt.Errorf("this is not a key of the connector"))
	}
	key := ed25519.NewKeyFromSeed(seed)
	switch os.Args[1] {
	case "public":
		fmt.Println(text(key.Public().(ed25519.PublicKey)))
	case "release":
		program, err := os.ReadFile(os.Args[4])
		must(err)
		sum := sha256.Sum256(program)
		hash := hex.EncodeToString(sum[:])
		must(json.NewEncoder(os.Stdout).Encode(map[string]string{"version": os.Args[3], "sha256": hash, "signature": text(ed25519.Sign(key, []byte(os.Args[3]+" "+hash)))}))
	}
}

func must(err error) {
	if err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
}
