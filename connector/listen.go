package main

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"io"
	"net"
	"os"
	"path/filepath"
	"strings"
	"time"

	"go.bug.st/serial"
)

// listen reads the machine in the way of the settings until ctx ends, and starts again when the line breaks.
func listen(ctx context.Context, s settings, dir string, q *queue, say func(string)) {
	for ctx.Err() == nil {
		var err error
		switch s.Way {
		case "listen":
			err = serve(ctx, s.Address, q, say)
		case "dial":
			var d net.Dialer
			var line net.Conn
			if line, err = d.DialContext(ctx, "tcp", s.Address); err == nil {
				say("connected to " + s.Address)
				err = talk(ctx, line, q)
			}
		case "serial":
			var line serial.Port
			if line, err = serial.Open(s.Address, &serial.Mode{BaudRate: s.Baud}); err == nil {
				say("listening on " + s.Address)
				err = talk(ctx, line, q)
			}
		case "folder":
			err = watch(ctx, s.Address, filepath.Join(dir, "seen"), q, say)
		}
		if ctx.Err() == nil {
			if err != nil {
				say("the machine: " + err.Error())
			}
			pause(ctx, 5*time.Second)
		}
	}
}

func pause(ctx context.Context, d time.Duration) {
	select {
	case <-ctx.Done():
	case <-time.After(d):
	}
}

func serve(ctx context.Context, address string, q *queue, say func(string)) error {
	if !strings.Contains(address, ":") {
		address = ":" + address
	}
	l, err := net.Listen("tcp", address)
	if err != nil {
		return err
	}
	say("waiting for the machine on " + address)
	stop := context.AfterFunc(ctx, func() { l.Close() })
	defer stop()
	defer l.Close()
	places := make(chan struct{}, 8)
	for {
		line, err := l.Accept()
		if err != nil {
			return err
		}
		select {
		case places <- struct{}{}:
			go func() { defer func() { <-places }(); _ = talk(ctx, line, q) }()
		default:
			line.Close()
		}
	}
}

// talk reads one line until it ends.
func talk(ctx context.Context, line io.ReadWriteCloser, q *queue) error {
	stop := context.AfterFunc(ctx, func() { line.Close() })
	defer stop()
	defer line.Close()
	c := cutter{save: q.add, reply: func(b []byte) { _, _ = line.Write(b) }}
	buffer := make([]byte, 4096)
	for {
		n, err := line.Read(buffer)
		c.feed(buffer[:n])
		if err != nil {
			return err
		}
	}
}

// watch hands in every new file of a folder once it has stopped growing. The files themselves are left alone.
func watch(ctx context.Context, folder, notes string, q *queue, say func(string)) error {
	if err := os.MkdirAll(notes, 0o700); err != nil {
		return err
	}
	if _, err := os.ReadDir(folder); err != nil {
		return err
	}
	say("watching " + folder)
	size := map[string]int64{}
	for ctx.Err() == nil {
		files, err := os.ReadDir(folder)
		if err != nil {
			return err
		}
		for _, f := range files {
			info, err := f.Info()
			if err != nil || !info.Mode().IsRegular() || info.Size() == 0 || info.Size() > longest || !strings.Contains(".txt.csv.hl7.astm.dat.", strings.ToLower(filepath.Ext(f.Name()))+".") || filepath.Ext(f.Name()) == "" {
				continue
			}
			mark := f.Name() + "|" + info.ModTime().UTC().String()
			if was, known := size[mark]; was == -1 || !known || was != info.Size() {
				if was != -1 {
					size[mark] = info.Size()
				}
				continue
			}
			raw, err := os.ReadFile(filepath.Join(folder, f.Name()))
			if err != nil {
				continue // the machine is still writing
			}
			sum := sha256.Sum256(append([]byte(mark), raw...))
			note := filepath.Join(notes, hex.EncodeToString(sum[:16]))
			if _, err := os.Stat(note); err != nil {
				if err := q.add(raw); err != nil {
					return err
				}
				if err := write(note, nil); err != nil {
					return err
				}
			}
			size[mark] = -1
		}
		pause(ctx, 2*time.Second)
	}
	return nil
}
