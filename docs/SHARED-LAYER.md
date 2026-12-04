# The shared layer

One codebase runs more than one site (Sandwichboard.co.nz now, GayNZ.com next). The rule that keeps that workable:

> **The core and the shared files know nothing about any one site. Anything specific to a site lives in that site's module.**

If a site needs the core to behave differently, add a small hook the core calls when it exists (`function_exists`) or a registry a module adds to. Never add a switch that names a site.

## Where things live

| Place | What it holds | Loaded |
|---|---|---|
| `public/index.php`, `core/*.php` | Routing, login, account, admin sections (region, city, category, FAQ, help) | always |
| `lib/security.php` | Visitor IP, CSRF, rate limits, safe cookies | always |
| `lib/site.php` | Settings (`reg_setting`), site name and address, `mail_send`, the signed-in account, `admin_guard`, `site_feature`, `site_twig` | always |
| `lib/schema.php` | Database checks, the feature registry, Manage > Setup | always |
| `lib/notify.php` | Email to staff and members, the Account > Email setting | always |
| `modules/members.php` | Usernames (shared) | when a module needs it |
| `modules/forum.php` | The forum (shared) | `forum` in `site.modules`, or required by a site module |
| `modules/sandwichboard.php` + `modules/sandwichboard/` | Places, menus, reviews, photos, points, invites: Sandwichboard only | `sandwichboard` in `site.modules` |
| `templates/<module>/` | That module's pages | |

Every `lib/` and shared module file does `require_once` for what it uses, so load order never matters and a module can be listed in `site.modules` or required by another module without loading twice.

## What a module can register

- `schema_register( 'key', [ 'label', 'sql', 'needs' => [ table => [ columns ] ] ] )`: shows on Manage > Setup, and `schema_guard( '/path.*', 'key', $admin )` shows "not available yet" until the tables exist.
- `notify_waiting_source( 'label', table, status_column, '/admin/path/' )`: counted in the "something is waiting" email to staff.
- `site_feature( 'name' )`: sets a flag the shared templates read (`features.usernames`, `features.notifications`, `features.invites`, `features.points`, `features.reviews`). The account and sign-up pages only show what the site has.
- `site_twig( 'name', fn )`: gives a real job to a template function the shared templates call but only some sites have (`current_username`, `invite_panel`, `points_panel`...). Until a module does, the function returns nothing, so the page still draws.
- `$manage['key'] = [ label, href, icon, count, stat ]`: a dashboard tile. Manage > Setup is always last.
- `$sitemap['key'] = [ title, url, priority, freq ]`.
- `site_nav_add( 'Events', '/events/' )`: a link in the header (Home is always first). The forum module adds its own.
- `site_search_set( '/events/', 'Search events...' )`: where the header search box goes and its placeholder. A site that sets none has no box.
- The header brand is `site.domain` from config if set, otherwise the site's address without `https://`, otherwise its name (`site_brand()`).
- A page template can set `meta` (`{% set meta = { 'title': ..., 'description': ..., 'robots': 'noindex' } %}`) and `base.twig` writes the title, description and robots tags; without it the title is `site.title`.
- `$router->before( 'GET|POST', '/admin/thing.*', 'admin_guard' )`: staff only.

## Turning a module on for a site

`config.json`:

```json
"site": { "name": "GayNZ", "url": "https://gaynz.com", "modules": [ "forum", "gaynz" ] }
```

## What changed when this layer was pulled out

- Moved, unchanged: `reg_setting`, `site_base_url`, `site_display_name`, `password_min_length`, `mail_send`, `admin_pager`, `review_account`, `review_csrf`, `review_csrf_ok` (now `lib/site.php`); the database-check code (now `lib/schema.php`); the email functions and the Account > Email setting (now `lib/notify.php`); usernames (now `modules/members.php`); the forum (now `modules/forum.php`).
- `modules/sandwichboard/schema.php` and `modules/sandwichboard/notify.php` keep only Sandwichboard's own features and senders.
- `templates/sandwichboard/unavailable.twig` is now `templates/unavailable.twig`.
- Sign-up on the core `/register/` route now matches Sandwichboard's: password minimum from `registration.password_min` (default 8), at most 72 characters, a username when the site has usernames, 20 attempts per address per hour, and the sign-up is written to the account log. It always sends the CSRF token.
- The core module loader uses `require_once`.
- `sql/migrations/0003-all-forum.sql` now seeds one neutral board. Sandwichboard's other two are in `sql/migrations/0005-sandwichboard-forum-boards.sql` (the update script runs it after `0003-all-forum.sql`).
- No config change is needed on Sandwichboard.
