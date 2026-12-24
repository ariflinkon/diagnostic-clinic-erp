//go:build !windows

package main

import (
	"context"
	"os"
	"os/signal"
	"path/filepath"
)

// For tests and for makers only: the laboratories get the Windows program.
func home() string {
	if d := os.Getenv("LAB_CONNECTOR_HOME"); d != "" {
		return d
	}
	d, _ := os.UserConfigDir()
	return filepath.Join(d, "lab-connector")
}

func seal(b []byte) ([]byte, error)   { return b, nil }
func unseal(b []byte) ([]byte, error) { return b, nil }
func show(string)                     {}
func running() bool                   { return false }
func install(string) error            { return nil }
func remove(dir string) error         { return os.RemoveAll(dir) }
func service(dir string) error {
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt)
	defer stop()
	_, err := work(ctx, dir)
	return err
}
