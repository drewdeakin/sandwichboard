# Updating a site

Database changes are numbered SQL files in `sql/migrations/`. A script applies the ones that haven't run yet, with the site closed to visitors, and leaves it closed so an admin can test before it opens.

## The steps (on the server, in the site's folder)

```
php bin/update.php close     # 1. visitors now see "Back soon"; admins can still sign in
git pull                     # 2. you do this part
php bin/update.php           # 3. backup, apply pending updates, stay closed
```

4. Sign in as an admin. A yellow bar says the site is closed. Check **Manage > Setup** (everything should say Ready) and click through the site.
5. Open it: the **Open the site to visitors** button on Manage > Setup, or `php bin/update.php open`.

Step 1 is optional but sensible: it stops visitors meeting new code on the old database. If you skip it, step 3 still closes the site before it changes anything.

`php bin/update.php status` shows whether maintenance is on and which updates are waiting. If none are waiting, `php bin/update.php` changes nothing.

## What step 3 does

1. Lists the pending files and closes the site.
2. Backs up the database with `mysqldump` into `backups/` (gitignored). If `mysqldump` isn't available it stops before changing anything and says so. Take a backup in cPanel, then run `php bin/update.php --skip-backup`.
3. Applies each pending file in order and records it in the `migration` table.
4. Stops at the first error, leaves the site closed and says which file and statement failed.

## Which files a site runs

File names are `NNNN-<scope>-<what>.sql`. `all` runs on every site; anything else runs only if that name is in the site's `site.modules`. So `0004-gaynz-events.sql` runs on GayNZ and not on Sandwichboard.

| File | Scope | What it does |
|---|---|---|
| `0001-all-security-hardening.sql` | all | `rate_hit` table for rate limits |
| `0002-all-gaps.sql` | all | `user.user_notify_email` |
| `0003-all-forum.sql` | all | forum tables and a General board |
| `0004-gaynz-events.sql` | gaynz | `event` table |
| `0005-sandwichboard-forum-boards.sql` | sandwichboard | two extra forum boards |

The older `sql/part-*.sql` files were run by hand and aren't part of this.

## Writing a migration

- Add `sql/migrations/NNNN-<scope>-<what>.sql` with the next number. Never edit a file that has been applied somewhere; add a new one.
- Make it safe to run twice. MySQL can't undo table changes, so a file that fails halfway keeps its earlier statements. Use `CREATE TABLE IF NOT EXISTS` and `INSERT IGNORE`. The script treats "table, column or index already exists" as already done and carries on, so a plain `ALTER TABLE ... ADD COLUMN` is fine.
- Register the feature with `schema_register()` as usual, pointing `sql` at the new file, so Manage > Setup can report on it.

## Already-live sites

The first run on Sandwichboard will apply all of `0001` to `0005`. They're written to be harmless where the tables already exist, but two things happen once: `0003` adds a "General" forum board if there isn't one, and `0005` sets the General board's description to "Anything food and eating-out related." and adds two boards.

## Not covered

- The script doesn't run `git pull`, and it doesn't undo anything. The backup is the way back.
- Maintenance mode is a file at `cache/maintenance.json`. If you ever get locked out, delete it.
- Nothing here has been run against MySQL or on your host yet.
