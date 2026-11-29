-- Part 8c-2: waitlist and invites. See docs/PART-8C2.md.
-- utf8mb4 so emails and notes with macrons are fine.

CREATE TABLE IF NOT EXISTS waitlist (
  waitlist_id int unsigned NOT NULL AUTO_INCREMENT,
  waitlist_email varchar(190) NOT NULL,
  waitlist_note varchar(200) DEFAULT NULL,
  waitlist_status varchar(20) NOT NULL DEFAULT 'waiting',  -- waiting, invited, joined, declined
  waitlist_ip varchar(45) DEFAULT NULL,                     -- only used to limit sign-ups per hour
  waitlist_created int unsigned NOT NULL,
  waitlist_invited int unsigned DEFAULT NULL,
  PRIMARY KEY (waitlist_id),
  UNIQUE KEY waitlist_email (waitlist_email),
  KEY waitlist_status (waitlist_status, waitlist_created),
  KEY waitlist_ip (waitlist_ip, waitlist_created)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invite (
  invite_id int unsigned NOT NULL AUTO_INCREMENT,
  invite_hash char(64) NOT NULL,                            -- sha256 of the code; the code itself is never stored
  invite_user_id int unsigned DEFAULT NULL,                 -- the member who made it; NULL = made by an admin
  invite_email varchar(190) DEFAULT NULL,
  invite_status varchar(20) NOT NULL DEFAULT 'active',      -- active, used, revoked (expired is worked out from invite_expires)
  invite_created int unsigned NOT NULL,
  invite_expires int unsigned NOT NULL,
  invite_used_by int unsigned DEFAULT NULL,
  invite_used_at int unsigned DEFAULT NULL,
  invite_waitlist_id int unsigned DEFAULT NULL,
  PRIMARY KEY (invite_id),
  UNIQUE KEY invite_hash (invite_hash),
  KEY invite_user (invite_user_id, invite_status, invite_expires),
  KEY invite_email (invite_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `user`
  ADD COLUMN user_invited_by int unsigned DEFAULT NULL,
  ADD COLUMN user_invite_id int unsigned DEFAULT NULL,
  ADD COLUMN user_invite_extra int unsigned NOT NULL DEFAULT 0;
