-- Gaps work: the per-member switch for approval emails. See docs/GAPS.md.
-- Safe to run more than once: the update script skips a column that is already there.

ALTER TABLE `user` ADD COLUMN user_notify_email tinyint(1) NOT NULL DEFAULT 1;
