# One-tap account setup

Optional, and off by default. It lets you email each accepted volunteer their own button. They check their name and phone, add an emergency contact and birthday if they like, tap **Finish**, and are logged in: no invite code, username or password to think up.

The portal makes the personal links. Something else has to ask for them and send the emails. Anime in the Park uses n8n and Listmonk, but any tool that can make a web request will do.

`dc` below means `docker compose`, as in the [field guide](field-guide.md).

## Before you start

- The site can send email. Test it with a password reset to yourself.
- `SITE_URL` in `.env` is the public address, with no trailing slash. The links are built from it.
- The site uses HTTPS. The key and the links are secrets.

## Turn it on

1. Make a key:

   ```sh
   openssl rand -hex 32
   ```

2. Put it in `.env`. It has to be at least 32 characters, or the portal ignores it.

   ```
   INVITE_API_KEY=<the key>
   ```

3. Apply it. A new install has already run `migrate` in the Quick Start, and running it again is harmless.

   ```sh
   dc up -d --force-recreate app
   dc exec app php artisan migrate        # add --force on a live site
   dc exec app php artisan optimize:clear
   ```

4. Log in as an admin and open **Settings**:
   - Turn on **Email login links**. Without it, the setup page also asks for a password.
   - Turn on **One-tap account setup**. If it says "Not ready yet", check the key.

## Check that it works

Ask for a link for an email address of yours that has no account:

```sh
curl -X POST https://volunteers.example.org/api/v1/invites \
  -H "Authorization: Bearer <the key>" \
  -H "Content-Type: application/json" \
  -d '{"email": "you@example.org", "full_name": "Test Person", "display_name": "Test", "phone": "555-0100"}'
```

Open the `link` it returns, and tap **Finish**. You should land on the current or next event. Delete the test account from the Users page afterwards.

## The request

`POST /api/v1/invites`, with the key in the `Authorization: Bearer` header and a JSON body.

| Field | Required | Notes |
|---|---|---|
| `email` | Yes | How they log in. They can't change it on the setup page |
| `full_name` | Yes | Not shown to other volunteers |
| `display_name` | No | Shown on the schedule. If it's blank, the page starts with their first name |
| `phone` | No | |

| Answer | Meaning |
|---|---|
| `201` `{"status": "invited", "link": "...", "expires_at": "..."}` | A new personal link |
| `200` `{"status": "existing", "link": "..."}` | They already have an account. The link is the normal login page |
| `401` | Wrong or missing key |
| `404` | The setting is off |
| `422` | A detail is missing or invalid. `message` says which |
| `429` | More than 120 requests in a minute (or too many wrong keys) |
| `503` | The portal couldn't save it. Try again |

## Sending the emails

- Give each person their own `link`. Never put one link in an email to everyone.
- Leave out anyone you didn't get a link for, so nobody gets a dead button.
- Turn off click tracking for the button.
- Asking again for the same person replaces their link, and the old one stops working. Don't ask again just to send an ordinary announcement.

## See who's been invited

Admins have an **Invites** page (Admin menu). It lists who is waiting, whose link expired, and who has set up their account. **Cancel link** stops a link right away, along with any older ones for the same person, for example when you change your mind about a volunteer. To invite them again, ask for a new link.

## How it behaves

- Links work once, for 30 days. Opening one doesn't use it up, only **Finish** does. An expired link offers to email a new one, always to the invited address.
- Clearing `REGISTER_INVITE` closes the register page, but **not** this. Turn the setting off to stop setup links too.
- New accounts get the volunteer role, the welcome email, and the usual alert to `ADMIN_ALERT_EMAIL`.
- Usernames are made from the display name, with a number if it's taken. Names without Latin letters become `volunteer1`, `volunteer2` and so on.
- Emoji are removed from names, because the database can't store them.
- The helper text under phone, emergency contact and birthday is in `laravel/resources/views/pages/profile/partials/contact-fields.blade.php`. The setup page and the Additional Profile Information page share it.
- Unused invites are deleted 30 days after they expire. Names and phone numbers are cleared from an invite once it's used or replaced.
- Web server access logs record the addresses people open, including unused setup links. Treat those logs as private.

To change the key, replace it in `.env` and repeat step 3. The old key stops working, and links already sent keep working.

To turn it all off, use the setting. Accounts already made aren't affected.
