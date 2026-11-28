# Post-upgrade fixes and security cleanup

These are the changes made after the Laravel 13 / PHP 8.4 upgrade on the `modernize` branch. They come as two commits (two patches). This file covers what each one touched and why, plus the steps to deploy them.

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

## Not changed (worth doing later)

- `/logout` is a GET request, so any page could log a user out with an image tag. Making it a POST form is a small template change.
- Event images (`public/files/event/`) are meant to be public, so they stay where they are. The image upload still has no file-type check; add an `image|max:` rule in `EventRequest` (only admins can create events).
- The Node 16 / Dockerfile modernization, and the broken factories, seeders and `phpunit.xml`, from the review.
