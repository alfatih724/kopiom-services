// Menjalankan artisan di komputer lokal. Kalau driver Postgres belum aktif di php.ini,
// driver itu diaktifkan hanya untuk proses ini; php.ini tidak diubah.
import { execFileSync, spawn } from 'node:child_process'
import { fileURLToPath } from 'node:url'

const root = fileURLToPath(new URL('..', import.meta.url))
const env = { ...process.env }
if (!/^pdo_pgsql$/m.test(execFileSync('php', ['-m'], { encoding: 'utf8' }).replaceAll('\r', ''))) {
  env.PHP_INI_SCAN_DIR = `${root}docker/php`
}
const child = spawn('php', ['artisan', ...process.argv.slice(2)], { cwd: `${root}backend`, env, stdio: 'inherit' })
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => child.kill(signal))
child.on('exit', (code) => process.exit(code ?? 1))
