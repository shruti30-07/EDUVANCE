# EDUVANCE – Smart School Management System

A complete, commercial-grade **School Management System** built as a college DBMS final project using **Core PHP (PDO)**, **MySQL (3NF)**, **HTML5/CSS3**, **Bootstrap 5**, **jQuery + AJAX**, **Chart.js**, and **Python 3**.

---

## Key Features

### 1. Role-Based Access Control (4 Portals)
- **Admin Portal**: Full control over admissions, teachers, classes/sections/subjects, attendance, examinations, fee structures/payments/receipts, conflict-free timetables, announcements, system thresholds, and Python analytics.
- **Teacher Portal**: Scoped strictly to assigned classes, sections, and subjects — daily attendance marking, marks entry, class announcements, weekly teaching schedule, low-attendance alerts, and class analytics.
- **Student Portal**: View own attendance logs, subject-wise performance charts, printable report cards, fee invoices/receipts, timetable, and announcements.
- **Parent Portal**: Multi-child switcher (`student_parent` M:N link) to monitor each child's attendance, low-attendance alerts, exam report cards, pending fee dues, timetable, and school notices.

### 2. Distinctive & Standout Capabilities
- **Smart Student Performance Analytics (Python 3)**: `python/analytics_engine.py` computes Ordinary Least Squares (OLS) linear regression slopes across chronological exams to classify **Improving**, **Declining**, and **Steady** trajectories, calculates subject-wise statistical benchmarks (mean, median, std dev, pass rate), computes an explainable **0–100 Academic Attention Risk Score**, and exports standalone **CSV & HTML reports** to `/reports/`.
- **Official Printable Report Card**: Print/PDF-ready report card combining subject marks, grades, percentage, attendance percentage, and teacher remarks.
- **Attendance Alert System**: Flags students falling below a configurable threshold (default `75%` in `system_settings`) and dispatches alert notifications to students and parents.
- **Conflict-Free Timetable Scheduler**: Enforced at both the MySQL constraint level (`UNIQUE` composite keys) and server validation to block section, teacher, and classroom double-bookings.
- **School Activity Dashboard**: Unified calendar combining examinations, holidays, school events, parent-teacher meetings, and announcements.

---

## Technology Stack

- **Frontend**: HTML5, CSS3 (Deep Navy `#0F2547`, Royal Blue `#1E4ED8`, Teal `#0D9488`), Bootstrap 5.3, Bootstrap Icons, Chart.js 4.4
- **Client Interactivity**: jQuery 3.7 + AJAX (with automatic CSRF header injection and toast feedback)
- **Backend**: Core PHP 8+ using PDO prepared statements and ACID transactions
- **Database**: MySQL 8.0+ / MariaDB 10.4+ (24 3NF base tables + 4 relational views)
- **Analytics**: Python 3 (`json`, `statistics`, `csv`, `html`, `argparse`)

---

## Local Installation (XAMPP / MAMP)

1. **Copy Project Folder**
   Place the `school management system` folder (or rename to `eduvance`) inside your web root:
   - **XAMPP (Windows/macOS)**: `htdocs/eduvance`
   - **MAMP (macOS)**: `htdocs/eduvance`

2. **Create & Populate the MySQL Database**
   - Start **Apache** and **MySQL** in XAMPP/MAMP.
   - Open **phpMyAdmin** (`http://localhost/phpmyadmin`) or run via MySQL CLI:
     ```bash
     mysql -u root -p < database/eduvance_full.sql
     ```
   - This creates `eduvance_db`, all 24 tables, 4 views, and realistic sample data (24 students, 6 teachers, 15 parents, attendance logs, 3 completed exams + 1 upcoming exam, fee invoices/receipts, timetables, and events).

3. **Configure Database Credentials (if not default `root` with empty password)**
   Edit `config/db.php` or set environment variables (`EDUVANCE_DB_HOST`, `EDUVANCE_DB_PORT`, `EDUVANCE_DB_NAME`, `EDUVANCE_DB_USER`, `EDUVANCE_DB_PASS`).

4. **Verify Python 3 Path (for Smart Analytics)**
   `config/app.php` automatically probes common `python3` paths (`/Library/Frameworks/Python.framework/Versions/3.13/bin/python3`, `/opt/homebrew/bin/python3`, `/usr/local/bin/python3`, `/usr/bin/python3`, `python3`, `python`).
   - No external `pip` packages are required for PHP→Python execution (`--stdin` mode uses Python's standard library).
   - Optional CLI DB mode: `pip install -r python/requirements.txt` and run `python3 python/analytics_engine.py --from-db --export-dir reports`.

5. **Open in Browser**
   Navigate to `http://localhost/eduvance/login.php` (or your folder name).

---

## Demo Login Credentials

All demo passwords are stored in MySQL using `password_hash()` (Bcrypt `$2y$10$`). You can also use the one-click **Demo Accounts** buttons on `login.php`.

| Role | Email | Password | Notes |
|------|-------|----------|-------|
| **Admin** | `admin@eduvance.edu` | `Admin@123` | Full institutional access |
| **Teacher** | `teacher@eduvance.edu` | `Teacher@123` | Prof. Arjun Mehta (Mathematics, Class Teacher Grade 10A) |
| **Student** | `student@eduvance.edu` | `Student@123` | Aarav Sharma (Grade 10A, Improving trajectory) |
| **Parent** | `parent@eduvance.edu` | `Parent@123` | Rajesh Sharma (Linked to 2 siblings: Aarav & Ananya) |

Additional seeded accounts (all use `Teacher@123`, `Student@123`, or `Parent@123` respectively):
- Low-attendance / declining student demo: `kabir.verma@eduvance.edu` (`Student@123`) and parent `sanjay.verma@eduvance.edu` (`Parent@123`).

---

## Folder Structure

```text
├── index.php                  # Front controller & role-aware router
├── login.php / logout.php     # Authentication & secure session lifecycle
├── config/                    # App constants & PDO connection
├── includes/                  # Auth/CSRF/RBAC, helpers, shared header/footer
├── modules/
│   ├── admin/                 # Admin dashboard, students, teachers, classes, fees, settings
│   ├── teacher/               # Teacher dashboard
│   ├── student/               # Student dashboard
│   └── parent/                # Parent portal dashboard
│   └── shared/                # Attendance, alerts, exams, report card, timetable, calendar, analytics, profile
├── ajax/                      # Modular JSON endpoints (PDO prepared statements + CSRF)
├── python/                    # Statistical analytics & CSV/HTML report generator
├── assets/css & assets/js     # SaaS styling & jQuery AJAX utilities
├── database/                  # schema.sql, seed.sql, eduvance_full.sql, queries_showcase.sql
├── docs/                      # er_diagram.md & database_schema.md
├── uploads/students/          # Validated student photo storage
└── reports/                   # Generated Python CSV & HTML reports
```

---

## DBMS Evaluation Artifacts

- **Schema & Seed**: [database/schema.sql](database/schema.sql), [database/seed.sql](database/seed.sql), [database/eduvance_full.sql](database/eduvance_full.sql)
- **SQL Query Showcase** (Joins, `GROUP BY`/`HAVING`, Aggregates, Correlated Subqueries, Views, Transactions, `UPDATE`/`DELETE`): [database/queries_showcase.sql](database/queries_showcase.sql)
- **ER Diagram & Relationships**: [docs/er_diagram.md](docs/er_diagram.md)
- **Schema Dictionary & 3NF Proof**: [docs/database_schema.md](docs/database_schema.md)
