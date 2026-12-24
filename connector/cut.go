package main

import (
	"bytes"
	"strings"
	"time"
)

const (
	stx, etx, eot, enq, ack, lf, vt, cr, nak, etb, fs = 2, 3, 4, 5, 6, 10, 11, 13, 21, 23, 28
	longest                                           = 400_000 // the server takes no longer message
)

// cutter cuts a stream of bytes into whole messages, by the same rules as resources/js/lib/serial.ts.
// save must have written the message to the disk before it returns nil: only then is the machine told that it arrived.
type cutter struct {
	save  func([]byte) error
	reply func([]byte)
	astm  []byte
	frame []byte
	hl7   []byte
	open  bool
}

func (c *cutter) feed(data []byte) {
	for _, b := range data {
		if len(c.astm)+len(c.frame) > longest || len(c.hl7) > longest {
			c.astm, c.frame, c.hl7, c.open = nil, nil, nil, false
		}
		if c.hl7 != nil {
			c.hl7 = append(c.hl7, b)
			if n := len(c.hl7); b == cr && c.hl7[n-2] == fs {
				raw := c.hl7
				c.hl7 = nil
				if c.save(raw) == nil {
					c.reply(acknowledge(raw, "AA"))
				} else {
					c.reply(acknowledge(raw, "AE"))
				}
			}
			continue
		}
		switch {
		case b == vt && !c.open:
			c.hl7 = []byte{vt}
		case b == enq:
			c.astm, c.frame, c.open = []byte{enq}, nil, true
			c.reply([]byte{ack})
		case !c.open:
		case b == eot:
			raw := append(c.astm, eot)
			c.astm, c.frame, c.open = nil, nil, false
			if len(raw) > 2 {
				_ = c.save(raw)
			}
		default:
			c.frame = append(c.frame, b)
			if b != lf {
				continue
			}
			from, end := bytes.IndexByte(c.frame, stx), bytes.IndexAny(c.frame, "\x03\x17")
			if end < 0 {
				continue
			}
			// A frame with a wrong sum is asked for again and is not kept.
			if from >= 0 && from < end && end+2 < len(c.frame) && strings.EqualFold(checksum(c.frame[from+1:end+1]), string(c.frame[end+1:end+3])) {
				c.astm = append(c.astm, c.frame[from:]...)
				c.reply([]byte{ack})
			} else {
				c.reply([]byte{nak})
			}
			c.frame = nil
		}
	}
}

func checksum(frame []byte) string {
	const hex = "0123456789ABCDEF"
	var sum byte
	for _, b := range frame {
		sum += b
	}
	return string([]byte{hex[sum>>4], hex[sum&15]})
}

// acknowledge is the answer an HL7 machine waits for.
func acknowledge(raw []byte, code string) []byte {
	head, _, _ := strings.Cut(strings.Trim(string(raw), "\x0b\x1c\r\n "), "\r")
	if !strings.HasPrefix(head, "MSH") || len(head) < 8 {
		return nil
	}
	sep := head[3:4]
	f := strings.Split(head, sep)
	at := func(i int, or string) string {
		if i < len(f) && f[i] != "" {
			return f[i]
		}
		return or
	}
	msh := []string{"MSH", at(1, "^~\\&"), at(4, ""), at(5, ""), at(2, ""), at(3, ""), time.Now().UTC().Format("20060102150405"), "", "ACK", at(9, ""), "P", at(11, "2.3.1")}
	return []byte("\x0b" + strings.Join(msh, sep) + "\r" + strings.Join([]string{"MSA", code, at(9, "")}, sep) + "\r\x1c\r")
}
