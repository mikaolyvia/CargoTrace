<div align="center">

![CargoTrace Maritime Banner](public/images/cargo-ship-hero.jpg)

# CargoTrace

**Global Maritime Shipment Visibility & Automated Tracking Platform**

*Centralized container freight monitoring across 50 world ports — combining Laravel 12, Leaflet.js, Open Waters AIS telemetry, Open-Meteo marine weather, Frankfurter multi-currency customs valuation, and strict multi-tenant RBAC.*

<p>
  <a href="https://cargo-trace-orpin.vercel.app"><img src="https://img.shields.io/badge/Live%20Demo-Vercel%20Production-000000?style=for-the-badge&logo=vercel&logoColor=white" alt="Live Demo" /></a>
  <img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 12" />
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.2+" />
  <img src="https://img.shields.io/badge/Python-3.12%20AIS-3776AB?style=for-the-badge&logo=python&logoColor=white" alt="Python 3.12" />
  <img src="https://img.shields.io/badge/Database-TiDB%20Cloud%20%2F%20MySQL-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="TiDB / MySQL" />
  <img src="https://img.shields.io/badge/Tests-184%20PHP%20%2B%205%20Python%20Passed-16A34A?style=for-the-badge" alt="Automated Tests" />
  <a href="CargoTrace.postman_collection.json"><img src="https://img.shields.io/badge/Postman-v2.1%20Collection-FF6C37?style=for-the-badge&logo=postman&logoColor=white" alt="Postman Collection" /></a>
</p>

<p>
  <a href="#-live-demo--accounts">Live Demo</a> •
  <a href="#-screenshots--web-usage-guide">Web Usage Guide & Screenshots</a> •
  <a href="#-problem--solution">Problem & Solution</a> •
  <a href="#-key-features">Features</a> •
  <a href="#-tech-stack--languages">Tech Stack</a> •
  <a href="#-hosting--architecture">Hosting & Architecture</a> •
  <a href="#-installation--usage">Setup</a> •
  <a href="#-rest-api--testing">API & Tests</a>
</p>

</div>

---

## 📌 Overview

**CargoTrace** is an enterprise-grade, multi-tenant maritime logistics platform built specifically for **international ocean container shipping** (*maritime freight only — no air or land tracking*). It unifies vessel telemetry, port schedules, deterministic delay detection, marine weather advisories, multi-currency customs valuations, exception workflows, and tamper-evident audit trails into a single web and REST API platform.

---

## 📸 Screenshots & Web Usage Guide

Below is a complete walkthrough of **how to use the CargoTrace web application** across its user roles (`ADMIN`, `OPERATOR`, and `CUSTOMER`), paired with live screenshots captured directly from the running platform ([`docs/screenshots/`](docs/screenshots/)).

---

### Step 1: Login, Account Switching & Customer Registration (`/login`, `/register`)

1. Open the application URL (`https://cargo-trace-orpin.vercel.app` or `http://127.0.0.1:8000`) — unauthenticated visitors are routed to `/login`.
2. **Quick Role Selection:** Click one of the demo account buttons (**Admin**, **Operator**, **Cust 1: PT Global**, **Cust 2: PT Samudera**, or **Cust 3: Trans-Pacific**) to auto-fill the email field, enter the password (`password`), and click **MASUK KE PORTAL LOGISTIK**.
3. **New Company Onboarding:** Click **Daftar Akun** to open `/register` and create a new `CUSTOMER` tenant account with automatic multi-tenant isolation.
4. **Secure Role Switching:** When switching roles via the sidebar switcher, CargoTrace enforces mandatory logout (`Auth::logout()`) and password re-verification to prevent identity spoofing.

| Login & Quick Role Selector (`/login`) | Self-Service Customer Registration (`/register`) |
| :---: | :---: |
| ![Login Page](docs/screenshots/01_login.png) | ![Register Page](docs/screenshots/02_register.png) |

---

### Step 2: Executive Dashboard, KPIs & Fleet Telemetry (`/dashboard`)

After logging in as **Admin** (`admin@cargotrace.com`) or **Operator** (`operator@cargotrace.com`), the `/dashboard` workspace provides full operational visibility:

1. **Top Status Bar & Global Search:** Monitor live telemetry status pills (**AIS Telemetry** & **Open-Meteo: Connected**), open quick notifications via the bell icon, or jump directly to **Tracking Kargo**.
2. **Cargo Valuation & KPI Cards:** Review the total declared cargo value automatically converted into **USD**, **IDR**, and **EUR**, alongside 5 summary KPIs (**Total Shipments**, **In Transit**, **Delivered**, **Delayed %**, and **Open Exceptions**).
3. **Fleet Telemetry Cards:** Inspect all 8 tracked container ships (`IMO`, `MMSI`, speed in knots, heading, coordinates, and transparent AIS freshness badges: `Live AIS`, `Delayed AIS`, `Expired AIS`, or `Simulated Data`). Click **Buka di Peta →** on any vessel to locate it immediately on the tracking map.

| Executive Dashboard & 3-Currency Valuation | Fleet Telemetry (Open Waters AIS & Simulator) |
| :---: | :---: |
| ![Admin Dashboard](docs/screenshots/03_dashboard_admin_top.png) | ![Fleet Telemetry AIS](docs/screenshots/04_dashboard_admin_fleet_shipments.png) |

---

### Step 3: Port Calls, Analytics Charts & Shipment Management (`/dashboard`)

Scroll down on `/dashboard` to analyze fleet performance and manage shipments:

1. **Port Calls & Data Source Health:** View recent vessel **Arrivals** and **Departures** synced from **AIS Trail** along with remaining monthly API credit quota (`credits_used / 500`) and **Open Waters AIS** connection status.
2. **Chart.js Analytics:** Visual breakdown of all shipments across the 5 lifecycle statuses (`CREATED`, `BOOKED`, `PICKED_UP`, `IN_TRANSIT`, `DELIVERED`) and cargo volume per ocean carrier (`Maersk`, `Evergreen`, `MSC`, `SQC`, `DHL`).
3. **Search, Filter & Create Shipments:** Filter shipments by tracking/container number, status, carrier, origin/destination port, delay status, or date range. Operators/Admins can click **+ Daftarkan Kargo Baru** to register a new shipment (`CT-YYYYMMDD-XXXX`) with cargo items and HS codes, advance status transitions (`CREATED` → `BOOKED` → `PICKED_UP` → `IN_TRANSIT` → `DELIVERED`), or click **Track →** to open that shipment on the map.

| Port Calls Quota & Chart.js Analytics | Multi-Criteria Filter & Container Shipments Table |
| :---: | :---: |
| ![Analytics and Port Calls](docs/screenshots/04a_dashboard_charts.png) | ![Shipments Table](docs/screenshots/04b_dashboard_shipments_table.png) |

---

### Step 4: Interactive Maritime Map, ETA Analysis & Multi-Currency Customs (`/tracking-map`)

Open **Tracking Kargo** (`/tracking-map`) to track vessels and routes visually:

1. **Explore the Map:** Switch map layers (**Satelit + Label** via Esri World Imagery), toggle **Kepadatan Jalur Laut**, click **Fit Rute** / **Semua Rute** / **Dunia**, or use the port search bar to jump to any of the **50 UN/LOCODE global ports**.
2. **AIS & Data Actions (Admin/Operator):**
   - Click **Sync Live AIS** to fetch fresh vessel positions from Open Waters AIS (`/v1/vessels`).
   - Click **Sync Port Calls** to refresh historical port arrivals/departures from AIS Trail.
   - Click **Simulasi AIS Ping** to advance the selected vessel by 12% along its authentic oceanic corridor (avoiding landmasses) and automatically recalculate ETA & progress.
   - Click **Export CSV** to download a full Excel-compatible (UTF-8 BOM) voyage report including manifest items and chronological tracking events.
3. **Inspect Telemetry, Delay Reasons & Customs Valuation:** The right-hand panel displays voyage progress (`%`), **ETA Terkini** vs **Jadwal ETA**, delay severity (`NONE`, `LOW`, `MEDIUM`, `HIGH`), concrete delay cause (e.g., `PORT_CONGESTION`, weather wind speed, or active exception), live **Open-Meteo** marine weather, and item-by-item **Frankfurter FX** customs valuation by **HS Code**.

| Global Maritime Map & Sea-Corridor Routing | Voyage Telemetry, Delay Reason & Multi-Currency Valuation |
| :---: | :---: |
| ![Interactive Maritime Map](docs/screenshots/05_tracking_map_top.png) | ![Multi-Currency Customs Valuation](docs/screenshots/06_tracking_map_details.png) |

---

### Step 5: Notifications & Regulatory Audit Trail (`/notifications`, `/audit-logs`)

1. **Notification Center (`/notifications`):** Click the header bell icon or sidebar **Notifikasi Sistem** to view alerts for status changes, delays, operational exceptions, and security events. Filter by **Semua Notifikasi** or **Belum Dibaca**, and mark items as read individually or in bulk.
2. **Regulatory Audit Trail (`/audit-logs` — Admin & Operator Only):** Filter tamper-evident compliance logs by action type (`SHIPMENT_CREATED`, `STATUS_TRANSITION`, `EXCEPTION_REPORTED`, `AIS_TELEMETRY_SYNC`, `SYSTEM_SETTINGS_UPDATED`), user, IP address, or keyword, complete with JSON `old_values` and `new_values` payloads. Customers receive `403 Forbidden`.

| Notification Center (`/notifications`) | Regulatory Audit Trail (`/audit-logs`) |
| :---: | :---: |
| ![Notifications](docs/screenshots/07_notifications.png) | ![Regulatory Audit Trail](docs/screenshots/08_audit_logs.png) |

---

### Step 6: Account, Security, System Thresholds & User Management (`/settings`)

Navigate to **Pengaturan & Sistem** (`/settings`) to manage personal and platform-wide settings:

1. **User Tabs (All Roles):** Update **Profil Akun** (name, email, phone), change password and revoke Sanctum API tokens in **Keamanan & Password**, and configure currency/timezone/date-format/notification toggles in **Preferensi & Notifikasi**.
2. **Konfigurasi Sistem (Admin Only — `?tab=system`):** Adjust dynamic ETA delay thresholds (`delay_threshold_low` default `6.0h`, `delay_threshold_medium` default `24.0h`), AIS stale threshold (`ais_stale_after_minutes`), support email, and toggles for **Open-Meteo** & **Nominatim Geocoding**.
3. **Manajemen Pengguna (Admin Only — `?tab=users`):** Create new `ADMIN`, `OPERATOR`, or `CUSTOMER` accounts, update roles, reset passwords, view shipment counts per tenant, or delete accounts (self-deletion and self-demotion blocked).

| Global System Configuration (`?tab=system`) | User & Role Management (`?tab=users`) |
| :---: | :---: |
| ![System Settings](docs/screenshots/09_settings_system.png) | ![User Management](docs/screenshots/10_settings_users.png) |

---

### Step 7: Multi-Tenant Customer Experience & Data Isolation (`/dashboard` as `CUSTOMER`)

Sign in as `customer@cargotrace.com` (**PT Global Niaga Nusantara**) to verify strict **Anti-IDOR Multi-Tenant Isolation**:

1. **Scoped Sidebar & UI:** Customers only see **Dashboard**, **Tracking Kargo**, **Notifikasi Kargo**, **Panduan & Glosarium**, and **Pengaturan Akun** — admin/operator menus (shipment creation, audit logs, system settings, user management) are hidden and strictly blocked (`403`) on the backend.
2. **Isolated Cargo Data:** The dashboard and tracking map strictly display only the customer's own shipments (e.g., 7 containers valued at `$ 668,800.00` USD) — other tenants' shipments remain completely inaccessible.

| Multi-Tenant Customer Dashboard (Anti-IDOR) | Physical Database ERD (`cargotrace_erd.png`) |
| :---: | :---: |
| ![Customer Isolated Dashboard](docs/screenshots/11_dashboard_customer_isolated.png) | ![CargoTrace ERD](cargotrace_erd.png) |

---

## 🎯 Problem & Solution

| Operational Problem | CargoTrace Solution |
| :--- | :--- |
| **Scattered Data Silos:** Vessel schedules, container manifests, terminal updates, and spreadsheets live in disconnected systems. | **Centralized Maritime Hub:** Unifies **50 UN/LOCODE ports**, **8 container vessels (IMO/MMSI)**, **5 ocean carriers**, and **24 tracked shipments** in one platform. |
| **Opaque ETA & Delay Blindspots:** Cargo owners lack visibility into schedule drift, weather disruptions, or customs holds. | **Deterministic ETA Engine:** Computes schedule drift (`EtaService`) into `NONE`, `LOW` (≤6h), `MEDIUM` (6–24h), and `HIGH` (>24h) with concrete root-cause explanations. |
| **Unrealistic Straight-Line Map Routes:** Basic trackers draw straight lines across continents instead of shipping lanes. | **Authentic Sea-Corridor Routing:** Plots maritime waypoints through Malacca, Suez, Gibraltar, Karimata, and Indonesian sea lanes (`MaritimeRoutingService`). |
| **Cross-Border Currency Friction:** Manifests are declared in USD while origin/destination customs require local currencies. | **Real-Time Multi-Currency Valuation:** Automatically converts USD valuations to IDR, EUR, SGD, JPY, CNY, GBP, and AUD via Frankfurter FX API (`CurrencyService`). |
| **Multi-Tenant Privacy & Tampering Risks:** Weak isolation leaks commercial cargo data across customers and hides history edits. | **Strict RBAC + Immutable Audit Trail:** Enforces `customer_id` anti-IDOR isolation (`ShipmentPolicy`), mandatory logout on role switching, append-only `tracking_events`, and `audit_logs`. |

---

## ✨ Key Features

### Maritime Tracking & Operations
- **Strict Shipment Lifecycle State Machine (`ShipmentService`):** Enforces linear forward transitions (`CREATED` → `BOOKED` → `PICKED_UP` → `IN_TRANSIT` → `DELIVERED`) with automatic `CT-YYYYMMDD-XXXX` numbering, atomic cargo manifest items (HS Code, weight, volume CBM, dimensions), and terminal state locking.
- **Interactive Global Maritime Map (`/tracking-map`):** Powered by **Leaflet.js + MarkerCluster + Esri World Imagery**, displaying 50 world ports, vessel markers, heading/speed telemetry, geodesic sea corridors, quick port search, and **UTF-8 BOM CSV export**.
- **AIS Telemetry & Port Calls (`OpenWatersAisService`, `PortCallService`, `python/ais_collector.py`):**
  - Supports **Open Waters AIS** WebSocket streams (`v1/stream` & `v0/stream`) and REST GeoJSON snapshots (`/v1/vessels`), plus a deterministic sea-corridor simulator fallback.
  - Transparent freshness classification: `LIVE` (≤15m), `DELAYED` (≤60m), `STALE` (>60m), and `SIMULATED`.
  - Tracks historical port arrivals/departures via **AIS Trail** with Free Tier quota monitoring (`500 credits/month`, `7 days` history, `1 req/s`).

### Intelligence, Analytics & Governance
- **Executive Dashboard (`/dashboard`):** Live KPI summary cards, 3-currency total valuation (USD/IDR/EUR), **Chart.js** status distribution & carrier load charts, multi-criteria filtering, and an integrated **Maritime Glossary**.
- **Live Marine Weather & Geocoding (`WeatherService`, `GeocodingService`):** Fetches temperature, WMO weather conditions, wind estimates, and sea-state alerts from **Open-Meteo** (no API key required) and coordinates via **OpenStreetMap Nominatim**.
- **Exception Management Workflow (`ExceptionService`):** Tracks `CUSTOMS_HOLD`, `WEATHER_DELAY`, `PORT_CONGESTION`, `DAMAGED`, `MISROUTED`, and `DOCUMENTATION_ISSUE` across `OPEN` → `INVESTIGATING` → `RESOLVED` with delta-based ETA adjustments.
- **Security, Notifications & Settings Hub (`/settings`, `/notifications`, `/audit-logs`):**
  - Three strictly enforced roles (`ADMIN`, `OPERATOR`, `CUSTOMER`) via `RoleMiddleware` and Laravel Policies.
  - Self-service Profile, Password change, Display/Notification Preferences, Sanctum Personal Access Token management, plus Admin-only Global System Settings & User Management.

---

## 🛠️ Tech Stack & Languages

| Layer | Languages & Technologies | Details |
| :--- | :--- | :--- |
| **Backend Core** | **PHP 8.2+** (`8.2.12`), **Laravel 12** (`^12.0`), **Laravel Sanctum** (`^4.0`) | Controllers (7 Web, 13 API), 14 Domain Services, 8 FormRequests, 2 Policies, Eloquent ORM, Artisan Scheduler |
| **AIS Collector Engine** | **Python 3.12**, `websockets` (`17.4`), `asyncio`, `urllib` | Standalone collector (`python/ais_collector.py`) with MMSI/coordinate validation, deduplication, & auto-refresh Sanctum auth |
| **Frontend & UI** | **HTML5 (Blade)**, **CSS3**, **Tailwind CSS v4**, **JavaScript (ES6+)**, **Vite 7** | Dark Maritime SaaS layout, Chart.js `4.4.2`, Leaflet `^1.9.4`, MarkerCluster `1.5.3`, Axios `^1.11.0` |
| **Database & Schema** | **SQL** (MySQL 8 / TiDB Cloud / SQLite), **DBML** | 21 migrations, **14 core domain tables** + 9 Laravel infra tables, 10 realistic seeders |
| **Automation & Tooling** | **PowerShell**, **JSON**, **PHPUnit 11.5**, **Mockery**, **Laravel Pint** | Local server/scheduler scripts (`scripts/*.ps1`), Postman v2.1 collection, 184 PHPUnit + 5 Python tests |
| **External APIs** | **Open-Meteo**, **Frankfurter FX**, **OSM Nominatim**, **Open Waters AIS**, **AIS Trail** | Cached & resilient integrations executed outside DB transactions |

---

## 🌐 Hosting & Architecture

### Production Hosting
- **Application & REST API:** Hosted on **Vercel Serverless** ([`https://cargo-trace-orpin.vercel.app`](https://cargo-trace-orpin.vercel.app)) using the **`vercel-php@0.7.4`** runtime defined in [`vercel.json`](vercel.json) and bootstrapped via [`api/index.php`](api/index.php).
  - Static assets (`/build/*`, `/images/*`) are served directly from `public/`.
  - Writable Laravel caches, compiled Blade views, and storage paths are routed to `/tmp` with `SESSION_DRIVER=cookie` and `CACHE_STORE=database`.
- **Cloud Database:** Hosted on **TiDB Cloud / TiDB Serverless** (MySQL-compatible on **port `4000`**, database `cargotrace_db`) secured with **TLS/SSL** via [`certs/isrgrootx1.pem`](certs/isrgrootx1.pem). Includes automatic SQLite fallback in `/tmp/database.sqlite` when no external DB host is configured.
- **Background AIS Collector:** Because serverless functions do not run persistent 24/7 WebSocket daemons, `python/ais_collector.py` runs as an external worker and pushes validated AIS telemetry to `/api/integrations/vessel-positions` via Sanctum Bearer authentication.

```text
Clients (Browser / Leaflet / Chart.js / Postman / Python AIS Collector)
   │
   ▼  HTTPS / CSRF / Laravel Sanctum Bearer Token / RBAC Middleware
HTTP Controllers (7 Web Controllers + 13 REST API Controllers)
   │
   ▼
14 Domain Services (Shipment, Eta, MaritimeRouting, Tracking, Exception, AIS, PortCall, Weather, Currency, ...)
   │                                         │
   ▼ Eloquent ORM                            ▼ HTTPS (Cached, Outside DB Transactions)
TiDB Cloud SSL (Prod) / MySQL (Local)     Open-Meteo • Frankfurter • Nominatim • Open Waters AIS • AIS Trail
```

For full Entity-Relationship Diagrams and Data Dictionary tables, see [`docs/ARCHITECTURE_AND_ERD.md`](docs/ARCHITECTURE_AND_ERD.md) and [`cargotrace_erd.png`](cargotrace_erd.png).

---

## 🚀 Live Demo & Accounts

🔗 **Production URL:** [**https://cargo-trace-orpin.vercel.app**](https://cargo-trace-orpin.vercel.app)

On `/login`, click any quick-fill role pill to populate the email address, then enter the demo password **`password`**:

| Role | Email | Password | Access Scope |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin@cargotrace.com` | `password` | Full visibility across all 24 shipments, master data, system settings, user management, & `/audit-logs`. |
| **Logistics Operator** | `operator@cargotrace.com` | `password` | Fleet dispatch, shipment creation/transitions, AIS simulation/sync, exception resolution, & audit logs. |
| **Customer 1 (PT Global Niaga)** | `customer@cargotrace.com` | `password` | Multi-tenant isolated view: accesses only its own shipments (Anti-IDOR). |
| **Customer 2 (PT Samudera Perkasa)** | `client.maritime@cargotrace.com` | `password` | Separate customer tenant verifying strict cross-tenant isolation. |
| **Customer 3 (Trans-Pacific Freight)** | `asia.freight@cargotrace.com` | `password` | International customer tenant verifying multi-country isolation. |

---

## 💻 Installation & Usage

### Prerequisites
- **PHP** >= 8.2 (`pdo_mysql` or `pdo_sqlite`, `mbstring`, `openssl`, `curl`) & **Composer** >= 2.x
- **Node.js** >= 18.x & **NPM**
- **MySQL / MariaDB** (or SQLite for quick start)
- **Python** >= 3.10 *(optional, for the live AIS WebSocket/REST collector)*

### Local Setup
```bash
# 1. Clone repository & install dependencies
git clone https://github.com/mikaolyvia/CargoTrace.git
cd CargoTrace
composer install
npm install && npm run build

# 2. Configure environment & database
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed

# 3. Start local server
php artisan serve --host=127.0.0.1 --port=8000
```

### AIS Sync Commands & Python Collector
```bash
# Manual Artisan telemetry & port-call sync
php artisan ais:sync-open-waters --fresh
php artisan ais:sync-port-calls --fresh
php artisan ais:simulate-telemetry --delta=0.02

# Run Python AIS collector (auto WebSocket + REST fallback)
pip install -r python/requirements.txt
python python/ais_collector.py --url http://127.0.0.1:8000 --mode auto
```

---

## 🧪 REST API & Testing

### Automated Test Suites
Both Laravel and Python test suites have been verified directly against the codebase:

```bash
# Laravel Feature & Unit Test Suite (SQLite :memory:)
php artisan test
# -> 184 passed (871 assertions)

# Python AIS Collector Unit & Mock-WebSocket Suite
python -m unittest discover -s python -p "test_*.py" -v
# -> 5 tests OK
```

### REST API & Postman Collection
Import [`CargoTrace.postman_collection.json`](CargoTrace.postman_collection.json) into Postman to test all `/api/*` endpoints using Sanctum Bearer tokens (`/api/login`, `/api/shipments`, `/api/shipments/{id}/tracking`, `/api/shipments/{id}/exceptions`, `/api/integrations/*`, `/api/port-calls`, `/api/notifications`, `/api/audit-logs`, `/api/settings`).

---

## 📚 Additional Documentation

- **Detailed Technical Word Report:** [`DOKUMENTASI_CARGOTRACE.docx`](DOKUMENTASI_CARGOTRACE.docx)
- **Detailed Markdown Report:** [`DOKUMENTASI_CARGOTRACE.md`](DOKUMENTASI_CARGOTRACE.md)
- **Architecture & ERD:** [`docs/ARCHITECTURE_AND_ERD.md`](docs/ARCHITECTURE_AND_ERD.md)
- **System Blueprint:** [`docs/Blueprint/BLUEPRINT.md`](docs/Blueprint/BLUEPRINT.md)

---

## 📄 License & Attributions

Licensed under the **MIT License**. Built with **Laravel**, **Tailwind CSS**, **Leaflet.js**, **Chart.js**, **Open-Meteo** (CC-BY 4.0), **Frankfurter API**, **OpenStreetMap Nominatim**, **Open Waters AIS**, and **AIS Trail**.
