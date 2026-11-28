# Upgrading an existing install from Laravel 5.6 to Laravel 13

This guide moves a running install of the old version (PHP 7.4, Laravel 5.6, webpack on Node 16) to this version (PHP 8.4, Laravel 13, Vite on Node 24), in place, with a rollback. It's the same process this fork's own live site used.

**It applies if** your install runs on Docker with this repo's `docker-compose.yml` (containers `voldb-app`, `voldb-nginx`, `voldb-db`), your `Dockerfile` starts with `FROM php:7.4-fpm`, and `laravel/composer.json` asks for `"laravel/framework": "5.6.*"`. That covers the `master` branch of [playasoft/volunteers](https://github.com/playasoft/volunteers) and this fork's old `master`/`stable` branches. If your install isn't Docker-based, the order of steps still applies, but the commands won't.

**Placeholders used below:**

| In this guide | Means |
|---|---|
| `/srv/volunteers` | Your live install's folder |
| `/srv/volunteers-dev` | A dev copy to test on first (ideally a separate server, or at least a separate folder) |
| `8080` | Your `NGINX_PORT` from `.env` |
| `dc` | `alias dc='docker compose'` (run it once per shell) |

Once you're on Laravel 13, day-to-day running, deploys and troubleshooting are in the [field guide](field-guide.md).

---

## What's being deployed

1. **The upgrade itself:** PHP 7.4 → 8.4 and Laravel 5.6 → 13, plus the code fixes they required.
2. **Patches 1–6** on top of it: post-upgrade fixes, security fixes (private certification uploads, proper session handling, single-use reset links), removal of the unused websocket code, a working role seeder, safe defaults for new installs, and the frontend build moved from webpack to Vite. Every file and the reason for it are in [security-cleanup.md](security-cleanup.md).

There are **no database changes**: no new migrations, no altered tables. That's what makes the rollback simple. You can confirm it once you have the code (see "Before you start").

**Branding:** this fork is branded for Anime in the Park (logo, footer, About page, a few wording choices). If that isn't you, rebrand on the dev copy before you deploy. The README's [Using this for your own organization](../README.md#using-this-for-your-own-organization) section lists every file. If you had your own branding commits before, you'll merge rather than fast-forward on dev (see below).

---

## How this all works

### The layers

Only one layer is your code, which is why the diff looks small for such a big upgrade:

| Layer | What it is | Where it's set | Where it lives on the server |
|---|---|---|---|
| **Runtime** | Debian, PHP, extensions, Node | `Dockerfile` | The Docker image (`<folder>-app`, for example `volunteers-app`) |
| **Framework and packages** | Laravel and about 75 libraries | `laravel/composer.json` and `composer.lock` | The `vendor` Docker volume, not in git |
| **The app** | Controllers, views, routes, config, nginx config | The repo | Bind-mounted live from the project folder |
| **Settings** | Passwords, mail, `APP_KEY`, ports | `.env` | The server only, never in git |
| **Data** | Users, events, shifts | Database | The `db` Docker volume |
| **Certification uploads** | Volunteers' documents | (none) | **New:** `laravel/storage/app/uploads` (private). **Old:** `laravel/public/files/user` (copied over during the cutover) |
| **Event images** | Event banners | (none) | `laravel/public/files/event` (public, unchanged) |
| **Built frontend** | CSS and JS | Built by `npm run build`, not in git | **New:** `laravel/public/build`. **Old:** `laravel/public/css/main.css`, `laravel/public/js/bundle.js` (left in place for a rollback) |

PHP 8.4 is the `FROM php:8.4-fpm` line in the `Dockerfile`. Laravel 13 is `"laravel/framework": "^13.0"` in `composer.json`; `composer.lock` pins the exact versions, and `composer install` on the server installs exactly those, so production gets what you tested.

### Why the order of steps matters

The app folder is **bind-mounted**: the containers read your files straight from the project folder. A `git merge` there changes what the live site runs immediately, before the new image, `vendor` folder or frontend build exist. A PHP 7.4 container running Laravel 13 code just shows errors. So the cutover closes the site _before_ touching the code, and only reopens it once the image, packages, frontend and caches all match.

---

## What changes on the server

- **Certification uploads move to a private folder.** New uploads go to `laravel/storage/app/uploads` and are served only to the owner or an admin, through `/upload/<id>/file`. nginx returns 404 for anything under `/files/user/`. During the cutover you _copy_ the old files across; the originals stay (unreachable from the web) so a rollback still finds them.
- **Your backups need the new folder.** If your backup only copies `laravel/public/files`, new uploads won't be backed up. Add `laravel/storage/app/uploads`.
- **The frontend is built on the server.** The CSS/JS now come from `laravel/public/build`, built with Vite on Node 24 inside the new image. Without that build every page is a 500 error, so it's part of the cutover.
- **Everyone gets logged out once.** The session cookie format changed. Expected and harmless.
- **Some `.env` defaults changed.** See pre-check 3 below. `REGISTER_INVITE` keeps its name and meaning.

---

## Before you start

### On the dev copy

1. **Bring in the new code.** From your dev copy, fetch this fork's `production` branch:

    ```sh
    cd /srv/volunteers-dev
    git fetch https://github.com/doubledods/volunteers-aitp.git production
    git merge --ff-only FETCH_HEAD
    ```

    If `--ff-only` refuses, your install has commits of its own (branding, fixes). Run `git merge FETCH_HEAD` instead, resolve any conflicts, and commit. Either way, check there are no database changes:

    ```sh
    git diff --stat ORIG_HEAD HEAD -- laravel/database/migrations    # must print nothing
    ```

2. **Build and set up dev:**

    ```sh
    alias dc='docker compose'
    dc build app && dc up -d --force-recreate app
    dc exec app composer install
    dc exec app chown -R www-data:www-data storage bootstrap/cache
    rm -f laravel/bootstrap/cache/*.php                      # cached package lists from Laravel 5.6
    rm -rf node laravel/resources/js/config.js               # untracked websocket leftovers, if any
    mkdir -p laravel/storage/app/uploads
    [ -d laravel/public/files/user ] && cp -a laravel/public/files/user/. laravel/storage/app/uploads/
    dc exec app npm ci
    dc exec app npm run build
    dc exec app php artisan optimize:clear
    dc exec app php artisan migrate:status                   # every migration "Ran", nothing pending
    dc up -d --force-recreate nginx                          # new nginx config
    ```

    Use a recent copy of your production database on dev, so you test against real data (field guide, [restore drill](field-guide.md#45-backups-and-restore-drills)). Keep `MAIL_DRIVER=log` while you do, or dev will email real volunteers.

3. **Test everything that saves data:**

    - Register a new account with the invite code.
    - Take and release a shift with a volunteer account (not account #1, which is admin-only). Check the confirmation and admin emails appear (in the log, with `MAIL_DRIVER=log`).
    - Admin edits: a user profile, roles, approvals.
    - Create, edit and delete a department and a schedule. While editing a schedule, change the times: the preview grid should redraw.
    - Clone an event to a new date, check that the shift dates land on the right days, then delete the clone.
    - Run a CSV report and the printable department report.
    - Upload a PDF and a photo as a volunteer. Both should open from the profile. Try an `.html` or `.txt` file; it should be rejected.
    - As a different, non-admin volunteer, open someone else's `/upload/<id>/file`. It should be refused.
    - Log out, press the browser's Back button and reload. You should not still be logged in.
    - Request a password reset, use the link, then open the same link again. It should say the code is invalid.
    - Open an event page with the browser console open: no JavaScript errors, and the CSS/JS load from `/build/assets/`.
    - Open `/roster`: the public roster should list your events.

4. **Send one real email from dev.** The upgrade replaced the mail library (SwiftMailer → Symfony Mailer), and this is the only way to know your provider still works. Temporarily put your production `MAIL_*` values in dev's `.env`, run `dc exec app php artisan optimize:clear`, request a password reset to yourself, then put dev's values back.

5. **Commit, and note the exact commit you tested:**

    ```sh
    git status                    # clean, apart from untracked files like .env
    git rev-parse HEAD            # write this down: production will merge exactly this commit
    git push                      # to your own repository, if you have one
    ```

### On production, site still up

1. **Check the working copy is clean.** `git merge --ff-only` refuses if files were changed on the server:

    ```sh
    cd /srv/volunteers
    git status                    # clean, except untracked files like .env
    ```

2. **Quote `.env` values containing spaces.** Laravel 13 rejects them and the site won't start:

    ```sh
    grep -nE '^[A-Z_]+=[^"'"'"'#].*[[:space:]]' .env
    ```

    Wrap anything it prints in double quotes, for example `SITE_NAME="Example Volunteer Database"`.

3. **Check the settings whose defaults changed:**

    ```sh
    grep -E '^(APP_ENV|APP_DEBUG|BROADCAST_DRIVER|FORCE_HTTPS|SITE_URL|MAIL_DRIVER|MAIL_HOST|MAIL_PORT|MAIL_FROM_ADDRESS|ADMIN_ALERT_EMAIL|APP_TIMEZONE)=' .env
    ```

    - `APP_ENV=production` and `APP_DEBUG=false`. With debug on, error pages show secrets, and a mail failure crashes the page instead of showing a warning.
    - `MAIL_HOST`, `MAIL_FROM_ADDRESS`, `ADMIN_ALERT_EMAIL`: **set all three explicitly.** The built-in defaults are now neutral placeholders (`127.0.0.1`, `hello@example.com`, and no alert address), so if you relied on an old default, mail breaks or alerts quietly stop. Without `ADMIN_ALERT_EMAIL`, shift alerts are off and registration alerts go to user #1.
    - `MAIL_PORT`: the new mail library picks the encryption from the port. 465 means implicit TLS; 587 or 25 means STARTTLS when the server offers it. Whatever worked on dev in step 4 is right.
    - `FORCE_HTTPS`: if it's missing, it's `true`, which is right behind HTTPS. Set it to `false` only if the site is served over plain http.
    - `SITE_URL`: your public address with `https://` and no trailing slash. Email links are built from it.
    - `APP_TIMEZONE`: optional, default `America/Denver`. It controls "today" (the signup cutoff, upcoming and past events). The old code ignores the line, so it's safe to add now.
    - `BROADCAST_DRIVER`: **leave it as it is.** The new code never broadcasts, but the old code has no `null` broadcaster: if you set `null` and later roll back, every shift signup throws an error.

4. **Check the upload limit of any nginx in front of the containers.** Volunteers can upload files up to 9 MB, but nginx's default is 1 MB ("413 Request Entity Too Large"):

    ```sh
    sudo nginx -T 2>/dev/null | grep -n client_max_body_size
    ```

    If the site's `server` block doesn't set it, add `client_max_body_size 10M;`, then `sudo nginx -t && sudo systemctl reload nginx`. Safe to do now.

5. **Optional: the fresh-database caveat.** `grep -rn -- '->change()' laravel/database/migrations` prints about 26 lines from three old migrations. They already ran on your database, so the upgrade never runs them again. They'd only run when building a brand-new database, and Laravel 13 changed how `->change()` works, so test that on dev first if you ever need it.

6. **Pick a quiet time.** Expect 15–30 minutes of downtime, mostly the image build, `composer install` and `npm ci`.

---

## Step 1: Back up (site still up)

```sh
cd /srv/volunteers
alias dc='docker compose'
mkdir -p ~/backups

# Database, uploaded files and settings
dc exec -T db sh -c 'exec mariadb-dump --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > ~/backups/voldb-$(date +%F).sql
tail -n 1 ~/backups/voldb-$(date +%F).sql          # should end with "Dump completed"
tar czf ~/backups/files-$(date +%F).tar.gz -C laravel/public files
cp .env ~/backups/env-$(date +%F)
```

Even if you already have backups, run this part. The rollback depends on it:

```sh
# The exact commit production runs now
git rev-parse HEAD > ~/backups/pre-upgrade-commit.txt

# Keep the current PHP 7.4 image under a second name
dc images app                                      # the image name; normally <folder>-app, e.g. volunteers-app
docker tag volunteers-app volunteers-app:php74     # use the name it printed
```

**Optional, for a faster rollback:** save the current Laravel 5.6 `vendor` volume. Without it, a rollback re-downloads every old package, which works but needs the network.

```sh
docker volume ls | grep vendor                     # normally <folder>_vendor, e.g. volunteers_vendor
docker run --rm -v volunteers_vendor:/v -v ~/backups:/b alpine tar czf /b/vendor-php74.tgz -C /v .
```

Leave the old `laravel/public/css/main.css` and `laravel/public/js/bundle.js` where they are. They aren't in git, and the old code needs them if you roll back.

---

## Step 2: Cutover

Run these in order, in the live folder. The site is down from 2.1 until 2.6.

### 2.1 Close the site

```sh
dc stop nginx
```

### 2.2 Take a final database dump

Nothing can change now, so this dump is exact:

```sh
dc exec -T db sh -c 'exec mariadb-dump --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > ~/backups/voldb-cutover.sql
tail -n 1 ~/backups/voldb-cutover.sql              # should end with "Dump completed"
```

### 2.3 Bring in the tested code

Fetch from wherever dev got its code (your own repository, or this fork), then merge exactly the commit you wrote down:

```sh
git fetch <your-remote-or-the-fork-url> <branch>
git merge --ff-only <commit-you-tested>
```

If `--ff-only` refuses, production has a commit that dev doesn't. Don't force it: run `dc up -d nginx` to reopen, merge production's branch into dev's, test again, and come back another time.

Then clear out old leftovers:

```sh
rm -f laravel/bootstrap/cache/*.php                # cached package lists from Laravel 5.6
rm -rf node laravel/resources/js/config.js         # untracked websocket leftovers, if any
```

### 2.4 Copy certification uploads into the private folder

```sh
mkdir -p laravel/storage/app/uploads
[ -d laravel/public/files/user ] && cp -a laravel/public/files/user/. laravel/storage/app/uploads/
ls laravel/storage/app/uploads | wc -l             # same count as laravel/public/files/user
```

A copy, not a move, on purpose: the originals stay for a rollback, and nginx blocks them from the web. Delete them later (see "Afterwards").

### 2.5 Build the new image, install packages, build the frontend

```sh
# Build from the new Dockerfile (PHP 8.4, Node 24) and replace the app container
dc build app
dc up -d --force-recreate app

# Laravel 13 and its packages, exactly as locked (no test-only packages)
dc exec app composer install --no-dev --optimize-autoloader

# PHP must be able to write logs, cache, sessions and the new uploads folder
dc exec app chown -R www-data:www-data storage bootstrap/cache

# The CSS/JS, with Vite. Both must succeed: without public/build every page is a 500 error
dc exec app npm ci
dc exec app npm run build

# Clear every cache (config, routes, views, app cache)
dc exec app php artisan optimize:clear
```

### 2.6 Check, then open the site

```sh
dc exec app php artisan --version                  # Laravel Framework 13.x
dc exec app php -v | head -1                       # PHP 8.4.x
dc exec app php artisan migrate:status             # every migration "Ran", nothing pending. Do NOT run migrate
dc exec app php artisan route:list > /dev/null     # loads every controller; errors show here, not to visitors
ls laravel/public/build/manifest.json              # the frontend build exists
```

If `migrate:status` shows anything pending, `route:list` prints an error, or the manifest is missing, stop and roll back (below). The site is still closed, so nobody is affected.

```sh
# Recreate nginx so it loads the new config (private /files/user/, caching for /build/assets/)
dc up -d --force-recreate nginx
curl -sI http://127.0.0.1:8080 | head -1           # your NGINX_PORT; expect 200 (or a 302)
```

The site is back up on Laravel 13. If you keep a branch for what production runs, update it now (for example `git push origin HEAD:production`).

---

## Step 3: Check right away

- [ ] Log in as admin. Everyone was logged out once; that's expected.
- [ ] Open an event and its schedule. The page is styled and the time grid works.
- [ ] Take and release a slot with a **volunteer** account (account #1 is admin-only).
- [ ] **Send one real email**, for example a password reset to yourself, and check it arrives. Open the reset link a second time; it should say the code is invalid.
- [ ] Log out, press Back and reload. You should not be logged in.
- [ ] Run a CSV report. It should download.
- [ ] Uploads:
    - Open an uploaded file from the admin **Uploads** page. Its link is now `/upload/<id>/file`.
    - The old public path is closed. This should print `404`:

        ```sh
        f=$(ls laravel/public/files/user | head -1); [ -n "$f" ] && curl -s -o /dev/null -w '%{http_code}\n' "http://127.0.0.1:8080/files/user/$f"
        ```

    - A logged-out visitor is sent to the login page. This should print `302`:

        ```sh
        curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/upload/1/file
        ```

- [ ] Event images still show on the home page and event pages.
- [ ] With the browser console open on an event page: no JavaScript errors.
- [ ] Watch the log for the first hour (one file per day):

    ```sh
    tail -f laravel/storage/logs/laravel-$(date +%F).log
    ```

---

## Rollback

There are no database changes, so rolling back only switches the code, image and packages back. Everything saved since the upgrade (signups, users, uploads) is kept.

```sh
cd /srv/volunteers
alias dc='docker compose'

# Close the site
dc stop nginx

# Copy certification files uploaded since the upgrade to where the old code looks
# (-n never overwrites the originals)
mkdir -p laravel/public/files/user
cp -an laravel/storage/app/uploads/. laravel/public/files/user/

# Old code and old image
git checkout $(cat ~/backups/pre-upgrade-commit.txt)
docker tag volunteers-app:php74 volunteers-app     # the names from step 1
dc up -d --force-recreate app
rm -f laravel/bootstrap/cache/*.php
```

Then restore the old packages, using **one** of these:

```sh
# A) Re-download them (needs network)
dc exec app composer install
```

```sh
# B) Restore the vendor backup from step 1 (faster)
dc stop app
docker run --rm -v volunteers_vendor:/v -v ~/backups:/b alpine sh -c 'find /v -mindepth 1 -delete && tar xzf /b/vendor-php74.tgz -C /v'
dc up -d app
```

The old `main.css` and `bundle.js` are still in place, so the old frontend needs nothing. (If they were deleted, rebuild them in the old container, which still has Node 16: `dc exec app npm ci && dc exec app npm run build`.)

Clear the caches and reopen. Laravel 5.6 has no `optimize:clear`, so clear them one by one:

```sh
dc exec app php artisan view:clear
dc exec app php artisan config:clear
dc exec app php artisan cache:clear
dc exec app php artisan route:list > /dev/null
dc up -d --force-recreate nginx
```

Notes:

- `git checkout <commit>` leaves the repo in "detached HEAD". That's fine for running the old code. Before trying again, check out your branch again (for example `git checkout production`).
- Everyone is logged out again, because the cookie format changes back.
- Rolling back works best in the first day or two, but since the database never changed shape, it stays possible as long as you keep the `php74` image or the backups.

---

## Afterwards

**Right away:** add the private upload folder to your daily backup. For example, change `tar ... -C laravel/public files` to:

```sh
tar czf ~/backups/files-$(date +%F).tar.gz -C laravel public/files storage/app/uploads
```

The [field guide's backup section](field-guide.md#45-backups-and-restore-drills) lists everything worth backing up.

**After your next event runs fine,** remove what only the rollback needed:

```sh
rm -rf laravel/public/files/user                              # old public copies of certification files
rm -f laravel/public/css/main.css laravel/public/js/bundle.js # old webpack build
docker image rm volunteers-app:php74
rm -f ~/backups/vendor-php74.tgz ~/backups/pre-upgrade-commit.txt
```

Don't delete `laravel/public/files/event`: those are the event images.

**Don't run `db:seed` on an existing install.** Your roles already exist. It's harmless (it only adds missing roles), but not needed.

**A tip for later `.env` edits:** `.env` is mounted into the app container as a single file, and some editors (vim included) save by writing a new file, which the running container may not see. After editing `.env` outside a deploy, run `dc up -d --force-recreate app` rather than only `optimize:clear`.

From here on, every update follows the field guide's [deploy steps](field-guide.md#42-deploying-a-change), and its [maintenance schedule](field-guide.md#41-the-schedule) covers security updates and future upgrades.
