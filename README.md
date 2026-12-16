# TRIP Terimbere website

Symfony 7.4 LTS and PHP 8.5. Local development uses Docker with Linux containers and Docker Compose v2 or later.

## Start locally

Run from the project directory in PowerShell.

```powershell
docker compose build --pull app
docker compose run --rm app composer install
docker compose run --rm -T app php -r 'require "vendor/autoload.php"; (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env"); if (empty($_SERVER["APP_SECRET"])) { (new Symfony\Bundle\FrameworkBundle\Secrets\DotenvVault(".env.local"))->seal("APP_SECRET", bin2hex(random_bytes(32))); }'
docker compose up -d --wait db app mailer
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

Open [the local app](http://127.0.0.1:8000/). Both PHP and Composer run inside Docker. The setup generates a secret only when needed and stores it in the ignored `.env.local` file. If port 8000 is in use, set `$env:TRIP_HTTP_PORT = '8001'` before starting and open [port 8001](http://127.0.0.1:8001/).

Docker keeps Composer dependencies and Symfony’s cache in named volumes to avoid slow Windows filesystem access. When updating dependencies, run the Composer install command above. On Linux, if you use your host user ID inside the container, create the bind directories and export the overrides before running the setup.

```sh
mkdir -p vendor var/cache
export TRIP_CONTAINER_USER="$(id -u):$(id -g)"
export TRIP_VENDOR_VOLUME=./vendor TRIP_CACHE_VOLUME=./var/cache
```

```powershell
docker compose run --rm app composer check
docker compose run --rm app php bin/console about
docker compose down
```

`composer check` validates the manifest and platform, lints Symfony configuration and Twig, checks PHP style and types, and audits locked dependencies. CI also migrates an empty MySQL database and checks the public routes over HTTP.

## Build the article and project editor

Run `npm ci` and `npm run build` before using the visual editor or packaging a release. The build writes browser assets to `public/build`. With Docker and no local Node installation, run this from the project directory in PowerShell.

```powershell
docker run --rm -v "$($PWD.Path):/app" -w /app node:22-bookworm-slim sh -c 'npm ci && npm run build'
```

In **Articles** and **Projects**, use **Insert image** at the cursor or paste or drop a JPEG, PNG, or WebP file into the editor. **Import a document** inserts the contents of a Word `.docx` at the cursor. Word conversion runs in the browser. Use **HTML source** to edit the markup or **Enter fullscreen** for a larger workspace. Symfony validates and stores supported images in `var/uploads/images/articles`, the shared inline upload directory. Persist that directory with the other uploads. Draft images require an administrator session. A public image URL works only while the published article or project references it.

Paste directly from Word to keep supported headings, nested lists, tables, and inline images. If the clipboard omits an image, the editor keeps the text and prompts you to import the `.docx` or insert the image separately.

## Browse MySQL with phpMyAdmin

```powershell
docker compose --profile db-tools up -d phpmyadmin
```

Open [local phpMyAdmin](http://127.0.0.1:8080/) and sign in with the `MYSQL_USER` and `MYSQL_PASSWORD` under the `db` service in [compose.yaml](compose.yaml). Select `trip` to browse the tables or open [Designer](http://127.0.0.1:8080/index.php?route=/database/designer&db=trip) to see their foreign-key relationships. To use a different local port, set `TRIP_PHPMYADMIN_PORT` before starting the service.

## Admin sign-in

Once the app is running, create the first super administrator from your terminal.

```powershell
docker compose exec app php bin/console app:admin:create --super-admin you@example.org "Your Name"
```

Replace the example identity and enter a password of at least 15 characters at the hidden prompts. Sign in at [/admin/login](http://127.0.0.1:8000/admin/login). Omit `--super-admin` to create a regular administrator from the terminal. Imported author records remain disabled.

- **Users** lets super administrators create accounts, change roles, reset passwords, disable or restore sign-in, and sign out other users' sessions. Choose **One-time password** during creation or reset to let the user sign in once and set a permanent password within 24 hours.
- **My account** lets both roles update their display name and password. Password changes revoke existing sessions and prompt the user to sign in again.

In production, provide a unique `APP_SECRET` through the deployment's secret store, serve admin over HTTPS, and share rate-limiter storage across app instances if you deploy more than one.

Editors can upload JPEG, PNG, and WebP images up to 5 MiB and 12 million pixels. The service re-encodes each image into `var/uploads/images`. Keep that directory outside the web root and persist it across deployments. Admins can preview a stored image through the `admin_image_preview` route. Public article and project routes check publication before serving thumbnails. The importer and editors use `RichTextSanitizer` to filter rich text.

## Content and contact

- The admin menu links to Articles, Projects, and Staff. Saving a draft keeps it out of the public lists, detail URLs, and thumbnail URLs. Article IDs and project slugs stay fixed after edits. Imported projects are drafts until an administrator expressly publishes them.
- The public board page uses the active board records. The private Staff screen manages employee records and positions separately.
- The contact and education sponsorship forms deliver to [Mailpit](http://127.0.0.1:8025/) locally. Both send to the configured inbox and share the public submission rate limit. For production, configure `MAILER_DSN`, `CONTACT_FROM`, and `CONTACT_TO` in the deployment environment and verify live delivery before launch.
- Recovered legacy thumbnails live outside the public directory in `resources/legacy-thumbnails` and are served only for published items. Recovered inline assets from historical published articles keep their original public paths. Cards still work when a thumbnail is missing.

## Fundraiser emails and Microsoft 365

Each completed fundraiser form is emailed to `FUNDRAISER_TO` from `FUNDRAISER_FROM`. The email shows the answers in a table grouped under the form's headings, includes a plain-text copy, and sets Reply-To to the donor's email address when the form has one. Locally it arrives in [Mailpit](http://127.0.0.1:8025/).

To send through the organization's Microsoft 365 mailbox, use Microsoft Graph. Exchange Online turns off password-based SMTP AUTH by default at the end of December 2026.

1. In the Microsoft Entra admin center, register an application for the website and create a client secret.
2. Give the application the Microsoft Graph **application** permission `Mail.Send` and grant admin consent. Ask the Exchange admin to limit the app to the sending mailbox with an RBAC for Applications scope (or an application access policy).
3. Set these in the deployment environment or `.env.local`, never in `.env`:

```dotenv
MAILER_DSN=microsoftgraph+api://CLIENT_APP_ID:CLIENT_APP_SECRET@default?tenantId=TENANT_ID
FUNDRAISER_FROM=fundraising@trip-terimbere.org
FUNDRAISER_TO=contact@trip-terimbere.org
```

`FUNDRAISER_FROM` must be a mailbox in the same Microsoft 365 tenant. Sent messages are saved in that mailbox's Sent Items. Add `&noSave=true` to the DSN to skip that. URL-encode a secret that contains special characters. Docker Compose sends mail to Mailpit unless `TRIP_MAILER_DSN` is set. To test Microsoft 365 delivery locally, set it in PowerShell before restarting the app, for example `$env:TRIP_MAILER_DSN = 'microsoftgraph+api://…'` and then `docker compose up -d app`.

## Import the legacy snapshot

Use a temporary, isolated MySQL source and a fresh migrated target. The `legacy` Compose service uses memory-backed storage and has no published ports. Keep the SQL export outside the project and restore only a verified snapshot. The example uses the reviewed export hash from the diary. Foreign-key checks are suspended only for the source restore session because the original reporting tables contain orphaned records. The import validates the relevant relationships separately.

```powershell
$snapshot = 'C:/Users/remyc/Downloads/tripteri_data.sql'
if ((Get-FileHash -LiteralPath $snapshot).Hash -ne 'BDA8D7925EB6A2B8AB91952DFBF3F89B2BFE993C657ACC440239794F40AC02ED') {
    throw 'The snapshot differs from the reviewed export.'
}
docker compose --profile legacy-import up -d --wait legacy
if ($LASTEXITCODE -ne 0) { throw 'The temporary database failed to start.' }
$restoreLog = & {
    'SET SESSION FOREIGN_KEY_CHECKS = 0;'
    Get-Content -Raw -Encoding utf8 -LiteralPath $snapshot
} | docker compose exec -T legacy sh -c 'export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"; exec mysql --binary-mode --local-infile=0 --default-character-set=utf8mb4 -uroot trip_legacy' 2>&1
if ($LASTEXITCODE -ne 0) { throw 'The temporary restore failed.' }
$reader = @'
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'legacy_reader'@'%';
GRANT SELECT ON trip_legacy.* TO 'legacy_reader'@'%';
'@
$reader | docker compose exec -T legacy sh -c 'export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"; exec mysql -uroot trip_legacy'
if ($LASTEXITCODE -ne 0) { throw 'The read-only account setup failed.' }
$legacy = 'LEGACY_DATABASE_URL=mysql://legacy_reader:trip-local-legacy@legacy:3306/trip_legacy?charset=utf8mb4'
docker compose exec -T -e $legacy app php bin/console app:import-legacy
docker compose exec -T -e $legacy app php bin/console app:import-legacy --apply
```

The first import command reports counts without writing rows. Review them before applying. The second inserts the selected records in one transaction. The target preserves legacy IDs and skips records previously imported, including records edited since the import. An ID collision with a new record stops the import. Staff contacts and historical messages require the flags `--include-staff-contacts` and `--include-messages` after confirming retention. Historical authors are disabled by default. Project publication and the migration of dynamic media belong to the feature tasks.

After verification, run `docker compose --profile legacy-import stop legacy` to discard the temporary snapshot copy. The source export and target database remain available.

## Project conventions

- The public homepage route is `app_home` at `/`. Public templates extend `base.html.twig` and can override `title`, `stylesheets`, `body`, and `javascripts`.
- Use `public/` as the production document root. The PHP built-in server in Compose is for local development and CI. Confirm the production PHP version and extensions before deploying. Keep infrastructure configuration and secrets in the deployment environment.
- Deploy with `APP_ENV=prod` and set `DEFAULT_URI` to the site's preferred public HTTPS URL so canonical links, article markup, and the sitemap use the same host.
- The schema, data import, and public-site migration are described in the [plan](SYMFONY-MIGRATION-PLAN.md). The [diary](PROJECT-DIARY.md) records the active task.
