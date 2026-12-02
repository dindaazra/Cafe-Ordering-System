# Cafe Ordering System (Tugas-PBO)

Monorepo **Sistem Pemesanan Cafe** yang mengimplementasikan desain OOP dari `Class_Diagram_Tahap2_Sistem_Pemesanan_Cafe.drawio` dalam dua versi aplikasi:

```
├── web_php/          Aplikasi Web PHP Native (OOP PHP 8.1+, session-based)
├── backend/          REST API Java 21 + Spring Boot 3.5.3 + Maven
├── frontend/         Web UI React + Vite (terhubung ke backend Java)
├── docker-compose.yml  All-in-one (backend Java + frontend React + H2 volume)
└── Class_Diagram_Tahap2_Sistem_Pemesanan_Cafe.*
```

---

## 1. Menjalankan Versi PHP (`web_php/`)

### Prasyarat
- **PHP 8.1+** (misalnya dari **XAMPP** dengan PHP 8.2)

### Cara A — PHP Built-in Server (Paling Cepat)
Jalankan dari root repository:

```bash
php -S localhost:8000 -t web_php
```

Buka di browser: **http://localhost:8000**

### Cara B — XAMPP (Apache)
1. Letakkan folder proyek di `htdocs` (misalnya `C:\xampp\htdocs\Tugas-PBO` atau `C:\xampp\htdocs\Cafe-Ordering-System`).
2. Buka **XAMPP Control Panel**, lalu klik **Start** pada **Apache**.
3. Buka di browser sesuai nama folder di `htdocs`:
   - `http://localhost/Tugas-PBO/web_php/` atau `http://localhost/Cafe-Ordering-System/web_php/`

### Menjalankan Test PHP (CLI)
```bash
php web_php/tests/verify.php
```

### Akun Demo (Versi PHP)
| Role | Email | Password |
|---|---|---|
| Admin | `admin@cafe.test` | `admin123` |
| Customer 1 | `dinda@cafe.test` | `customer123` |
| Customer 2 | `budi@cafe.test` | `customer123` |

---

## 2. Menjalankan Versi Java (`backend/` & `frontend/`)

### Prasyarat
- **Java 21 (JDK 21)** dan Maven Wrapper (`mvnw` / `mvnw.cmd`)
- **Node.js** & **npm** (jika menjalankan `frontend/` tanpa Docker)
- Atau **Docker & Docker Compose** (untuk menjalankan backend + frontend sekaligus)

### Cara A — Docker Compose (Recommended)
```bash
docker compose up --build
```

| Service | URL |
|---|---|
| Web UI | http://localhost:5173 |
| REST API | http://localhost:8080/api |
| Swagger UI | http://localhost:8080/swagger-ui.html (atau via frontend `:5173/swagger-ui.html`) |
| H2 Console | http://localhost:8080/h2-console |

Database H2 tersimpan di Docker volume `h2-data`. Reset semua data:

```bash
docker compose down -v
```

### Cara B — Manual Tanpa Docker

**1) Jalankan Backend Java (Spring Boot):**

Linux / macOS / Git Bash:
```bash
cd backend
./mvnw spring-boot:run
```

Windows PowerShell / CMD:
```powershell
cd backend
.\mvnw.cmd spring-boot:run
```

Backend API berjalan di `http://localhost:8080`:
- Swagger UI: http://localhost:8080/swagger-ui.html
- OpenAPI JSON: http://localhost:8080/v3/api-docs
- H2 Console: http://localhost:8080/h2-console (JDBC URL: `jdbc:h2:file:./data/cafedb`, user `sa`, password kosong)

**2) Jalankan Frontend React (opsional, di terminal terpisah):**
```bash
cd frontend
npm install
npm run dev
```
UI berjalan di `http://localhost:5173` (otomatis proxy `/api` ke `:8080`).

### Menjalankan Test Java (JUnit 5)
Linux / macOS / Git Bash:
```bash
cd backend
./mvnw test
```

Windows PowerShell / CMD:
```powershell
cd backend
.\mvnw.cmd test
```

### Akun Default (Versi Java)
| Role | Email | Password |
|---|---|---|
| Admin | `admin@cafe.local` | `admin123` |

*(Dapat diubah lewat environment variable `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `JWT_SECRET` di `docker-compose.yml`)*

---

## Dokumentasi Tambahan
- Dokumentasi lengkap REST API Java: **[backend/README.md](backend/README.md)**
- Postman collection: `backend/postman/Cafe-API.postman_collection.json`
- Class diagram: `Class_Diagram_Tahap2_Sistem_Pemesanan_Cafe.drawio` / `.png`
