-- Gaps work: the per-member switch for approval emails. See docs/GAPS.md.
-- Run once.

ALTER TABLE `user` ADD COLUMN user_notify_email tinyint(1) NOT NULL DEFAULT 1;
