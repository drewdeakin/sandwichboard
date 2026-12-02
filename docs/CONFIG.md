# config.json

`config.json` lives in the project root and is gitignored (it holds secrets). Copy the example for your site and edit it:

- `config.sandwichboard.example.json` for Sandwichboard
- `config.gaynz.example.json` for GayNZ

Only `mysql` and `site` are needed to start. Everything else is optional and has the default shown.

| Key | Default | What it does |
|---|---|---|
| `mysql.host`, `.database`, `.username`, `.password` | none | Database connection. `mysql.port` is optional. |
| `site.name` | `Sandwichboard` | Display name used in emails and pages. |
| `site.title` | none | Used in page titles by the templates. |
| `site.url` | derived from the request host | Must look like `https://host` (no path). Used in emails and links. |
| `site.domain` | host of `site.url` | The brand shown in the header. |
| `site.modules` | none | Which site to run. Each name loads `modules/<name>.php`. `["sandwichboard"]` or `["gaynz"]`. Add `"deals"` for the Sandwichboard deals page. |
| `postmark.token`, `.from` | none | Both are needed to send email. Without them mail fails quietly with "Email isn't set up yet." |
| `postmark.stream` | `outbound` | Postmark message stream. |
| `notifications.admin_email` | none | Where "something is waiting for moderation" emails go. |
| `notifications.members` | `true` | Set `false` to stop all member emails. |
| `geocoding.contact_email` | `postmark.from` | Contact address sent to Nominatim for address lookups (Sandwichboard). |
| `security.proxy_header` | empty | Header holding the real client IP, e.g. `HTTP_X_FORWARDED_FOR` or `HTTP_CF_CONNECTING_IP`. Leave empty if not behind a proxy. |
| `security.trusted_proxies` | empty | Proxy IPs allowed to set that header. If empty, any sender is trusted, so fill it in. |
| `place.cron_key` | none | Secret for `/cron/place-ratings?key=...`. Without it the URL returns 404. |
| `recombee.api`, `.token` | none | Recombee database and private token (region ap-se). |
| `registration.mode` | `invite` | `open`, `invite` or `closed` (Sandwichboard). |
| `registration.invites_per_member` | 3 | Invites each member gets. |
| `registration.invite_days` | 14 | Days an invite stays valid. |
| `registration.min_account_days` | 7 | Account age before a member can invite. |
| `registration.password_min` | 8 | Minimum password length (all sites; maximum is 72). |
| `points.review`, `.tip`, `.photo`, `.invite` | 20, 10, 10, 25 | Points awarded (Sandwichboard). |
| `forum.trusted_after` | 3 | Published posts before a member skips moderation. |
| `forum.report_hold` | 3 | Reports before a post is hidden pending review. |
| `events.submits_per_day` | 5 | Event submissions per IP per day (GayNZ). |

Security checks (CSRF, rate limits) have no settings; they are always on.

The timezone is fixed to Pacific/Auckland in `public/index.php`.
