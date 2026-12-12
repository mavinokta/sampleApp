**English** | [Deutsch](README.de.md) | [Türkçe](README.tr.md)

# sampleApp — CodeIgniter 4 + Shield Modular Platform

**sampleApp** is a modular web application skeleton built on **CodeIgniter 4.7.6+**, **CodeIgniter Shield**, and **CodeIgniter Settings**, providing a dual-engine UI (**HTML + Alpine.js** and **Vue 3 MPA / Tailwind CSS v4**).

### Included Modules
- **8 Core Modules:** `LegalMng`, `MenuMng`, `ModuleMng`, `Profile`, `RoleMng`, `SettingsMng`, `ThemeMng`, `UserMng`
- **2 Reference Modules:** `Sample` (starter example) and `Biblio` (full CRUD example)

---

## System Requirements

- **PHP:** `8.3+`
  - Required PHP extensions: `intl`, `mbstring`, `mysqli`, `gd` *(with WebP support)*, `curl`, `openssl`, `fileinfo`
- **Composer:** `2+`
- **Database:** MySQL `8.0+` or MariaDB `10.6+`
- **Node.js & npm:** Node.js `20+` *(for compiling the Vue 3 + Tailwind CSS v4 frontend)*

---

## Step-by-Step Fresh Installation (On a New Machine)

### Step 1 — Clone the Repository

```bash
git clone https://github.com/mavinokta/sampleApp.git
cd sampleApp
```

### Step 2 — Install PHP Dependencies

```bash
composer install
```

> **Important Note:** **DO NOT run `php spark shield:setup`.** Shield configuration (`Auth.php`, `AuthGroups.php`, `Routes.php`) is already pre-wired in this project; running `shield:setup` will overwrite the existing setup.

### Step 3 — `.env` File and Database Configuration

1. Copy the environment template file:
   - **Windows (CMD / PowerShell):** `copy env .env`
   - **Linux / macOS:** `cp env .env`
2. Create an empty database on MySQL / MariaDB using the `utf8mb4_unicode_ci` charset.
3. Open `.env` and configure the environment, base URL, and database connection settings:

```ini
CI_ENVIRONMENT = development

app.baseURL = 'http://localhost:8080/'

database.default.hostname = localhost
database.default.database = sampleapp
database.default.username = root
database.default.password =
database.default.DBDriver = MySQLi
database.default.port = 3306
```

*(If you are using a Laragon, Apache, or Nginx virtual host, update `app.baseURL` to match your domain.)*

4. Generate the application encryption key:

```bash
php spark key:generate
```

### Step 4 — Build the Frontend Bundle (Vue 3 + Tailwind CSS v4)

```bash
npm --prefix frontend install
npm --prefix frontend run build
```

> **Required Before Testing & Deployment:** Compiled assets (`public/dist/`) are intentionally excluded from `git`. Without running `npm --prefix frontend run build` first, the Vue 3 UI and Tailwind CSS v4 styles will not load and `php spark app:check` will report missing Vite assets. Re-run `npm --prefix frontend run build` after any change under `frontend/` or `app/Modules/*/Frontend/` and before deploying to production.

### Step 5 — Preflight Check and Database / Admin Setup

1. Run the environment preflight check (verifies PHP extensions, `.env`, database connectivity, writable permissions, and Vite build status):

```bash
php spark app:check
```

2. Install the database tables, core modules, sidebar menus, and the initial `superadmin` account:

```bash
php spark app:install
```

*(Runs migrations for Shield, Settings, and the 8 core modules, then interactively prompts for the initial `superadmin` details.)*

For non-interactive installation, pass the credentials as CLI options:

```bash
php spark app:install --email=admin@example.com --username=admin --password=StrongPass123!
```

### Step 6 — Enable Reference Modules (`Sample` and `Biblio`)

List the current module states and install the reference modules:

```bash
php spark module:status
php spark module:status install sample
php spark module:status install biblio
```

*(Alternatively, you can install them with one click from `/modulemng` after logging in as an administrator.)*

### Step 7 — Start the Application and Verify

1. Point your web server's `DocumentRoot` to the `public/` directory (Laragon, Apache, or Nginx), or start the built-in development server for quick local testing:

```bash
php spark serve
```

2. Open `http://localhost:8080/login` (or your configured `app.baseURL`) in your browser and sign in with the `superadmin` account you created.
3. Run post-installation verification tests:

```bash
php spark app:check
php spark module:selftest-all
```

*(You can also run individual module self-tests such as `php spark biblio:selftest` or `php spark sample:selftest`.)*

---

## Quick Notes (Linux Permissions & Optional Settings)

- **Linux / macOS Write Permissions:** Ensure the web server has write access to the required directories:
  ```bash
  chmod -R 775 writable public/uploads
  ```
- **Email (SMTP) & Support Address:** Fill in the `email.*` settings in `.env` for email verification or notifications (on Postfix / CyberPanel servers that only advertise `AUTH PLAIN`, also set `email.SMTPAuthMethod = plain`). Configure **System Support Email (`Site.siteEmail`)** under `/settings` so legal imprint pages and public notices automatically share the same address.
- **Apex + `www` Hostnames (`HostScopeFilter`):** If `app.baseURL` points to `https://www.example.com/`, add `app.allowedHostnames.0 = 'example.com'` in `.env` so bare-domain requests are accepted without a host block.
- **Deploying Frontend Assets (`public/dist/`):** Include the hidden `.vite/` directory when uploading production builds (for example `tar -czf public/dist.tar.gz -C public dist` and extract on the server) so `public/dist/.vite/manifest.json` is never skipped.
- **OpenLiteSpeed / CyberPanel PHP CLI:** On panel servers where default `/usr/bin/php` lacks `mbstring`/`intl`, run Spark commands using the panel PHP 8.3 binary (e.g. `/usr/local/lsws/lsphp83/bin/php spark ...`).
- **Production Audit:** Before deploying to production, verify production readiness rules with:
  ```bash
  php spark app:check --production
  ```

---

## Optional Integrations & Scheduled Tasks

### 1. Google OAuth 2.0 (Sign-In, Profile Linking & KVKK-Verified Signup)
1. In **[Google Cloud Console](https://console.cloud.google.com/)** → **Google Auth Platform**, set Audience to **External**, add your root domain (`example.com`) under **Branding → Authorized domains**, and publish (**Audience → Publish app** → `In production`).
2. Under **Clients → Create client (Web application)**, configure:
   - **Authorized JavaScript origins:** `https://www.example.com`
   - **Authorized redirect URIs** *(add both)*:
     - `https://www.example.com/auth/google/callback` *(for `/login` and `/register` / KVKK completion)*
     - `https://www.example.com/profile/google/callback` *(for linking Google inside `/profile`)*
3. Set the credentials in `.env` (`GOOGLE_REDIRECT_URI` is optional; public login/registration automatically sends `/auth/google/callback`):
   ```ini
   GOOGLE_CLIENT_ID = 'xxxxx.apps.googleusercontent.com'
   GOOGLE_CLIENT_SECRET = 'GOCSPX-xxxxxxxx'
   ```
4. Toggle **Google Sign-In & Registration (OAuth 2.0)** at any time under `/settings` → **Membership, Access & Security**.

### 2. Telegram Security & Event Alerts *(When `AuditMng` Module Is Installed)*
1. Create a bot via **@BotFather** (`/newbot`) on Telegram and add its token to `.env`:
   ```ini
   TELEGRAM_BOT_TOKEN = '123456:ABC-DEF...'
   ```
2. Bots cannot initiate chats first: open your bot in Telegram and send **`/start`**. Retrieve your numeric Chat ID (for example via `@userinfobot`).
3. Configure the master toggle (**Enable Telegram Alerts**), Chat ID, cooldown, failed-login threshold, login notification mode, and per-event switches under **`/auditmng` → Telegram Alerts**, then verify using **Send Test Message** (emails and usernames are automatically KVKK-masked).

### 3. Support Mailbox IMAP Polling & Telegram Bridge *(AuditMng)*
1. Set **System Support Email (`Site.siteEmail`)** under `/settings` → **General Information** (e.g. `support@example.com`).
2. Add your IMAP credentials to `.env` (`SUPPORT_IMAP_USER` defaults to `Site.siteEmail` when omitted):
   ```ini
   SUPPORT_IMAP_HOST = 'mail.example.com'
   SUPPORT_IMAP_PORT = 993
   SUPPORT_IMAP_PASS = 'SUPPORT_MAIL_PASSWORD'
   SUPPORT_IMAP_FOLDER = 'INBOX'
   ```
3. Verify mailbox connectivity with a dry run:
   ```bash
   php spark auditmng:check-support-mail --dry-run
   ```
4. Adjust the polling interval (`15 / 30 / 60 / 120` minutes) directly from **`/auditmng` → Telegram Alerts**.

### 4. Scheduled Tasks (`codeigniter4/tasks` & Server Cron)
Inspect and enable registered background tasks (support mailbox IMAP bridge, expired audit/token cleanup, queue heartbeat, etc.):
```bash
php spark tasks:list
php spark tasks:enable
```
Add a **single** cron entry via `crontab -e` (cron checks every minute; each task executes strictly on its own configured schedule):
```cron
# Standard Linux / Ubuntu servers:
* * * * * cd /path/to/sampleApp && php spark tasks:run >> /dev/null 2>&1

# OpenLiteSpeed / CyberPanel servers (using panel PHP 8.3 binary):
* * * * * cd /home/example.com/sampleApp && /usr/local/lsws/lsphp83/bin/php spark tasks:run >> /dev/null 2>&1
```
