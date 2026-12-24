package main

import (
	"context"
	"errors"
	"io"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"time"
	"unsafe"

	"golang.org/x/sys/windows"
	"golang.org/x/sys/windows/svc"
	"golang.org/x/sys/windows/svc/mgr"
)

const name = "LabConnector"

func home() string { return filepath.Join(os.Getenv("ProgramData"), "LabConnector") }
func place() string {
	return filepath.Join(os.Getenv("ProgramFiles"), "LabConnector", "lab-connector.exe")
}

// The service and the settings page are two users of one computer, so the seal is of the computer; the folder is closed to everybody else.
const flags = windows.CRYPTPROTECT_LOCAL_MACHINE | windows.CRYPTPROTECT_UI_FORBIDDEN

func blob(b []byte) *windows.DataBlob {
	if len(b) == 0 {
		return &windows.DataBlob{}
	}
	return &windows.DataBlob{Size: uint32(len(b)), Data: &b[0]}
}

func open(out windows.DataBlob) []byte {
	defer windows.LocalFree(windows.Handle(unsafe.Pointer(out.Data)))
	return append([]byte(nil), unsafe.Slice(out.Data, out.Size)...)
}

func seal(b []byte) ([]byte, error) {
	var out windows.DataBlob
	if err := windows.CryptProtectData(blob(b), nil, nil, 0, nil, flags, &out); err != nil {
		return nil, err
	}
	return open(out), nil
}

func unseal(b []byte) ([]byte, error) {
	var out windows.DataBlob
	if err := windows.CryptUnprotectData(blob(b), nil, nil, 0, nil, flags, &out); err != nil {
		return nil, err
	}
	return open(out), nil
}

func show(url string) {
	_ = exec.Command("rundll32", "url.dll,FileProtocolHandler", url).Start()
}

func running() bool {
	m, err := mgr.Connect()
	if err != nil {
		return false
	}
	defer m.Disconnect()
	s, err := m.OpenService(name)
	if err != nil {
		return false
	}
	defer s.Close()
	state, err := s.Query()
	return err == nil && state.State == svc.Running
}

// install copies the program to its place and keeps it running from the start of Windows on, also after it fell.
func install(dir string) error {
	// S-1-5-18 is the system, S-1-5-32-544 the administrators, in every language of Windows.
	if out, err := exec.Command("icacls", dir, "/inheritance:r", "/grant:r", "*S-1-5-18:(OI)(CI)F", "*S-1-5-32-544:(OI)(CI)F").CombinedOutput(); err != nil {
		return errors.New("the folder could not be closed to others: " + strings.TrimSpace(string(out)))
	}
	m, err := mgr.Connect()
	if err != nil {
		return errors.New("start the connector as administrator: " + err.Error())
	}
	defer m.Disconnect()
	s, err := m.OpenService(name)
	if err == nil {
		if err := halt(s); err != nil {
			s.Close()
			return err
		}
	}
	if e := copyTo(place()); e != nil {
		if err == nil {
			s.Close()
		}
		return e
	}
	if err != nil {
		s, err = m.CreateService(name, place(), mgr.Config{DisplayName: "Lab Connector", Description: "Hands in the results of a laboratory machine.", StartType: mgr.StartAutomatic}, "service")
		if err != nil {
			return err
		}
	}
	defer s.Close()
	// The results already arrive without these, so a Windows that refuses them is no reason to stop here.
	again := mgr.RecoveryAction{Type: mgr.ServiceRestart, Delay: 10 * time.Second}
	err = s.SetRecoveryActions([]mgr.RecoveryAction{again, again, {Type: mgr.ServiceRestart, Delay: 5 * time.Minute}}, 86400)
	if err = errors.Join(err, s.SetRecoveryActionsOnNonCrashFailures(true)); err != nil {
		journal(dir)("Windows will not start the connector again by itself after a fault: " + err.Error())
	}
	return s.Start()
}

func halt(s *mgr.Service) error {
	state, err := s.Query()
	if err != nil || state.State == svc.Stopped {
		return err
	}
	if _, err := s.Control(svc.Stop); err != nil {
		return err
	}
	for range 40 {
		if state, err := s.Query(); err != nil || state.State == svc.Stopped {
			return err
		}
		time.Sleep(500 * time.Millisecond)
	}
	return errors.New("the running connector does not stop")
}

func copyTo(path string) error {
	me, err := os.Executable()
	if err != nil || strings.EqualFold(me, path) {
		return err
	}
	if err := os.MkdirAll(filepath.Dir(path), 0o755); err != nil {
		return err
	}
	in, err := os.Open(me)
	if err != nil {
		return err
	}
	defer in.Close()
	out, err := os.Create(path)
	if err != nil {
		return err
	}
	if _, err := io.Copy(out, in); err != nil {
		out.Close()
		return err
	}
	return out.Close()
}

// remove takes the service away. What waits is lost, so it refuses while something waits.
func remove(dir string) error {
	if left, _ := filepath.Glob(filepath.Join(dir, "waiting", "*.msg")); len(left) > 0 {
		return errors.New("results are still waiting for the internet. Remove the connector when they are gone")
	}
	m, err := mgr.Connect()
	if err != nil {
		return err
	}
	defer m.Disconnect()
	if s, err := m.OpenService(name); err == nil {
		defer s.Close()
		if err := halt(s); err != nil {
			return err
		}
		if err := s.Delete(); err != nil {
			return err
		}
	}
	return os.RemoveAll(dir)
}

type runner struct{ dir string }

func (r runner) Execute(_ []string, ask <-chan svc.ChangeRequest, tell chan<- svc.Status) (bool, uint32) {
	tell <- svc.Status{State: svc.StartPending}
	ctx, stop := context.WithCancel(context.Background())
	defer stop()
	type end struct {
		again bool
		err   error
	}
	ended := make(chan end, 1)
	go func() { again, err := work(ctx, r.dir); ended <- end{again, err} }()
	tell <- svc.Status{State: svc.Running, Accepts: svc.AcceptStop | svc.AcceptShutdown}
	for {
		select {
		case e := <-ended:
			// Windows starts it again after ten seconds, with the new version when there is one.
			if e.err != nil {
				journal(r.dir)(e.err.Error())
			}
			return true, 1
		case c := <-ask:
			switch c.Cmd {
			case svc.Interrogate:
				tell <- c.CurrentStatus
			case svc.Stop, svc.Shutdown:
				tell <- svc.Status{State: svc.StopPending, WaitHint: 15000}
				stop()
				<-ended
				return false, 0
			}
		}
	}
}

func service(dir string) error { return svc.Run(name, runner{dir}) }
