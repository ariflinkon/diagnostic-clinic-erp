package main

import (
	"bytes"
	"context"
	"encoding/base64"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"os"
	"strings"
	"time"
)

var web = &http.Client{Timeout: 30 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}

func post(ctx context.Context, url, key string, body, answer any) (int, error) {
	data, _ := json.Marshal(body)
	r, err := http.NewRequestWithContext(ctx, http.MethodPost, url, bytes.NewReader(data))
	if err != nil {
		return 0, err
	}
	r.Header.Set("Content-Type", "application/json")
	r.Header.Set("Accept", "application/json")
	r.Header.Set("User-Agent", "lab-connector/"+version)
	if key != "" {
		r.Header.Set("Authorization", "Bearer "+key)
	}
	got, err := web.Do(r)
	if err != nil {
		return 0, err
	}
	defer got.Body.Close()
	text, err := io.ReadAll(io.LimitReader(got.Body, 1<<20))
	if err != nil {
		return 0, err
	}
	if err := json.Unmarshal(text, answer); err != nil && got.StatusCode == http.StatusOK {
		// A page of the network (a login of the wifi, say) is not the server.
		return 0, errors.New("the answer is not from the server")
	}
	return got.StatusCode, nil
}

// pair changes the code of the settings page into a key that stays here.
func pair(ctx context.Context, server, code string) (key, machine string, err error) {
	var a struct{ Key, Machine, Message string }
	status, err := post(ctx, strings.TrimRight(server, "/")+"/machine/pair", "", map[string]string{"code": code}, &a)
	if err != nil {
		return "", "", err
	}
	if status != http.StatusOK || a.Key == "" {
		return "", "", fmt.Errorf("%d %s", status, a.Message)
	}
	return a.Key, a.Machine, nil
}

// send hands in what waits, oldest first, until ctx ends. A message leaves the disk only when the server has it.
func send(ctx context.Context, s settings, q *queue, say func(string)) {
	wait := time.Second
	for ctx.Err() == nil {
		rest := time.Minute
		for _, path := range q.list() {
			raw, err := q.read(path)
			if err != nil {
				say("a waiting message cannot be read and is set aside: " + err.Error())
				_ = os.Rename(path, path+".bad")
				continue
			}
			var a struct {
				New     *bool
				Message string
			}
			status, err := post(ctx, s.Server+"/machine/results", s.Key, map[string]string{"raw": base64.StdEncoding.EncodeToString(raw)}, &a)
			if err == nil && status == http.StatusOK && a.New != nil {
				_ = os.Remove(path)
				wait = time.Second
				continue
			}
			if status == http.StatusUnprocessableEntity {
				say("the server refused a message, it is set aside: " + a.Message)
				_ = os.Rename(path, path+".bad")
				continue
			}
			if status == http.StatusUnauthorized {
				say("this computer is not paired any more. Open the connector and pair it again. Nothing is lost.")
				wait = 5 * time.Minute
			} else if err != nil {
				say("no connection, trying again: " + err.Error())
			} else {
				say(fmt.Sprintf("the server answered %d, trying again", status))
			}
			rest = wait
			wait = min(wait*2, 5*time.Minute)
			break
		}
		select {
		case <-ctx.Done():
		case <-time.After(rest):
		case <-q.Wake:
			if rest < time.Minute { // it failed a moment ago: do not hurry for every new message
				select {
				case <-ctx.Done():
				case <-time.After(rest):
				}
			}
		}
	}
}
