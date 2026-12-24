// The small Windows program beside a laboratory machine. It hears the machine, keeps every message encrypted on this disk until the server has it,
// and hands it in. It can only hand in results: it cannot read a patient, a list or a report. It has no screen but the page that sets it up.
package main

import (
	"context"
	"crypto/rand"
	"fmt"
	"os"
	"os/signal"
	"path/filepath"
	"strings"
	"sync"
	"time"
)

// Set by build.sh.
var (
	version   = "0.0.0"
	updateKey = ""
)

func main() {
	dir := home()
	if err := os.MkdirAll(dir, 0o700); err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
	word := ""
	if len(os.Args) > 1 {
		word = os.Args[1]
	}
	var err error
	switch word {
	case "service":
		err = service(dir)
	case "run":
		ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt)
		defer stop()
		_, err = work(ctx, dir)
	case "remove":
		err = remove(dir)
	case "version":
		fmt.Println(version)
	default:
		err = setup(dir)
	}
	if err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
}

// work runs until ctx ends. It reports true when a new version was put in place.
func work(ctx context.Context, dir string) (bool, error) {
	s, err := load(dir)
	if err != nil {
		return false, fmt.Errorf("not set up yet: %w", err)
	}
	q, err := newQueue(filepath.Join(dir, "waiting"), s.Local)
	if err != nil {
		return false, err
	}
	say := journal(dir)
	say("version " + version + ", " + s.Machine + ", " + s.Way + " " + s.Address)
	ctx, stop := context.WithCancel(ctx)
	defer stop()
	var both sync.WaitGroup
	both.Go(func() { listen(ctx, s, dir, q, say) })
	both.Go(func() { send(ctx, s, q, say) })
	defer both.Wait()
	defer stop()
	for {
		// Not in the first minute: a version that cannot run must not chase the next one.
		pause(ctx, time.Minute)
		if ctx.Err() != nil {
			return false, nil
		}
		tidy(q)
		if updateKey != "" {
			me, err := os.Executable()
			if err == nil {
				var changed bool
				if changed, err = update(ctx, s.Server, updateKey, me); changed {
					say("a new version is in place, starting again")
					return true, nil
				}
			}
			if err != nil {
				say("new version: " + err.Error())
			}
		}
		pause(ctx, 6*time.Hour)
	}
}

// tidy throws away what was set aside a month ago.
func tidy(q *queue) {
	old, _ := filepath.Glob(filepath.Join(q.dir, "*.bad"))
	for _, path := range old {
		if info, err := os.Stat(path); err == nil && time.Since(info.ModTime()) > 30*24*time.Hour {
			_ = os.Remove(path)
		}
	}
}

// journal says what happened, never what was in a message.
func journal(dir string) func(string) {
	path := filepath.Join(dir, "journal.txt")
	var mu sync.Mutex
	last := ""
	return func(line string) {
		mu.Lock()
		defer mu.Unlock()
		if line == last {
			return
		}
		last = line
		if info, err := os.Stat(path); err == nil && info.Size() > 1<<20 {
			_ = os.Rename(path, path+".old")
		}
		f, err := os.OpenFile(path, os.O_CREATE|os.O_APPEND|os.O_WRONLY, 0o600)
		if err != nil {
			return
		}
		defer f.Close()
		fmt.Fprintf(f, "%s  %s\r\n", time.Now().Format("2006-01-02 15:04:05"), strings.ReplaceAll(line, "\n", " "))
	}
}

func fresh() []byte {
	key := make([]byte, 32)
	_, _ = rand.Read(key) // never fails: the program stops first
	return key
}
