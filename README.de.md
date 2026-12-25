[English](README.md) | **Deutsch** | [Türkçe](README.tr.md)

# sampleApp — Modulare CodeIgniter 4 + Shield Plattform

**sampleApp** ist eine modulare Clean-Core-Webanwendungsplattform auf Basis von **CodeIgniter 4.7.7+** und den offiziellen CodeIgniter-Paketen mit einer paritätischen Dual-Engine-Oberfläche (**SSR HTML + Alpine.js** und **Vue 3 MPA + Tailwind CSS v4**).

### Offizieller CodeIgniter- & Frontend-Stack
- **Backend (Offizielle CodeIgniter-Pakete):**
  - `codeigniter4/framework` (`^4.7.7`) — Clean-Core-Framework (`44` unveränderte Original-Kerndateien)
  - `codeigniter4/shield` (`^1.5`) — Sitzungs-Authentifizierung, RBAC-Gruppen/Berechtigungen, E-Mail-2FA, Magic Link & Bearer-PAT-Tokens
  - `codeigniter4/settings` (`^2.4`) — Datenbankgestützte globale und benutzerbezogene (`user:{id}`) Laufzeiteinstellungen
  - `codeigniter4/tasks` (`~1.0`) — Zeitgesteuerter Hintergrund-Task-Scheduler (`php spark tasks:run`)
  - `codeigniter4/queue` (`~1.0`) — Asynchrones Hintergrund-Queue-System
  - `codeigniter4/translations` (`^4.7.6`) — Offizielle mehrsprachige System- und Validierungsmeldungen
- **Dual-Engine-Frontend (`frontend/`):**
  - **HTML-Engine:** Serverseitige CodeIgniter-Views + **Alpine.js 3.14** *(lokales Vite-Bundle; kein externes CDN im Produktivbetrieb)*
  - **Vue-3-MPA-Engine:** **Vue 3.5+**, **Vite 8**, **Tailwind CSS v4** (3-schichtiges TailwindAdmin-Kit mit 6 `data-color-theme`-Paletten), **PrimeVue 4** (`@primevue/themes` Aura-Preset), **PrimeIcons 7** (`7.0.0` MIT), **Axios 1.23+** und **MediaPipe Tasks Vision** (`@mediapipe/tasks-vision` für die Kamera-Gesichtserkennung im Modul `Profile`, lokales WASM)

### Enthaltene Module
- **8 Kernmodule:** `LegalMng`, `MenuMng`, `ModuleMng`, `Profile`, `RoleMng`, `SettingsMng`, `ThemeMng`, `UserMng`
- **2 Referenzmodule:** `Sample` (Einstiegsbeispiel) und `Biblio` (vollständiges CRUD-Beispiel)

---

## Systemanforderungen

- **PHP:** `8.3+`
  - Erforderliche PHP-Erweiterungen: `intl`, `mbstring`, `mysqli`, `gd` *(mit WebP-Unterstützung)*, `curl`, `openssl`, `fileinfo`
- **Composer:** `2+`
- **Datenbank:** MySQL `8.0+` oder MariaDB `10.6+`
- **Node.js & npm:** Node.js `20+` *(für den Build des Vue 3 + Tailwind CSS v4 Frontends)*

---

## Schritt-für-Schritt-Neuinstallation (auf einem neuen Rechner)

### Schritt 1 — Repository klonen

```bash
git clone https://github.com/mavinokta/sampleApp.git
cd sampleApp
```

### Schritt 2 — PHP-Abhängigkeiten installieren

```bash
composer install
```

> **Wichtiger Hinweis:** **Führen Sie `php spark shield:setup` NICHT aus.** Die Shield-Konfiguration (`Auth.php`, `AuthGroups.php` sowie die `UserMng`-Registrars und -Routen) ist auf Basis der unveränderten CodeIgniter-4.7.7-Kerndateien bereits vollständig eingerichtet; ein erneutes Ausführen von `shield:setup` überschreibt die bestehende Konfiguration.

### Schritt 3 — `.env`-Datei und Datenbankkonfiguration

1. Kopieren Sie die Vorlagendatei für die Umgebungsvariablen:
   - **Windows (CMD / PowerShell):** `copy env .env`
   - **Linux / macOS:** `cp env .env`
2. Erstellen Sie in MySQL / MariaDB eine leere Datenbank mit dem Zeichensatz `utf8mb4_unicode_ci`.
3. Öffnen Sie `.env` und passen Sie Umgebung, Basis-URL sowie Datenbankverbindung an:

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

*(Falls Sie einen virtuellen Host unter Laragon, Apache oder Nginx verwenden, passen Sie `app.baseURL` entsprechend Ihrer Domain an.)*

4. Erzeugen Sie den Verschlüsselungsschlüssel der Anwendung:

```bash
php spark key:generate
```

### Schritt 4 — Frontend (Vue 3 + Tailwind CSS v4) kompilieren

```bash
npm --prefix frontend install
npm --prefix frontend run build
```

> **Pflicht vor dem Testen & Veröffentlichen:** Die kompilierten Assets (`public/dist/`) sind absichtlich nicht im `git`-Repository enthalten. Ohne vorheriges `npm --prefix frontend run build` funktionieren die Vue-3-Oberfläche und die Tailwind-CSS-v4-Styles nicht und `php spark app:check` meldet fehlende Vite-Assets. Führen Sie `npm --prefix frontend run build` nach jeder Änderung unter `frontend/` oder `app/Modules/*/Frontend/` sowie vor jedem Produktiv-Deployment erneut aus.

### Schritt 5 — Umgebungsprüfung und Datenbank- / Admin-Einrichtung

1. Führen Sie die Vorabprüfung der Umgebung aus (prüft PHP-Erweiterungen, `.env`, Datenbankverbindung, Schreibrechte und den Vite-Build):

```bash
php spark app:check
```

2. Richten Sie die Datenbanktabellen, Kernmodule, Menüs und das erste `superadmin`-Konto ein:

```bash
php spark app:install
```

*(Führt die Migrationen für Shield, Settings und die 8 Kernmodule aus und fragt anschließend interaktiv die Zugangsdaten für den ersten `superadmin` ab.)*

Für eine nicht-interaktive Installation können Sie die Parameter direkt übergeben:

```bash
php spark app:install --email=admin@example.com --username=admin --password=StarkesPass123!
```

### Schritt 6 — Referenzmodule (`Sample` und `Biblio`) aktivieren

Listen Sie den aktuellen Modulstatus auf und installieren Sie die Referenzmodule:

```bash
php spark module:status
php spark module:status install sample
php spark module:status install biblio
```

*(Alternativ können die Module nach der Anmeldung als Administrator mit einem Klick über `/modulemng` installiert werden.)*

### Schritt 7 — Anwendung starten und verifizieren

1. Setzen Sie das `DocumentRoot`-Verzeichnis Ihres Webservers auf `public/` (Laragon, Apache oder Nginx) oder starten Sie für einen schnellen lokalen Test den integrierten Entwicklungsserver:

```bash
php spark serve
```

2. Öffnen Sie `http://localhost:8080/login` (oder Ihre konfigurierte `app.baseURL`) im Browser und melden Sie sich mit Ihrem angelegten `superadmin`-Konto an.
3. Führen Sie die abschließenden Selbsttests aus:

```bash
php spark app:check
php spark module:selftest-all
```

*(Bei Bedarf können auch einzelne Modultests wie `php spark biblio:selftest` oder `php spark sample:selftest` ausgeführt werden.)*

---

## Kurze Hinweise (Linux-Berechtigungen & optionale Einstellungen)

- **Schreibrechte unter Linux / macOS:** Stellen Sie sicher, dass der Webserver Schreibrechte auf folgende Verzeichnisse hat:
  ```bash
  chmod -R 775 writable public/uploads
  ```
- **E-Mail (SMTP) & Support-Adresse:** Tragen Sie die `email.*`-Werte in `.env` ein (bei Postfix-/CyberPanel-Servern, die nur `AUTH PLAIN` unterstützen, zusätzlich `email.SMTPAuthMethod = plain` setzen). Die unter `/settings` hinterlegte **System-Support-E-Mail (`Site.siteEmail`)** wird automatisch von Impressum-/Rechtsseiten und öffentlichen Hinweisen verwendet.
- **Apex- & `www`-Domains (`HostScopeFilter`):** Wenn `app.baseURL` auf `https://www.example.com/` zeigt, ergänzen Sie `app.allowedHostnames.0 = 'example.com'` in `.env`, damit Aufrufe ohne `www.` akzeptiert werden.
- **Bereitstellung von `public/dist/`:** Verpacken Sie `public/dist/` per `tar` (z. B. `tar -czf public/dist.tar.gz -C public dist`), damit der versteckte Ordner `.vite/` mit `manifest.json` beim Upload nicht ausgelassen wird.
- **OpenLiteSpeed / CyberPanel PHP-CLI:** Falls dem Standard-`/usr/bin/php` Erweiterungen wie `mbstring`/`intl` fehlen, führen Sie Spark-Befehle mit dem Panel-PHP-Binary aus (z. B. `/usr/local/lsws/lsphp83/bin/php spark ...`).
- **E-Mail-Aktivierung (`Site.requireEmailActivation`):** Die E-Mail-Aktivierung (`EmailActivator`) ist für neue Selbstregistrierungen standardmäßig aktiv. Konfigurieren Sie vor Registrierungstests SMTP (`email.*`) oder passen Sie die Option unter `/settings` → **Mitgliedschaft, Zugriff & Sicherheit** an.
- **Reverse-Proxy- & Multi-Server-`.env`-Flags:** Hinter einem Reverse Proxy/Load Balancer setzen Sie `APP_BEHIND_PROXY = true` und `TRUSTED_PROXY_IPS = '...'` in `.env`. Bei Multi-Server-Setups setzen Sie `APP_MULTI_SERVER = true` und verwenden Redis-/Datenbank-Treiber für Session und Cache (geprüft durch `php spark app:check --production`).
- **Bestehende Installation aktualisieren:** Nach `git pull` und Aktualisierung von `public/dist/` ausführen:
  ```bash
  php spark migrate --all
  php spark settings:prune-legacy-context
  php spark cache:clear
  ```
- **Produktionsprüfung:** Überprüfen Sie vor dem Produktiveinsatz alle 18 Sicherheits- und Produktionsregeln mit:
  ```bash
  php spark app:check --production
  ```

---

## Optionale Integrationen & Geplante Aufgaben

### 1. Google OAuth 2.0 (Anmeldung, Profil-Verknüpfung & DSGVO/KVKK-Registrierung)
1. Richten Sie in der **[Google Cloud Console](https://console.cloud.google.com/)** → **Google Auth Platform** die Zielgruppe als **External** ein, fügen Sie Ihre Hauptdomain (`example.com`) unter **Branding → Authorized domains** hinzu und veröffentlichen Sie die App (**Audience → Publish app** → `In production`).
2. Hinterlegen Sie unter **Clients → Create client (Web application)**:
   - **Authorized JavaScript origins:** `https://www.example.com`
   - **Authorized redirect URIs** *(beide eintragen)*:
     - `https://www.example.com/auth/google/callback` *(für `/login`, `/register` und DSGVO-Abschluss)*
     - `https://www.example.com/profile/google/callback` *(für die Verknüpfung unter `/profile`)*
3. Tragen Sie die Zugangsdaten in `.env` ein (`GOOGLE_REDIRECT_URI` ist optional; Anmeldung/Registrierung nutzt automatisch `/auth/google/callback`):
   ```ini
   GOOGLE_CLIENT_ID = 'xxxxx.apps.googleusercontent.com'
   GOOGLE_CLIENT_SECRET = 'GOCSPX-xxxxxxxx'
   ```
4. Aktivieren oder deaktivieren Sie **Google Sign-In & Registration (OAuth 2.0)** jederzeit unter `/settings` → **Mitgliedschaft, Zugriff & Sicherheit**.

### 2. Telegram-Sicherheits- & Ereignisbenachrichtigungen *(Core Site Settings)*
1. Erstellen Sie einen Bot über **@BotFather** (`/newbot`) in Telegram und speichern Sie das Token in `.env`:
   ```ini
   TELEGRAM_BOT_TOKEN = '123456:ABC-DEF...'
   ```
2. Bots dürfen keinen Chat von sich aus starten: Öffnen Sie Ihren Bot in Telegram und senden Sie einmal **`/start`**. Ihre numerische Chat-ID erhalten Sie z. B. über `@userinfobot`.
3. Konfigurieren Sie Hauptschalter (**Telegram-Benachrichtigungen aktivieren**), Chat-ID, Cooldown, Fehlversuchs-Schwellenwert, Anmeldemeldungs-Modus und Ereignisfilter unter **`/settings?tab=telegram`** und prüfen Sie den Versand per **Testmeldung senden** (E-Mails und Benutzernamen werden DSGVO/KVKK-konform maskiert).

### 3. Support-Postfach per IMAP abrufen & an Telegram weiterleiten *(Core Site Settings)*
1. Hinterlegen Sie die **System-Support-E-Mail (`Site.siteEmail`)** unter `/settings` → **Allgemeine Informationen** (z. B. `support@example.com`).
2. Tragen Sie die IMAP-Zugangsdaten in `.env` ein (wenn `SUPPORT_IMAP_USER` leer bleibt, wird automatisch `Site.siteEmail` genutzt):
   ```ini
   SUPPORT_IMAP_HOST = 'mail.example.com'
   SUPPORT_IMAP_PORT = 993
   SUPPORT_IMAP_PASS = 'SUPPORT_MAIL_PASSWORT'
   SUPPORT_IMAP_FOLDER = 'INBOX'
   ```
3. Testen Sie den Postfachzugriff gefahrlos mit:
   ```bash
   php spark settings:check-support-mail --dry-run
   ```
4. Das Abrufintervall (`15 / 30 / 60 / 120` Minuten) lässt sich direkt unter **`/settings?tab=telegram`** umstellen.

### 4. Geplante Aufgaben (`codeigniter4/tasks` & Server-Cron)
Registrierte Hintergrundaufgaben (IMAP-Support-Bridge, Token-/Audit-Bereinigung, Heartbeat usw.) prüfen und aktivieren:
```bash
php spark tasks:list
php spark tasks:enable
```
Tragen Sie genau **eine** Zeile über `crontab -e` ein (Cron prüft minütlich; jede Aufgabe läuft exakt nach ihrem eigenen Zeitplan):
```cron
# Standard-Linux / Ubuntu:
* * * * * cd /path/to/sampleApp && php spark tasks:run >> /dev/null 2>&1

# OpenLiteSpeed / CyberPanel (mit Panel-PHP-8.3-Binary):
* * * * * cd /home/example.com/sampleApp && /usr/local/lsws/lsphp83/bin/php spark tasks:run >> /dev/null 2>&1
```

---

## Lizenz

Veröffentlicht unter der **[MIT-Lizenz](LICENSE)** — `Copyright (c) 2026 bluepoint`.

Alle direkten Abhängigkeiten nutzen freizügige, MIT-kompatible Open-Source-Lizenzen (`CodeIgniter 4`, `Shield`, `Settings`, `Tasks`, `Queue`, `Translations`, `TailwindAdmin Free`, `Vue 3`, `Vite`, `Tailwind CSS v4`, `PrimeVue 4`, `PrimeIcons 7.0.0`, `Alpine.js`, `Axios` — **MIT**; `laminas/laminas-escaper` — **BSD-3-Clause**; `@mediapipe/tasks-vision` — **Apache-2.0**). Vollständige Urheberrechtsvermerke befinden sich in **[LICENSE](LICENSE)**.
