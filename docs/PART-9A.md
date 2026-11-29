# Part 9a: points ledger

Run `sql/part-9a.sql`, then (once) open **Manage > Points > Award past points** to credit everything already published.

## How points work
- Published review 20, tip 10, photo 10 (photos arrive with 8d), invited member joins 25. Override in `config.json`: `"points": { "review": 20, "tip": 10, "photo": 10, "invite": 25 }`.
- One ledger row per contribution (unique on type + id), so repeating an action never double counts.
- Anything that stops a review/tip being published (hidden, back to pending, deleted by admin or member) marks its row reversed; republishing restores it. Reversed rows stay visible in history.
- The inviter is credited when the invited person registers.
- Each row stores its calendar month (`YYYY-MM`) for the monthly draw in 9b.
- If the table is missing, nothing breaks: awards silently skip and the account section is hidden.

## Where
- `modules/sandwichboard/points.php` (ledger, hooks, admin, account panel); hooks in review status/edit/delete routes and member delete in `sandwichboard.php`, registration in `invites.php`.
- Account page: "Your points" (total, this month, last 10 entries, how to earn).
- `/admin/points/`: member lookup + history, manual +/- adjustment with a reason members can see, top 20, backfill.

## Not yet (9b)
Levels, badges, monthly draw. Draft kept aside.
