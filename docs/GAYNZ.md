# GayNZ.com

GayNZ is a site module on the shared layer (see `docs/SHARED-LAYER.md`): `modules/gaynz.php` plus `modules/gaynz/`. It has the events guide and the forum.

## Turning it on
1. Run `php bin/update.php` (see `docs/UPDATING.md`). It applies the GayNZ updates, including `0004-gaynz-events.sql` (the `event` table) and `0003-all-forum.sql` (the forum). Until a feature's tables exist its pages say "This part of the site isn't available yet" and **Manage > Setup** lists what's missing.
2. In `config.json`: `"site": { "name": "GayNZ", "url": "https://gaynz.com", "domain": "gaynz.com", "title": "GayNZ", "modules": [ "gaynz" ] }`. The `gaynz` module loads usernames and the forum itself.
3. Add event types under **Manage > Category** with Type `event` (Party, Quiz, Pride...). They're optional; the type drop-down only appears once some exist.
4. Cities come from the shared city table.
5. Optional: `"notifications": { "admin_email": "you@..." }` for "something is waiting" emails, `"notifications": { "members": false }` to stop emails to the people who sent events, and `"events": { "submits_per_day": 5 }` to change how many events one address can send a day.

## What visitors see
- `/` home page: next 8 events and the latest forum threads.
- `/events/` what's on: upcoming events grouped by day, with search, when (today, this weekend, next 7 days, this month), city and type filters, 20 to a page. Filtered and later pages are `noindex`.
- `/events/<name>-<date>/` an event: when, where (with a map link), cost, type, description (plain text, line breaks kept, nothing rendered as HTML), a link for tickets or information (`rel="nofollow noopener ugc"`), and Add to calendar. Search engines get schema.org `Event` data. A finished event says so; a cancelled one says so and is marked cancelled in the calendar file and the search data.
- `/events/<name>-<date>/calendar.ics` a calendar file (UTC times, or whole dates for all-day events).
- Only published and cancelled events have public pages. A waiting or rejected event is a 404 for everyone except staff, who see it with a note.

## Manage > Events (staff)
- Tabs for Waiting, Published, Rejected and Cancelled, with counts, and a search. The dashboard tile counts waiting events.
- Publish, Reject, Cancelled, Unpublish, Reinstate from the list; Edit changes anything, including past dates. Delete is permanent.
- An event's address never changes after it's first saved, so links keep working when you rename it.
- Publishing an event emails the person it came from, once, when it newly goes live: a member (if they haven't turned emails off) or the private contact email on the event. Nothing is sent if there is neither.
- Events you add here are not attributed to you; fill in the private contact fields if you want the sender told.

## Sending an event in (`/events/submit/`)
Anyone can use the form, signed in or not. Nothing goes live without approval, except events sent by staff.
- **Guests** give a name and an email address. They're private: only used to tell the sender their event is live. **Members** aren't asked; their username and account email are used, and the event is attached to their account.
- **Every event waits** in Manage > Events > Waiting. If `notifications.admin_email` is set you get one short email saying something is waiting (at most 30 an hour). Approving it emails the sender once: a member at their account address (unless they turned emails off under Account, in which case nothing is sent), a guest at the address they gave.
- **Limits:** one address can send 5 events in 24 hours (`events.submits_per_day`). Mistakes in the form don't count against it, and staff aren't limited.
- **Spam:** a hidden field real visitors never see. If it has anything in it the form looks like it worked but nothing is saved, nobody is emailed and nothing is counted. CSRF is checked on every POST, as everywhere else.
- After sending, the page shows a thanks message with "Add another event". The guide and home page link to the form.
- Staff events are published straight away.

## Rules the form and editor apply
- Name 5 to 120 characters. Venue or city is required. Description up to 3000 characters. Cost up to 60. A link must be a full `http://` or `https://` address.
- Start date and time are required. A missing end means 3 hours (or the end of the day for all-day events; an end date with no time ends that night). An event can't end before it starts or run longer than 31 days.
- Outside the admin: an event that has already finished is refused, and so is one more than two years ahead.
- The same name at the same start time can't be listed twice (a rejected one doesn't count).
- All times are typed and shown in Pacific/Auckland and stored as UTC Unix timestamps. Clock-change days are handled.

## Not included yet
Event images, recurring events, and a "my events" list for members.

## Tested
In an in-memory SQLite harness with a fake router: dates and clock changes, validation, the admin pages, the guide and its filters, event pages (escaping, JSON-LD, calendar file), the home page, and the submission form (guests, members, staff, errors, duplicate, honeypot, rate limit, emails end to end). Not run against MySQL in a browser.
