# Security hardening

Run `sql/security-hardening.sql` (creates `rate_hit`). Everything else works without it: if the table is missing, rate limits simply switch off.

## What changed
- **Keys:** `generate_key()` now uses `random_int()` instead of `rand()` (same alphabet and length, so no database change).
- **Cookies:** the PHP session cookie and the login cookies are `HttpOnly`, `SameSite=Lax`, and `Secure` on HTTPS. A new PHP session id is issued at login.
- **CSRF:** every POST must carry the session token (form field `csrf`, or an `X-CSRF-Token` header for scripts). All 17 older forms now include `{{ csrf_field() }}`, `base.twig` has a `csrf-token` meta tag, and the admin gallery scripts send the header. Enforcement is switched on by `modules/sandwichboard.php`; other sites sharing `public/index.php` (GayNZ) stay unchanged until they add the field to their forms and set `"security": { "csrf": true }`. A failed check shows "session expired, nothing was saved" (JSON for scripts; "upload too big" if the upload exceeded `post_max_size`).
- **Rate limits** (`lib/security.php`): login 20 wrong passwords per IP or 8 per account per 15 minutes (only failures count); registration attempts 20 per IP per hour (also stops invite-code guessing); waitlist unchanged (5 per hour) but now uses the same IP lookup.
- **Visitor IP:** `client_ip()` is `REMOTE_ADDR`. The old password-reset logging trusted `X-Forwarded-For`, which anyone can fake. **If the site is behind a proxy or CDN**, add to `config.json` `"security": { "proxy_header": "HTTP_X_FORWARDED_FOR" }` (or `HTTP_CF_CONNECTING_IP` for Cloudflare), optionally with `"trusted_proxies": [...]`; otherwise all visitors share the proxy's address and the limits would hit everyone together.
- **Nominatim:** the User-Agent now uses a real contact address from `config.json` `"geocoding": { "contact_email": "you@sandwichboard.co.nz" }`, falling back to the Postmark `from` address. With neither set, lookups are refused with a message rather than sending a placeholder.

## Not changed (worth knowing)
- Logout is still a plain link (a third party could log someone out; low risk).
- The login page says whether an email has an account (lets people check who is registered). Easy to make generic if you want.
- `user_key` is a permanent per-user cookie value; rotating it would be a larger change.
