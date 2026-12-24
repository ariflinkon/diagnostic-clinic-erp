package main

import (
	"context"
	"crypto/subtle"
	_ "embed"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"net/http"
	"path/filepath"
	"strings"
	"time"

	"go.bug.st/serial"
)

//go:embed page.html
var page []byte

// setup opens a page on this computer only. Its address holds a word that changes every time, so no other page of the browser can use it.
func setup(dir string) error {
	l, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		return err
	}
	at := l.Addr().String()
	word := hex.EncodeToString(fresh())
	done := make(chan struct{})
	server := &http.Server{Handler: desk(dir, at, word, func() { close(done) }), ReadHeaderTimeout: 5 * time.Second}
	go func() { _ = server.Serve(l) }()
	url := "http://" + at + "/" + word
	fmt.Println("The settings are open in your browser. If not, open this address:")
	fmt.Println(url)
	show(url)
	select {
	case <-done:
		time.Sleep(time.Second)
	case <-time.After(30 * time.Minute):
	}
	return server.Close()
}

type wish struct {
	Server, Code, Way, Address string
	Baud                       int
}

func desk(dir, at, word string, finish func()) http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("GET /{word}", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html; charset=utf-8")
		_, _ = w.Write(page)
	})
	mux.HandleFunc("GET /{word}/state", func(w http.ResponseWriter, r *http.Request) {
		s, err := load(dir)
		ports, _ := serial.GetPortsList()
		waiting := 0
		if names, e := filepath.Glob(filepath.Join(dir, "waiting", "*.msg")); e == nil {
			waiting = len(names)
		}
		answer(w, map[string]any{"version": version, "paired": err == nil, "server": s.Server, "machine": s.Machine, "way": s.Way, "address": s.Address, "baud": s.Baud, "ports": ports, "waiting": waiting, "running": running()})
	})
	mux.HandleFunc("POST /{word}/save", func(w http.ResponseWriter, r *http.Request) {
		var v wish
		if err := json.NewDecoder(http.MaxBytesReader(w, r.Body, 1<<16)).Decode(&v); err != nil {
			refuse(w, err)
			return
		}
		s, machine, err := apply(r.Context(), dir, v)
		if err != nil {
			refuse(w, err)
			return
		}
		if err = s.keep(dir); err == nil {
			err = install(dir)
		}
		if err != nil {
			refuse(w, err)
			return
		}
		answer(w, map[string]any{"machine": machine})
	})
	mux.HandleFunc("POST /{word}/close", func(w http.ResponseWriter, r *http.Request) { answer(w, map[string]any{}); finish() })
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		got, _, _ := strings.Cut(strings.TrimPrefix(r.URL.Path, "/"), "/")
		if r.Host != at || subtle.ConstantTimeCompare([]byte(got), []byte(word)) != 1 || (r.Method == http.MethodPost && r.Header.Get("Content-Type") != "application/json") {
			http.NotFound(w, r)
			return
		}
		w.Header().Set("Referrer-Policy", "no-referrer")
		w.Header().Set("Cache-Control", "no-store")
		w.Header().Set("X-Frame-Options", "DENY")
		mux.ServeHTTP(w, r)
	})
}

// apply pairs when a code was given, and otherwise only changes how the machine is connected.
func apply(ctx context.Context, dir string, v wish) (settings, string, error) {
	s, err := load(dir)
	if err != nil {
		s = settings{Local: fresh()}
	}
	s.Way, s.Address, s.Baud = v.Way, strings.TrimSpace(v.Address), v.Baud
	if s.Baud == 0 {
		s.Baud = 9600
	}
	if v.Code != "" {
		s.Server = strings.TrimRight(strings.TrimSpace(v.Server), "/")
	}
	if err := s.check(); err != nil {
		return s, "", err
	}
	if v.Code != "" {
		if s.Key, s.Machine, err = pair(ctx, s.Server, v.Code); err != nil {
			return s, "", err
		}
	}
	if s.Key == "" {
		return s, "", errors.New("give the code from the machines page")
	}
	return s, s.Machine, nil
}

func answer(w http.ResponseWriter, v any) {
	w.Header().Set("Content-Type", "application/json")
	_ = json.NewEncoder(w).Encode(v)
}

func refuse(w http.ResponseWriter, err error) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(http.StatusUnprocessableEntity)
	_ = json.NewEncoder(w).Encode(map[string]string{"message": err.Error()})
}
