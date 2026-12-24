package main

import (
	"context"
	"crypto/ed25519"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"time"
)

// release is public/connector/version.json. The signature is over "version sha256", made with a key that is not on the server:
// whoever breaks into the server still cannot put a program on the computers of the laboratories.
type release struct {
	Version   string `json:"version"`
	Sha256    string `json:"sha256"`
	Signature string `json:"signature"`
}

func (r release) genuine(public string) bool {
	key, err := base64.StdEncoding.DecodeString(public)
	sig, err2 := base64.StdEncoding.DecodeString(r.Signature)
	return err == nil && err2 == nil && len(key) == ed25519.PublicKeySize && ed25519.Verify(key, []byte(r.Version+" "+r.Sha256), sig)
}

func newer(a, b string) bool {
	x, y := strings.Split(a, "."), strings.Split(b, ".")
	for i := range max(len(x), len(y)) {
		var m, n int
		if i < len(x) {
			m, _ = strconv.Atoi(x[i])
		}
		if i < len(y) {
			n, _ = strconv.Atoi(y[i])
		}
		if m != n {
			return m > n
		}
	}
	return false
}

// update puts a newer signed program in the place of this one. It reports true when the program has to start again.
func update(ctx context.Context, server, public, me string) (bool, error) {
	var r release
	data, err := fetch(ctx, server+"/machine/version", 1<<16)
	if err != nil {
		return false, err
	}
	if json.Unmarshal(data, &r) != nil || r.Version == "" || !newer(r.Version, version) {
		return false, nil
	}
	if !r.genuine(public) {
		return false, errors.New("the new version is not signed by its maker and is not used")
	}
	program, err := fetch(ctx, server+"/connector/lab-connector.exe", 64<<20)
	if err != nil {
		return false, err
	}
	if sum := sha256.Sum256(program); hex.EncodeToString(sum[:]) != r.Sha256 {
		return false, errors.New("the new version arrived damaged and is not used")
	}
	next := me + ".next"
	if err := os.WriteFile(next, program, 0o755); err != nil {
		return false, err
	}
	// Windows lets a running program be renamed but not overwritten.
	_ = os.Remove(me + ".old")
	if err := os.Rename(me, me+".old"); err != nil {
		return false, err
	}
	if err := os.Rename(next, me); err != nil {
		_ = os.Rename(me+".old", me)
		return false, err
	}
	return true, nil
}

func fetch(ctx context.Context, url string, most int64) ([]byte, error) {
	r, err := http.NewRequestWithContext(ctx, http.MethodGet, url, nil)
	if err != nil {
		return nil, err
	}
	r.Header.Set("User-Agent", "lab-connector/"+version)
	got, err := (&http.Client{Timeout: 5 * time.Minute, CheckRedirect: web.CheckRedirect}).Do(r)
	if err != nil {
		return nil, err
	}
	defer got.Body.Close()
	if got.StatusCode != http.StatusOK {
		return nil, fmt.Errorf("%s answered %d", filepath.Base(url), got.StatusCode)
	}
	return io.ReadAll(io.LimitReader(got.Body, most))
}
