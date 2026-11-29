# Escala de Plantão — Shift Scheduling for Volunteer Firefighters

A mobile-first web app that lets volunteer firefighters book flexible shifts, shows each station's minimum-crew coverage at a glance, and gives administrators approvals, roster management and PDF hour reports. Built for a volunteer fire brigade with 10 stations in Joinville, Brazil.

![Calendar with day panel](docs/screenshots/calendar.png)

> The user interface is in Brazilian Portuguese (its users are Brazilian). This README, the setup tooling and the code structure are documented in English.
> All names and numbers in this repository and its screenshots are **fictional demo data**.

---

## The problem

The brigade coordinated 24/7 shifts across stations with spreadsheets and chat messages. Volunteers pick their own hours, so nobody could easily tell **whether every hour of the day had at least one driver and one firefighter on duty**, and monthly hour totals were compiled by hand.

## What the app does

**For firefighters**
- Log in with their registration number ("Fibra") and a password; first login forces a password change.
- Book a shift with **any start and end time** (15-minute steps, overnight shifts supported) in the role(s) they are qualified for: driver, firefighter, first-aider (*socorrista*) or trainee.
- See their upcoming shifts and request a cancellation, which stays pending until an admin approves it.
- Track their own completed hours by month and in total.

**Coverage at a glance**
- A monthly calendar per station, coloured per day: 🟢 full crew, 🟡 minimum crew, 🔴 a gap.
- Tapping a day opens a panel (a bottom sheet on phones) with a 24-hour timeline, who is on duty in each role and **open slots** that can be booked in one tap.

**For administrators**
- **Master admin** and **per-station admins** with scoped permissions.
- Approve or reject cancellations, add or remove anyone from a station's schedule.
- Manage the roster: add/edit/remove people, assign stations and roles, promote admins, reset passwords, import a roster from **.xlsx or .csv**.
- Hour reports per person and per role, filterable by period and station, exported as **PDF**.
- **Overview board** (master admin): all 10 stations side by side, "now" or "whole day" mode, who is on duty right now, and **automatic refresh every minute** without reloading the page.

| Overview board (all stations) | Phone: day panel |
|---|---|
| ![Overview](docs/screenshots/overview.png) | ![Mobile day panel](docs/screenshots/mobile-day.png) |

Roster import sample: [docs/sample-roster.csv](docs/sample-roster.csv) (semicolon-separated, columns *Função*, *Unidade* and *Perfil* optional).

More screenshots: [login](docs/screenshots/login.png) · [roster management](docs/screenshots/roster.png) · [reports](docs/screenshots/reports.png) · [PDF report](docs/screenshots/report-pdf.png) · [mobile calendar](docs/screenshots/mobile-calendar.png)

---

## Coverage rules

Each day is split into 96 slots of 15 minutes. For every slot the app counts people on duty by role:

| Status | Rule |
|---|---|
| 🔴 Gap | Any slot with fewer than **1 driver** or **1 firefighter/first-aider** |
| 🟡 Minimum | Minimum crew in all 96 slots, but not a full crew |
| 🟢 Full | **1 driver + 3 firefighters/first-aiders** in all 96 slots |

First-aiders count towards the firefighter quota; trainees are shown but never count. Thresholds live in `config.php`. The same person cannot be booked in two overlapping shifts, even at different stations.

## Roles and permissions

| | Firefighter | Station admin | Master admin |
|---|:-:|:-:|:-:|
| Book own shifts (own stations, not in the past) | ✓ | ✓ | ✓ |
| Request a cancellation | ✓ | ✓ | ✓ |
| Approve cancellations, edit the schedule | | own stations | all |
| Manage roster, reset passwords, import spreadsheets | | own stations¹ | all |
| Hour reports and PDF | | own stations | all + "all stations" |
| Overview board | | | ✓ |
| Delete people from the system, create master admins | | | ✓ |

¹ A station admin cannot change the data or password of a master admin, or of anyone who also belongs to a station they do not manage. This closes an account-takeover path found during the security review (see below).

---

## Technical decisions

The production target was **shared cPanel hosting without Node.js or shell access**, so the stack was chosen to deploy by uploading files:

- **PHP 8 with no framework and no Composer dependencies.** One front controller (`index.php`) routes to small page scripts. ~2,200 lines of PHP, plus ~600 lines of vanilla JS and CSS.
- **PDO with the same SQL for SQLite and MySQL.** SQLite for a zero-setup local demo, MySQL in production; one setting in `config.php` switches them.
- **Self-installing, versioned schema.** On first request the app creates its tables; later versions migrate older databases in place (new columns, multi-station tables). Re-running an interrupted install is safe.
- **Small built-in replacements for libraries**: a ~150-line PDF writer (Helvetica with accents, tables, embedded JPEG logo) and an XLSX reader based on `ZipArchive` + `SimpleXML`, with limits against zip bombs.
- **Content-Security-Policy friendly front end**: no inline scripts; timeline bars are positioned from `data-*` attributes by JS, because the production server blocked inline styles.
- **Installable PWA** with a service worker that never serves stale CSS/JS (assets are versioned by file modification time).
- **Clean URLs** (`/escala/aprovacoes`) via `.htaccess`, with a config switch to fall back to query strings on servers without `mod_rewrite`.

## Security

Controls in place:
- Prepared statements everywhere (native prepares on MySQL, strict SQL mode).
- Passwords hashed with bcrypt; the initial password (the registration number) is valid only until the forced change on first login. Weak passwords are rejected.
- Brute-force throttling per account and per IP, audit log with IP address.
- Session cookie `HttpOnly` + `SameSite=Lax` (+ `Secure` on HTTPS) scoped to the app folder, ID regeneration on login, 12-hour idle timeout, and immediate logout when an admin resets the password.
- CSRF tokens on every form; output escaping; strict CSP, `X-Frame-Options`, `nosniff`.
- `.htaccess` denies access to `config.php`, the SQLite file, internal folders and dotfiles.
- Upload checks: extension and size limits, XXE-safe XML parsing, decompressed-size limits.

`tests/test_security.py` attacks a running instance and currently passes **55 checks**, including SQL-injection payloads, stored and reflected XSS, forged and missing CSRF tokens, horizontal and vertical privilege escalation between roles and stations, session hijacking, brute force, and malicious uploads (PHP file, XXE, zip bomb).

---

## Running it locally

Requirements: PHP 8.0+ with `pdo_sqlite`, `mbstring`, `zip` and `zlib` (standard in most PHP installs, including XAMPP).

```bash
git clone https://github.com/<your-user>/<this-repo>.git
cd <this-repo>
cp config.example.php config.php      # defaults run a local SQLite demo
php -S 127.0.0.1:8000 dev/router.php  # emulates the .htaccess rewrite rules
```

Open http://127.0.0.1:8000 and sign in with Fibra **1000**, password **1000** (you will be asked to choose a new password). The database file is created in `data/` on first login, with a fictional roster of 103 people.

To see a populated month (shifts in all 10 stations, with some gaps on purpose):

```bash
php dev/seed_demo.php
```

## Tests

End-to-end tests drive a real browser (Playwright) against a running instance. Start from a fresh database (`rm data/escala.sqlite*`), run the server, then:

```bash
pip install -r tests/requirements.txt
python -m playwright install chromium
python tests/test_units.py      # multi-station rules and permissions  (41 checks)
python tests/test_security.py   # attacks, run right after test_units  (55 checks)
# fresh database again, then:
python tests/test_overview.py   # first-aider role and overview board  (25 checks)
```

Set `ESCALA_URL` if the app is not at `http://127.0.0.1:8000/`.

## Deploying to shared hosting

Upload the folder, create a MySQL database, set `DB_DRIVER = 'mysql'` and the credentials in `config.php`, and open the URL. Step-by-step instructions for cPanel are in [docs/DEPLOY.md](docs/DEPLOY.md).

## Project structure

```
index.php            front controller: requirement checks, routing, error page
config.example.php   settings (copy to config.php — git-ignored)
inc/
  app.php            sessions, security headers, auth, permissions, coverage algorithm
  db.php             PDO connection, self-installing versioned schema, audit log
  layout.php         page shell, navigation, station selector
  pdf.php            minimal PDF writer
  planilha.php       XLSX/CSV roster reader
  seed_fibras.php    fictional demo roster (first install only)
pages/               one script per screen (calendar, day panel, admin, reports, overview…)
assets/              CSS, JS (no frameworks), images, PWA icons
dev/                 local router and demo-data generator (not needed in production)
tests/               Playwright end-to-end and security tests
docs/                deployment guide and screenshots
```

## Roadmap

- Scheduled database backups with off-site copy
- Notifications (e-mail / WhatsApp) when a station has an uncovered slot
- English UI translation

## How it was built

Product requirements, UX decisions, deployment to production hosting and acceptance testing with the brigade by **Maicon Piveta**. Implementation developed with AI pair-programming (Claude, by Anthropic) and reviewed through the automated tests above.

## License and attribution

Code released under the [MIT License](LICENSE).
This is an independent project and is not an official product of the Joinville Volunteer Firefighters. The organisation's name appears only to describe the context; its logo and photos are **not** included in this repository (a neutral emblem and background are used instead).
