# Part 8c-2: waitlist and invites

Sandwichboard becomes invite only. Anyone can ask for a spot on the waitlist, you approve people from the
admin, and members can invite a few friends of their own.

## What it does
- **Registration modes** (`registration.mode` in config.json): `invite` (default: needs a code), `open`
  (anyone; a code is optional), `closed` (nobody, even with a code). `/register/` is replaced on this site only.
- **Sign-up form** now asks for a username and an invite code, and the password minimum is 8 (also on the
  change-password form). GayNZ is unchanged: the new fields only show when the Sandwichboard module is loaded.
- **Waitlist** at `/waitlist/` (email plus an optional note). Same "you're on the list" answer whether or not
  the address is new or already a member. Hidden honeypot field, 5 sign-ups per IP per hour.
- **Admin > Waitlist**: oldest first, tick people, then Approve (creates an invite and emails it), Decline or Delete.
  If the email fails nothing is left behind and they stay waiting.
- **Admin > Invites**: all invites with status; make an invite from the site (uses nobody's allowance), cancel
  one, give a member extra invites.
- **Members** (account page, "Invite people"): send an invite by email or make a link to share. 3 invites each,
  they don't refresh. An invite that expires (14 days) or is cancelled comes back. Accounts must be 7 days old
  and have a username. Max 10 invites created per 24 hours.
- **Codes**: 16 characters, `XXXX-XXXX-XXXX-XXXX`, from `random_int`. Only a SHA-256 hash is stored, so a link
  is shown once at creation (and in the email) and can't be looked up later. Single use, enforced in the same
  transaction that creates the account, so a lost race rolls the whole sign-up back.
- Account log: `account_registered`, `invite_used`.

## config.json (all optional)
```json
"registration": { "mode": "invite", "invites_per_member": 3, "invite_days": 14, "min_account_days": 7, "password_min": 8 },
"postmark": { "token": "SERVER-TOKEN", "from": "Sandwichboard <hello@sandwichboard.co.nz>", "stream": "outbound" },
"site": { "url": "https://sandwichboard.co.nz", "name": "Sandwichboard" }
```
- `from` must be a verified sender signature in Postmark.
- Set `site.url`: invite links use it. Without it the link is built from the request's Host header.
- With no Postmark token everything still works: member invites show the link to copy, and approving a
  waitlist entry reports "email isn't set up" (make links by hand on Admin > Invites).

## Apply
1. Run `sql/part-8c2.sql` (two new tables and three `user` columns).
2. Upload `modules/sandwichboard.php`, the new `modules/sandwichboard/invites.php`, `public/index.php`, and the
   templates: `user/register.twig`, `user/account.twig`, `sandwichboard/waitlist.twig`,
   `admin/waitlist/homepage.twig`, `admin/invites/homepage.twig`.
3. Add the config above (at least `postmark` and `site.url`).
4. **Registration is invite only from this moment.** To keep it open for now, set `"registration": {"mode": "open"}`.
5. Check: `/register/`, `/waitlist/`, Admin > Waitlist and Invites, your account page.

## Things to know
- The waitlist stores the visitor's IP only to limit sign-ups per hour; mention it in the privacy policy.
- The new routes use `$_SESSION['csrf']` like the review and username forms. The older core forms (login,
  email, password, delete) still have no CSRF token.
- Points for a successful invite come with the points system (part 9); this part doesn't award any.
- Each emailed invite is bound to nothing but its code: the person can register with a different email.
