# Part 8c-3 and 8c-4

## 8c-3: username in the account log, and freeing it on delete
- `modules/sandwichboard.php`: a successful username change writes `username_updated` with `account_log()`.
  Re-casing only (e.g. `sam` to `Sam`) and blocked or invalid attempts are not logged.
- `modules/sandwichboard.php`: new `account_delete_fields()` returns `[ 'user_username' => null ]`.
- `public/index.php`: the delete-account route merges `account_delete_fields()` when it exists, so a deleted
  member's username is free again. GayNZ doesn't load the module, so it is unaffected.

## 8c-4: no more `review_name`
Reviews and tips are posted only by accounts. The name shown is always the member's current username
("Former member" if the account was deleted).
- Admin can no longer add reviews (the `/admin/reviews/add` routes and both "+ Add review or tip" links are gone).
  Admin still edits, changes status and deletes.
- Admin review list shows the username and searches by it; the edit screen shows "Posted by" (read only).
- Removed from `review_validate`, `review_submit_validate`, `place_reviews_public`, `review_my_feedback`,
  the session form arrays and `render_place`.

## Apply
1. Run steps 0 and 1 in `sql/part-8c4.sql`.
2. Upload `modules/sandwichboard.php`, `public/index.php`, and the templates
   `admin/reviews/edit.twig`, `admin/reviews/homepage.twig`, `admin/places/edit.twig`.
3. Check: admin reviews list, edit one, a place page, submit a test tip, change a username (look for
   `username_updated` in `account_log`).
4. Run step 3 (drop the column) once happy.
