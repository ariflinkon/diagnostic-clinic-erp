package main

import (
	"crypto/aes"
	"crypto/cipher"
	"crypto/rand"
	"encoding/json"
	"errors"
	"fmt"
	"os"
	"path/filepath"
	"sort"
	"strings"
	"sync"
	"time"
)

// settings of this computer. The file is sealed: on Windows only this computer can open it.
type settings struct {
	Server  string // https://…/diagnostic
	Key     string // may only hand in results of one machine
	Machine string
	Way     string // listen, dial, serial or folder
	Address string // ":5100", "192.168.0.20:5100", "COM3" or a folder
	Baud    int
	Local   []byte // encrypts the messages that wait on this disk
}

func (s settings) check() error {
	switch {
	case !strings.HasPrefix(s.Server, "https://") && !strings.HasPrefix(s.Server, "http://127.0.0.1") && !strings.HasPrefix(s.Server, "http://localhost"):
		return errors.New("the address must begin with https://")
	case s.Way != "listen" && s.Way != "dial" && s.Way != "serial" && s.Way != "folder":
		return errors.New("choose how the machine is connected")
	case strings.TrimSpace(s.Address) == "":
		return errors.New("write the port or the folder of the machine")
	}
	return nil
}

func load(dir string) (s settings, err error) {
	data, err := os.ReadFile(filepath.Join(dir, "settings"))
	if err != nil {
		return s, err
	}
	if data, err = unseal(data); err != nil {
		return s, err
	}
	return s, json.Unmarshal(data, &s)
}

func (s settings) keep(dir string) error {
	data, _ := json.Marshal(s)
	data, err := seal(data)
	if err != nil {
		return err
	}
	return write(filepath.Join(dir, "settings"), data)
}

// write leaves either the old file or the whole new one, also when the power goes.
func write(path string, data []byte) error {
	f, err := os.OpenFile(path+".new", os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return err
	}
	_, err = f.Write(data)
	if err == nil {
		err = f.Sync()
	}
	if e := f.Close(); err == nil {
		err = e
	}
	if err != nil {
		return err
	}
	return os.Rename(path+".new", path)
}

// queue holds messages, encrypted, until the server has them.
type queue struct {
	dir  string
	lock cipher.AEAD
	mu   sync.Mutex
	n    int
	Wake chan struct{}
}

func newQueue(dir string, key []byte) (*queue, error) {
	block, err := aes.NewCipher(key)
	if err != nil {
		return nil, err
	}
	lock, err := cipher.NewGCM(block)
	if err != nil {
		return nil, err
	}
	return &queue{dir: dir, lock: lock, Wake: make(chan struct{}, 1)}, os.MkdirAll(dir, 0o700)
}

func (q *queue) add(raw []byte) error {
	q.mu.Lock()
	defer q.mu.Unlock()
	nonce := make([]byte, q.lock.NonceSize())
	if _, err := rand.Read(nonce); err != nil {
		return err
	}
	q.n++
	name := fmt.Sprintf("%020d-%06d.msg", time.Now().UnixNano(), q.n%1_000_000)
	if err := write(filepath.Join(q.dir, name), q.lock.Seal(nonce, nonce, raw, nil)); err != nil {
		return err
	}
	select {
	case q.Wake <- struct{}{}:
	default:
	}
	return nil
}

func (q *queue) list() []string {
	names, _ := filepath.Glob(filepath.Join(q.dir, "*.msg"))
	sort.Strings(names)
	return names
}

func (q *queue) read(path string) ([]byte, error) {
	data, err := os.ReadFile(path)
	if err != nil {
		return nil, err
	}
	if n := q.lock.NonceSize(); len(data) > n {
		return q.lock.Open(nil, data[:n], data[n:], nil)
	}
	return nil, errors.New("the file is cut off")
}
