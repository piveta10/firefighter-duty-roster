# Deploying to shared hosting (cPanel)

These steps were used to run the app in a sub-folder of an existing website (for example `https://example.com/escala`) without affecting the rest of the site.

## 1. Check PHP

In cPanel, open **MultiPHP Manager** (or *Select PHP Version*). The app needs **PHP 8.0 or newer** with `pdo_mysql`, `mbstring`, `zip` and `zlib`. Changing the PHP version affects the whole domain, so only change it if the current version is older than 8.0.

## 2. Create the database

**MySQL® Databases** → create a database and a user, then use **Add User To Database** with **ALL PRIVILEGES**. cPanel prefixes both names with the account name (e.g. `account_escala`); use the full names.

## 3. Upload the files

**File Manager** → `public_html` → upload a zip of this repository (without `dev/`, `tests/`, `docs/` and `.git/`, which are not needed in production) and **Extract** it into a new folder such as `escala`.

## 4. Configure

Copy `config.example.php` to `config.php` and set:

```php
define('DB_DRIVER', 'mysql');
define('DB_HOST', 'localhost');
define('DB_NAME', 'account_escala');
define('DB_USER', 'account_escala');
define('DB_PASS', 'the-password');
define('ADMIN_INICIAL', '1000');   // registration number of the first master admin
```

Replace `inc/seed_fibras.php` with your own roster, or leave the demo list and import a spreadsheet from the admin panel later.

## 5. HTTPS

Make sure AutoSSL has issued a certificate (**SSL/TLS Status**), then uncomment the three HTTPS lines at the end of `.htaccess`.

## 6. First login

Open the URL and sign in with the `ADMIN_INICIAL` number as both login and password. The tables are created automatically and you are asked to set a new password. Do this before sharing the link.

## Troubleshooting

| Symptom | Fix |
|---|---|
| Hosting provider's "500 Internal Server Error" page | A directive in `.htaccess` is not allowed on that server. Comment lines out one at a time; check cPanel **Metrics → Errors** for the exact cause. |
| "Não foi possível acessar o banco de dados" | Wrong database name/user/password in `config.php`, or the user was not added to the database. The page shows a short technical detail. |
| "Falta configurar o PHP" | A PHP extension is disabled; the page names it. Enable it in *Select PHP Version*. |
| Tabs return "not found" | `mod_rewrite` is unavailable: add `define('URL_AMIGAVEL', false);` to `config.php`. |
| Page looks unstyled after an update | Hard refresh (Ctrl + Shift + R). |

## Backups

Export the database regularly (**phpMyAdmin → Export**) or schedule a cron job with `mysqldump`, storing copies outside `public_html`.
