package main

import (
	"context"
	"crypto/ed25519"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"io"
	"net"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"sync"
	"testing"
	"time"
)

const oru = "\x0bMSH|^~\\&|CELL|LAB|TOOL|LAB|20261224||ORU^R01|77|P|2.3.1\rOBR|1||100001\rOBX|1|NM|HGB||12.5|g/dL\r\x1c\r"

func astm(rows ...string) string {
	out := "\x05"
	for i, r := range rows {
		f := string(rune('1'+i)) + r + "\r\x03"
		out += "\x02" + f + checksum([]byte(f)) + "\r\n"
	}
	return out + "\x04"
}

func TestCutter(t *testing.T) {
	var got []string
	var said []byte
	c := cutter{save: func(b []byte) error { got = append(got, string(b)); return nil }, reply: func(b []byte) { said = append(said, b...) }}
	whole := astm("H|\\^&", "O|1|100001", "R|1|^^^HGB|12.5")
	for _, b := range []byte(whole) {
		c.feed([]byte{b})
	}
	if len(got) != 1 || got[0] != whole || string(said) != "\x06\x06\x06\x06" {
		t.Fatalf("%q %q", got, said)
	}
	// A frame with a wrong sum is asked for again, and only the good one is kept.
	got, said = nil, nil
	good := "1H|\\^&\r\x03"
	c.feed([]byte("\x05\x02" + good + "00\r\n\x02" + good + checksum([]byte(good)) + "\r\n\x04"))
	if string(said) != "\x06\x15\x06" || strings.Count(got[0], "\x02") != 1 {
		t.Fatalf("%q %q", got, said)
	}
	got, said = nil, nil
	c.feed([]byte(oru))
	if len(got) != 1 || !strings.Contains(string(said), "MSA|AA|77") {
		t.Fatalf("%q %q", got, said)
	}
	// Full disk: the machine hears that it did not arrive.
	c.save, said = func([]byte) error { return errors.New("full") }, nil
	c.feed([]byte(oru))
	if !strings.Contains(string(said), "MSA|AE|77") {
		t.Fatalf("%q", said)
	}
}

func free(t *testing.T) string {
	l, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	defer l.Close()
	return l.Addr().String()
}

// The machine sends while the internet is away; later everything arrives once, and on the disk nothing can be read.
func TestFromTheMachineToTheServer(t *testing.T) {
	var mu sync.Mutex
	away, arrived := true, []string{}
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		mu.Lock()
		defer mu.Unlock()
		if away {
			w.WriteHeader(http.StatusServiceUnavailable)
			return
		}
		if r.Header.Get("Authorization") != "Bearer k" {
			t.Error("no key")
		}
		var b struct{ Raw string }
		_ = json.NewDecoder(r.Body).Decode(&b)
		raw, _ := base64.StdEncoding.DecodeString(b.Raw)
		arrived = append(arrived, string(raw))
		_, _ = io.WriteString(w, `{"new":true}`)
	}))
	defer server.Close()
	dir := t.TempDir()
	s := settings{Server: server.URL, Key: "k", Machine: "Cell", Way: "listen", Address: free(t), Local: fresh()}
	if err := s.keep(dir); err != nil {
		t.Fatal(err)
	}
	ctx, stop := context.WithCancel(context.Background())
	ended := make(chan struct{})
	go func() { _, _ = work(ctx, dir); close(ended) }()
	var line net.Conn
	var err error
	for range 50 {
		if line, err = net.Dial("tcp", s.Address); err == nil {
			break
		}
		time.Sleep(20 * time.Millisecond)
	}
	if err != nil {
		t.Fatal(err)
	}
	for range 2 {
		_, _ = line.Write([]byte(oru))
		answer := make([]byte, 200)
		_ = line.SetReadDeadline(time.Now().Add(5 * time.Second))
		if n, _ := line.Read(answer); !strings.Contains(string(answer[:n]), "MSA|AA|77") {
			t.Fatal("not acknowledged")
		}
	}
	files, _ := filepath.Glob(filepath.Join(dir, "waiting", "*.msg"))
	if len(files) != 2 {
		t.Fatalf("%d messages wait", len(files))
	}
	if data, _ := os.ReadFile(files[0]); strings.Contains(string(data), "HGB") {
		t.Fatal("a waiting message can be read")
	}
	mu.Lock()
	away = false
	mu.Unlock()
	for range 100 {
		if files, _ = filepath.Glob(filepath.Join(dir, "waiting", "*.msg")); len(files) == 0 {
			break
		}
		time.Sleep(100 * time.Millisecond)
	}
	stop()
	<-ended
	if len(arrived) != 2 || arrived[0] != oru {
		t.Fatalf("%q", arrived)
	}
	if text, _ := os.ReadFile(filepath.Join(dir, "journal.txt")); strings.Contains(string(text), "HGB") || strings.Contains(string(text), "100001") {
		t.Fatal("the journal tells of a patient")
	}
}

func TestFolder(t *testing.T) {
	dir, notes := t.TempDir(), t.TempDir()
	q, _ := newQueue(t.TempDir(), fresh())
	_ = os.WriteFile(filepath.Join(dir, "a.csv"), []byte("sample,HGB\n1,12"), 0o600)
	_ = os.WriteFile(filepath.Join(dir, "notes.docx"), []byte("x"), 0o600)
	for range 2 { // the second time as after a restart
		ctx, stop := context.WithTimeout(context.Background(), 5*time.Second)
		_ = watch(ctx, dir, notes, q, func(string) {})
		stop()
	}
	if n := len(q.list()); n != 1 {
		t.Fatalf("%d messages", n)
	}
}

func TestOnlyASignedNewerProgramIsUsed(t *testing.T) {
	public, private, _ := ed25519.GenerateKey(nil)
	program := []byte("new program")
	sum := sha256.Sum256(program)
	r := release{Version: "9.0.0", Sha256: hex.EncodeToString(sum[:])}
	r.Signature = base64.StdEncoding.EncodeToString(ed25519.Sign(private, []byte(r.Version+" "+r.Sha256)))
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, q *http.Request) {
		if q.URL.Path == "/machine/version" {
			_ = json.NewEncoder(w).Encode(r)
		} else {
			_, _ = w.Write(program)
		}
	}))
	defer server.Close()
	me := filepath.Join(t.TempDir(), "me")
	_ = os.WriteFile(me, []byte("old"), 0o755)
	key := base64.StdEncoding.EncodeToString(public)
	other, _, _ := ed25519.GenerateKey(nil)
	if ok, err := update(context.Background(), server.URL, base64.StdEncoding.EncodeToString(other), me); ok || err == nil {
		t.Fatal("another maker was believed")
	}
	program = []byte("changed on the way")
	if ok, err := update(context.Background(), server.URL, key, me); ok || err == nil {
		t.Fatal("a changed program was believed")
	}
	program = []byte("new program")
	if ok, err := update(context.Background(), server.URL, key, me); !ok || err != nil {
		t.Fatal(err)
	}
	if now, _ := os.ReadFile(me); string(now) != "new program" {
		t.Fatal("not replaced")
	}
	r.Version = "0.0.0"
	if ok, _ := update(context.Background(), server.URL, key, me); ok {
		t.Fatal("went back to an older one")
	}
}

func TestTheSettingsPageAnswersOnlyItsOwnAddress(t *testing.T) {
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"key":"k","machine":"Cell"}`)
	}))
	defer server.Close()
	dir := t.TempDir()
	h := desk(dir, "127.0.0.1:9", "word", func() {})
	try := func(method, path, host, kind, body string) int {
		r := httptest.NewRequest(method, path, strings.NewReader(body))
		r.Host = host
		r.Header.Set("Content-Type", kind)
		w := httptest.NewRecorder()
		h.ServeHTTP(w, r)
		return w.Code
	}
	good := `{"server":"` + server.URL + `","code":"ABC","way":"listen","address":"5100"}`
	for _, c := range []struct {
		method, path, host, kind, body string
		want                           int
	}{
		{"GET", "/word", "127.0.0.1:9", "", "", 200},
		{"GET", "/guess", "127.0.0.1:9", "", "", 404},
		{"GET", "/word", "evil.example:9", "", "", 404},
		{"POST", "/word/save", "127.0.0.1:9", "text/plain", good, 404},
		{"POST", "/word/save", "127.0.0.1:9", "application/json", strings.Replace(good, "http://127", "http://10", 1), 422},
		{"POST", "/word/save", "127.0.0.1:9", "application/json", good, 200},
	} {
		if got := try(c.method, c.path, c.host, c.kind, c.body); got != c.want {
			t.Errorf("%s %s %s: %d", c.method, c.path, c.host, got)
		}
	}
	if s, err := load(dir); err != nil || s.Key != "k" || s.Machine != "Cell" || len(s.Local) != 32 {
		t.Fatal("the settings are not kept")
	}
}
