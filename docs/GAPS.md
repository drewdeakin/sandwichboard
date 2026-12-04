# Gaps work

Applied by `php bin/update.php` (see `docs/UPDATING.md`): `sql/migrations/0002-all-gaps.sql` (adds `user.user_notify_email`). Everything works without it; the member switch just stays hidden.

## Fixed
- **Photo credits** follow the member: a member's photo is credited by their current username, "Former member" if the account is deleted. Admin-added photos keep the typed credit. The gallery editor ignores credit edits on member photos.
- **Deleting a place** now also removes its reviews, tips and photos and takes back the points they earned.
- **Login** gives the same message (and takes the same time) for an unknown email and a wrong password, so it can't be used to check who has an account.
- **Logout**: a link from another site no longer logs you out immediately; it shows a "Log out?" button. Links on this site work as before. There is also `POST /logout`.
- **Changing your password** signs out every other device. (`user_key` itself is left alone: it's the member's permanent id, also used as their Recombee id, and on its own it can't sign anyone in; the per-login session key is the real secret.)

## Email (Postmark)
- **To you** when something is waiting: a new review or tip, photo, forum thread or reply (or a post held by reports). One short email with what's waiting and links to the right admin page, at most 30 an hour. Needs `"notifications": { "admin_email": "you@sandwichboard.co.nz" }` in `config.json`; without it nothing is sent.
- **To members** when their review, tip, photo, forum thread or reply is approved (only when it newly becomes published, so no repeats). On by default; each member can switch it off under Account > Email. `"notifications": { "members": false }` switches it off for everyone.
- A failed email never affects the person using the site.

## Database checks (modules)
- Each feature is registered with `schema_register()` (the checking code is `lib/schema.php`; each module registers its own features) and lists the tables and columns it needs and the SQL file that creates them (invites and waitlist, points, badges and draw, member photos, forum, email preferences, rate limiting). Add a feature there and the checks, the pages and Setup pick it up.
- Before a feature's pages run, the module checks the database. If it isn't ready, visitors see "This part of the site isn't available yet" (HTTP 503) and admins see the same with a link to **Manage > Setup**. Nothing errors and nothing half-saves.
- **Manage > Setup** (`/admin/setup/`) is the one place that names the missing tables or columns and the SQL file to run, and its dashboard tile counts features that need attention. Once the SQL has been run the feature switches itself on; there's nothing to configure.
- A "ready" result is remembered for the visitor's session (10 minutes), so the check costs nothing on later pages; "not ready" is never remembered.
- Error messages and comments no longer name SQL files.
