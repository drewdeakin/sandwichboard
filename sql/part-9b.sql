-- Part 9b: badges and the monthly draw. Run after part-9a.sql. See docs/PART-9B.md.

CREATE TABLE IF NOT EXISTS user_badge (
  user_id int unsigned NOT NULL,
  badge_key varchar(40) NOT NULL,
  badge_earned int unsigned NOT NULL,
  PRIMARY KEY (user_id, badge_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS draw (
  draw_id int unsigned NOT NULL AUTO_INCREMENT,
  draw_month char(7) NOT NULL,                         -- YYYY-MM the entries were earned in
  draw_prize varchar(200) NOT NULL DEFAULT '',
  draw_winner_user_id int unsigned DEFAULT NULL,
  draw_winner_entries int unsigned DEFAULT NULL,       -- the winner's entries when drawn
  draw_total_entries int unsigned DEFAULT NULL,
  draw_drawn_at int unsigned DEFAULT NULL,
  draw_created int unsigned NOT NULL,
  PRIMARY KEY (draw_id),
  UNIQUE KEY draw_month (draw_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
