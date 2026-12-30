# Volunteer Database Field Guide

A working manual for keeping an install of this volunteer database healthy: how it's put together, what to do on a schedule, how to deploy and roll back, how to run an event season, and the quirks you'll want to know before they surprise you.

Written for the Laravel 13 / PHP 8.4 version, after the `modernize` branch went live, and updated for the move from webpack to Vite (patch 6).

---

## 1. At a glance

|Thing|Where|
|---|---|
|Live site|`/srv/volunteers` in the examples below; use your own path (branch `production`)|
|Dev copy|`/srv/volunteers-dev` in the examples (branch `modernize`, or a feature branch). Ideally a separate server, or at least a separate folder|
|Repo|`github.com/doubledods/volunteers-aitp`|
|App code|`laravel/` (controllers in `laravel/app/Http/Controllers`, views in `laravel/resources/views`)|
|Routes|`laravel/app/Http/routes.php` (not `routes/web.php`)|
|Settings|`.env` in the project root (never in git)|
|Logs|`laravel/storage/logs/laravel-YYYY-MM-DD.log` (one file per day, kept 14 days)|
|Certification uploads|`laravel/storage/app/uploads` (private)|
|Event images|`laravel/public/files/event` (public)|
|Built CSS/JS|`laravel/public/build/` (hashed file names plus `manifest.json`; not in git)|
|Upgrade history|`docs/security-cleanup.md`, and `docs/upgrading-from-laravel-5.md` for moving an old install to this version|

**Commands you'll use constantly** (run from the project folder):

```sh
alias dc='docker compose'                    # put this in ~/.bashrc

dc ps                                        # what's running
dc logs -f --tail=50 app                     # PHP-FPM output
tail -f laravel/storage/logs/laravel-$(date +%F).log   # Laravel's own log
dc exec app php artisan optimize:clear       # clear all Laravel caches
dc exec app php artisan route:list           # every URL, and a quick "does the app even boot" test
dc stop nginx / dc up -d nginx               # close / reopen the site
```

---

## 2. How the system is put together

### The request path

```
Browser ──HTTPS──▶ host nginx (TLS, port 443)
                     │  proxy_pass http://127.0.0.1:8080   (your NGINX_PORT)
                     ▼
               voldb-nginx container (port 80 inside; serves CSS/JS/images directly)
                     │  *.php → fastcgi
                     ▼
               voldb-app container (PHP 8.4-FPM + Laravel 13)
                     │
                     ▼
               voldb-db container (MariaDB 10.11)
```

- HTTPS ends at the **host** nginx. The containers only speak plain HTTP and are bound to `127.0.0.1`, so they can't be reached from the internet directly. Certificates, the `Permissions-Policy` header and the upload size limit on the host are all configured outside this repo.
- The container nginx config is `docker/nginx/default.conf`. (`docker/nginx/production.conf.template` and `scripts/ssl-setup.sh` are for setups where the container nginx handles HTTPS itself. This server doesn't use them.)

### The layers, and how to change each one

|Layer|Set in|Lives in|How a change reaches the server|
|---|---|---|---|
|Runtime (Debian, PHP, extensions, Node 24)|`Dockerfile`|Docker image `volunteers-app`|`dc build app` + `dc up -d --force-recreate app`|
|Laravel and libraries|`laravel/composer.json` + `composer.lock`|Docker volume `vendor`|`dc exec app composer install`|
|Your code, views, nginx config|The repo|Bind-mounted from the project folder|Instantly, on `git merge` (see the golden rules)|
|Settings|`.env`|The server only|Edit, then `optimize:clear` (and recreate containers for `DB_*`, ports and UID/GID)|
|Data|Database|Docker volume `db`|Migrations or the admin UI|
|Frontend (CSS/JS)|`laravel/resources/` + `package.json` + `vite.config.js`|`laravel/public/build`, and the `node_modules` volume|`dc exec app npm ci && dc exec app npm run build`|

### This is an old-style Laravel app

The app started on Laravel 5 in 2015 and was upgraded in place, so it keeps the old folder layout. The official Laravel 13 docs describe the new layout. Translate like this:

|The Laravel 13 docs say…|In this app it's…|
|---|---|
|`routes/web.php`|`laravel/app/Http/routes.php`|
|Middleware in `bootstrap/app.php` (`->withMiddleware(...)`)|`laravel/app/Http/Kernel.php`|
|Exception handling in `bootstrap/app.php`|`laravel/app/Exceptions/Handler.php`|
|Providers in `bootstrap/providers.php`|The `providers` array in `laravel/config/app.php`|
|Automatic event discovery|Explicit list in `laravel/app/Providers/EventServiceProvider.php`|
|`database/seeders` with namespaces|`laravel/database/seeds` (global namespace; only `RoleSeeder` works, see section 7)|
|`php artisan tinker`|Not installed|

Everything else (Eloquent, Blade, validation, mail, `artisan`) works as documented.

---

## 3. Golden rules

1. **The code folder is live.** Containers read files straight from the project folder. `git merge`, `git checkout` or editing a file on the live server changes the running site immediately. On production, always close the site (`dc stop nginx`) before bringing in code, and only reopen it once the image, packages and caches match.
2. **`vendor` and `node_modules` don't come with the code.** They live in Docker volumes. After any change to `composer.lock`, run `composer install` inside the container; after any change to `package-lock.json`, run `npm ci` and `npm run build`. Rebuilding the image doesn't do either.
3. **Dev first, every time.** Every change, including "just a composer update", goes to the dev copy, gets clicked through, gets pushed, and only then reaches production.
4. **Back up before you touch production.** Database dump plus a note of the current commit. It takes 30 seconds; the backup commands are in section 4.5.
5. **Never run `migrate` blindly.** Run `migrate:status` first and know what each pending migration does. A migration that drops or changes a column is the one thing a code rollback can't undo.
6. **`env()` only inside `config/` files.** In code and views, read settings with `config('...')`. If you add a new setting, add it to a config file (for example `config/app.php`) that reads `env('MY_SETTING')`, then use `config('app.my_setting')`.
7. **Use `--ff-only` merges on production.** If the merge refuses, production has a commit the branch doesn't. Fix that on dev, never with a forced merge on the live server.

---

## 4. Routine maintenance

### 4.1 The schedule

|When|What|Section|
|---|---|---|
|**Every deploy**|Back up, close the site, merge, rebuild or install only what changed, clear caches, check, reopen|4.2|
|**Monthly** (or before each event season)|Laravel and library security updates (`composer update` + `composer audit`, plus `npm audit`)|4.3|
|**Monthly**|Glance at the logs and disk space; check that backups are arriving|4.6|
|**Every 3 months**|Refresh the Docker images (newest PHP 8.4.x, Node 24.x, nginx, MariaDB 10.11.x, Debian fixes)|4.4|
|**Every 3 months**|Test a restore from backup into the dev copy|4.5|
|**Before each event**|Event-season checklist|5.1|
|**After each event**|Export reports, review roles and approvals, clean up|5.2|
|**Yearly** (each winter, when the site is quiet)|Check support dates; plan any PHP, Laravel or MariaDB major upgrade|4.8|

### 4.2 Deploying a change

**On dev** (`/srv/volunteers-dev`):

```sh
cd /srv/volunteers-dev
git pull                                         # or merge/apply your change
dc build app && dc up -d --force-recreate app    # only if Dockerfile changed
dc exec app composer install                     # only if composer.lock changed
dc exec app php artisan migrate:status           # read what's pending
dc exec app php artisan migrate                  # only if there are new migrations you've read
dc exec app npm ci && dc exec app npm run build  # only if laravel/resources, package.json or vite.config.js changed
dc exec app php artisan optimize:clear
dc up -d --force-recreate nginx                  # only if docker/nginx/default.conf changed
```

Click through what you changed, and anything near it. Then commit and push.

**On production** (`/srv/volunteers`):

```sh
cd /srv/volunteers

# 1. Back up (site still up)
dc exec -T db sh -c 'exec mariadb-dump --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > ~/backups/voldb-$(date +%F).sql
git rev-parse HEAD > ~/backups/pre-deploy-commit.txt

# 2. See what's about to change, so you know which steps below apply
git fetch origin
git diff --stat HEAD origin/modernize        # Dockerfile? composer.lock? migrations? resources/? nginx?

# 3. Close the site and bring in the code
dc stop nginx
git merge --ff-only origin/modernize

# 4. Only the steps that apply (same rules as on dev)
dc build app && dc up -d --force-recreate app
dc exec app composer install --no-dev --optimize-autoloader
dc exec app chown -R www-data:www-data storage bootstrap/cache
dc exec app php artisan migrate:status
dc exec app php artisan migrate --force      # production needs --force; only for migrations you tested on dev
dc exec app npm ci && dc exec app npm run build  # must finish before reopening: without public/build/manifest.json every page is a 500

# 5. Always
dc exec app php artisan optimize:clear
dc exec app php artisan route:list > /dev/null   # boots every controller; errors show here, not to visitors

# 6. Reopen and record
dc up -d --force-recreate nginx
curl -sI http://127.0.0.1:8080 | head -1         # use your NGINX_PORT
git push origin HEAD:production
```

Then do a 2-minute smoke test: log in, open an event, and look at the log.

**Small changes to views or controllers** (no Dockerfile, lock, migration or frontend change) need only steps 1, 3, 5 and 6. Downtime is under a minute.

### 4.3 Laravel and library security updates

Laravel ships patch releases roughly weekly. `composer update` stays within the versions allowed by `composer.json` (Laravel 13.x, PHP 8.4+), so it's routine, not an upgrade.

On dev:

```sh
cd /srv/volunteers-dev
dc exec app composer audit                    # known vulnerabilities in what's installed now
dc exec app composer update                   # newest allowed versions; rewrites composer.lock
dc exec app composer audit                    # should now be clean, or show what's still open
dc exec app php artisan optimize:clear
dc exec app php artisan route:list > /dev/null
git diff --stat laravel/composer.lock         # review what moved
```

Click through the dev site (login, a shift signup, an email, a report). Then:

```sh
git commit -am "composer update $(date +%F)"
git push origin modernize
```

Deploy with 4.2. It's a `composer.lock` change: `composer install` plus `optimize:clear`.

**Frontend:** `dc exec app npm audit` checks the build tools. Since the Vite move it should report 0 vulnerabilities. If it lists something:

```sh
dc exec app npm update                        # newest allowed versions; rewrites package-lock.json
dc exec app npm audit
dc exec app npm run build
git diff --stat laravel/package-lock.json
```

Click through the dev site, commit `package-lock.json`, and deploy it as a frontend change (`npm ci` + `npm run build`). These packages only build the assets; none of them run in visitors' browsers except `lodash-es`.

### 4.4 Refreshing the Docker images

Rebuilding normally reuses the copies of `php:8.4-fpm`, `nginx:alpine` and `mariadb:10.11` that Docker downloaded the first time. Security fixes for PHP, nginx, MariaDB and Debian only arrive when you ask for newer copies.

Dev first, then production (on production, take a backup and close the site first):

```sh
dc exec -T db sh -c 'exec mariadb-dump --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > ~/backups/voldb-$(date +%F).sql
dc pull db nginx                  # newest nginx:alpine and newest MariaDB 10.11.x
dc build --pull app               # rebuild on the newest PHP 8.4.x / Node 24.x / Debian
dc up -d --force-recreate
dc exec app php artisan optimize:clear
dc exec app php -v | head -1      # note the PHP patch version
dc exec app node --version        # and the Node one
docker image prune -f             # remove untagged old layers (tagged images such as :php74 are kept)
```

The version numbers stay put: `mariadb:10.11` only moves to newer 10.11.x releases, `php:8.4-fpm` stays on 8.4, and `node:24-trixie-slim` stays on Node 24. That's what makes this safe. Moving to a new major version is section 4.8.

### 4.5 Backups and restore drills

**What must be backed up:**

|What|How|
|---|---|
|Database|`mariadb-dump` (command below)|
|Certification uploads|`laravel/storage/app/uploads`|
|Event images|`laravel/public/files/event`|
|Settings|`.env` (contains passwords: keep the backup private)|

Code is in git, and `vendor` can always be reinstalled, so neither needs backing up.

```sh
cd /srv/volunteers
mkdir -p ~/backups
dc exec -T db sh -c 'exec mariadb-dump --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > ~/backups/voldb-$(date +%F).sql
tail -n 1 ~/backups/voldb-$(date +%F).sql          # "Dump completed"
tar czf ~/backups/files-$(date +%F).tar.gz -C laravel public/files storage/app/uploads
cp .env ~/backups/env-$(date +%F)
```

Make sure your daily backup job covers all four rows. Ideally it also copies them off the server: a backup on the same disk doesn't survive the disk.

**Restore drill (every few months, into the dev copy):** a backup you've never restored is a hope, not a backup.

```sh
cd /srv/volunteers-dev
dc exec -T db sh -c 'exec mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < ~/backups/voldb-YYYY-MM-DD.sql
dc exec app php artisan optimize:clear
```

Log in to dev and check that recent signups are there.

> **Warning: dev with real data sends real email.** Once dev holds production data, every action there can email real volunteers. Keep `MAIL_DRIVER=log` in dev's `.env`, and only switch it to the real provider briefly to test mail, sending to yourself.

### 4.6 Health check (monthly, about 5 minutes)

```sh
cd /srv/volunteers
dc ps                                                    # all three containers "running"/"Up"
df -h /                                                  # disk space
docker system df                                         # space used by images and volumes
ls -lt ~/backups | head                                  # are backups recent?
grep -h '\.ERROR' laravel/storage/logs/laravel-*.log | tail -20   # recent errors
grep -hi 'mail\|smtp\|transport' laravel/storage/logs/laravel-*.log | tail -10   # mail failures
```

**Mail failures are quiet.** When an email fails to send, the app logs the error and shows the user a small "Unable to send email" warning; the action itself still succeeds. The log is the only place you'll see a pattern.

### 4.7 Rolling back a deploy

If the database didn't change shape (no migrations in the deploy), rolling back is just code, image and packages:

```sh
cd /srv/volunteers
dc stop nginx
git checkout $(cat ~/backups/pre-deploy-commit.txt)
dc build app && dc up -d --force-recreate app     # only if the deploy changed the Dockerfile
dc exec app composer install --no-dev             # only if the deploy changed composer.lock
dc exec app npm ci && dc exec app npm run build   # only if the deploy changed the frontend (built files aren't in git)
dc exec app php artisan optimize:clear
dc exec app php artisan route:list > /dev/null
dc up -d --force-recreate nginx
```

Then fix the problem on dev. When you're ready to deploy again, run `git checkout production` first, to leave the detached HEAD.

If the deploy ran migrations, a code rollback may not match the database any more. Either roll the migration back on dev first to see what happens (`migrate:rollback`), or restore the database dump taken in step 1 of the deploy. Restoring loses everything saved since, so do it quickly or not at all.

### 4.8 Bigger upgrades (yearly planning)

Support windows as of late 2026:

|Component|You run|Security fixes until|Next step|
|---|---|---|---|
|Laravel|13|17 March 2028|Laravel 14 (expected Q1 2027, requires PHP 8.4+). Upgrade during the 2027 off-season.|
|PHP|8.4|31 December 2028|PHP 8.5 is already allowed by `composer.json`. Just change the `FROM` line.|
|MariaDB|10.11 LTS|16 February 2028|Move to a newer LTS (11.4, 11.8 or 12.3) before then.|
|Node (build only)|24 LTS|30 April 2028|Node 26 LTS (supported until April 2029). Change the two `node:24-trixie-slim` lines in the `Dockerfile`.|
|Vite (build only)|8|Fixes mostly go to the newest major|Check `dc exec app npm outdated` each winter; a Vite major is usually just a `package.json` change plus a build and click-through.|

Laravel releases a new major version every year with two years of security fixes, so expect a Laravel major upgrade roughly once a year or every other year. Check [endoflife.date](https://endoflife.date/) for current dates.

**PHP minor (8.4 → 8.5):** change `FROM php:8.4-fpm` to `php:8.5-fpm` in the `Dockerfile`. On dev, run `dc build --pull app`, `dc up -d --force-recreate app` and `composer install`, then test. Deploy as a Dockerfile change (4.2). Roll back by reverting the line.

**Node major (24 → 26):** in the `Dockerfile`, change both `COPY --from=node:24-trixie-slim` lines to `node:26-trixie-slim`. The Debian name (`trixie`) must match the PHP image's; if a PHP upgrade moves to a newer Debian, change it in the same commit. On dev, run `dc build --pull app`, `dc up -d --force-recreate app`, `npm ci` and `npm run build`, then click through. Deploy as a Dockerfile + frontend change (4.2).

**Laravel major (13 → 14):**

1. Read the official upgrade guide (`laravel.com/docs/14.x/upgrade`) and note anything touching what this app uses: Blade, Eloquent, validation, mail, sessions, Carbon.
2. On dev, set `"laravel/framework": "^14.0"` in `composer.json`, then run `dc exec app composer update`.
3. Run `route:list`, then click through everything (use the test list in `docs/upgrading-from-laravel-5.md`, "Before you start").
4. Deploy like the Laravel 13 upgrade: back up, tag the current image for rollback, close the site, merge, build, install, clear, check, open.

**MariaDB major (10.11 → 11.x or 12.x LTS):** this is the riskiest, because the data files are upgraded in place and can't simply be downgraded.

1. Take a fresh dump.
2. On dev, change `image: mariadb:10.11` in `docker-compose.yml` to the new LTS. Add `MARIADB_AUTO_UPGRADE: "1"` under the db service's `environment:` so the image upgrades its system tables on first start.
3. Run `dc pull db && dc up -d --force-recreate db`, then `dc logs db` and check for errors. Test the site.
4. Rollback means restoring the dump into a fresh 10.11 volume, not just switching the tag back. Practise that on dev once before doing production.
5. Note: `docker/mariadb/custom.cnf` sets `sql_mode = ""` for legacy compatibility. Keep it unless you test without it.

---

## 5. Running an event season

### 5.1 Before each event

- [ ] **Registration open?** `REGISTER_INVITE` is set in `.env`, and you've shared the invite code. If it's blank, nobody can register (this is a feature: clearing it closes registration).
- [ ] **Alerts going to the right person?** `ADMIN_ALERT_EMAIL` is set. It gets new registrations, shift signups, shift releases, and username or email changes. If it isn't set, shift alerts are off and the rest go to user #1.
- [ ] **Email actually sends.** Do a password reset to yourself and check spam too. `MAIL_FROM_ADDRESS` should be an address on a domain your mail provider is allowed to send for. If it isn't set, mail goes out as the placeholder `hello@example.com` and will likely land in spam or bounce.
- [ ] **Labels right?** `DISPLAY_NAME_LABEL` is set to what your volunteers will understand, and `EVENT_NOUN` to your word for the event (it appears in "See you at the convention!" once online signup closes).
- [ ] **Links in emails are right.** `SITE_URL` starts with `https://` and has no trailing slash (emails build links like `SITE_URL/slot/123/view`).
- [ ] **The event exists, with correct dates.** Mark it **Featured** if several events overlap: after logging in, people are sent to the current or next featured event first.
- [ ] **Restricted shifts are set up:** roles on the shifts that need them, and approvals done (5.3).
- [ ] **Shift passwords** handed to the department leads who need them (5.3).
- [ ] **Tell people about the signup cutoff.** Online signup for a shift closes the day before that shift's date (5.3).
- [ ] **The public roster works:** `/roster/<event-slug>`.
- [ ] **Run monthly maintenance** (4.3, 4.4) a few weeks before, not the week of. Don't deploy anything non-urgent during the event.

### 5.2 After each event

- [ ] Download the reports you want to keep (`/reports`: users, departments, hours volunteered, shifts filled, popular camps). They're CSV files that open in a spreadsheet.
- [ ] Review the Approvals and Roles pages; remove one-off roles you won't reuse.
- [ ] Consider clearing `REGISTER_INVITE` to close registration until the next season.
- [ ] Using [one-tap account setup](one-tap-setup.md)? Turn it off in Settings too. It works even while `REGISTER_INVITE` is blank.
- [ ] Clone the event for next year when you're ready (event page → Clone). Cloning keeps departments, shifts and schedules, and moves every date by the same number of days.
- [ ] Delete certification uploads you no longer need (they're personal documents).

### 5.3 How the app's features actually behave

- **The first account becomes admin.** User #1 automatically gets the `admin` role on registration; everyone after that gets `volunteer`. User #1 gets _only_ `admin`, so it can't take shifts restricted to the `volunteer` role. Test signups with a separate volunteer account.
- **Roles control who can take which shift.** A shift with roles attached can only be taken by users who have one of those roles. Users get roles from an admin (user edit page), from the Approvals page, or by using a shift password.
- **Shift passwords bypass the role check.** If a schedule has a password, anyone who enters it can take the shift, and they're automatically given that shift's roles. It's a handy way for department leads to bring people in, but anyone the password is passed on to gets the same access.
- **The Approvals page** (admin only): pick an event and a role to see who's approved and has shifts, who's approved with no shifts yet, and who signed up without approval. You can paste a list of emails or usernames (one per line; commas, semicolons and tabs also work) to tag them all with the role at once.
- **Online signup closes the day before a shift.** Once a shift's date is tomorrow or earlier, volunteers can't take it online. Leads and admins can still assign people from the slot page.
- **Department leads** (`department-lead` role) can create and edit shifts and schedules, assign and release volunteers on slots, and run reports. They can't create events or departments, or manage users.
- **The `banned` role doesn't block anything.** It's in the built-in role list, but no code checks it; a "banned" user can still log in and sign up. To stop someone, delete the account or remove their roles. (The same goes for `event-admin`: it exists, but grants nothing.)
- **Built-in roles can't be deleted** from the Roles page: admin, volunteer, medical, fire, banned, ranger, ranger-khaki, event-admin, department-lead, photography, board-member. Custom roles can.
- **Public roster pages** (`/roster` and `/roster/<slug>`) need no login and show only display names (display name, or username if there's none), never emails or real names. They tell search engines not to index them. The slug comes from the event name, and `/roster/<event id>` also works.
- **Display names:** the name a volunteer chooses on their profile, or their username if they haven't set one. The label is set by `DISPLAY_NAME_LABEL` in `.env` (default "Burner Name"). In the database and API it's still the `burner_name` field. Real names and phone numbers only appear to admins and in reports.
- **Certification uploads:** PDF, JPG, PNG, GIF, WebP or HEIC, up to 9 MB, at most 5 pending per user. Only the uploader and admins can open them (`/upload/<id>/file`). On the Uploads page, setting a file to **approved-medical**, **approved-fire** or **approved-ranger** automatically gives the user that role and emails them. Any other approval only emails them, so assign the role yourself.
- **Password resets:** up to 3 emails per account per 15 minutes; only the newest link works, once, and it expires after 24 hours.
- **Times are Denver time.** `laravel/config/app.php` sets `'timezone' => 'America/Denver'`. All "today" and "tomorrow" logic (the signup cutoff, upcoming and past events) uses it. If your events run in another time zone, change it on dev and check existing shift times. Shift dates and times are stored as plain values, so they won't move, but timestamps such as "registered at" will display differently.
- **No live updates.** Pages show what was true when they loaded. If two people go for the same slot, the second one gets "This slot has already been taken by someone else." That's expected.

---

## 6. Tips, tricks and quirks of this fork

### Working with the code

- **New controllers need `bindings`.** Routes aren't in Laravel's usual `web` group, so route-model binding (`function edit(Event $event)`) only works if the controller's constructor includes `$this->middleware('bindings');`. Copy the constructor from an existing controller. Add `auth`, `admin` or `lead` as needed.
- **Routes use the old string style:** `Route::get('/thing', 'ThingController@method');`. Keep it consistent.
- **Forms use a tiny shim.** `Form::open()` and `Form::close()` come from `app/Support/Form.php`, a stand-in for the abandoned laravelcollective package. They support only `url`, `class` and `files` (POST only). For anything else, write a plain `<form method="POST">` with `@csrf` inside.
- **Use `$request->input()` in new code.** The app uses `$request->get()` in many places; it still works but is deprecated.
- **Emails are sent from event listeners** (`app/Listeners`), registered in `app/Providers/EventServiceProvider.php`. To add an email for a new event, create the event and listener classes, then add them to that list; automatic discovery is off.
- **Mail errors are swallowed in production.** `Helpers::sendMail()` logs the error and flashes a warning. With `APP_DEBUG=true` (dev only), it throws instead, so you see the real error.
- **Debug on dev, never on production.** `APP_DEBUG=true` shows full error pages with settings and secrets. After changing it, run `optimize:clear`.
- **`.env` values with spaces need quotes:** `SITE_NAME="Anime in the Park Volunteers"`, `DISPLAY_NAME_LABEL="Display Name"`. An unquoted value with a space stops the whole app from starting.
- **The database is permissive.** MariaDB runs with `sql_mode = ""` and Laravel's `strict` is off, so oversized strings are truncated and missing values get defaults instead of errors. Don't rely on the database to catch bad data; validate in the request classes (`app/Http/Requests`).
- **`reset_token` is `NOT NULL`.** Clear it with `''`, not `null`.
- **The frontend builds with Vite on Node 24,** inside the app container. Always build there: `dc exec app npm run build`. Vite writes `laravel/public/build/` with hashed names (`app-DVY7eIbL.js`) and a `manifest.json`; the layout's `@vite([...])` reads the manifest, so a new build always gets new URLs and nobody sees stale CSS/JS.
- **Built assets aren't in git.** After a frontend change, run the build on each server. If `public/build/manifest.json` is missing, every page is a 500 error ("Vite manifest not found"), not just unstyled.
- **For live rebuilding while you edit, use `npm run dev`** (`dc exec app npm run dev`). It rebuilds on every save, with source maps. Refresh the page to see the change.
- **Never run `npx vite` (the dev server) on the server.** It writes `laravel/public/hot`, and while that file exists every page loads its CSS/JS from `localhost:5173`, which visitors can't reach. If that happens, `rm laravel/public/hot`.
- **New JavaScript files use `import`/`export`,** not `require`. Include the `.js` extension in relative imports, and add the file to `resources/js/index.js` so it's bundled. New styles go in a partial that `resources/css/main.scss` pulls in with `@use`.
- **`$` is a local copy of Wetfish Basic,** at `resources/js/vendor/wetfish-basic.js` (import it as `import $ from '../vendor/wetfish-basic.js'`). It's no longer an npm package, so it never gets updates. Change it only if you must, and note the change in its header.

### Helper commands that come with the app

```sh
dc exec app php artisan audit:slots            # look for duplicate slots
dc exec app php artisan fix:role:duplicates    # remove duplicate role assignments
dc exec app php artisan fix:schedule:dates     # one-off legacy migration helper; you shouldn't need it
```

### Missing roles

If the Roles page is missing built-in roles, or a fresh install's first account didn't become admin, recreate the built-in roles. It only adds missing ones and never touches existing roles:

```sh
dc exec app php artisan db:seed --force
```

On a fresh install, run it **before** anyone registers, so account #1 becomes admin. If someone registered first, give them the admin role with the SQL below.

### Recovering admin access without email

There's no `tinker`, so use the database directly.

Give user #5 the admin role:

```sh
dc exec -T db sh -c 'exec mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' <<'SQL'
INSERT IGNORE INTO user_roles (role_id, user_id, foreign_id, foreign_type, created_at, updated_at)
SELECT id, 5, 0, '', NOW(), NOW() FROM roles WHERE name = 'admin';
SQL
```

Set a new password for user #5. First generate a hash:

```sh
dc exec app php -r 'echo password_hash("a-new-long-password", PASSWORD_BCRYPT), PHP_EOL;'
```

Then paste the whole hash (it starts with `$2y$`) between the quotes. The `<<'SQL'` form passes the text through untouched, so the `$` signs need no escaping:

```sh
dc exec -T db sh -c 'exec mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' <<'SQL'
UPDATE users SET password = 'PASTE_THE_HASH_HERE' WHERE id = 5;
SQL
```

To find a user's ID, look at the admin user list (`/users`) or run:

```sh
echo "SELECT id, name, email FROM users WHERE email LIKE '%example%';" | dc exec -T db sh -c 'exec mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
```

### Server and Docker

- **The account you deploy with is in the `docker` group,** which is effectively root on the server. Protect that account's SSH key like a root key.
- **Containers are named `voldb-*`** in `docker-compose.yml`. If the dev copy runs on the same server with different names, that's a local edit on dev. Don't commit it, and expect `git status` on dev to show it.
- **Upload limits live in three places,** and the smallest wins: host nginx `client_max_body_size` (default 1 MB!), container nginx (10 MB) and PHP (`docker/php/custom.ini`, 10 MB). The app's validation allows 9 MB.
- **`Permissions-Policy` console warnings** about `browsing-topics` and similar features come from the host nginx, not the app. They're harmless; remove those features from the host config if they bother you.
- **`docker compose down -v` deletes the database.** The `-v` removes volumes. Never use it on production.

---

## 7. Known issues and future work

|Issue|Impact|Fix|
|---|---|---|
|Factories, sample-data seeders (`EventSeeder`, `UserSeeder`, `ExampleSeeder`), `phpunit.xml` are Laravel 5 / PHPUnit 7 era|No automated tests or sample data (the role seeder works; patch 4)|Rewrite if you want tests; otherwise delete|
|`/logout` is a GET link|Another site could log a user out with a hidden image (annoying, not dangerous)|Make it a small POST form|
|Event image upload has no file-type check|Admins only, but still loose|Add `'image' => 'nullable|
|`banned` and `event-admin` roles do nothing|Misleading|Enforce them in `SlotController` and the middleware, or remove them from the built-in list|
|`$` is a vendored copy of Wetfish Basic (2015 code, no upstream updates)|Works, but nobody maintains it|Over time, rewrite the scripts in `resources/js/ui` with plain DOM code (`querySelectorAll`, `addEventListener`) and delete the vendored file|
|Node lives in the PHP image|Over 100 MB more image, and Node's own fixes need an image rebuild|Optional: build with a separate `node` service in `docker-compose.yml` instead|
|Shift passwords stored and compared in plain text|Anyone with database access sees them|Low priority; hash them if they ever protect something sensitive|
|Live updates removed|Pages need a refresh to show new signups|If wanted, Laravel Reverb is the modern replacement|

---

## 8. Troubleshooting

|Symptom|Likely cause|Fix|
|---|---|---|
|White page or "500 Server Error"|A PHP error|Check `laravel/storage/logs/laravel-$(date +%F).log`, last entries first. On dev, set `APP_DEBUG=true` for the full error.|
|Site won't start after an `.env` edit|An unquoted value with a space, or a typo|Quote values containing spaces; compare with your `.env` backup|
|"419 Page Expired" on submit|The session expired, or the form is missing its CSRF token|Reload the page and try again. For a new form, add `@csrf`.|
|Everyone suddenly logged out|Normal after a framework upgrade or an `APP_KEY` change|Nothing to fix (never change `APP_KEY` on purpose)|
|"413 Request Entity Too Large" on upload|Host nginx upload limit|Add `client_max_body_size 10M;` to the host site config, then reload nginx|
|Upload rejected with "must be a file of type"|Not a PDF or image, or a phone format the server can't detect|Ask for a PDF or JPG|
|Emails not arriving|Wrong `MAIL_*` settings, sender domain not allowed, or landing in spam|Check the log for mail errors; check `MAIL_FROM_ADDRESS`; test with a password reset to yourself|
|Links in emails go to the wrong place, or to `http://`|`SITE_URL`|Set `SITE_URL=https://your.domain` (no trailing slash), then `optimize:clear`|
|Page links are `http://` instead of `https://`|`FORCE_HTTPS=false` on production|Remove it or set it to `true`, then `optimize:clear`|
|Every page is a 500 error; the log says "Vite manifest not found"|The frontend hasn't been built on this server (`public/build` isn't in git)|`dc exec app npm ci && dc exec app npm run build`|
|Page has no styling, or buttons don't work|The browser console shows 404s for `/build/assets/...`: a build was interrupted, or `public/build` was partly deleted|Rebuild: `dc exec app npm run build`, then reload|
|CSS/JS try to load from `localhost:5173`|`laravel/public/hot` exists (someone ran the Vite dev server)|`rm laravel/public/hot`|
|`npm ci` or `npm run build` says Node is too old (Vite needs 20.19+)|The app image is still the old one|`dc build app && dc up -d --force-recreate app`; check `dc exec app node --version`|
|A JavaScript change doesn't show up|The assets weren't rebuilt|`dc exec app npm run build` (or keep `npm run dev` running on dev)|
|"Permission denied" writing logs or sessions|`storage` owned by the wrong user|`dc exec app chown -R www-data:www-data storage bootstrap/cache`|
|`composer install` says the PHP version doesn't satisfy a requirement|Running Composer outside the container, or on the wrong image|Always use `dc exec app composer ...`; check `dc exec app php -v`|
|`composer: command not found`|You ran it on the host|Prefix with `dc exec app`|
|`git merge --ff-only` refuses|Production has commits the branch doesn't|Reopen the site; merge `production` into your branch on dev; test; redeploy|
|An nginx config change isn't taking effect|The container still has the old file|`dc up -d --force-recreate nginx`|
|Old behaviour persists after a deploy|A stale cache|`dc exec app php artisan optimize:clear`; also `rm -f laravel/bootstrap/cache/*.php`|
|"Target class [...] does not exist"|A new class without a fresh autoload, or a typo in a route string|`dc exec app composer dump-autoload`; check the `Controller@method` spelling|
|Route-model binding gives the wrong thing or an error in a new controller|`bindings` middleware missing|Add `$this->middleware('bindings');` to the controller's constructor|
|Cloned event dates off by a day|Fixed: cloning shifts by whole days now|If you see it, check that `EventController::cloneEvent` uses `addDays`|
|A volunteer can't take a shift|Missing role, wrong shift password, or past the day-before cutoff|Check their roles and the shift's roles; an admin or lead can assign them from the slot page|

---

## 9. Command reference

```sh
# Containers
dc ps
dc up -d                              # start everything
dc stop nginx                         # close the site (app and db keep running)
dc up -d --force-recreate nginx       # reopen, reloading the nginx config
dc restart app
dc logs -f --tail=100 app             # or nginx, db

# Laravel
dc exec app php artisan --version
dc exec app php artisan optimize:clear
dc exec app php artisan route:list
dc exec app php artisan migrate:status
dc exec app php artisan migrate --force        # production, only after reading what's pending
dc exec app php artisan down                   # Laravel's own maintenance page (alternative to stopping nginx)
dc exec app php artisan up

# Packages
dc exec app composer install --no-dev --optimize-autoloader   # production
dc exec app composer install                                  # dev
dc exec app composer update                                   # dev only; then commit composer.lock
dc exec app composer audit
dc exec app npm ci && dc exec app npm run build
dc exec app npm run dev                                       # dev only: rebuild on every save
dc exec app npm audit
dc exec app npm outdated

# Database
dc exec db sh -c 'exec mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'          # SQL prompt
dc exec -T db sh -c 'exec mariadb-dump --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > dump.sql
dc exec -T db sh -c 'exec mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < dump.sql   # restore (overwrites!)

# Images
dc build app                          # after a Dockerfile change
dc build --pull app                   # also fetch the newest PHP 8.4.x base
dc pull db nginx
docker tag volunteers-app volunteers-app:backup-$(date +%F)   # keep a rollback copy before risky changes
docker image prune -f

# Git (production)
git fetch origin
git diff --stat HEAD origin/modernize
git merge --ff-only origin/modernize
git push origin HEAD:production
git rev-parse HEAD > ~/backups/pre-deploy-commit.txt
```