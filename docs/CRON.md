# Scheduled jobs

Jobs run from the command line, not through the website, so the router, sessions and CSRF are never involved.

## Running them

Each site is its own copy of the code with its own `config.json`, so the same command runs that site's jobs:

```
php /path/to/cron/run.php list      # what this site has
php /path/to/cron/run.php daily     # every job scheduled daily
php /path/to/cron/run.php weekly
php /path/to/cron/run.php hourly
php /path/to/cron/run.php place-ratings   # one job by name
```

It prints one line per job and exits non-zero if any job failed, so cPanel will email you the failure. A failing job doesn't stop the others.

Add one cPanel cron line per schedule you use, for example (use your own php path and folder):

```
0 3 * * *   php /home/USER/sandwichboard/cron/run.php daily
0 4 * * 1   php /home/USER/sandwichboard/cron/run.php weekly
```

The `/cron/place-ratings?key=...` web address and the `place.cron_key` setting are gone. Remove the old curl cron line.

## How the two sites share it

- `lib/cron.php` is the shared runner and knows nothing about any site.
- A site's jobs live in `modules/<site>/cron.php` and are registered with `cron_register( 'name', [ 'label' =>, 'schedule' => 'hourly|daily|weekly', 'run' => function( ) { return 'summary'; } ] )`.
- The runner loads `modules/<name>/cron.php` for each name in `site.modules`. So Sandwichboard runs Sandwichboard's jobs and GayNZ runs GayNZ's, with no switches.
- Job code that other parts of the site also use (like `modules/sandwichboard/ratings.php`) sits in a plain file with no routes, so the runner can load it without the website.
- A job file must only need `$database`, `$config` and `lib/` helpers. It can't use the router or Twig.

## Jobs today

| Job | Site | Schedule | What it does |
|---|---|---|---|
| `place-ratings` | Sandwichboard | daily | Recalculates star ratings from published reviews (`modules/sandwichboard/ratings.php`). The admin "Recalculate" button does the same thing. |

GayNZ has no jobs yet.

## Candidates (not built)

- **Recombee sync** (Sandwichboard): belongs in `modules/sandwichboard/cron.php` as its own job. The script isn't in the repo yet.
- **Price bands** (Sandwichboard): the weekly job from the price-range idea.
- **Purge old sessions** (shared): `session` rows are only deleted on logout or password change, but a login is only accepted for a day. A daily delete of rows older than two days would stop the table growing.
- **Purge `rate_hit`** (shared): already cleaned out randomly on about 1% of writes, so it works. A job would make it predictable but isn't needed.
- Nothing else needs one: invite expiry and event dates are worked out when a page loads, not stored.
