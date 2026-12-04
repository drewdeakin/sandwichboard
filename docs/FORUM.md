# Forum

Applied by `php bin/update.php` (see `docs/UPDATING.md`): `sql/migrations/0003-all-forum.sql` (creates the tables and one starter board, General; add or rename boards under Manage > Forum. Sandwichboard's other two starter boards are in `sql/migrations/0005-sandwichboard-forum-boards.sql`). The forum is a shared module, so any site can use it: list `forum` in `site.modules` (Sandwichboard loads it from its own module). Code: `modules/forum.php`, templates in `templates/forum/` and `templates/admin/forum/`.

## Members
- `/forum/` lists boards, `/forum/<board>/` its threads (pinned first, then latest activity), `/forum/thread/<id>/` a thread with replies.
- Starting a thread or replying needs a login and a username (the name shown on posts). Plain text only; line breaks kept, nothing is rendered as HTML.
- A member's first 3 posts wait for a moderator; after 3 published posts theirs go live straight away. Staff posts always go live. Change the number with `"forum": { "trusted_after": 3 }` in `config.json`.
- Limits per member per day: 5 threads, 30 posts.
- Authors can delete their own posts (deleting the opening post removes the thread). Anyone can report someone else's post; when 3 different members have reported it (`"forum": { "report_hold": 3 }`) it is held back until a moderator looks.
- Authors show their level (part 9b) when that is installed.

## Staff (role 1 or 2)
- `/admin/forum/`: posts waiting for approval, reported posts (with who reported and why: publish, hide, delete or dismiss), and board management (add, rename, reorder, make read only). A board's web address is set when it's created and never changes.
- On a thread page staff also get Lock/Unlock, Pin/Unpin, and Publish/Hide/Delete on each post. Hidden posts stay visible to staff, marked.
- Nothing is permanently deleted: removed posts are marked so they can be restored by publishing them again (except ones their author deleted, which only staff can see in the database).

## Not included (on purpose, to keep it basic)
Editing posts, notifications/email, search, private messages, images, quoting, member-to-member blocking, points for posting (to avoid farming the monthly draw). There is no link to the forum in the site header yet: add one in the header work (part 10a); `/forum/` is in the sitemap.
