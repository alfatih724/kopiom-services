package main

import (
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"slices"
	"time"
)

type Server struct {
	hub       *Hub
	secret    []byte
	origins   []string
	heartbeat time.Duration
}

func (s *Server) Handler() http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("GET /healthz", func(w http.ResponseWriter, _ *http.Request) { io.WriteString(w, "ok") })
	mux.HandleFunc("GET /stream", s.stream)
	mux.HandleFunc("POST /internal/events", s.publish)
	return mux
}

func (s *Server) stream(w http.ResponseWriter, r *http.Request) {
	if origin := r.Header.Get("Origin"); slices.Contains(s.origins, origin) {
		w.Header().Set("Access-Control-Allow-Origin", origin)
		w.Header().Set("Vary", "Origin")
	}
	channel, err := verifyTicket(s.secret, r.URL.Query().Get("ticket"), time.Now())
	if err != nil {
		http.Error(w, err.Error(), http.StatusUnauthorized)
		return
	}

	rc := http.NewResponseController(w)
	w.Header().Set("Content-Type", "text/event-stream")
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("X-Accel-Buffering", "no")

	events, unsubscribe := s.hub.Subscribe(channel)
	defer unsubscribe()
	fmt.Fprint(w, "retry: 3000\nevent: ready\ndata: {}\n\n")
	if rc.Flush() != nil {
		return
	}

	beat := time.NewTicker(s.heartbeat)
	defer beat.Stop()
	for {
		select {
		case <-r.Context().Done():
			return
		case data := <-events:
			fmt.Fprintf(w, "event: update\ndata: %s\n\n", data)
		case <-beat.C:
			fmt.Fprint(w, ": ping\n\n")
		}
		if rc.Flush() != nil {
			return
		}
	}
}

func (s *Server) publish(w http.ResponseWriter, r *http.Request) {
	body, err := io.ReadAll(http.MaxBytesReader(w, r.Body, 16<<10))
	if err != nil {
		http.Error(w, "body terlalu besar", http.StatusRequestEntityTooLarge)
		return
	}
	if err := verifyEvent(s.secret, r.Header.Get("X-Timestamp"), r.Header.Get("X-Signature"), body, time.Now()); err != nil {
		http.Error(w, err.Error(), http.StatusUnauthorized)
		return
	}
	var ev struct {
		Channels []string        `json:"channels"`
		Data     json.RawMessage `json:"data"`
	}
	if json.Unmarshal(body, &ev) != nil || len(ev.Channels) == 0 || len(ev.Data) == 0 {
		http.Error(w, "event tidak valid", http.StatusUnprocessableEntity)
		return
	}
	sent := 0
	for _, c := range ev.Channels {
		sent += s.hub.Publish(c, ev.Data)
	}
	w.Header().Set("Content-Type", "application/json")
	fmt.Fprintf(w, `{"delivered":%d}`, sent)
}
