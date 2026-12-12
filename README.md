# BMKG Sultan Thaha Jambi — Meteorological Information & Public Service Portal

![PHP](https://img.shields.io/badge/PHP-8.3%20--%208.6-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-InnoDB-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Dompdf](https://img.shields.io/badge/Dompdf-3.1-E34F26?style=flat-square)
![Architecture](https://img.shields.io/badge/Architecture-Native%20PHP%20MVC--Style-0F172A?style=flat-square)

A full-featured, framework-free **Native PHP** web platform built for **Stasiun Meteorologi Kelas I Sultan Thaha Jambi (BMKG)**. It delivers real-time meteorological feeds, interactive spatial maps, air quality monitoring, public data request & e-ticket tracking, and a role-based administrative dashboard.

---

## Table of Contents

- [Key Features](#key-features)
- [Architecture & Tech Stack](#architecture--tech-stack)
- [Project Structure](#project-structure)
- [API Endpoints](#api-endpoints)
- [Getting Started](#getting-started)
- [Environment Configuration](#environment-configuration)
- [Security Architecture](#security-architecture)
- [Deployment Notes (PHP 8.6 / Nginx / aaPanel)](#deployment-notes-php-86--nginx--aapanel)

---

## Key Features

### Public Meteorological & Information Portal
- **Live Weather & Present Weather**: Current conditions for Kota Jambi (`present-weather.php`) and multi-day regional forecasts across Jambi regencies and districts (`/prakiraan-cuaca-harian`, `/prakiraan-kecamatan`).
- **Air Quality (PM2.5) Monitoring**: Interactive canvas bar chart and gauge for Kota Jambi & Muaro Jambi (`/kualitas-udara`), with automatic homepage fallback to Muaro Jambi when Kota Jambi sensor data is unavailable.
- **Early Warning & Nowcasting**: Real-time BMKG weather warnings (`/warning-mews`), 3-day early warnings, maritime/port/weekly forecasts, and climate outlooks (`/prakiraan-iklim`).
- **Earthquake & Hotspot Monitoring**: Latest BMKG earthquake telemetry with ShakeMap preview and interactive Leaflet hotspot maps (`/hotspot`), plus satellite imagery (`/satelit`) and weather summaries (`/ikhtisar-cuaca`).
- **Publications & Station Profile**: News (`/berita`), bulletins (`/buletin`), recent activities (`/kegiatan-terkini`), staff directory, organizational structure, and internship information.

### Public Services & E-Ticket Workflow
- **Data Request Portal (`/permintaan-data`)**: Multi-document upload workflow supporting both regular PNBP and zero-tariff (*tarif nol rupiah*) academic/research requests.
- **E-Ticket Tracking**: Real-time status tracking, payment/questionnaire/research-output uploads, and server-side PDF receipt generation (`/exports/pdf/permintaan-data`) powered by Dompdf.
- **Public Engagement**: Community Satisfaction Index (`/indeks-kepuasan-masyarakat`), Feedback & Suggestions (`/kritik-dan-saran`), and a floating multi-channel Contact Us widget.

### Admin Dashboard (`/dashboard`)
- **Role-Based Access Control**: Authenticated management console (`/auth/login`) with analytics charts (`/api/dashboard-chart`) and activity logs (`/api/dashboard-log`).
- **Full CRUD Management**: Manage news, bulletins, activities, staff, internships, organizational charts, forecasts, hotspots, data requests, feedback, and contact channels.

---

## Architecture & Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Backend** | Native PHP (compatible with **PHP 8.3 – 8.6**), Front-Controller Router (`public/index.php`) |
| **Database** | MySQL / MariaDB via `mysqli` with prepared statements |
| **Frontend** | Vanilla JavaScript (ES6+), modular CSS, Custom Canvas Charts, Leaflet, Chart.js |
| **PDF Generation** | `dompdf/dompdf` (`^3.1`) via Composer |
| **Caching** | File-based JSON caching with TTL & stale-cache fallback (`public/cache/`) |

---

## Project Structure

```text
bmkgnative/
├── config/
│   └── koneksi.php                     # Database connection configuration
├── database/                           # SQL schemas & initial admin bootstrap script
│   └── create-initial-admin.php
├── exports/
│   └── pdf/permintaan_data/generate.php # Server-side PDF export (Dompdf)
├── includes/                           # Shared security, routing & UI helpers
│   ├── contact-helper.php              # Floating contact & dashboard contact definitions
│   ├── csrf.php                        # CSRF token generation & verification
│   ├── footer.php / header.php         # Global layout & asset versioning
│   ├── permintaan-data-files.php       # Upload validation & magic-byte MIME detection
│   ├── permintaan-data-ticket-security.php # E-ticket format & rate-limiting helpers
│   ├── request-validation.php          # Strict allow-list query/shape validators
│   ├── runtime-errors.php              # Error/exception handler, security headers & assetVersion()
│   └── session.php                     # Hardened session cookie & idle timeout management
├── public/                             # Web document root
│   ├── index.php                       # Centralized front controller & route map
│   ├── api/                            # JSON API proxy & dashboard endpoints
│   │   ├── bmkg-bandara.php
│   │   ├── bmkg-cuaca.php
│   │   ├── bmkg-gempa.php
│   │   ├── bmkg-nowcast.php
│   │   ├── bmkg-pm25.php
│   │   ├── dashboard-chart.php
│   │   ├── dashboard-log.php
│   │   └── present-weather.php
│   ├── assets/                         # Modular CSS, JS, and public uploads
│   └── cache/                          # Cached BMKG API responses
├── storage/                            # Private uploaded documents (outside public root)
├── views/
│   ├── auth/                           # Login & logout handlers
│   ├── dashboard/                      # Admin CRUD views
│   └── public/                         # Public-facing pages
└── composer.json                       # PHP dependencies (dompdf/dompdf)
```

---

## API Endpoints

All external BMKG API calls are proxied server-side through `public/api/` to protect API keys, enforce input validation, and provide local caching:

| Endpoint | Purpose | Env Variable Required |
| :--- | :--- | :--- |
| `/api/present-weather.php` | Current weather by `adm4` code | `BMKG_API_KEY` |
| `/api/bmkg-cuaca.php` | Regional weather forecasts (`kabupaten`, `kecamatan`, `desa`) | — |
| `/api/bmkg-pm25.php` | PM2.5 air quality (`pm25_jm3.xml`, `pm25_jm4.xml`) | `BMKG_PM25_API_KEY` |
| `/api/bmkg-nowcast.php` | Active weather warnings & nowcasting | `BMKG_API_KEY` |
| `/api/bmkg-gempa.php` | Latest earthquake telemetry & ShakeMap | `BMKG_API_KEY` |
| `/api/bmkg-bandara.php` | Airport weather (`icao`) | `BMKG_API_KEY` |
| `/api/dashboard-chart` | Dashboard statistics (authenticated) | — |
| `/api/dashboard-log` | Dashboard activity logs (authenticated) | — |

---

## Getting Started

### Prerequisites
- **PHP 8.3 – 8.6** with `mysqli`, `curl`, `mbstring`, `gd`, `dom`, and `zip` extensions enabled (`fileinfo` is optional—a pure-PHP magic-byte fallback is built in).
- **MySQL 8.0+ / MariaDB 10.6+**
- **Composer**
- **Nginx** or **Apache** pointing its document root to `public/`

### Installation

1. **Clone the repository**
   ```bash
   git clone <repository-url> bmkgnative
   cd bmkgnative
   ```

2. **Install PHP dependencies**
   ```bash
   composer install --no-dev --optimize-autoloader
   ```

3. **Configure the database**
   - Import the SQL files inside `database/` into your MySQL database.
   - Update database credentials in `config/koneksi.php`.
   - Create the initial admin account using `database/create-initial-admin.php` (remove or restrict access to this script after setup).

4. **Set directory permissions**
   Ensure the web server user can write to `public/cache/` and `storage/`.

---

## Environment Configuration

API keys are read via `getenv()` with a `$_SERVER` fallback—**never hardcode keys in source files**.

For **PHP-FPM** (recommended in production, e.g., `/www/server/php/86/etc/php-fpm.d/www.conf`):
```ini
env[BMKG_API_KEY] = your_bmkg_api_key_here
env[BMKG_PM25_API_KEY] = your_bmkg_pm25_api_key_here
```

> **Note:** `env[...]` directives are only valid in the **PHP-FPM pool configuration**, not in `php.ini`. Reload PHP-FPM after updating.

---

## Security Architecture

This codebase incorporates defense-in-depth controls aligned with OWASP recommendations:

- **Input & Route Validation**: Centralized request-shape validation (`includes/request-validation.php`) and strict allow-list regexes on public query/form inputs.
- **SQL Injection Protection**: Parameterized `mysqli` prepared statements across database queries.
- **CSRF & Session Hardening**: Synchronizer CSRF tokens (`includes/csrf.php`), `HttpOnly` + `SameSite=Lax` session cookies, strict session mode, and automatic 1-hour idle expiration (`includes/session.php`).
- **Secure File Handling**: Private uploads stored outside `public/` in `storage/`, served only via authenticated/ticket-authorized `views/public/permintaan-data-file.php` with extension + MIME/magic-byte verification.
- **Rate Limiting**: Attempt throttling on e-ticket lookup and document upload actions (`includes/permintaan-data-ticket-security.php`).
- **HTTP Security Headers**: `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, and removal of `X-Powered-By` in `includes/runtime-errors.php`.
- **Safe Cache-Busting**: Hex-encoded asset versioning via `assetVersion()` to prevent raw Unix timestamp disclosure.

---

## Deployment Notes (PHP 8.6 / Nginx / aaPanel)

- **Document Root**: Point Nginx `root` to `/path/to/bmkgnative/public` and route requests through `index.php`.
- **PHP 8.5 / 8.6 Compatibility**: Legacy no-op close functions (`curl_close()`, `finfo_close()`, `imagedestroy()`) have been removed, and `E_DEPRECATED` notices are logged via `error_log()` without interrupting production responses.
- **Recommended Nginx Hardening**:
  - Enable HTTPS/TLS and `Strict-Transport-Security`.
  - Set `server_tokens off;`.
  - Add `X-Frame-Options`, `X-Content-Type-Options`, and `Content-Security-Policy` headers at the Nginx server block so static files (e.g., `/robots.txt`) are covered as well.

---

<p align="center">
  Built for <strong>Stasiun Meteorologi Kelas I Sultan Thaha Jambi — BMKG</strong>
</p>
