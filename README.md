# Executive Appointment Management System

**Office of the Vice-Chancellor · Valley View University**

A complete appointment and scheduling system for a university Vice-Chancellor's office:
a public request portal, a Secretary's operational workspace, an executive view for the
Vice-Chancellor, a staff request portal, and full administration.

Built on PHP 8.2 and MySQL/MariaDB with **no third-party runtime dependencies** — no
Composer packages, no CDN, no build step. Upload it, point it at a database, and it runs.

---

## Contents

- [What it does](#what-it-does)
- [Requirements](#requirements)
- [Installation](#installation)
- [Demonstration accounts](#demonstration-accounts)
- [The scheduled task](#the-scheduled-task)
- [Configuration](#configuration)
- [Command line](#command-line)
- [How it is put together](#how-it-is-put-together)
- [Security](#security)
- [Backups](#backups)
- [Deployment](#deployment)
- [Troubleshooting](#troubleshooting)

---

## What it does

### For the public
A portal at `/appointment` where anyone — members of the public, organisations,
government, media — can request a meeting with the Vice-Chancellor.

- A four-step request form that only ever offers times the Vice-Chancellor is genuinely free
- A reference such as `APT-2026-000123`, and a private tracking link
- Status tracking, guarded by the reference *and* a matching email or telephone number
- Self-service cancellation and reschedule requests, within configurable notice periods
- A waiting list when a preferred day is full
- Email confirmations carrying a scannable QR code for reception

### For the Secretary
The operational heart of the system.

- A dashboard: today's timeline, pending requests, follow-ups due, and a briefing on the next visitor
- A requests queue — approve, decline, ask for more information, or propose another time
- Full appointment records with notes, documents, follow-ups and a complete history
- A calendar (month, week, day, agenda) with drag-and-drop rescheduling
- Visitor register with automatic recognition of returning visitors
- Meeting rooms, working hours, blocked periods, public holidays, recurring meetings
- A check-in desk with QR scanning, badges and check-out
- Reports, exportable to PDF, Excel and CSV

### For the Vice-Chancellor
A deliberately quieter view: today's engagements with a briefing on each visitor —
who they are, what they want, when they were last seen, and what was promised then.

### For staff
Request a meeting and follow its progress. Staff see only their own requests.

### For administrators
Users, roles and permissions, categories, departments, message templates, settings,
an append-only activity log, backups and diagnostics.

---

## Requirements

| | |
|---|---|
| PHP | 8.2 or newer |
| Database | MySQL 8+ or MariaDB 10.4+ |
| Web server | Apache with `mod_rewrite`, or nginx |
| Required extensions | `pdo_mysql`, `mbstring`, `openssl`, `json` |
| Recommended | `gd` (QR images), `fileinfo` (upload checking), `curl` (SMS/WhatsApp gateways) |
| Not required | `zip`, `intl`, Composer, Node.js |

---

## Installation

### Through the browser

1. Copy the project into your web root (for example `htdocs/appointment`).
2. Make `storage/` writable by the web server (`chmod -R 775 storage`).
3. Visit the site. You will be sent to `/install`.
4. The installer checks the server, then asks for your database details, the site
   address and your administrator account.
5. Choose whether to load demonstration data — recommended for a first look.
6. Press **Install the system**, then sign in.

The installer disables itself once the system is installed.

### From the command line

```bash
cp .env.example .env
# edit .env: DB_DATABASE, DB_USERNAME, DB_PASSWORD, APP_URL

php bin/console.php install        # create the database, migrate, seed reference data
php bin/console.php admin:create   # create your administrator account
php bin/console.php seed:demo      # optional demonstration data
php bin/console.php check          # confirm everything is in order
```

---

## Demonstration accounts

Created only if you load the demonstration data. Password for all of them:
**`VvuDemo2026!`**

| Role | Email |
|---|---|
| Secretary to the Vice-Chancellor | `secretary@vvu.edu.gh` |
| Vice-Chancellor | `vice-chancellor@vvu.edu.gh` |
| Super Administrator | `admin@vvu.edu.gh` |
| Staff | `staff@vvu.edu.gh` |
| Staff (Registrar) | `registrar@vvu.edu.gh` |

These accounts are listed on the sign-in page and share a published password.
**Remove them before the system carries real business**, from
*Settings → General → Demonstration data*, or:

```bash
php bin/console.php demo:purge
```

---

## The scheduled task

One task drives everything time-based: reminders, recurring meeting generation,
waiting-list expiry and log pruning. **Reminders will not be sent unless this runs.**

**Linux / cron** — every fifteen minutes:

```cron
*/15 * * * * php /path/to/appointment/bin/console.php maintenance:run >> /dev/null 2>&1
```

**Windows Task Scheduler:**

```
Program:   C:\xampp\php\php.exe
Arguments: C:\xampp\htdocs\appointment\bin\console.php maintenance:run
Trigger:   Daily, repeat every 15 minutes indefinitely
```

Add `--backup` to take a database backup on the same run:

```bash
php bin/console.php maintenance:run --backup
```

*Administration → Diagnostics* warns you if a backlog builds up, which is the usual
sign the task is not running.

---

## Configuration

Two places, deliberately separated:

**`.env`** — credentials and environment. Never exposed through the interface, never
included in a database backup.

```ini
APP_ENV=production
APP_DEBUG=false                  # must be false in production
APP_URL=https://vc.vvu.edu.gh
APP_KEY=…                        # php bin/console.php key:generate

DB_HOST=127.0.0.1
DB_DATABASE=vvu_eams
DB_USERNAME=…
DB_PASSWORD=…

MAIL_DRIVER=smtp                 # log | smtp | mail
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=…
MAIL_PASSWORD=…
MAIL_FROM_ADDRESS=vc-office@vvu.edu.gh

SESSION_SECURE=true              # once you are on HTTPS
```

**Settings, in the interface** — everything the office should be able to change:
University and office names, the logo, timezone, date and time formats, notice periods,
meeting durations, the buffer between meetings, the booking window, cancellation rules,
reminder timings, working hours, session timeouts and lock-out policy.

> `MAIL_DRIVER` defaults to `log`, which records messages in the delivery log and writes
> them to `storage/logs/mail` **without sending them**. Set it to `smtp` when you are ready
> for visitors to receive real email. *Settings → Notifications* has a test button.

### SMS and WhatsApp

The transports are fully wired and log every attempt; they become live when you supply
credentials. Set `SMS_DRIVER=http` with `SMS_ENDPOINT` and `SMS_API_KEY` (Hubtel, mNotify,
Arkesel and Wigal all accept the standard shape), or `WHATSAPP_DRIVER=cloud_api` with
`WHATSAPP_PHONE_ID` and `WHATSAPP_TOKEN`. Then switch the channel on in
*Settings → Notifications*.

---

## Command line

```
php bin/console.php <command>

Setup
  install                 Create the database, migrate and seed
  key:generate            Generate a new APP_KEY
  migrate                 Run any pending migrations
  migrate:status          Show which migrations have run
  migrate:fresh --force   Drop every table and rebuild
  seed                    Load or refresh the reference data
  seed:demo               Load the demonstration data
  demo:purge              Remove the demonstration data
  admin:create            Create an administrator account

Scheduled
  maintenance:run         Everything below, in one call
  reminders:send          Send reminders that are due
  recurring:generate      Top up recurring meeting occurrences
  waitlist:expire         Expire waiting-list entries for past dates
  audit:prune             Delete audit entries past the retention period
  backup:create           Write a database backup

Diagnostics
  check                   Report on the environment and configuration
  routes                  List every registered route
  mail:test <address>     Send a test message
```

---

## How it is put together

```
appointment/
├── index.php              Front controller — every request enters here
├── .env                   Credentials (outside version control)
├── app/
│   ├── Core/              Framework: router, PDO, auth, session, CSRF, validator, views
│   ├── Services/          Domain logic — availability, appointments, notifications, reports
│   ├── Controllers/       Thin: check permission, call a service, render
│   ├── Support/           Mailer, SMTP, PDF, XLSX, ZIP, QR, uploads, icons, UI components
│   └── Views/             Plain-PHP templates
├── routes/                web.php and api.php
├── database/
│   ├── migrations/        Five .sql files, applied in order and checksummed
│   ├── Seeder.php         Reference data (idempotent)
│   └── DemoSeeder.php     Demonstration data
├── assets/                One CSS file, one JS file, fonts and SVG artwork
├── storage/               Logs, uploads, sessions, backups (not web-reachable)
└── bin/console.php        Command line
```

**The availability engine** (`app/Services/AvailabilityService.php`) is the single source
of truth for whether the Vice-Chancellor can be met at a given moment. The public portal,
the calendar, drag-and-drop rescheduling and the recurring-meeting generator all consult
it, so they cannot disagree. It accounts for working hours, the lunch break, public
holidays, blocked periods, existing appointments, a configurable buffer, minimum notice,
the booking horizon and room occupancy.

**Every appointment state change** goes through `AppointmentService`, so four things always
happen together: the row is updated, the change is written to the status history, the audit
trail records who did it, and the right people are notified.

### The interface

The whole interface is one hand-written design system in `assets/css/app.css`. There is no
build step: the tokens at the top of that file (section 01) drive every screen, and the
theme layer (section 26) carries the presentation — surfaces, depth and colour.

| | |
|---|---|
| Typeface | **Plus Jakarta Sans**, self-hosted as a variable font in `assets/fonts` (200–800) |
| Deep Navy `#0B1F3A` | Structure: the sidebar, primary buttons, display type, the appointment pass header |
| Royal Blue `#1557B0` | Interaction: links, focus rings, active navigation, selection, charts |
| Institutional Gold `#C9A227` | Prestige only, used with restraint: VIP marks, the institutional rule |
| Surfaces | `#F5F7FA` ground, white cards, separation by 1px `#E4E7EC` lines rather than shadow |
| Shape | 8px on controls, 12px on menus, 16px on cards, pills for status |

Layout is fixed-fluid: a 280px sidebar beside content capped at 1440px. Between 961px and
1180px the sidebar condenses to an icon rail with tooltips; at 960px and below it becomes an
off-canvas drawer and the primary destinations move to a bottom navigation bar
(`app/Views/partials/bottomnav.php`), which is where a thumb can reach them. Tables marked
`table--responsive` become stacked cards on a handset rather than a squeezed grid.

### Deliberate deviations from a conventional stack

This deployment had no Composer access and no internet, so several libraries were written
in-house rather than pulled in. Each is a real implementation, not a stub:

| Instead of | This system uses | Why |
|---|---|---|
| Tailwind CSS | A hand-written design system (`assets/css/app.css`) | No Node toolchain; an unpurged Tailwind build is 3 MB+ |
| FullCalendar | A calendar in `assets/js/app.js` — month, week, day, agenda, drag-and-drop | No CDN reachable |
| Chart.js | Inline SVG charts | Same |
| SweetAlert2 | The modal and toast system | Same |
| Lucide (font/sprite) | The same icon idiom, inlined as SVG (`app/Support/Icons.php`) | Inherits `currentColor`, no network request |
| PHPMailer | `app/Support/Smtp.php` — ESMTP, STARTTLS, AUTH LOGIN/PLAIN | Same wire protocol; `.env` settings are interchangeable |
| Dompdf | `app/Support/Pdf.php` — multi-page PDF 1.4 with tables and charts | No Composer |
| PhpSpreadsheet | `app/Support/Spreadsheet.php` + `Zip.php` — genuine `.xlsx` | PhpSpreadsheet needs the `zip` extension, which is off here |
| A QR library | `app/Support/QrCode.php` — ISO/IEC 18004, versions 1–10, Reed–Solomon | No Composer |

The QR encoder is verified by round-trip: the generated symbol is re-read, unmasked,
de-interleaved and decoded, and its Reed–Solomon syndromes are checked to be zero.
The `.xlsx` writer is verified by unpacking the archive and checking every member's CRC.

---

## Security

- Passwords hashed with `password_hash()` (bcrypt), rehashed automatically when the cost changes
- **Every** database query is a prepared statement; nothing is interpolated into SQL
- CSRF tokens checked by the kernel on every state-changing request, so no controller can forget
- Output escaped at the point of rendering
- Sessions: `HttpOnly`, `SameSite`, `Secure` when configured, strict mode, periodic ID rotation, idle timeout, user-agent binding
- Failed sign-ins counted per account, with lock-out; per-IP rate limiting on sign-in, password reset and the public request form
- Password recovery never reveals whether an address is registered; tokens stored as a hash with a separate lookup selector, single-use
- Optional two-step verification by emailed code, enforceable for administrators
- Uploads: extension allow-list, true MIME type read with `finfo`, extension and type must agree, images re-checked, size limits, generated filenames, stored outside the web root and served only through a permission check
- Confidential appointments are redacted **on the server** — the browser never receives the hidden detail
- Staff can reach only their own requests; administrators can only manage roles below their own
- An append-only activity log recording who, what, when, from where, and what changed —
  with passwords and tokens redacted before writing

Verified end to end by an automated test covering the full workflow plus CSRF rejection,
SQL injection, stored XSS, private-appointment leakage, cross-user access and rate limiting.

---

## Backups

*Administration → Backups*, or `php bin/console.php backup:create`.

A backup contains **every table** as a plain SQL file restorable with `mysql` or phpMyAdmin.

It does **not** contain uploaded documents (`storage/uploads`) or `.env`. Those must be part
of your file-level backup — a database backup alone will not restore the attachments.

```bash
# Restore
mysql -u USER -p vvu_eams < storage/backups/vvu-eams-20260817-120000.sql
```

---

## Deployment

1. Set `APP_ENV=production` and `APP_DEBUG=false`.
2. Set `APP_URL` to the address people actually visit — it is used in emails and QR codes.
3. Generate a key: `php bin/console.php key:generate`.
4. Serve over HTTPS and set `SESSION_SECURE=true`.
5. Configure SMTP and send a test message from *Settings → Notifications*.
6. Set up the scheduled task.
7. Remove the demonstration data.
8. Confirm `storage/`, `app/`, `database/` and `bin/` are not web-reachable — each ships with
   a deny rule for Apache; on nginx, add the equivalent.
9. Run `php bin/console.php check`.

### nginx

```nginx
server {
    root /var/www/appointment;
    index index.php;

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~* ^/(app|database|storage|bin)/ { deny all; return 404; }
    location ~ /\.env { deny all; return 404; }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

---

## Troubleshooting

**Visitors are not receiving email.** `MAIL_DRIVER` is probably still `log`. Check
*Notifications → Delivery log*: entries marked "Recorded" were never sent. Set
`MAIL_DRIVER=smtp` with your credentials and use the test button.

**Reminders are not going out.** The scheduled task is not running.
*Administration → Diagnostics* shows how many are overdue.

**"The page you are looking for could not be found" on every page but the home page.**
`mod_rewrite` is not enabled, or `AllowOverride` is not permitting `.htaccess`.

**Uploads are rejected.** The type is checked against the real file contents, not the
name. Check `UPLOAD_ALLOWED` and `UPLOAD_MAX_MB` in `.env`, and PHP's own
`upload_max_filesize`.

**Times look wrong.** Set the timezone in *Settings → General*. Technical timestamps are
stored in UTC; appointment dates and times are stored as office wall-clock time so they
never drift.

**Something else.** Turn on `APP_DEBUG` briefly, reproduce the problem, and look in
`storage/logs/`. Every error page carries a reference that matches a log entry —
quote it when reporting. **Turn debug back off.**

---

© Valley View University · Office of the Vice-Chancellor
