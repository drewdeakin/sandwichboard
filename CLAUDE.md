# Sandwichboard / GayNZ CMS

PHP (Medoo, Twig 3, Bramus Router, Valitron, Noodlehaus Config). One codebase, several sites; the site is chosen by `site.modules` in `config.json`.

- Read `docs/SHARED-LAYER.md` first. Other docs: `docs/CONFIG.md` (every `config.json` key; examples are `config.*.example.json`), `docs/GAYNZ.md`, `docs/FORUM.md`.
- Sites: `modules/sandwichboard.php` + `modules/sandwichboard/`; `modules/gaynz.php` + `modules/gaynz/`. `members` and `forum` are shared. `config.json` is gitignored; never commit it.
- The rule: the core, `lib/` and the shared modules (`members`, `forum`) know nothing about any one site; site-specific code goes in `modules/<site>.php` and `modules/<site>/`.
- Routes: module routes are registered before the core ones and the first match wins. Bramus `before()` guards run on every matching request.
- Every POST is checked for a CSRF token (`lib/security.php`): forms need `{{ csrf_field() }}`, fetch calls send `X-CSRF-Token`. There is no switch to turn this off.
- A feature's tables are checked before its pages run (`lib/schema.php`). Register new features with `schema_register()` and guard their routes with `schema_guard()`. Messages shown to visitors never name SQL files.
- Database columns are prefixed with the table name (`place_name`, `event_title`). Times are Unix timestamps in UTC; the app timezone is Pacific/Auckland.
- Scheduled jobs are registered with `cron_register()` in `modules/<site>/cron.php` and run from the command line with `php cron/run.php daily` (see `docs/CRON.md`). They never go through the router.
- Plain-text user content is escaped by Twig; never use `|raw` on it.
- Work on a feature branch; the owner merges pull requests. SQL for a change goes in `sql/migrations/` as `NNNN-<scope>-<what>.sql` (scope is `all` or a site module name; write it so re-running is harmless) and is named in the matching `docs/*.md`. `php bin/update.php` applies pending files with the site closed for maintenance (`docs/UPDATING.md`). The older `sql/part-*.sql` files were run by hand and are left as they are.
- Tests are throwaway PHP harnesses with an in-memory SQLite database and a fake router; they aren't in the repo. Nothing has been run against MySQL in a browser, so say so when handing work over.
