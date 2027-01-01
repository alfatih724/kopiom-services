// Layanan realtime Kopi Om: menahan koneksi SSE pelanggan dan kasir supaya
// worker PHP tidak tersandera koneksi panjang. Tidak menyimpan data pesanan.
package main

import (
	"bufio"
	"cmp"
	"context"
	"errors"
	"log"
	"net/http"
	"os"
	"os/signal"
	"strings"
	"time"
)

// loadEnvFile mengisi env yang belum diset dari file .env Laravel, supaya
// REALTIME_SECRET cukup ditulis sekali.
func loadEnvFile(path string) {
	f, err := os.Open(path)
	if err != nil {
		return
	}
	defer f.Close()
	for sc := bufio.NewScanner(f); sc.Scan(); {
		k, v, ok := strings.Cut(strings.TrimSpace(sc.Text()), "=")
		if !ok || (!strings.HasPrefix(k, "REALTIME_") && k != "FRONTEND_URL") {
			continue
		}
		if _, set := os.LookupEnv(k); !set {
			os.Setenv(k, strings.Trim(v, `"'`))
		}
	}
}

func main() {
	loadEnvFile(cmp.Or(os.Getenv("ENV_FILE"), "../backend/.env"))
	secret := os.Getenv("REALTIME_SECRET")
	if len(secret) < 32 {
		log.Fatal("REALTIME_SECRET wajib diisi, minimal 32 karakter")
	}

	s := &Server{
		hub:       NewHub(),
		secret:    []byte(secret),
		origins:   strings.Split(cmp.Or(os.Getenv("FRONTEND_URL"), "http://localhost:5173"), ","),
		heartbeat: 20 * time.Second,
	}
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt)
	defer stop()

	srv := &http.Server{
		Addr:              cmp.Or(os.Getenv("REALTIME_ADDR"), "127.0.0.1:8090"),
		Handler:           s.Handler(),
		ReadHeaderTimeout: 5 * time.Second,
	}
	go func() {
		<-ctx.Done()
		srv.Close() // koneksi SSE tidak pernah idle; klien menyambung ulang sendiri
	}()
	log.Printf("realtime Kopi Om di http://%s", srv.Addr)
	if err := srv.ListenAndServe(); !errors.Is(err, http.ErrServerClosed) {
		log.Fatal(err)
	}
}
