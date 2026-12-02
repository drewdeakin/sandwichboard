# GayNZ.com

GayNZ is a site module on the shared layer (see `docs/SHARED-LAYER.md`): `modules/gaynz.php` plus `modules/gaynz/`. It has the events guide and the forum.

## Turning it on
1. Run `sql/gaynz.sql` (the `event` table) and, for the forum, `sql/forum.sql`. Until a feature's tables exist its pages say "This part of the site isn't available yet" and **Manage > Setup** lists what's missing.
2. In `config.json`: `"site": { "name": "GayNZ", "url": "https://gaynz.com", "domain": "gaynz.com", "title": "GayNZ", "modules": [ "gaynz" ] }`. The `gaynz` module loads usernames and the forum itself.
3. Add event types under **Manage > Category** with Type `event` (Party, Quiz, Pride...). They're optional; the type drop-down only appears once some exist.
4. Cities come from the shared city table.
5. Optional: `"notifications": { "admin_email": "you@..." }` for "something is waiting" emails, and `"notifications": { "members": false }` to stop emails to the people who sent events.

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

## Rules the form and editor apply
- Name 5 to 120 characters. Venue or city is required. Description up to 3000 characters. Cost up to 60. A link must be a full `http://` or `https://` address.
- Start date and time are required. A missing end means 3 hours (or the end of the day for all-day events; an end date with no time ends that night). An event can't end before it starts or run longer than 31 days.
- Outside the admin: an event that has already finished is refused, and so is one more than two years ahead.
- The same name at the same start time can't be listed twice (a rejected one doesn't count).
- All times are typed and shown in Pacific/Auckland and stored as UTC Unix timestamps. Clock-change days are handled.

## Not included yet
Event images, recurring events, a "my events" list for members, and the public form to send an event in (next branch).

## Tested
In an in-memory SQLite harness with a fake router: dates and clock changes, validation, the admin pages, the guide and its filters, event pages (escaping, JSON-LD, calendar file) and the home page. Not run against MySQL in a browser.
