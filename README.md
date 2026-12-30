# Volunteer Database

A volunteer scheduling system for festivals and community events, originally built for [Apogaea](https://www.apogaea.com/) and maintained upstream by [DenverBurners](https://denverburners.org) at [playasoft/volunteers](https://github.com/playasoft/volunteers).

**This repository is [Anime in the Park](https://animeinthepark.com/)'s fork**, upgraded to Laravel 13 and PHP 8.4. It's branded for Anime in the Park. To run it for your own organization, see [Using this for your own organization](#using-this-for-your-own-organization).

## What It Does

This platform helps event organizers coordinate volunteer shifts across departments, manage role-based access, and track training certifications. It's designed for events that need to staff everything from greeters and gate ticket checkers to certified positions like emergency medical response, fire safety, and conflict de-escalation.

**Events and Departments** — Organizers create events and break them into departments (e.g. Gate, Medical, Fire, Rangers). Each department can have its own set of shifts across the event's schedule.

**Shifts and Slots** — Shifts define the work that needs doing: what time, how long, and how many volunteers are needed. Each shift is broken into individual slots that volunteers can sign up for.

**Roles and Permissions** — Every shift can be gated by role to ensure volunteers have the right training or certification. The built-in roles are admin, volunteer, medical, fire, ranger, ranger-khaki, department-lead, photography, board-member, event-admin and banned (the last two currently do nothing; see [Good to know](#good-to-know)).

**Training Verification** — Volunteers can upload certification documents (CPR cards, fire training certificates, etc.) through their profile. Administrators review and approve uploads before granting the corresponding role, ensuring nobody signs up for a shift they aren't qualified for.

**Password-Protected Shifts** — Shifts can also be gated by password, giving department leads another way to control access to sensitive positions.

**Public Roster** — `/roster/<event-slug>` shows who's signed up for what, by display name only, with no login needed.

**Reports** — Users, departments, hours volunteered, shifts filled and more, downloadable as CSV from `/reports`.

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

Requirements: [Docker](https://docs.docker.com/engine/install/) with the Compose plugin (the `docker compose` command). Everything else, including PHP, Composer and Node, runs inside the containers; never run `composer` or `npm` on the host.

**Branches:** `production` is what the live site runs, and `modernize` is where changes are tested first. `master` and `stable` are the old Laravel 5.6 code: don't install from them.

```sh
git clone --branch production https://github.com/doubledods/volunteers-aitp.git
cd volunteers-aitp

# Create your environment config
cp .env.example .env

# Set UID/GID to match your host user (required for file permissions)
sed -i "s/^UID=.*/UID=$(id -u)/" .env && sed -i "s/^GID=.*/GID=$(id -g)/" .env

# Edit .env: at minimum set DB_PASSWORD (before the first start, see below)
# and REGISTER_INVITE (the invite code people enter to register; while it's
# blank, nobody can register). See "Configuration" below for the rest.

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

The site will be available at `http://localhost` (or whatever `NGINX_PORT` you configured in `.env`). The containers only listen on `127.0.0.1`; for a public site with HTTPS, see [Production server setup](docs/production-setup.md).

**Register the first account right away:** account #1 automatically becomes the admin (and only admin, so it can't take volunteer-only shifts; use a second account to test signups). Everyone after that starts as a volunteer.

## Configuration

All configuration is done through the `.env` file in the project root (never commit it). Start from `.env.example`; it has comments for every setting.

| Variable | Purpose |
|---|---|
| `SITE_NAME` | Displayed on the home page and in emails |
| `SITE_DESCRIPTION` | HTML description shown on the home page |
| `SITE_URL` | **Required for email.** Public address used in links sent to volunteers, e.g. `https://volunteers.example.org` (no trailing slash) |
| `REGISTER_INVITE` | Invite code required to register (blank = registration closed) |
| `INVITE_API_KEY` | Optional. Lets another tool create personal setup links ([one-tap account setup](docs/one-tap-setup.md)) |
| `DISPLAY_NAME_LABEL` | What to call the public name volunteers choose, shown on profiles, rosters, shift pages, reports and emails (default: "Burner Name"; we use "Display Name") |
| `EVENT_NOUN` | Your word for the event in "See you at the convention!", shown once online signup has closed. Lowercase (default: "burn"; we use "convention") |
| `FORCE_HTTPS` | Force `https://` in links and redirects. `false` while serving plain http; `true` once HTTPS works (if unset: `true`) |
| `APP_TIMEZONE` | Time zone for "today", the signup cutoff and upcoming events (default: `America/Denver`) |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` on a live server |
| `MAIL_DRIVER` | `log` (write emails to the log) or `smtp` (send them) |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Your SMTP provider. Port 465 uses TLS; 587 uses STARTTLS |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender of all emails. Use a domain your provider may send for |
| `ADMIN_ALERT_EMAIL` | Gets alerts for new registrations, shift signups and releases, and username or email changes (unset = shift alerts off, the rest go to user #1) |
| `NGINX_PORT` | Host port for the web server (default: 80) |
| `DB_PORT` | Host port for MariaDB (default: 3306) |
| `DB_PASSWORD` | Database password, also used as the MariaDB root password. Set it **before the first start**: MariaDB only reads it when it creates the database, so changing it later doesn't change the real password |
| `APP_KEY` | Created by `php artisan key:generate`. Never change it on a running site: everyone is logged out |
| `UID` / `GID` | Must match your host user for file permissions |

Rules that save a lot of head-scratching:

- **Quote values with spaces:** `SITE_NAME="My Event Volunteers"`, `DISPLAY_NAME_LABEL="Display Name"`. One unquoted space stops the whole app from starting.
- **After editing `.env`,** run `docker compose exec app php artisan optimize:clear` so the site picks up the new values (it clears Laravel's config cache; if you cache config on purpose, run `php artisan config:cache` again afterwards). Changes to `DB_*`, the ports or `UID`/`GID` also need `docker compose up -d --force-recreate`.
- **Keep `MAIL_DRIVER=log` on a dev copy,** especially one restored from production data, or it will email real volunteers.
- **Upload size:** volunteers can upload files up to 9 MB, but an nginx in front of the containers (as in the production setup) defaults to 1 MB. Set `client_max_body_size 10M;` there.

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

# Access the database (the password is DB_PASSWORD)
docker compose exec db mariadb -u root -p     # then: USE volunteers;  (your DB_DATABASE)

# Rebuild after Dockerfile changes
docker compose build

# Clear Laravel's caches (after any .env or config change)
docker compose exec app php artisan optimize:clear

# Stop everything
docker compose down

# DANGER: stop and delete all data (database, vendor, node_modules). Never on a live site.
docker compose down -v
```

The code folder is mounted straight into the containers, so a `git pull` or file edit changes the running site immediately. `vendor` and `node_modules` are not: they live in Docker volumes and only change when you run `composer install` / `npm ci`. The built CSS/JS (`laravel/public/build`) isn't in git either; if it's missing, every page shows a 500 error until you run `npm run build`.

### Updating an existing install

Back up the database first (see the [field guide](docs/field-guide.md#45-backups-and-restore-drills)). Then, after pulling new code:

```sh
docker compose build                                   # if the Dockerfile changed
docker compose up -d --force-recreate app
docker compose exec app composer install               # if composer.lock changed
docker compose exec app php artisan migrate:status     # read what's pending before migrating
docker compose exec app php artisan migrate
docker compose exec app npm ci                         # if package-lock.json or the frontend changed
docker compose exec app npm run build
docker compose exec app php artisan optimize:clear
```

On a live site, follow the field guide's [deploy steps](docs/field-guide.md#42-deploying-a-change) instead: they close the site while this runs, and say which steps you can skip.

Coming from the old Laravel 5.6 version? Follow [Upgrading from Laravel 5.6](docs/upgrading-from-laravel-5.md) instead: it covers the extra one-time steps and a rollback.

## Good to know

How the app behaves, so you don't have to rediscover it from the code. The [field guide](docs/field-guide.md#53-how-the-apps-features-actually-behave) has more detail.

- **Login links:** off by default; admins turn them on from the Settings page. When on, volunteers can log in with an emailed link or 6-digit code (`/login/link`) that works once, for 30 minutes, so a password is optional at registration. Password logins are limited to 10 tries per account per 15 minutes.
- **Simplify mobile signup links:** off by default; admins turn it on from the Settings page. When on, phones show each shift once with its spots left and one Sign up button. Computers always show the full schedule.
- **One-tap account setup:** off by default; admins turn it on from the Settings page. Accepted volunteers get a personal link, check their name, tap Finish, and are logged in. It needs a key in `.env` and another tool (such as n8n) to ask for the links and send the emails. Setup steps: [One-tap account setup](docs/one-tap-setup.md).
- **Signups close the day before a shift.** From then on volunteers can't take it online, but admins and department leads can still assign people from the slot page. "Today" is in `APP_TIMEZONE`.
- **Shift passwords bypass the role check** and give the volunteer that shift's roles. Anyone the password is passed on to gets the same access.
- **Approvals page** (`/approvals`, admins): see who has a role and shifts for an event, and paste a list of emails or usernames to give them all a role at once.
- **Certification uploads:** PDF or images up to 9 MB, at most 5 pending per user, visible only to the uploader and admins. Approving one as approved-medical, -fire or -ranger grants that role and emails the volunteer; other approvals only email them.
- **Department leads** can create and edit shifts and schedules, assign and release volunteers, and run reports. They can't create events or departments, or manage users.
- **`banned` and `event-admin` do nothing.** No code checks them. To stop someone, delete the account or remove their roles.
- **Public roster** (`/roster`, `/roster/<event-slug>` or `/roster/<event-id>`): no login, display names only (display name, else username), never emails or real names, and hidden from search engines.
- **Featured events:** after logging in, people go to the current or next featured event. Mark one Featured when events overlap.
- **Cloning an event** (event page → Clone) copies its departments, shifts and schedules, moving every date by the same number of days.
- **Email failures are quiet:** the action still succeeds, the user sees a small warning, and the error goes to `laravel/storage/logs`. Test mail with a password reset to yourself (up to 3 per account per 15 minutes; links expire after 24 hours).
- **No live updates:** pages show what was true when they loaded. Two people going for the same slot is handled; the second gets a clear message.
- **Recovering admin access** without email, and other fixes: see the field guide's [troubleshooting](docs/field-guide.md#8-troubleshooting) and [tips](docs/field-guide.md#6-tips-tricks-and-quirks-of-this-fork).

## Using this for your own organization

The code is general-purpose, but this fork's text and images are Anime in the Park's. Here's everything to change.

**Settings (`.env`):** these change without touching code. Details are in "Configuration" above.

| What you're changing | Setting |
|---|---|
| Your organization's name and home-page blurb | `SITE_NAME`, `SITE_DESCRIPTION` |
| The address used in email links | `SITE_URL` |
| What the public-name field is called ("Display Name", "Nickname", "Burner Name"…) | `DISPLAY_NAME_LABEL` |
| Your word for the event ("convention", "festival", "event"…) in the signup-closed message | `EVENT_NOUN` |
| Your time zone (signup cutoff, upcoming and past events) | `APP_TIMEZONE` |
| Who gets admin alerts, and who emails come from | `ADMIN_ALERT_EMAIL`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, the other `MAIL_*` settings |
| Opening or closing registration | `REGISTER_INVITE` |

If you leave `DISPLAY_NAME_LABEL` and `EVENT_NOUN` out, the app uses the original project's wording ("Burner Name", "See you at the burn!"). Internally the field is still called `burner_name` (database column, form field, CSV key, API response) whatever label you choose, so the API and old data keep working.

**Text and images:** these are in the code. Change them in your own fork.

| What | File |
|---|---|
| Logo and name in the top bar | `laravel/resources/views/partials/header.blade.php` (points to `laravel/public/img/aitp-logo-square.png`) |
| Footer links and credit | `laravel/resources/views/partials/footer.blade.php` |
| About page (how to join, links to animeinthepark.com, credits) | `laravel/resources/views/pages/about.blade.php` |
| Browser tab icon, and the icon for phone home screens | `laravel/public/img/favicon.ico`, `laravel/public/img/apple-touch-icon.png` (both made from `aitp-site-icon.png`) |
| Home page picture and "how to join" text | `laravel/resources/views/pages/home.blade.php` |
| Colors and font | `laravel/resources/css/_theme.scss`; rebuild with `npm run build` |
| Emails sent to volunteers | `laravel/resources/views/emails/` (for example, the shift confirmation mentions the event's ticketing page) |
| "Camp" wording (a burner-event term for a group volunteers belong to): profile fields, the "Most popular camps" report, the "Camp Name" CSV column | `laravel/resources/views/pages/profile/edit-data.blade.php`, `laravel/resources/views/pages/admin/edit-user-profile.blade.php`, `laravel/resources/views/pages/profile/view.blade.php`, `laravel/resources/views/pages/admin/user-profile.blade.php`, `laravel/resources/views/pages/admin/report-list.blade.php`, `laravel/app/Http/Controllers/ReportController.php` |
| Example role name `aitp-2026` | `laravel/resources/views/pages/admin/roles.blade.php`, `laravel/resources/views/pages/admin/approvals.blade.php`, `laravel/app/Http/Controllers/RoleController.php` |

**Roles:** the built-in roles (admin, volunteer, medical, fire, ranger…) are listed in `laravel/database/seeds/RoleSeeder.php` and `laravel/app/Http/Controllers/RoleController.php` (`BUILT_IN`). What each role may do is set in `laravel/app/Providers/AuthServiceProvider.php`. Approving an upload as "approved-medical", "approved-fire" or "approved-ranger" grants that role (`laravel/app/Http/Controllers/AdminController.php`). You can also add your own roles from the Roles page without touching code.

**Please keep the credits.** The footer's link to the original project and its contributors, and the [AGPL-3.0](LICENSE) license, should stay. The license also requires that if you run a modified version for others, you offer them its source code (for example, a public fork like this one).

## Further Documentation

- [Field guide](docs/field-guide.md): running the site day to day. Deploys and rollbacks, backups, maintenance schedule, event-season checklists, quirks and troubleshooting
- [Production server setup](docs/production-setup.md)
- [One-tap account setup](docs/one-tap-setup.md): optional personal setup links for accepted volunteers
- [Upgrading an existing Laravel 5.6 install](docs/upgrading-from-laravel-5.md): in place, with a rollback
- [Laravel 13 upgrade and later fixes](docs/security-cleanup.md)
- [Writing Tests and Factories](docs/testing.md)

## License

[AGPL-3.0](LICENSE)