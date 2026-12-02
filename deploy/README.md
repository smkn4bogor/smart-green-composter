# Panduan Deployment Production — Smart Green Composter

Arsitektur production menggunakan stack Docker Swarm mandiri (`sgc`) dengan **alokasi resource minimal** untuk kebutuhan demo alat:
- **`sgc_app`**: Nginx + PHP 8.4 FPM (`pm = ondemand`), berjalan sebagai user **non-root `www-data`** di port **`8080`** (limit `0.5 CPU / 256M RAM`, reservasi `0.1 CPU / 128M RAM`).
- **`sgc_mysql`**: MySQL 8.4 dedicated pada jaringan internal `sgc_internal` tanpa port terekspos ke publik (limit `0.5 CPU / 384M RAM`, reservasi `0.1 CPU / 128M RAM`).

---

## 1. Persiapan Shared Storage NFS (`storage.lan`)

Buat direktori volume di NFS server `storage.lan` sebelum deploy pertama kali, dan pastikan permission sesuai user container:

```bash
mkdir -p /var/nfs/storage/docker-volumes/apps/smart-green-composter/storage
mkdir -p /var/nfs/storage/docker-volumes/apps/smart-green-composter/mysql

# Container app berjalan sebagai www-data Alpine (UID 82, GID 82)
chown -R 82:82 /var/nfs/storage/docker-volumes/apps/smart-green-composter/storage

# Container mysql:8.4 resmi berjalan sebagai mysql (UID 999, GID 999)
chown -R 999:999 /var/nfs/storage/docker-volumes/apps/smart-green-composter/mysql
```

---

## 2. Konfigurasi `.env` Production (Checklist Keamanan)

Pastikan file `.env` di direktori root proyek pada server manager terisi dengan konfigurasi aman:

```env
APP_NAME="Smart Green Composter"
APP_ENV=production
APP_KEY=base64:<GENERATE_KEY_BARU_ACAK>
APP_DEBUG=false
APP_URL=https://smart-green.smkn4bogor.sch.id

LOG_CHANNEL=stderr
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=green-composter
# JANGAN gunakan 'root' untuk DB_USERNAME karena MYSQL_USER menolak user root
DB_USERNAME=sgc_app
DB_PASSWORD=<PASSWORD_DB_KUAT>
DB_ROOT_PASSWORD=<PASSWORD_ROOT_DB_KUAT>

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database

# Mode ESP32 push/pull langsung (biarkan IOT_API_BASE_URL kosong)
IOT_DRIVER=http
IOT_API_BASE_URL=
IOT_WEBHOOK_SECRET=<SECRET_ACAK_MIN_32_KARAKTER_SAMA_DENGAN_ESP32>

AI_DRIVER=mock
```

> [!IMPORTANT]
> - Selalu generate `APP_KEY` baru untuk production (jangan gunakan nilai contoh dari `.env.example`).
> - `APP_DEBUG` harus `false` di production (stack juga memaksakan `APP_ENV=production` dan `APP_DEBUG=false`).
> - Gunakan `SESSION_SECURE_COOKIE=true` jika diakses lewat HTTPS melalui Nginx Proxy Manager.
> - Isi `IOT_WEBHOOK_SECRET` dengan string acak kuat (mis. `openssl rand -hex 32`) dan samakan nilainya pada variabel `deviceWebhookSecret` di firmware ESP32 agar autentikasi `HMAC-SHA256` + anti-replay aktif otomatis. Jika ingin menonaktifkan sementara saat uji coba awal, biarkan kosong di keduanya.

---

## 3. Deploy Stack Pertama Kali

```bash
set -a && source .env && set +a
docker stack deploy -c deploy/docker-stack.yml sgc
```

Cek status service hingga `mysql` dan `app` berstatus `1/1`:

```bash
docker stack services sgc
```

---

## 4. Migrasi & Seeding Database Awal

Setelah `sgc_mysql` healthy dan `sgc_app` aktif, jalankan migrasi (tambahkan `--seed` hanya pada setup awal jika memerlukan data demo/wilayah awal):

```bash
CONTAINER_ID=$(docker ps --filter "name=sgc_app" --filter "status=running" -q | head -n 1)
docker exec "$CONTAINER_ID" php artisan migrate --force --seed
```

---

## 5. Konfigurasi Nginx Proxy Manager (`proxy_network`)

Pada Nginx Proxy Manager, buat **Proxy Host** baru:
- **Domain Names**: `smart-green.smkn4bogor.sch.id`
- **Scheme**: `http`
- **Forward Hostname / IP**: `sgc_app`
- **Forward Port**: `8080`
- **Block Common Exploits**: `ON`
- **SSL**: `Force SSL` + `HTTP/2 Support` (Let's Encrypt — pastikan DNS `smart-green.smkn4bogor.sch.id` mengarah ke server)
- **Custom Location / Headers**: Tidak perlu menambahkan `X-Forwarded-*` manual karena NPM sudah mengirimkannya, dan Laravel sudah mengaktifkan `trustProxies` terbatas pada subnet privat Docker (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`).

### Uji Endpoint IoT Setelah Deploy

Pastikan endpoint telemetri merespons melalui HTTPS (jika `IOT_WEBHOOK_SECRET` kosong, test tanpa signature; jika diisi, sertakan header `X-Device-Timestamp` dan `X-Device-Signature`):

```bash
curl -i https://smart-green.smkn4bogor.sch.id/up
```

---

## 6. Menerapkan Perubahan `.env` di Docker Swarm

`docker service update` tidak membaca ulang `env_file: ../.env`. Setelah mengubah `.env` di server, jalankan ulang:

```bash
set -a && source .env && set +a
docker stack deploy -c deploy/docker-stack.yml sgc
```
