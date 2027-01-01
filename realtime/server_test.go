package main

import (
	"bufio"
	"encoding/base64"
	"fmt"
	"io"
	"net/http"
	"net/http/httptest"
	"strconv"
	"strings"
	"testing"
	"time"
)

var secret = []byte("rahasia-uji-yang-cukup-panjang-32")

func ticket(key []byte, ch string, exp time.Time) string {
	p := base64.RawURLEncoding.EncodeToString(fmt.Appendf(nil, `{"ch":%q,"exp":%d}`, ch, exp.Unix()))
	return p + "." + sign(key, "ticket."+p)
}

func newServer(t *testing.T) (*Server, *httptest.Server) {
	s := &Server{hub: NewHub(), secret: secret, origins: []string{"http://localhost:5173"}, heartbeat: time.Minute}
	ts := httptest.NewServer(s.Handler())
	t.Cleanup(func() { ts.CloseClientConnections(); ts.Close() })
	return s, ts
}

func post(t *testing.T, url, body string, key []byte, at time.Time) int {
	t.Helper()
	stamp := strconv.FormatInt(at.Unix(), 10)
	req, _ := http.NewRequest("POST", url+"/internal/events", strings.NewReader(body))
	req.Header.Set("X-Timestamp", stamp)
	req.Header.Set("X-Signature", sign(key, "event."+stamp+"."+body))
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatal(err)
	}
	defer res.Body.Close()
	io.Copy(io.Discard, res.Body)
	return res.StatusCode
}

func TestTicketRejected(t *testing.T) {
	_, ts := newServer(t)
	later, past := time.Now().Add(time.Hour), time.Now().Add(-time.Second)
	good := ticket(secret, "order:1", later)
	for name, tk := range map[string]string{
		"kosong":        "",
		"kunci lain":    ticket([]byte("kunci-lain"), "order:1", later),
		"kedaluwarsa":   ticket(secret, "order:1", past),
		"payload ganti": strings.Split(ticket(secret, "admin", later), ".")[0] + "." + strings.Split(good, ".")[1],
	} {
		res, err := http.Get(ts.URL + "/stream?ticket=" + tk)
		if err != nil {
			t.Fatal(err)
		}
		res.Body.Close()
		if res.StatusCode != 401 {
			t.Errorf("%s: dapat %d, mau 401", name, res.StatusCode)
		}
	}
}

func TestEventOnlyReachesItsChannel(t *testing.T) {
	s, ts := newServer(t)
	open := func(ch string) *bufio.Reader {
		res, err := http.Get(ts.URL + "/stream?ticket=" + ticket(secret, ch, time.Now().Add(time.Hour)))
		if err != nil || res.StatusCode != 200 {
			t.Fatalf("stream: %v %v", err, res)
		}
		t.Cleanup(func() { res.Body.Close() })
		return bufio.NewReader(res.Body)
	}
	one := open("order:1")
	open("order:2")
	for deadline := time.Now().Add(2 * time.Second); s.hub.Count("order:1")+s.hub.Count("order:2") < 2; {
		if time.Now().After(deadline) {
			t.Fatal("klien tidak tersambung")
		}
		time.Sleep(5 * time.Millisecond)
	}
	other, unsub := s.hub.Subscribe("order:2")
	defer unsub()

	if code := post(t, ts.URL, `{"channels":["order:1"],"data":{"status":"paid"}}`, secret, time.Now()); code != 200 {
		t.Fatalf("publish: %d", code)
	}
	for {
		line, err := one.ReadString('\n')
		if err != nil {
			t.Fatal(err)
		}
		if strings.Contains(line, `{"status":"paid"}`) {
			break
		}
	}
	if len(other) != 0 {
		t.Fatal("event bocor ke pesanan lain")
	}
}

func TestEventSignature(t *testing.T) {
	_, ts := newServer(t)
	body := `{"channels":["admin"],"data":{}}`
	if c := post(t, ts.URL, body, []byte("kunci-lain"), time.Now()); c != 401 {
		t.Errorf("kunci lain: %d", c)
	}
	if c := post(t, ts.URL, body, secret, time.Now().Add(-5*time.Minute)); c != 401 {
		t.Errorf("replay: %d", c)
	}
	if c := post(t, ts.URL, `{"channels":[]}`, secret, time.Now()); c != 422 {
		t.Errorf("tanpa channel: %d", c)
	}
}

func TestUnsubscribeCleansUp(t *testing.T) {
	h := NewHub()
	_, unsub := h.Subscribe("x")
	unsub()
	if len(h.subs) != 0 {
		t.Fatal("channel kosong tidak dibersihkan")
	}
	if h.Publish("x", nil) != 0 {
		t.Fatal("masih terkirim")
	}
}
