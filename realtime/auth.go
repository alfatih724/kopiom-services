package main

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"strconv"
	"strings"
	"time"
)

var errUnauthorized = errors.New("tiket atau tanda tangan tidak valid")

const maxClockSkew = 60 * time.Second

type ticketClaims struct {
	Channel string `json:"ch"`
	Expires int64  `json:"exp"`
}

func sign(secret []byte, message string) string {
	mac := hmac.New(sha256.New, secret)
	mac.Write([]byte(message))
	return hex.EncodeToString(mac.Sum(nil))
}

// verifyTicket memeriksa tiket yang diterbitkan Laravel (App\Services\Realtime).
// Format: base64url(json) + "." + hex(hmac-sha256("ticket." + base64url(json))).
func verifyTicket(secret []byte, ticket string, now time.Time) (string, error) {
	payload, sig, ok := strings.Cut(ticket, ".")
	if !ok || !hmac.Equal([]byte(sig), []byte(sign(secret, "ticket."+payload))) {
		return "", errUnauthorized
	}
	raw, err := base64.RawURLEncoding.DecodeString(payload)
	if err != nil {
		return "", errUnauthorized
	}
	var c ticketClaims
	if json.Unmarshal(raw, &c) != nil || c.Channel == "" || now.Unix() >= c.Expires {
		return "", errUnauthorized
	}
	return c.Channel, nil
}

// verifyEvent memeriksa event server-ke-server dari Laravel.
func verifyEvent(secret []byte, timestamp, signature string, body []byte, now time.Time) error {
	ts, err := strconv.ParseInt(timestamp, 10, 64)
	if err != nil || now.Sub(time.Unix(ts, 0)).Abs() > maxClockSkew {
		return errUnauthorized
	}
	if !hmac.Equal([]byte(signature), []byte(sign(secret, "event."+timestamp+"."+string(body)))) {
		return errUnauthorized
	}
	return nil
}
