## Deploy-guide (Laravel i undermapp: boma.nu/enkat)

Den här guiden beskriver exakt hur vi deployar appen till delad hosting. Den är enkel att följa, robust och felsökningsvänlig. Alla kommandon kan köras om (idempotenta) utan att skada installationen.

### Arkitektur i produktion

- **Applikationskod (ej publik)**: `/home/<user>/apps/enkat`
  - `releases/<timestamp>` – varje release i egen katalog
  - `current/` – symlink som pekar på aktiv release
  - `shared/` – persistenta resurser
    - `shared/.env`
    - `shared/storage/` (framework/cache, sessions, views, logs)
    - `shared/database/database.sqlite`
- **Publik webb (undermapp)**: `/home/<user>/public_html/enkat`
  - Kopia av releasens `public/`, byts som hel katalog vid varje release
  - `index.php` är `deploy/public-index.php` och pekar på `…/apps/enkat/current`

Varför så här?
- Säkerhet: webservern når bara `public/`.
- Snabb release/rollback: byt bara vart `current`-symlinken pekar.

---

### Förutsättningar

- Lokalt: Node+npm, rsync, ssh, git
- Server: PHP 8.3+ (`/usr/local/bin/php`), SQLite och `sqlite3`
- Första gången på servern (en gång):
  ```bash
  mkdir -p ~/apps/enkat/{releases,shared/storage,shared/database,shared/backups} ~/public_html/enkat
  ```

---

### Deploy

Enkät deployas av registrets Laravel-motor (`release.deploy_flow`
`registry:laravel` i `ops/service.json`), aldrig med ett eget skript:

```bash
./scripts/boma deploy enkat      # i registret boma.nu
```

`boma` bygger en ren kopia (`VITE_APP_NAME=Enkät npm run build` och
`npm run types`), och motorn `scripts/lib/deploy-laravel.sh` laddar upp
releasen, kontrollerar `shared/.env` mot `release.env_requirements`, tar en
SQLite-kopia med integritetskontroll, kör migreringar i underhållsläge, byter
webbroten (`deploy/public-index.php` blir `index.php`), provar `X-Boma-Release`
och skriver crontab-blocket `# BEGIN ENKAT`. Tjänstens egna steg ligger i
krokarna:

- `deploy/before-backup.sh`: `BOMA_AUTH_EVENTS_ENABLED` är `true` eller
  `false`, och `BOMA_AUTH_EVENT_SUBJECT_HASH_KEY` finns när den är `true`.
- `deploy/after-activate.sh`: rensar IP-adress och webbläsare ur
  sessionsraderna, läser schemat och provar inloggningsstarten (kakor under
  `/enkat/`) och CSRF-skyddet på `/api/join`. Ett fel återställer föregående
  release.

---

### Viktig konfiguration för undermapp

- Vite bygger för `/enkat/build/` som standard (`vite.config.ts`); lokal `.env` kan sätta `VITE_BASE_PATH=/build/`.
- `APP_URL` i `.env` → `https://boma.nu/enkat`
- `.htaccess` i `~/public_html/enkat` bör innehålla:
  ```apache
  <IfModule mod_rewrite.c>
      Options -MultiViews
      RewriteEngine On
      RewriteBase /enkat/
      RewriteRule ^index\.php$ - [L]
      RewriteCond %{REQUEST_FILENAME} !-f
      RewriteCond %{REQUEST_FILENAME} !-d
      RewriteRule . index.php [L]
  </IfModule>
  ```

---

### Första produktionstart (en gång)

1) Skapa `.env` (minsta möjliga) och generera APP_KEY
```bash
cd /home/<user>/apps/enkat/current
cat > .env <<'ENV'
APP_NAME=Enkät
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://boma.nu/enkat

LOG_CHANNEL=stack
LOG_LEVEL=warning

DB_CONNECTION=sqlite
DB_DATABASE=/home/<user>/apps/enkat/shared/database/database.sqlite

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_COOKIE=enkat_session
SESSION_PATH=/enkat/
SESSION_SECURE_COOKIE=true

BOMA_AUTH_ENABLED=true
BOMA_AUTH_ISSUER=https://auth.boma.nu
BOMA_AUTH_CLIENT_ID=<client-id>
BOMA_AUTH_CLIENT_SECRET=<client-secret>
BOMA_AUTH_REDIRECT_URI=https://boma.nu/enkat/auth/boma/callback
BOMA_AUTH_EVENTS_ENABLED=false
BOMA_AUTH_EVENT_RECEIPT_RETENTION_DAYS=90
ENV
php artisan key:generate --force
```

Appens databasdrivrutin använder återkallningsbara sessioner men lagrar inte
IP-adress eller user-agent.

Lärare loggar in med sitt gemensamma boma.nu-konto. Enkät har inga lokala
registrerings-, lösenords- eller återställningsvägar. Callback-adressen måste
vara registrerad för Enkäts klient i auth-tjänsten. Ange aldrig klienthemligheten
i dokumentation, Git eller chatt.

Aktivera identitetshändelser först när auth-tjänsten är konfigurerad att skicka
dem till Enkät. När `BOMA_AUTH_EVENTS_ENABLED=true` krävs även en separat,
hemlig `BOMA_AUTH_EVENT_SUBJECT_HASH_KEY`.

2) Rensa caches
```bash
php artisan config:clear && php artisan route:clear && php artisan view:clear
```

---

### Rollback

Motorn återställer själv föregående release, webbrot och `current` om provet
eller en krok misslyckas. Databasen återställs inte automatiskt; kopian från
releasen ligger i `shared/backups/database-RELEASE.sqlite`.

---

### Felsökning (symptom → åtgärd)

- **404 i `boma.nu/enkat`**
  - Kontrollera att `~/public_html/enkat/index.php` finns
  - `.htaccess` har `RewriteBase /enkat/`
  - `index.php` pekar mot `…/apps/enkat/current`

- **500 `Class "Laravel\\Pail\\PailServiceProvider" not found`**
  - Prod kör utan dev-paket. Kompilera utan scripts: `composer install --no-scripts --no-dev …`
  - Rensa Laravel-cachefiler `bootstrap/cache/*.php` innan du bootar.

- **500 `The MAC is invalid`**
  - `APP_KEY` har bytts efter att data krypterats. Använd samma APP_KEY som i den miljö där DB-filen skapades.

- **`Please provide a valid cache path`**
  - Se till att `shared/storage/…` finns och att `storage` i releasen länkas mot `shared/storage`.

- **Assets har fel URL**
  - Kontrollera `VITE_BASE_PATH`. Produktion ska byggas för `/enkat/build/`.

- **Rättigheter**
  - På delad hosting brukar `chmod -R 775 ~/apps/enkat/shared/storage` räcka.
  - Se till att `~/apps/enkat/shared/backups` går att skriva till.

---
