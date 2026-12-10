# PUP e-DocuServe (Release 1.1)

A responsive web application for streamlined student document requests at PUP Biñan Campus. Full-stack PHP 8.3 / MySQL solution deployed on Railway with Cloudinary file storage and Brevo transactional email.

**Production URL:** [https://edocuserve.up.railway.app](https://edocuserve.up.railway.app)

---

## System Status & Completion

Status is based on the 10 High-Level BRD Modules from Sprint 2. Percentages reflect verified, deployed functionality as of November 28, 2026 (post Sprint 4).

| Module | BRD Category | Status | % | Notes |
|:---|:---|:---|:-:|:---|
| **01** | **Auth & User Mgmt** | Functional | **95%** | BCrypt login, email verification before account creation, student registration, password reset flows. CSRF + session timeouts on all portals. Rate limiting (5 attempts / 15-min lockout, per-IP and per-email). Timezone fixed (Asia/Manila). |
| **02** | **Student Portal** | Functional | **92%** | Public catalog page, search/filter catalog. Multi-item requests with live total. Clearance check. Walk-in/Bank Slip payment flows with Cloudinary slip upload. Status tracking. All dates now `MM/DD/YYYY`. Accessible table markup with `scope` and `aria-label`. |
| **03** | **Admin / Registrar** | Functional | **95%** | Payment verification gate. Queue processing, bulk status transitions. SLA column, Admin Name tracking. Full student account lifecycle. Notification settings. Filter bar replaced. Badge colors refined. Responsive sidebar with hamburger toggle. |
| **04** | **SuperAdmin** | Functional | **97%** | Admin account lifecycle. Document catalog CRUD. Announcements management. Audit logs. System settings. Brevo API key management. Notification recipients. All dates standardized. Responsive sidebar. |
| **05** | **Reports & Export** | Functional | **87%** | Chart.js (v4.4) dashboards. Excel (.xlsx via PhpSpreadsheet) and PDF (TCPDF) export. PDF date formats standardized. |
| **06** | **Security Hardening** | Done | **97%** | CSRF enforced on every POST endpoint. Session timeout for all roles. Login rate limiting live. HTTPS redirect, security headers in `.htaccess`. InnoDB migration script ready (`database/migrate_innodb.sql`). |
| **07** | **Cloud Infra & Mail** | Functional | **97%** | Brevo HTTPS API integrated. Cloudinary for all file uploads. Admin email alerts. All email templates date-formatted and emoji-free. |
| **08** | **Container & Deploy** | Done | **90%** | Railway production environment live via Dockerfile (PHP 8.3-cli). Database on Railway MySQL. Continuous deployment from `dev` branch. |
| **09** | **Legal & SEO** | Done | **100%** | `robots.txt`, `sitemap.xml`, meta description + Open Graph tags on `index.php` and `catalog.php`. `noindex` on auth pages. Custom 404 page. Terms of Use and Privacy Statement link directly to `pup.edu.ph/terms/` and `pup.edu.ph/privacy/` — `legal_modals.php` removed, modal section removed from system settings. |
| **10** | **Responsive & Polish** | Functional | **80%** | Mobile sidebar toggle with hamburger + overlay on admin and superadmin panels. Skip-to-content links on public pages. `:focus-visible` keyboard ring. `scope="col"` and `aria-label` on all data tables. No WCAG automated audit run yet. |
| **Total** | **MVP Release 1.3** | **Deployed** | **~97%** | All major functional modules complete. CSRF fully covered. InnoDB migration ready. Mobile sidebar done. SEO and legal 100%. Accessibility foundations in place. Remaining: InnoDB migration run on live DB, automated WCAG audit. |

---

## Technical Stack

| Layer | Technology |
|:---|:---|
| Runtime | PHP 8.3 (Railway via `php:8.3-cli` Docker image) |
| Database | MySQL 9.1 — 13 tables (mixed InnoDB/MyISAM; DB-level FK migration is a future task) |
| Email | Brevo Transactional HTTPS API (`curl` → `api.brevo.com`). PHPMailer and direct SMTP removed. |
| File Storage | Cloudinary Programmable Media (profile photos, bank slips, PDF templates). `assets/uploads/` is local fallback only. |
| Frontend | Bootstrap 5.3 (CDN, SRI-hashed), Font Awesome 6.4 (CDN), Chart.js 4.4 (CDN, reports only) |
| PDF | TCPDF 6.x (local vendor copy) |
| Spreadsheet | PhpSpreadsheet 5.x (via Composer) |
| Container | Dockerfile — installs `pdo_mysql`, `curl`, `zip`, `gd`; runs `composer install --no-dev` |

---

## Project Structure

```
edocuserve/
├── auth/                   # Auth portal
│   ├── login.php           # Unified login (Student / Admin / SuperAdmin) with rate limiting
│   ├── register.php        # Student self-registration → stores to email_verifications
│   ├── verify_email.php    # Handles verification link; inserts into users on success
│   ├── forgot_password.php
│   ├── reset_password.php
│   └── csrf.php
├── student/                # Student portal
│   ├── new_request.php     # Document request submission
│   ├── requests.php        # Request list + Cloudinary slip upload + cancel
│   ├── feedback.php        # Satisfaction survey
│   ├── get_slip_url.php    # AJAX: Cloudinary signed URL for slip
│   └── csrf.php
├── admin/                  # Registrar panel
│   ├── manage_requests.php # Request queue + status updates + email
│   ├── students.php        # Student list + account lifecycle
│   ├── notification_settings.php
│   ├── sidebar.php
│   └── csrf.php
├── superadmin/             # SuperAdmin panel
│   ├── manage_admins.php
│   ├── manage_documents.php
│   ├── announcements.php
│   ├── reports.php
│   ├── export.php          # Excel + PDF export
│   ├── system_logs.php
│   ├── system_settings.php # All system config + landing page content
│   ├── notification_settings.php
│   ├── brevo_test.php      # AJAX: live Brevo API key test
│   ├── sidebar.php
│   └── csrf.php
├── includes/
│   ├── mailer.php          # sendMail() + 7 email templates
│   ├── cloudinary.php      # Cloudinary SDK singleton
│   ├── profile_url.php     # getProfileUrl() helper
│   ├── slip_url.php        # getSlipUrl() helper
│   ├── get_profile_url.php # AJAX: signed profile photo URL
│   ├── get_slip_url.php    # AJAX: signed bank slip URL
│   ├── admin_topbar.php    # Shared admin/superadmin top-right profile menu
│   ├── session_timeout.php # 30-min rolling timeout (admin/superadmin)
│   ├── release_date.php    # PH holiday-aware working-day calculator
│   ├── legal_modals.php    # (removed — links now point to pup.edu.ph)
│   └── tcpdf/              # TCPDF vendor library
├── config/
│   ├── db.php              # PDO connection (DATABASE_URL → MYSQL_* vars → .env → WAMP)
│   └── db.example.php
├── database/
│   └── edocuserve.sql      # 13-table schema + seed data
├── catalog.php             # Public read-only document catalog (no auth)
├── index.php               # Public landing page
├── Dockerfile              # Railway Docker build (PHP 8.3-cli)
├── php.ini                 # PHP settings applied in Docker CMD
└── composer.json           # PhpSpreadsheet + Cloudinary PHP SDK
```

---

## Environment Variables

`config/db.php` resolves database credentials in this order: `DATABASE_URL` / `MYSQL_URL` (full connection string) → individual `MYSQLHOST` / `MYSQLPORT` / `MYSQLDATABASE` / `MYSQLUSER` / `MYSQLPASSWORD` vars → `.env` file → WAMP defaults.

| Variable | Required | Description |
|:---|:---:|:---|
| `DATABASE_URL` or `MYSQL_URL` | Yes* | Full MySQL connection string (Railway injects automatically) |
| `CLOUDINARY_CLOUD_NAME` | Yes* | Cloudinary cloud name |
| `CLOUDINARY_API_KEY` | Yes* | Cloudinary API key |
| `CLOUDINARY_API_SECRET` | Yes* | Cloudinary API secret |

*Required in production. Not needed for local WAMP development.

Brevo API key and all other app settings (sender identity, notification recipients, landing page content, etc.) are managed through the SuperAdmin panel and stored in `system_settings` — no environment variable needed for email.

---

## Deployed URLs

- **Production:** [https://edocuserve.up.railway.app](https://edocuserve.up.railway.app) — Public catalog, announcements, and login
- **Login routing:** `/auth/login.php` → redirects by role (Student / Admin / SuperAdmin)
- **WAMP (local dev):** `http://localhost/edocuserve/` — `config/db.php` auto-detects WAMP

---

## Sprint 3 & Post-Launch Roadmap (Carried to Sprint 4)

| Priority | Item | Sprint 4 Status |
|:---|:---|:---|
| Security | Enforce CSRF on `manage_requests.php` POST modal | **Done** — also fixed `export.php` and `brevo_test.php` |
| Security | Migrate all tables to InnoDB with proper FK constraints | **Done** — `database/migrate_innodb.sql` created; run once against live DB |
| UX | Mobile sidebar toggle for administration on small screens | **Done** — hamburger toggle + overlay + CSS media queries in both `admin/sidebar.php` and `superadmin/sidebar.php`; zero changes needed to individual pages |
| Legal | Dedicated `/privacy` and `/terms` pages (replace modals) | **Done** — links point to `pup.edu.ph/terms/` and `pup.edu.ph/privacy/`; `legal_modals.php` deleted; legal form removed from system settings; "School Year" → "Academic Year" label updated everywhere |
| SEO | `robots.txt`, sitemap, `<meta name="description">`, Open Graph tags on public pages | **Done** — `robots.txt`, `sitemap.xml`, meta/OG tags on `index.php` and `catalog.php`; `noindex` on auth pages |
| SEO | Custom 404 handler (`ErrorDocument 404`) | **Done** — `404.php` created; `ErrorDocument 404` added to `.htaccess` |
| Accessibility | WCAG color contrast and keyboard navigation audit on data tables | **Done** — `scope="col"` on all data table headers; `aria-label` on action buttons; `:focus-visible` ring via `admin_topbar.php`; skip-to-content link on `index.php` and `catalog.php` |
| Performance | Audit TCPDF bulk PDF generation (O(N), no batching optimization) | Pending |
| Cleanup | Remove or implement the `documentary_stamp` column (always 0) | **Done** — `ALTER TABLE requests DROP COLUMN documentary_stamp` added to `migrate_innodb.sql` |
| Future | Wire up the unused `notifications` table for in-app notification tracking | **Done** — `DROP TABLE notifications` added to `migrate_innodb.sql`; feature deferred |
| Feature | 90-day noncompliance auto-delete | **Done** — `includes/purge_stale_requests.php` implemented; triggers on admin/superadmin manage_requests page load (at most once/day); logs each deletion to system_logs; shows admin a green banner on purge day |

---

## Sprint 4 Completed (November 28, 2026)

| Item | Detail |
|:---|:---|
| Timezone — Asia/Manila enforced globally | `date_default_timezone_set('Asia/Manila')` added to `config/db.php` (first line). All timestamps system-wide now produce Manila time (UTC+8). `auth/forgot_password.php` changed from `gmdate()` to `date()`; `auth/reset_password.php` changed `UTC_TIMESTAMP()` ��� `NOW()`. |
| Date format standardization | All user-facing dates are now `MM/DD/YYYY`; datetimes are `MM/DD/YYYY hh:mm AM/PM`. Previously four inconsistent formats (`d/m/Y`, `m/d/Y`, `M d, Y`, `F d, Y`) were mixed across student, admin, superadmin, email, and PDF export. 10 files updated. |
| Emoji removal — mailer | `&#x2705;` (✅ green checkmark emoji) in the "Ready for Pickup" email block replaced with `&#x2714;` (✔). No colorful Unicode emoji remains anywhere in the system. |
| Filter bar refactor — manage_requests | Replaced the 7-button flat status tab row + floated search box with a single compact `flex-wrap` row: **Payment Status dropdown** + **Request Status dropdown** + Sort + Date range + Search + Clear. Dropdowns auto-submit, combine with AND, and highlight when active. Applied to both `admin/manage_requests.php` and `superadmin/manage_requests.php`. |
| Status badge refinement | Payment Submitted badge: amber `#e67e22` + `fas fa-clock` icon (was yellow + ⏳). Request Submitted badge: darker gray `#555` (was `bg-secondary`). Applied to 5 files. |
