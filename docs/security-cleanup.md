# Post-upgrade fixes and security cleanup

These are the changes made after the Laravel 13 / PHP 8.4 upgrade on the `modernize` branch. They come as five commits (five patches). This file covers what each one touched and why, plus the steps to deploy them.

---

## Patch 1: Post-upgrade fixes

| File | Change | Why |
|---|---|---|
| `laravel/composer.json`, `laravel/composer.lock` | PHP requirement `^8.3` → `^8.4`; lock hash and platform entry updated to match | The locked Symfony 8 packages need PHP 8.4.1+, so `composer install` failed on 8.3 even though `composer.json` said 8.3 was fine. No package versions changed. |
| `laravel/app/Events/SlotChanged.php` | `User $volunteer = null` → `?User $volunteer = null` | Implicitly nullable parameters are deprecated in PHP 8.4. |
| `laravel/app/Http/Controllers/EventController.php` | Event cloning shifts dates by whole days (`diffInDays` / `addDays`) instead of seconds | Shifting by seconds put any date on the other side of a daylight saving change at 23:00 the day before, so it was saved one day early. Carbon 3 also returns a signed difference, so cloning to an earlier date now moves dates backward (before, it always moved them forward). |
| `.env.example` | Added `REGISTER_INVITE` and `FORCE_HTTPS` | Without `REGISTER_INVITE` nobody can register. `FORCE_HTTPS` is new and must be `false` on a dev copy served over plain http. |
| `README.md` | Upgrade items checked off; PHP 8.4 in the container table; new env vars documented; "Upgrading an existing install" section; phpredis note for websockets | The README still described PHP 7.4 / Laravel 5.6, and the vendor Docker volume needs a manual `composer install` after an upgrade. |

---

## Patch 2: Security fixes and dead-file cleanup

### 1. User uploads are now private

**Problem:** Uploaded certification files went into `public/files/user/`, so anyone could open them by URL. Filenames are just a timestamp plus the original name, so they're easy to guess. There was also no file-type check. Someone could upload an `.html` or `.svg` file containing a script, and it would run as a page on the site's own domain if an admin opened it.

**What changed:**

| File | Change |
|---|---|
| `laravel/app/Http/Requests/UploadRequest.php` | The file must be a PDF, JPG, PNG, GIF, WebP or HEIC, up to 9 MB. The type is checked from the file's contents, not its name. 9 MB stays under PHP's 10 MB `post_max_size`, so an oversized file gets a clear error instead of an empty form. |
| `laravel/app/Http/Controllers/ProfileController.php` | New uploads are saved to `storage/app/uploads/`, which is outside `public/` and not reachable by URL. The saved extension comes from the detected file type, not from the uploaded name. A new `uploadFile()` action serves a file only to its owner or an admin. Images and PDFs open in the browser; anything else is forced to download, with `X-Content-Type-Options: nosniff`. |
| `laravel/app/Models/UserUpload.php` | Added `storageDirectory()`, `legacyDirectory()` and `path()`. `path()` looks in the new private folder first, then in the old `public/files/user/` folder, so existing uploads keep working before you move them. |
| `laravel/app/Http/routes.php` | New route `GET /upload/{upload}/file`. |
| `resources/views/pages/admin/user-profile.blade.php`, `admin/edit-user-profile.blade.php`, `admin/upload-list.blade.php`, `profile/view.blade.php` | Upload links point to `/upload/{id}/file` instead of `/files/user/...` and open in a new tab. |
| `resources/views/pages/profile/upload.blade.php` | Lists the accepted file types and size limit; fixed the "reviwed by administrator" typo. |
| `docker/nginx/default.conf`, `docker/nginx/production.conf.template` | `/files/user/` returns 404, so old files can't be reached directly even before they're moved. |

### 2. Login and logout now handle the session properly

**Problem:** Login kept the same session ID it had before you logged in, which allows session fixation. Logout only emptied the session; it didn't log out through Laravel's auth guard, end the session or issue a new CSRF token.

**What changed (`laravel/app/Http/Controllers/UserController.php`):**
- After a successful login: `$request->session()->regenerate()`.
- On logout: `Auth::logout()`, `session()->invalidate()` and `session()->regenerateToken()`, then the "logged out" message.

### 3. Password reset links are single-use

**Problem:** The reset token was never cleared, so a reset link kept working for its full 24 hours, even after the password had been changed.

**What changed (`UserController::changePassword`):** After the password is saved, `reset_token` is set to an empty string. It isn't set to `null` because the column is `NOT NULL`, and an empty token can never match the `/forgot/{token}` route. `reset_time` is kept, so the once-a-day reset limit still works.

### 4. Dead files removed

| File | Why it was dead |
|---|---|
| `laravel/config/compile.php` | Config for `artisan optimize` class compiling, which was removed in Laravel 5.5. |
| `laravel/bootstrap/autoload.php` (the `compiled.php` block) | Loaded the file that feature produced. Nothing creates it any more. Worse, a stale copy left over from an old install would load Laravel 5-era classes and crash the app. |
| `laravel/gulpfile.js` | Old gulp build. The real build is `npm run build` → `webpack.config.js`, and gulp isn't installed. |
| `laravel/webpack-config.js` | An old webpack 1 config that only `gulpfile.js` used. |
| `laravel/phpspec.yml` | Config for phpspec, which isn't installed. |
| `laravel/server.php` | The router for `php artisan serve` from Laravel 5. Laravel 13 ships its own, and the Docker setup uses nginx anyway. |

---

## Deploying patch 2

Run these from the project folder on each server (dev first):

1. **Apply and restart nginx** so the new `/files/user/` block takes effect:
   ```sh
   git am security-cleanup.patch
   docker compose restart nginx
   ```
   On production, also regenerate the HTTPS config from the updated template first (`docker/nginx/production.conf` is generated and isn't in git):
   ```sh
   ./scripts/ssl-setup.sh configure
   docker compose -f docker-compose.yml -f docker-compose.production.yml restart nginx
   ```

2. **Move existing uploads into the private folder.** Everything keeps working without this step, because `path()` falls back to the old folder, but the files should live outside `public/`:
   ```sh
   mkdir -p laravel/storage/app/uploads
   mv laravel/public/files/user/* laravel/storage/app/uploads/
   ```

3. **Clear caches:**
   ```sh
   docker compose exec app php artisan optimize:clear
   ```

Everyone will be logged out once (the Laravel 13 upgrade already causes this).

## How to test

- Upload a PDF and a photo from a volunteer account. Both should appear on your profile and open when clicked.
- Try uploading an `.html` or `.txt` file. It should be rejected with a validation error.
- Open a `/files/user/<filename>` URL directly. It should return 404.
- As a different, non-admin volunteer, open someone else's `/upload/{id}/file`. It should return 403. As an admin, it should open.
- Log in, log out, then press the browser's Back button and reload. You should not be logged in.
- Request a password reset, use the link to change the password, then open the same link again. It should say the code is invalid.

## Patch 3: Websockets removed

**Why:** The live-update feature (shift changes appearing on other people's screens without a refresh) was never running on this install. It needed a Redis server, the `phpredis` extension, port 6001 and a separate Node process, and the Docker setup has none of these. What was left was a 2015-era socket.io server nobody had run against the new Laravel, plus code paths that could only cause trouble. For example, if `BROADCAST_DRIVER` was ever missing from `.env`, Laravel would fall back to Pusher (not installed), and taking a shift would throw an error. Removing it means less old code to patch and one fewer thing that can break. Git history keeps all of it, and Laravel Reverb is the modern option if live updates are ever wanted.

| File | Change | Why |
|---|---|---|
| `node/` (whole folder) | Deleted | The websocket server: socket.io 1.3 and ioredis 1.x from 2015, never wired into Docker. |
| `laravel/resources/js/websockets.js`, `laravel/resources/js/config.example.js` | Deleted | The browser-side socket.io client and its config. That config file had no other use. |
| `laravel/resources/app.js`, `laravel/resources/app_nosockets.js` | The websocket entry was deleted; `app_nosockets.js` was renamed to `app.js` | Only one build entry is needed now. The contents are unchanged (CSS plus the normal JS). |
| `laravel/webpack.config.js` | Removed the `WEBSOCKETS_ENABLED` switch and the `dotenv` loading | That switch was the only reason webpack read `.env`. It always builds `resources/app.js` now. |
| `laravel/package.json`, `laravel/package-lock.json` | Removed `socket.io-client` and `dotenv` | 23 packages fewer in `node_modules`. Nothing else was upgraded; the lock file was edited with `npm uninstall --package-lock-only`. |
| `laravel/app/Events/EventChanged.php` | Deleted, along with its 8 `event(...)` calls and 4 imports in the Department, Event, Schedule and Shift controllers | It had no listeners; its only job was to push updates to websockets. |
| `laravel/app/Events/SlotChanged.php` | No longer `implements ShouldBroadcast`; removed `broadcastOn()` and `broadcastAs()` | The shift emails still work, because they're normal listeners on this event. It just isn't sent to a broadcaster any more. |
| `laravel/app/Events/FileChanged.php`, `FileUploaded.php`, `ForgotPassword.php` | Removed the unused `ShouldBroadcast` import | Leftover import; these never broadcast. |
| `laravel/config/broadcasting.php`, `.env.example` | Default driver `pusher` → `null`; added a `null` connection; example uses `BROADCAST_DRIVER=null` | Nothing broadcasts now, but if something ever does, a missing setting won't point at a package that isn't installed. |
| `laravel/resources/views/pages/about.blade.php` | Removed the "Websockets" section | It told visitors shift changes appear live, which wasn't true. |
| `README.md`, `docs/production-setup.md` | Removed the "Websockets (Optional)" section and the `cp resources/js/config.example.js ...` setup step | That file no longer exists. |
| `.gitignore` | Removed the `config.js` entry | It only covered the websocket config files. |

**Checked:** All the JavaScript still compiles with webpack. A full build here failed on the Sass step, but the unchanged code fails the same way, because this sandbox has Node 22 instead of your Node 16. It's worth running `npm run build` on dev to confirm.

## Deploying patch 3

```sh
git am websockets-removal.patch

# Remove leftover untracked files from the old setup, if they exist
rm -rf node
rm -f laravel/resources/js/config.js

# Reinstall frontend packages (drops socket.io) and rebuild the assets
docker compose exec app npm ci
docker compose exec app npm run build
```

Optionally, set `BROADCAST_DRIVER=null` in `.env`. Nothing uses broadcasting any more, so the current value doesn't matter.

Test: open an event page and check that the browser console shows no errors. Take and release a shift, and check that the confirmation and admin emails still go out. Create, edit and delete a department and a schedule.

## Patch 4: Role seeder fixed

**Problem:** `php artisan db:seed` crashed on the first role, because `database/seeds/RoleSeeder.php` used the `factory()` helper, which was removed in Laravel 8. On a brand-new, empty database that means no roles get created. Registration then fails silently: the first account doesn't become admin, and new users get no role. Existing databases (production, dev, restores from a backup) already have their roles and were never affected.

**What changed (`laravel/database/seeds/RoleSeeder.php`):** each built-in role is created with `Role::firstOrCreate()`, which only adds roles that are missing. The seeder is now safe to run on any database, as often as you like, including production:

```sh
docker compose exec app php artisan db:seed --force     # --force is required when APP_ENV=production
```

The other seeders (`EventSeeder`, `UserSeeder`, `ExampleSeeder`) still use `factory()`. They only generate sample data and aren't run by `db:seed`.

## Patch 5: Ready for new installs and sharing

**Why:** A brand-new install had a few traps, and some defaults belonged to this site specifically. If someone else installed the fork without setting everything, their volunteers' details would have been emailed to Anime in the Park, and their mail would have claimed to come from Wetfish.

| File | Change | Why |
|---|---|---|
| `.env.example` | `FORCE_HTTPS=false`; new `APP_TIMEZONE`, `APP_DEBUG` and a commented mail block (`MAIL_HOST` … `ADMIN_ALERT_EMAIL`); example site name is now Anime in the Park's instead of Denver Burners | `FORCE_HTTPS=true` broke every plain-http install (forms and redirects pointed at `https://localhost`). The mail settings weren't documented anywhere. |
| `laravel/config/mail.php` | Defaults: `MAIL_HOST` → `127.0.0.1` (was `smtp.sendgrid.net`), `MAIL_FROM_ADDRESS` → `hello@example.com` (was `noreply@volunteer.wetfish.net`), `ADMIN_ALERT_EMAIL` → unset (was `info@animeinthepark.com`) | Another install should never send mail as, or to, this site. With no alert address, the app already skips shift alerts and sends registration alerts to user #1. |
| `laravel/config/app.php` | `'timezone' => env('APP_TIMEZONE', 'America/Denver')` | The time zone can be set per install; this site's default is unchanged. |
| `laravel/resources/views/pages/admin/report-list.blade.php`, `pages/slot/view.blade.php` | Placeholder email `rachel@apogaea.com` → `volunteer@example.com` | A real person's address shouldn't appear as example text. |
| `README.md` | Explains that this is Anime in the Park's fork; clone URL points here; setup covers the invite code, seeding before the first registration and `npm ci`; configuration table lists every setting; new "Using this for your own organization" section listing each branded file | So someone else can set it up and rebrand it without reading the code. |
| `docs/production-setup.md` | Clones this fork; lists the settings to set; turns on `FORCE_HTTPS` with HTTPS; seeds with `--force` | Matches the new `.env.example` and the production setting. |

**Before deploying to an existing server,** make sure `.env` sets `MAIL_HOST`, `MAIL_FROM_ADDRESS` and `ADMIN_ALERT_EMAIL` explicitly. If one is missing, the server was relying on the old default, so add it with the old value. Otherwise mail breaks or alerts quietly stop.

## Patch 6: Frontend build moved to Vite

**Why:** The CSS/JS were built with webpack 5.1 on Node 16, which stopped getting security fixes in September 2023. Several of the build packages were from 2017–2020 (`babel-core` 6, `ejs-loader`), and `npm audit` listed a long tail of findings. The build now uses Vite 8 on Node 24 LTS (supported until April 2028), and `npm audit` reports 0 vulnerabilities. The lock file went from 881 packages to 66. Visitors see the same pages. The only visible difference is that browsers now always fetch the new CSS/JS after a deploy, instead of sometimes keeping a stale cached copy.

| File | Change | Why |
|---|---|---|
| `Dockerfile` | Node 16 (bullseye) → Node 24 (trixie, the same Debian as `php:8.4-fpm`); copies only `node` and `npm` instead of all of the Node image's `/usr/local`; installs `libstdc++6`, which `node` needs | Node 16 is end-of-life, and Vite 8 needs Node 20.19+. Matching the Debian release keeps the copied binary's libraries compatible. |
| `laravel/webpack.config.js`, `laravel/webpack.dev.config.js` | Deleted; replaced by `laravel/vite.config.js` | Vite with Laravel's own plugin (`laravel-vite-plugin`). Builds `resources/css/main.scss` and `resources/app.js`. |
| `laravel/package.json`, `laravel/package-lock.json` | Now only `vite`, `laravel-vite-plugin`, `sass` and `lodash-es`; `"type": "module"`. `npm run build` = `vite build`; `npm run dev` = rebuild on every save, with source maps | Removed babel, webpack, the loaders, `ejs-loader`, `bootstrap-sass` (never imported; Bootstrap comes from `public/css/bootstrap.min.css`), `ajv`, `estraverse`, `path` and `wetfish-basic` (see below). |
| `laravel/resources/views/app.blade.php` | `<link href="/css/main.css">` and `<script src="/js/bundle.js">` → `@vite([...])` | Vite writes hashed file names (for example `public/build/assets/app-DVY7eIbL.js`) and a `manifest.json`. `@vite` reads the manifest, so a new build always gets a new URL. The script is now `type="module"`, which runs after the page is parsed, before the "ready" event the scripts wait for. |
| `laravel/resources/app.js`, `resources/js/**/*.js` | `require(...)` / `module.exports` → `import` / `export`. The preview template is imported as text and compiled with lodash's `template()`, which is what `ejs-loader` did | Vite only bundles ES modules from the app's own code. There are no other code changes. |
| `laravel/resources/js/vendor/wetfish-basic.js` | New: the `$` library (Wetfish Basic 0.7.11, MIT), copied from npm with `public`/`private` renamed to `basic`/`internal` | The published file can't be bundled as an ES module: `public` and `private` are reserved words there. The package was last released in 2022. The header lists every change; the only behaviour fix is that `toggle()` no longer calls a global `$` that only existed in the browser-script build. |
| `laravel/resources/templates/grid_times.html.tpl` | Deleted | Unused (its whole content was `hi?`). |
| `laravel/resources/css/main.scss` | `@import` → `@use` | `@import` is deprecated and will be removed in Dart Sass 3. The compiled CSS is byte-for-byte the same (checked). |
| `docker/nginx/default.conf`, `docker/nginx/production.conf.template` | `/build/assets/` is cached for a year (`immutable`) | Safe because every changed file gets a new name. |
| `laravel/.gitignore`, `laravel/public/js/bundle.js.LICENSE.txt` | Ignore `public/build` and `public/hot`; deleted the stray webpack licence file | Built files stay out of git, as before. |
| `README.md`, `docs/production-setup.md` | Node 24; `npm ci` instead of `npm install` | `npm ci` installs exactly what's in the lock file. |

**Checked:** `npm ci && npm run build` succeeds with no warnings. The built JavaScript was run in a simulated browser: the menu, upload-status presets and the schedule preview grid (template, slot times, hour labels) work, with no errors. Laravel 13's `@vite` was rendered against the real manifest and produces the right `<link>` and `<script type="module">` tags. Not checked here: building the Docker image (Docker Hub isn't reachable from where this was written). `dc build app` prints the Node and npm versions at the end; if `node` fails to start there, that's the step to look at.

**If the site shows "Vite manifest not found":** the build hasn't run on that server. Run `npm ci && npm run build` in the app container. This replaces the old "page has no styling" symptom, but it shows a 500 error instead of an unstyled page.

**Don't run `npx vite` (the dev server) on the server.** It writes `public/hot`, which makes every page load its CSS/JS from `localhost:5173`. If that happens, `rm laravel/public/hot`. Use `npm run dev` (watch mode) for live rebuilding instead.

## Deploying patch 6

On dev:

```sh
git am vite.patch

dc build app && dc up -d --force-recreate app     # Node 24 (Dockerfile changed)
dc exec app node --version                        # v24.x

dc exec app npm ci                                 # replaces webpack's packages in the node_modules volume
dc exec app npm run build                          # writes public/build/

# Old webpack output (untracked and ignored by git, so it won't go away on its own)
rm -f laravel/public/css/main.css laravel/public/js/bundle.js

dc exec app php artisan optimize:clear            # cached Blade views still point to /js/bundle.js
dc up -d --force-recreate nginx                   # new cache rule in default.conf
```

To production: it's a Dockerfile + frontend + nginx change, so it uses the full deploy (field guide 4.2): build the image, then the same `npm ci`, `npm run build` and `rm` of the old files before reopening. Run `npm run build` **before** reopening the site: without `public/build/manifest.json`, every page returns a 500 error.

**Rollback:** check out the previous commit, rebuild the image (Node 16 again), `npm ci`, `npm run build`, `optimize:clear`. Nothing in the database changes.

**Click-through on dev:** every page should be styled. On a page with the time grid, hover the hours (highlight) and use the day and department filters. Edit a schedule and change the times (the preview grid should redraw). On the admin pages, change an upload or volunteer status (save/cancel buttons appear). Use the reports page options and the volunteer search. On a narrow window, open the hamburger menu. Submit a form twice quickly (the second click should do nothing). In the browser console there should be no errors, and the CSS/JS should load from `/build/assets/`.

## Patch 8: Configurable name label and event word

**Why:** The app came from a Burning Man–style event, so volunteers saw "Burner Name", "Playa Name", "Users name on the Playa" and "See you at the burn!", spelled several different ways. Our volunteers don't know those terms. Both words are now `.env` settings. Installs that don't set them keep the original wording.

| File | Change | Why |
|---|---|---|
| `laravel/config/app.php`, `.env.example` | New `display_name_label` (`DISPLAY_NAME_LABEL`, default "Burner Name"; example "Display Name") and `event_noun` (`EVENT_NOUN`, default "burn"; example "convention") | One place to set each word. Read through `config()`, so they survive `config:cache`. |
| Profile, admin user list/profile/edit, approvals table, printable department report, slot page (label and volunteer-search column), volunteer-details email | Label reads `config('app.display_name_label')` | Same word, same capitalization everywhere. The admin edit form's placeholder "Users name on the Playa" is now "Name they want to go by". |
| `laravel/app/Http/Controllers/ReportController.php` | The three CSV headers ("Playa Name"/"Playa name") read the setting. The department report's name column now falls back to the username, like the other reports | The department report showed a blank when a volunteer hadn't set a name. |
| `laravel/resources/views/pages/slot/view.blade.php` | "By releasing …" uses `Helpers::displayName()` | Same blank-name bug. |
| `laravel/app/Http/Controllers/SlotController.php` | "See you at the burn!" → "See you at the " + `EVENT_NOUN` + "!" | Shown when online signup has closed. |
| `laravel/tests/Feature/DisplayNameLabelTest.php` | New: the profile page shows the configured label, and an empty name falls back to the username | Built without `factory()`, so it runs on Laravel 13. |
| `README.md`, `docs/field-guide.md`, `docs/production-setup.md` | Document both settings; the README's "Using this for your own organization" now has a table of every wording setting | So the next install can set them without reading the code. |

**Not renamed:** the internal name `burner_name` (database column, model attribute, form field, CSV key, API response key, email variable, JavaScript template token). Renaming it would need a migration and would break the API for no visible gain. Comments in `Helpers.php` and `APIController.php` now say it holds the display name.

**Not changed:** "Camp" wording (profile fields, "Most popular camps", the "Camp Name" CSV column) is also burner vocabulary. The README lists where it lives. It could get a setting the same way later.

## Deploying patch 8

It's a small view, controller and docs change: no Dockerfile, lock file, migration or frontend change.

On dev:

```sh
git am display-name-label.patch
```

Add to `.env` (quote the label, it has a space):

```
DISPLAY_NAME_LABEL="Display Name"
EVENT_NOUN=convention
```

Then:

```sh
dc exec app php artisan optimize:clear
```

**Click-through on dev:** your profile, profile edit, a slot page (as an admin: the release text and the volunteer search column), the admin user list, a user profile and its edit page, the Approvals page, the printable department report and each CSV report header. All should say "Display Name". As a volunteer, try to take a shift dated today or tomorrow to see "See you at the convention!". Check that `/v1/profile` still returns `burner_name`.

To production: back up, then field guide 4.2 steps 1, 3, 5 and 6. Add the two lines to production's `.env` before step 5, or production will show "Burner Name" and "burn".

**Rollback:** check out the previous commit and run `optimize:clear`. The extra `.env` lines are harmless with the old code.

## Not changed (worth doing later)

- `/logout` is a GET request, so any page could log a user out with an image tag. Making it a POST form is a small template change.
- Event images (`public/files/event/`) are meant to be public, so they stay where they are. The image upload still has no file-type check; add an `image|max:` rule in `EventRequest` (only admins can create events).
- The broken factories, seeders and `phpunit.xml`, from the review.
- `npm audit` is clean now, so it's worth adding to the monthly `composer audit` routine.
