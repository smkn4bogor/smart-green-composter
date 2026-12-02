<#
.SYNOPSIS
    Skrip Pengelola Docker Desktop Lokal -- Smart Green Composter (ZeroWaste Green)
.DESCRIPTION
    Memudahkan build, start, stop, migrasi/seed, pengujian, dan clean up container Docker Desktop di Windows.
.EXAMPLE
    .\docker-dev.bat start      # Build & jalankan MySQL 8.4, App + migrate & seed
    .\docker-dev.bat up         # Menyalakan container yang sudah ada (tanpa rebuild/re-seed)
    .\docker-dev.bat db         # Hanya menyalakan MySQL 8.4
    .\docker-dev.bat stop       # Mematikan semua container (data volume tetap tersimpan aman)
    .\docker-dev.bat test       # Jalankan PHPUnit & audit dependensi di container terisolasi
    .\docker-dev.bat clean      # Hapus bersih container, network, volume, dan image lokal
#>

param(
    [ValidateSet("start", "up", "db", "stop", "restart", "setup", "reset-db", "logs", "status", "test", "clean")]
    [string]$Command = "start"
)

$ErrorActionPreference = "Stop"

function Write-Step ($msg) {
    Write-Host "`n>> $msg" -ForegroundColor Cyan
}

function Wait-Healthy ($serviceName, $maxWaitSec = 90) {
    $elapsed = 0
    while ($elapsed -lt $maxWaitSec) {
        $status = docker compose ps --format json $serviceName 2>$null | ConvertFrom-Json -ErrorAction SilentlyContinue
        if ($status -and ($status.Health -eq "healthy" -or $status.State -eq "running")) {
            return
        }
        Start-Sleep -Seconds 2
        $elapsed += 2
    }
    Write-Host "[WARN] Melewati batas tunggu container '$serviceName', tetap melanjutkan..." -ForegroundColor Yellow
}

function Ensure-EnvFile {
    $envPath = Join-Path $PSScriptRoot ".env"
    $examplePath = Join-Path $PSScriptRoot ".env.example"
    if (-not (Test-Path $envPath) -and (Test-Path $examplePath)) {
        Copy-Item $examplePath $envPath
        Write-Host "[INFO] File .env belum ada, menyalin otomatis dari .env.example." -ForegroundColor Yellow
    }
}

switch ($Command) {
    "start" {
        Ensure-EnvFile
        Write-Step "Membangun image dan menyalakan MySQL 8.4 serta Aplikasi Smart Green Composter..."
        docker compose up -d --build

        Write-Step "Menunggu database dan aplikasi siap..."
        Wait-Healthy "mysql" 90
        Wait-Healthy "app" 60

        Write-Step "Menjalankan migrasi skema & seeding data awal..."
        docker compose exec -T app php artisan migrate --force --seed

        Write-Host "`n[OK] Environment Smart Green Composter siap digunakan!" -ForegroundColor Green
        Write-Host "  * Aplikasi Web : http://localhost:8085"
        Write-Host "  * Healthcheck  : http://localhost:8085/up"
        Write-Host "  * MySQL 8.4    : 127.0.0.1:3307"
        Write-Host "  * Jaringan     : sgc_local_net"
    }

    "up" {
        Ensure-EnvFile
        Write-Step "Menyalakan container (tanpa rebuild/re-seed)..."
        docker compose up -d
        Write-Host "[OK] Container berjalan di latar belakang." -ForegroundColor Green
        docker compose ps
    }

    "db" {
        Ensure-EnvFile
        Write-Step "Menyalakan hanya MySQL 8.4..."
        docker compose up -d mysql
        Wait-Healthy "mysql" 90
        Write-Host "[OK] MySQL 8.4 (127.0.0.1:3307) siap." -ForegroundColor Green
    }

    "setup" {
        Write-Step "Menjalankan ulang migrasi & seeding..."
        docker compose exec -T app php artisan migrate --force --seed
        Write-Host "[OK] Migrasi dan seeder selesai." -ForegroundColor Green
    }

    "reset-db" {
        Write-Host "PERINGATAN: Perintah ini akan DROP & RECREATE seluruh tabel database lokal!" -ForegroundColor Red
        $confirm = Read-Host "Ketik 'HAPUS' untuk konfirmasi reset database"
        if ($confirm -eq "HAPUS") {
            Write-Step "Menjalankan migrate:fresh --seed..."
            docker compose exec -T app php artisan migrate:fresh --force --seed
            Write-Host "[OK] Database berhasil di-reset ulang." -ForegroundColor Green
        } else {
            Write-Host "Reset database dibatalkan." -ForegroundColor Yellow
        }
    }

    "stop" {
        Write-Step "Mematikan seluruh container (Data DB & storage TETAP AMAN)..."
        docker compose stop
        Write-Host "[OK] Container dihentikan. Data tersimpan aman di Docker Named Volumes." -ForegroundColor Yellow
    }

    "restart" {
        Write-Step "Me-restart seluruh container..."
        docker compose restart
        docker compose ps
    }

    "logs" {
        docker compose logs -f app
    }

    "status" {
        docker compose ps
    }

    "test" {
        Write-Step "Membangun image test & menjalankan PHPUnit + Composer Security Audit..."
        docker build --target test -t smart-green-composter:test .
        docker run --rm -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= smart-green-composter:test php artisan test
        docker run --rm smart-green-composter:test composer audit --locked
    }

    "clean" {
        Write-Host "PERINGATAN: Perintah ini akan MENGHAPUS SEMUA DATA database, storage, dan container lokal!" -ForegroundColor Red
        $confirm = Read-Host "Ketik 'HAPUS' untuk konfirmasi pembersihan total"
        if ($confirm -eq "HAPUS") {
            Write-Step "Membersihkan seluruh container, network, volume, dan image lokal..."
            docker compose down -v --rmi local
            Write-Host "[OK] Environment Docker lokal bersih kembali." -ForegroundColor Green
        } else {
            Write-Host "Pembersihan dibatalkan." -ForegroundColor Yellow
        }
    }
}
