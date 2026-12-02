# PUP e-DocuServe

A web based document request system for the Registrar's Office of the Polytechnic University of the Philippines, Biñan Campus. Students and alumni file document requests online, pay through one of three payment options, upload their proof of payment, and track the status of their request. Registrar staff verify payments and process the queue. The finished physical document is still claimed in person at the Registrar's Office.

**Current release: v1.0**

## Branches

| Branch | Purpose |
| --- | --- |
| `main` | Versioned, QA approved releases. This is the Production version. |
| `dev` | Active development and the Staging version used by QA. |

## Who uses it

| Role | What they do |
| --- | --- |
| Student / Alumni | Register, browse the document catalog, submit requests, upload payment proof and the stamped official receipt, track status, submit feedback |
| Admin (Registrar Staff) | Review requests, verify payments, move requests forward through the statuses, cancel with a reason, set notification recipients |
| Super Admin | Everything an Admin can do, plus manage admin accounts, the document catalog and fees, announcements, reports, system logs, GCash and bank details, and Brevo credentials |

Visitors who are not logged in can preview the document catalog and register an account from the landing page.

## How to use the system

### As a student or alumnus

1. Open the landing page and register an account, then log in.
2. Start a new request and pick the documents you need from the catalog.
3. Choose a payment method: Direct Payment at the Cashier, GCash, or Bank Deposit (LandBank). The payment details are shown once you choose.
4. Upload your files.
   * GCash or Bank Deposit: upload the proof of payment first (Step 1), then the stamped official receipt (Step 2).
   * Direct Payment at the Cashier: upload only the stamped official receipt.
   * Files must be JPG or JPEG images.
5. Track your request on the My Requests page. You also get email notifications when the status changes, including when it is Ready for Pickup.
6. You can cancel a request only while it is still `Awaiting Payment`. Once payment is submitted it can no longer be cancelled.
7. Claim the document in person at the Registrar's Office when it is Ready for Pickup.

### As an Admin

1. Log in and open Manage Requests.
2. Open a request and view the uploaded proof of payment and stamped receipt.
3. Mark the payment as verified (`Payment Verified`).
4. Move the request forward: `Being Processed`, then `Ready for Pickup`, then `Claimed`. A request cannot be set to `Being Processed` until payment is verified, and statuses only move forward.
5. To cancel a request, a reason is required.

### As a Super Admin

* Configure the Brevo API key and sender under Notification Settings.
* Set the GCash number, GCash QR, and bank details under System Settings.
* Manage the document catalog and fees, announcements, admin accounts, reports (CSV, Excel, PDF), and view the system logs.

## Request statuses

| Field | Values |
| --- | --- |
| Payment status | `Awaiting Payment`, `Payment Submitted`, `Payment Verified` |
| Request status | `Submitted`, `Being Processed`, `Ready for Pickup`, `Claimed`, `Cancelled` |

## Tech stack

* PHP 8.3 (native, no framework) with PDO
* MySQL 9.1
* HTML5, Bootstrap 5.3, Font Awesome 6.4, vanilla JavaScript
* Cloudinary for file uploads (payment proofs, receipts, profile photos)
* Brevo HTTPS API for email
* Railway (Docker build) for hosting, GitHub Actions for the build

## Run it locally

1. Clone the repository.
2. Copy `config/db.example.php` to `config/db.php` and fill in your local MySQL credentials.
3. Create a database (for example `edocuserve`).
4. Import `database/edocuserve.sql`.
5. Run `database/migration_v2.sql` on the same database. This step is required.
6. Set `APP_URL` in `.env` or `config/db.php` to your local URL (for example `http://localhost/edocuserve`).
7. Run `composer install` if you are working with Cloudinary, PhpSpreadsheet, or TCPDF.
8. Open the app in your browser and log in with the seeded accounts (see `database/edocuserve.sql` for the Student, Admin, and Super Admin accounts).

Cloudinary is optional locally. When its variables are missing, uploads are saved to `assets/uploads/`.

## Configuration

Environment variables (Railway Variables or a local `.env`): `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` (or `DATABASE_URL`), `APP_URL`, `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`.

The Brevo API key, sender details, GCash and bank details, and notification recipients are not environment variables. They are saved in the `system_settings` table through the Super Admin screens.

Never commit `config/db.php` or `.env`.

## Limitations

* No online payment gateway. Payment is verified from the uploaded proof and the stamped official receipt.
* No digital copy of the documents. Printing, signing, dry sealing, and release stay in person at the Registrar's Office.
* Web only, no native mobile app. The interface is responsive.
* Limited to PUP Biñan Campus.
