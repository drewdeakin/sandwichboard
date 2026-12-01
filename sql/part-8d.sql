-- Part 8d: photos submitted by members. See docs/PART-8D.md.
-- Run once. (If it says the column already exists, it has been run before.)

ALTER TABLE place_image
  ADD COLUMN image_user_id int unsigned DEFAULT NULL AFTER place_id,   -- the member who submitted it; NULL = added by an admin
  ADD KEY image_user (image_user_id, image_status);
