<div align="center">
  <h1>Organization Asset Management System</h1>
  <p><strong>Full-stack web application for tracking organizational equipment, generating printable QR asset tags, and managing borrow-and-return approvals.</strong></p>

  <p>
    <a href="#features">Features</a> •
    <a href="#screenshots">Screenshots</a> •
    <a href="#tech-stack">Tech Stack</a> •
    <a href="#getting-started">Getting Started</a> •
    <a href="#demo-accounts">Demo Accounts</a>
  </p>

  <p>
    <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.3+" />
    <img src="https://img.shields.io/badge/Laravel-13-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 13" />
    <img src="https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white" alt="Tailwind CSS 3" />
    <img src="https://img.shields.io/badge/Alpine.js-3-8BC0D0?style=for-the-badge&logo=alpinedotjs&logoColor=white" alt="Alpine.js 3" />
    <img src="https://img.shields.io/badge/SQLite-003B57?style=for-the-badge&logo=sqlite&logoColor=white" alt="SQLite" />
    <img src="https://img.shields.io/badge/Vite-8-646CFF?style=for-the-badge&logo=vite&logoColor=white" alt="Vite 8" />
  </p>
</div>

## Overview

Organization Asset Management System (**ระบบจัดการครุภัณฑ์องค์กร**) streamlines how organizations catalog equipment, label physical items with scannable QR codes, and coordinate staff borrowing. Guests can browse the public asset catalog and inspect item details via QR code, staff can submit and track borrow requests, and administrators manage inventory, users, and approval workflows with role-based access control.

## Screenshots

<div align="center">
  <img src="docs/screenshots/asset-catalog.png" alt="Public Asset Catalog" width="800" />
  <p><em>Public Asset Catalog with keyword search, category/status filters, and live availability badges</em></p>
</div>

<br />

| Asset Detail & QR Code Tagging | Authentication (Laravel Breeze) |
| :---: | :---: |
| <img src="docs/screenshots/asset-detail-qr.png" alt="Asset Detail and QR Code" width="460" /> | <img src="docs/screenshots/login-page.png" alt="Login Page" width="460" /> |

## Features

- **Public Asset Catalog & Filtering:** Browse equipment without logging in, with search by name/code/serial number and filters by category and availability status.
- **QR Code Generation & Printable Stickers:** Auto-generate SVG QR codes (`simplesoftwareio/simple-qrcode`) for every asset with a dedicated printable sticker view (`/assets/{asset}/qr`).
- **Category & Asset CRUD (Admin):** Create, edit, and delete categories and assets with photo uploads, serial numbers, purchase values/dates, custody metadata, and deletion guards (blocking deletion of categories with linked assets or items currently on loan).
- **Borrow & Return Approval Workflow:** Staff submit borrow requests, track personal history (`/borrows/my-borrows`), and cancel pending requests; Admins review, approve, reject, and record equipment returns (`/admin/borrows`).
- **Admin Dashboard, Audit Logs & User Management:** Centralized admin overview (`/admin/dashboard`), user account CRUD with active/inactive toggles (`/admin/users`), and `AssetAuditLog` activity tracking.
- **Role-Based Access Control & Session Flash Feedback:** Powered by Laravel Breeze authentication, Eloquent Policies (`AssetPolicy`, `CategoryPolicy`, `BorrowRecordPolicy`, `UserPolicy`), custom middleware (`EnsureUserIsAdmin`, `EnsureActiveUser`, `RememberListPage`), and session flash notifications on all state-changing actions.

## Tech Stack

| Layer | Technology |
| :--- | :--- |
| Backend | PHP 8.3+, Laravel 13, Laravel Breeze, Eloquent ORM, Policies & Middleware |
| Frontend | Blade Templates (Server-Rendered MPA), Tailwind CSS 3, Alpine.js 3, Vite 8 |
| Database | SQLite (with 12 migrations & Thai demo seeders) |
| Libraries & Testing | `simplesoftwareio/simple-qrcode`, PHPUnit 12, Laravel Pint |

## Project Structure

```text
asset-management-system/
├── app/
│   ├── Http/
│   │   ├── Controllers/      # Asset, Category, BorrowRecord, User, Profile, Admin, Auth
│   │   └── Middleware/       # EnsureUserIsAdmin, EnsureActiveUser, RememberListPage
│   ├── Models/               # Category, Asset, BorrowRecord, AssetAuditLog, User
│   └── Policies/             # AssetPolicy, CategoryPolicy, BorrowRecordPolicy, UserPolicy
├── database/
│   ├── migrations/           # Schema & relational integrity constraints
│   └── seeders/              # DatabaseSeeder, DemoAssetSeeder, DemoAssetCustodySeeder
├── docs/
│   └── screenshots/          # Application UI screenshots
├── resources/
│   ├── css/ & js/            # Tailwind CSS & Alpine.js entrypoints
│   └── views/                # Blade templates (assets, categories, borrows, admin, auth, layouts)
├── routes/
│   └── web.php               # Public, authenticated staff, and admin routes
├── tests/                    # PHPUnit feature & unit test suites
├── composer.json
└── package.json
```

## Getting Started

### Prerequisites

- **PHP >= 8.3** (with `pdo_sqlite`, `sqlite3`, `mbstring`, `xml`, `fileinfo` extensions enabled)
- **Composer**
- **Node.js >= 18** & **npm**

### Installation

```bash
git clone https://github.com/thatthep123/asset-management-system.git
cd asset-management-system

# 1. Install PHP & frontend dependencies
composer install
npm install
npm run build

# 2. Configure environment & application key
cp .env.example .env
php artisan key:generate

# 3. Create SQLite database, run migrations with demo seed data, and link public storage
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link
```

> **Windows PowerShell tip:** If `touch` is unavailable, create the SQLite file with `New-Item -ItemType File -Path database/database.sqlite -Force`.

### Environment Variables

Create a `.env` file based on `.env.example`:

| Variable | Description | Example |
| :--- | :--- | :--- |
| `APP_NAME` | Application display name | `Laravel` |
| `APP_ENV` | Runtime environment | `local` |
| `APP_KEY` | Encryption key (generated via `php artisan key:generate`) | `base64:...` |
| `APP_URL` | Base URL used for links and QR codes | `http://127.0.0.1:8000` |
| `DB_CONNECTION` | Database driver | `sqlite` |
| `SESSION_DRIVER` | Session storage backend | `database` |
| `FILESYSTEM_DISK` | Default storage disk for asset uploads | `local` |

### Running Locally

```bash
# Start the local Laravel server
php artisan serve
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000) in your browser.

To run the automated test suite:

```bash
php artisan test
```

## Demo Accounts

Running `php artisan migrate --seed` creates the following sample accounts and demo equipment dataset:

| Role | Email | Password | Permissions |
| :--- | :--- | :--- | :--- |
| **Admin (เจ้าหน้าที่พัสดุ)** | `admin@asset.local` | `password123` | Full Category, Asset & User CRUD; approve/reject borrows; record returns; view Admin Dashboard |
| **Staff (พนักงานทั่วไป)** | `staff@asset.local` | `password123` | Browse catalog, submit borrow requests, view borrow history, cancel pending requests |
| **Guest (บุคคลภายนอก)** | *(No login required)* | — | Search/filter public asset catalog, view asset details, scan & print QR codes |

## Author & License

Built by **[Thatthep](https://github.com/thatthep123)**.  
Licensed under the **MIT License**.
