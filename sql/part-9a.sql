-- Part 9a: points ledger. See docs/PART-9A.md.

CREATE TABLE IF NOT EXISTS points_ledger (
  ledger_id int unsigned NOT NULL AUTO_INCREMENT,
  user_id int unsigned NOT NULL,
  ledger_event varchar(20) NOT NULL,                  -- review, tip, photo, invite, adjust
  ledger_ref_type varchar(20) DEFAULT NULL,           -- contribution, invite (NULL for adjustments)
  ledger_ref_id int unsigned DEFAULT NULL,
  ledger_points int NOT NULL,
  ledger_month char(7) NOT NULL,                      -- YYYY-MM it was earned in
  ledger_note varchar(200) DEFAULT NULL,
  ledger_created int unsigned NOT NULL,
  ledger_reversed int unsigned DEFAULT NULL,          -- set when the contribution is removed; row is kept
  PRIMARY KEY (ledger_id),
  UNIQUE KEY ledger_ref (ledger_ref_type, ledger_ref_id),  -- one award per contribution (NULLs allowed many times)
  KEY ledger_user (user_id, ledger_reversed),
  KEY ledger_month (ledger_month, ledger_reversed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
