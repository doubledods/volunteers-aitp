# Volunteer Database

A volunteer scheduling system for festivals and community events, originally built for [Apogaea](https://www.apogaea.com/) and maintained upstream by [DenverBurners](https://denverburners.org) at [playasoft/volunteers](https://github.com/playasoft/volunteers).

**This repository is [Anime in the Park](https://animeinthepark.com/)'s fork**, upgraded to Laravel 13 and PHP 8.4. It's branded for Anime in the Park. To run it for your own organization, see [Using this for your own organization](#using-this-for-your-own-organization).

## What It Does

This platform helps event organizers coordinate volunteer shifts across departments, manage role-based access, and track training certifications. It's designed for events that need to staff everything from greeters and gate ticket checkers to certified positions like emergency medical response, fire safety, and conflict de-escalation.

**Events and Departments** — Organizers create events and break them into departments (e.g. Gate, Medical, Fire, Rangers). Each department can have its own set of shifts across the event's schedule.

**Shifts and Slots** — Shifts define the work that needs doing: what time, how long, and how many volunteers are needed. Each shift is broken into individual slots that volunteers can sign up for.

**Roles and Permissions** — Every shift can be gated by permission level to ensure volunteers have the right training or certification. The built-in roles include admin, volunteer, medical, fire, ranger, ranger-khaki, event-admin, department-lead, photography, and board-member.

**Training Verification** — Volunteers can upload certification documents (CPR cards, fire training certificates, etc.) through their profile. Administrators review and approve uploads before granting the corresponding role, ensuring nobody signs up for a shift they aren't qualified for.

**Password-Protected Shifts** — Shifts can also be gated by password, giving department leads another way to control access to sensitive positions.

## Roadmap

This project has been in production use for over 10 years. We're actively modernizing the codebase and expanding it into a broader open source event management platform. Most volunteer coordination and event management tools are proprietary and expensive. We believe event organizers deserve software they can own, modify, and self-host.

### Phase 1: Infrastructure Modernization

Bringing the project up to current standards while keeping it stable for existing users.

- [x] Dockerized development and deployment environment
- [x] Upgraded to MariaDB 10.11 (from MySQL 5.7)
- [x] Upgraded to Node 16 and Composer 2
- [x] Dynamic UID/GID configuration for portable deployments
- [x] Nginx security hardening (restricted PHP execution)
- [x] Upgrade from Laravel 5.6 to Laravel 13
- [x] Upgrade frontend build tooling (webpack to Vite, Node 24)
- [x] Update PHP from 7.4 to 8.4

### Phase 2: Multi-Event Platform

Building out support for multiple organizations and events on a single installation.

- [ ] Multi-event database consolidation and import tooling
- [ ] Dedicated Playasoft website (replacing the current GitHub redirect)
- [ ] Improved onboarding for new organizations
- [ ] Modernized UI and mobile experience

### Phase 3: Event Management Suite

Expanding beyond volunteer scheduling into a full suite of open source event management tools.

- [ ] Broader event coordination features
- [ ] Hosted option for organizations that don't want to self-host
- [ ] Plugin architecture for community extensions

Contributions are welcome at every phase. See the [issues page](https://github.com/playasoft/volunteers/issues) for current tasks.

## Quick Start

Requirements: [Docker](https://docs.docker.com/engine/install/) and [Docker Compose](https://docs.docker.com/compose/install/).

```sh
git clone https://github.com/doubledods/volunteers-aitp.git
cd volunteers-aitp

# Create your environment config
cp .env.example .env

# Set UID/GID to match your host user (required for file permissions)
sed -i "s/^UID=.*/UID=$(id -u)/" .env && sed -i "s/^GID=.*/GID=$(id -g)/" .env

# Edit .env: at minimum set DB_PASSWORD and REGISTER_INVITE (the invite code
# people enter to register; while it's blank, nobody can register).
# See "Configuration" below for the rest.

# Build and start containers
docker compose build
docker compose up -d

# Install dependencies
docker compose exec app composer install

# Set up the application
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed     # creates the built-in roles: run before anyone registers

# Build frontend assets
docker compose exec app npm ci
docker compose exec app npm run build
```

The site will be available at `http://localhost` (or whatever `NGINX_PORT` you configured in `.env`).

**Register the first account right away:** account #1 automatically becomes the admin. Everyone after that starts as a volunteer.

## Configuration

All configuration is done through the `.env` file. Key settings:

| Variable | Purpose |
|---|---|
| `SITE_NAME` | Displayed on the home page and in emails |
| `SITE_DESCRIPTION` | HTML description shown on the home page |
| `SITE_URL` | Public address, used in email links sent to volunteers (no trailing slash) |
| `REGISTER_INVITE` | Invite code required to register (blank = registration closed) |
| `FORCE_HTTPS` | Force `https://` in links and redirects. `false` while serving plain http; `true` once HTTPS works (if unset: `true`) |
| `APP_TIMEZONE` | Time zone for "today", the signup cutoff and upcoming events (default: `America/Denver`) |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` on a live server |
| `MAIL_DRIVER` | `log` (write emails to the log) or `smtp` (send them) |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Your SMTP provider. Port 465 uses TLS; 587 uses STARTTLS |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender of all emails. Use a domain your provider may send for |
| `ADMIN_ALERT_EMAIL` | Gets new registration, shift signup and release alerts (unset = shift alerts off) |
| `NGINX_PORT` | Host port for the web server (default: 80) |
| `DB_PORT` | Host port for MariaDB (default: 3306) |
| `DB_PASSWORD` | Database password — change this from the default |
| `UID` / `GID` | Must match your host user for file permissions |

## Docker Environment

The project runs three containers:

| Container | Image | Purpose |
|---|---|---|
| voldb-app | PHP 8.4-FPM + Node 24 | Runs the Laravel application (Node is only used to build the CSS/JS) |
| voldb-nginx | nginx:alpine | Serves web requests, proxies PHP to the app container |
| voldb-db | MariaDB 10.11 | Database |

Common commands:

```sh
# View logs
docker compose logs -f

# Run artisan commands
docker compose exec app php artisan [command]

# Access the database
docker compose exec db mysql -u root -p

# Rebuild after Dockerfile changes
docker compose build

# Stop everything
docker compose down

# Stop and wipe all data (database, vendor, node_modules)
docker compose down -v
```

### Upgrading an existing install

`vendor` and `node_modules` live in named Docker volumes, so rebuilding the image does not refresh them. After pulling a version with new PHP dependencies (such as the Laravel 13 upgrade), run:

```sh
docker compose build
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan optimize:clear
docker compose exec app php artisan migrate
```

Existing logins are invalidated by the Laravel 13 upgrade, so everyone will need to log in again once.

## Using this for your own organization

The code is general-purpose, but this fork's text and images are Anime in the Park's. Here's everything to change.

**Settings (`.env`):** `SITE_NAME`, `SITE_DESCRIPTION`, `SITE_URL`, `APP_TIMEZONE`, the `MAIL_*` settings, `ADMIN_ALERT_EMAIL` and `REGISTER_INVITE`. See "Configuration" above.

**Text and images:**

| What | File |
|---|---|
| Logo in the top bar | `laravel/resources/views/partials/header.blade.php` (points to `laravel/public/img/aitp-logo-square.png`) |
| Footer credit ("Adapted for use by Anime in the Park") | `laravel/resources/views/partials/footer.blade.php` |
| About page (title, links to animeinthepark.com, project history) | `laravel/resources/views/pages/about.blade.php` |
| Browser tab icon | `laravel/public/img/favicon.ico` |
| Colors and theme | `laravel/resources/css/_general.scss` (the sections marked `aitp`); rebuild with `npm run build` |
| Emails sent to volunteers | `laravel/resources/views/emails/` (for example, the shift confirmation mentions the event's ticketing page) |
| "See you at the burn!" message when signups have closed | `laravel/app/Http/Controllers/SlotController.php` |
| "Playa name" wording (burner-event term for a nickname) | `laravel/resources/views/pages/admin/edit-user-profile.blade.php`, `laravel/resources/views/pages/admin/report-departments-printable.blade.php` |
| Example role name `aitp-2026` | `laravel/resources/views/pages/admin/roles.blade.php`, `laravel/resources/views/pages/admin/approvals.blade.php`, `laravel/app/Http/Controllers/RoleController.php` |

**Roles:** the built-in roles (admin, volunteer, medical, fire, ranger…) are listed in `laravel/database/seeds/RoleSeeder.php` and `laravel/app/Http/Controllers/RoleController.php` (`BUILT_IN`). What each role may do is set in `laravel/app/Providers/AuthServiceProvider.php`. Approving an upload as "approved-medical", "approved-fire" or "approved-ranger" grants that role (`laravel/app/Http/Controllers/AdminController.php`). You can also add your own roles from the Roles page without touching code.

**Please keep the credits.** The footer's link to the original project and its contributors, and the [AGPL-3.0](LICENSE) license, should stay. The license also requires that if you run a modified version for others, you offer them its source code (for example, a public fork like this one).

## Further Documentation

- [Production server setup](docs/production-setup.md)
- [Laravel 13 upgrade and later fixes](docs/security-cleanup.md)
- [Writing Tests and Factories](docs/testing.md)

## License

[AGPL-3.0](LICENSE)