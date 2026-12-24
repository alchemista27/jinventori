# JInventori

**JInventori** adalah aplikasi manajemen inventori dan tracking pengiriman barang berbasis web (hasil transformasi dari JauharPOS dengan menghapus seluruh modul kasir/POS). Sistem ini dirancang untuk memantau pergerakan stok gudang hingga barang diterima konsumen melalui 3 peran pengguna: **Admin**, **Gudang**, dan **Supir**.

---

## Alur Pengiriman & Stok

Stok tersedia di gudang dihitung dengan rumus:

```text
available_quantity = stock_quantity - held_quantity
```

| Status | Pemicu | Dampak Stok | Log Inventori |
| --- | --- | --- | --- |
| `assigned` | Admin / Gudang membuat surat jalan | Belum berubah | - |
| `loaded` | Supir mengonfirmasi barang masuk mobil | `held_quantity` bertambah | `hold` |
| `in_transit` | Supir mengonfirmasi berangkat | Tetap di-hold (tampil di dashboard Admin & Gudang) | - |
| `delivered` | Supir mengonfirmasi terkirim + **upload foto bukti** | `held_quantity` & `stock_quantity` berkurang permanen | `delivery_out` |
| `cancelled` | Admin / Gudang membatalkan pengiriman | Jika sebelumnya `loaded`/`in_transit`, `held_quantity` dilepas | `hold_release` |

Foto bukti pengiriman dikompresi di sisi klien (maks. 1280px, JPEG) dan diunggah ke **Cloudinary**. Jika Cloudinary belum dikonfigurasi, sistem otomatis beralih ke penyimpanan fallback di tabel `delivery_proofs` (PostgreSQL).

---

## Role & Hak Akses

| Fitur | Admin | Gudang | Supir |
| --- | :---: | :---: | :---: |
| Dashboard pengiriman aktif & stok menipis | Ya | Ya | - |
| Master data barang, kategori, konsumen | CRUD | CRUD | - |
| Master data supir (profil & akun login) | CRUD | Lihat & assign | - |
| Stok fisik, penyesuaian manual, & log pergerakan | Ya | Ya | - |
| Buat, edit (`assigned`), & batalkan surat jalan | Ya | Ya | - |
| Daftar tugas milik sendiri, konfirmasi muat/jalan/terkirim | - | - | Ya |
| Manajemen pengguna sistem | CRUD | - | - |

---

## Tech Stack

**Frontend:**
- Vue 3 (Composition API) & Vite
- Tailwind CSS v4
- Pinia & Vue Router
- Axios

**Backend:**
- CodeIgniter 4 (PHP 8.2+)
- Autentikasi JWT (HS256)
- Row-level locking (`FOR UPDATE`) untuk konsistensi stok hold

**Database & Storage:**
- PostgreSQL 14+ (lokal atau Neon)
- Cloudinary untuk penyimpanan foto bukti pengiriman

---

## Prasyarat

- **Node.js** 18+ & **npm**
- **PHP** 8.2+ dengan ekstensi `intl`, `pgsql`, `pdo_pgsql`, `curl`, `gd`
- **Composer**
- **PostgreSQL** (lokal atau Neon)
- Akun **Cloudinary** (opsional, direkomendasikan untuk production/Vercel)

---

## Instalasi & Konfigurasi

### 1. Backend (`backend/`)

```bash
cd backend
composer install
cp env .env
```

Isi `backend/.env` dengan konfigurasi Anda:

```ini
CI_ENVIRONMENT = development
APP_BASE_URL = http://localhost:8080/

DATABASE_URL = postgresql://user:password@host/database?sslmode=require
DB_DRIVER = Postgre
DB_SCHEMA = public
DB_SSLMODE = require

JWT_SECRET = ganti-dengan-secret-panjang
JWT_EXPIRATION = 28800
JWT_ISSUER = jinventori
CORS_ALLOWED_ORIGINS = http://localhost:5173

CLOUDINARY_CLOUD_NAME = your-cloud-name
CLOUDINARY_API_KEY = your-api-key
CLOUDINARY_API_SECRET = your-api-secret
CLOUDINARY_FOLDER = jinventori/delivery-proofs
```

> `backend/.env` sudah diabaikan oleh `.gitignore`. Jangan pernah memasukkan kredensial database, JWT secret, atau API secret ke environment frontend (`VITE_*`).

Jalankan migrasi dan seeder:

```bash
php spark migrate
php spark db:seed AdminSeeder
php spark db:seed SampleDataSeeder
```

### 2. Frontend (`frontend/`)

```bash
cd ../frontend
npm install
```

Jika backend berjalan di URL berbeda saat development atau deployment terpisah, atur `VITE_API_URL` (default `/api`).

---

## Menjalankan Aplikasi

Dari root proyek:

```bash
./start.sh
```

Server akan berjalan di:
- **Backend API:** `http://localhost:8080`
- **Frontend SPA:** `http://localhost:5173`

Build production frontend:

```bash
cd frontend && npm run build
```

---

## Kredensial Default (Hasil Seeding)

| Role | Username | Password |
| --- | --- | --- |
| Admin | `admin` | `admin123` |
| Gudang | `gudang1` | `gudang123` |
| Supir 1 | `supir1` | `supir123` |
| Supir 2 | `supir2` | `supir123` |

Ganti seluruh password default sebelum digunakan di production.

---

## Ringkasan Endpoint API

Semua endpoint selain `/api/auth/login` dan `/api/auth/logout` memerlukan header `Authorization: Bearer <token>`.

- **Auth:** `POST /api/auth/login`, `POST /api/auth/logout`, `GET /api/auth/me`
- **Dashboard (`admin`, `gudang`):** `GET /api/dashboard/summary`
- **Barang & Kategori (`admin`, `gudang`):** `GET|POST|PUT|DELETE /api/products`, `GET|POST|PUT|DELETE /api/categories`
- **Konsumen (`admin`, `gudang`):** `GET|POST|PUT|DELETE /api/customers`
- **Supir:** `GET /api/drivers`, `GET /api/drivers/{id}` (`admin`, `gudang`); `POST|PUT|DELETE /api/drivers` (`admin`)
- **Inventori (`admin`, `gudang`):** `GET /api/inventory`, `POST /api/inventory/adjust`, `GET /api/inventory/logs`
- **Pengiriman:**
  - `GET /api/deliveries`, `GET /api/deliveries/{id}`, `GET /api/deliveries/{id}/proof` (semua role; `supir` hanya melihat tugas miliknya)
  - `POST /api/deliveries`, `PUT /api/deliveries/{id}`, `POST /api/deliveries/{id}/cancel` (`admin`, `gudang`)
  - `POST /api/deliveries/{id}/load`, `POST /api/deliveries/{id}/depart`, `POST /api/deliveries/{id}/deliver` (`supir` yang ditugaskan)
- **Pengguna (`admin`):** `GET|POST|PUT|DELETE /api/users`

---

## Deployment ke Vercel

Proyek ini memiliki konfigurasi deployment satu-project di [vercel.json](vercel.json) (`frontend/dist` + PHP Function `api/index.php` melalui `vercel-php`).

Tambahkan environment variable berikut di Vercel:

```text
VITE_API_URL=/api
DATABASE_URL=postgresql://user:password@host/neondb?sslmode=require&channel_binding=require
DB_DRIVER=Postgre
DB_SCHEMA=public
DB_SSLMODE=require
DB_DEBUG=false
JWT_SECRET=replace-with-a-long-secret
JWT_EXPIRATION=28800
JWT_ISSUER=jinventori
CI_WRITABLE_DIRECTORY=/tmp/jauharpos-writable
CORS_ALLOWED_ORIGINS=https://your-project.vercel.app
CLOUDINARY_CLOUD_NAME=your-cloud-name
CLOUDINARY_API_KEY=your-api-key
CLOUDINARY_API_SECRET=your-api-secret
CLOUDINARY_FOLDER=jinventori/delivery-proofs
```

---

## Struktur Direktori

```text
jinventori/
├── api/                         # Entrypoint Vercel PHP function
├── backend/                     # CodeIgniter 4 REST API
│   └── app/
│       ├── Config/Routes.php    # Definisi route & role filter
│       ├── Controllers/Api/     # Auth, Dashboard, Product, Category, Customer, Driver, Inventory, Delivery, User
│       ├── Database/
│       │   ├── Migrations/      # Skema PostgreSQL + migrasi inventori & Cloudinary
│       │   └── Seeds/           # AdminSeeder & SampleDataSeeder
│       ├── Filters/             # CORS, JWT Auth, Multi-role Filter
│       ├── Libraries/           # JwtService & CloudinaryService
│       └── Models/              # Model database
├── frontend/                    # Vue 3 SPA
│   └── src/
│       ├── components/common/   # AppSidebar, AppHeader, DataTable, Modal, Toast
│       ├── lib/                 # Helper status/kompresi gambar & error API
│       ├── router/              # Vue Router & role guards
│       ├── services/            # Axios client (JSON & FormData)
│       ├── stores/              # Pinia stores (auth, product, inventory, customers, drivers, delivery)
│       └── views/               # Login, Dashboard, Deliveries, DriverTasks, DriverDeliveryDetail,
│                                # Products, Categories, Inventory, Customers, Drivers, Users
├── start.sh                     # Menjalankan backend & frontend bersamaan
└── vercel.json
```
