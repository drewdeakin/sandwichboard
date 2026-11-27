-- Part 8c-4: reviews and tips come only from member accounts, so review_name goes away.
-- Run the steps in order. See docs/PART-8C3-8C4.md.

-- 0. Look at anything entered by an admin (no account). These can no longer be attributed.
SELECT review_id, place_id, review_type, review_name, review_status, review_created
  FROM place_review
 WHERE user_id IS NULL;

-- 0b. If those are only test entries, remove them (then hit /cron/place-ratings?key=... once).
-- DELETE FROM place_review WHERE user_id IS NULL;

-- 1. BEFORE uploading the new code: stop review_name from being required.
--    The old code still works (it still writes the name), the new code doesn't send it.
ALTER TABLE place_review MODIFY review_name varchar(100) NULL DEFAULT NULL;

-- 2. Upload the new code and check /admin/reviews/, a place page and a test submission.

-- 3. AFTER that all looks right: drop the column.
-- ALTER TABLE place_review DROP COLUMN review_name;
