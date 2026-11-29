-- Forum module. See docs/FORUM.md.

CREATE TABLE IF NOT EXISTS forum_board (
  board_id int unsigned NOT NULL AUTO_INCREMENT,
  board_slug varchar(60) NOT NULL,
  board_name varchar(80) NOT NULL,
  board_description varchar(200) NOT NULL DEFAULT '',
  board_order int NOT NULL DEFAULT 0,
  board_status varchar(10) NOT NULL DEFAULT 'open',      -- open, archived (read-only)
  PRIMARY KEY (board_id),
  UNIQUE KEY board_slug (board_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS forum_thread (
  thread_id int unsigned NOT NULL AUTO_INCREMENT,
  board_id int unsigned NOT NULL,
  user_id int unsigned NOT NULL,
  thread_title varchar(120) NOT NULL,
  thread_status varchar(10) NOT NULL DEFAULT 'published', -- published, pending, hidden (mirrors the opening post)
  thread_locked tinyint(1) NOT NULL DEFAULT 0,
  thread_pinned tinyint(1) NOT NULL DEFAULT 0,
  thread_posts int unsigned NOT NULL DEFAULT 0,           -- published posts including the opening one
  thread_last_post int unsigned NOT NULL,
  thread_created int unsigned NOT NULL,
  PRIMARY KEY (thread_id),
  KEY thread_board (board_id, thread_status, thread_pinned, thread_last_post),
  KEY thread_user (user_id, thread_created)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS forum_post (
  post_id int unsigned NOT NULL AUTO_INCREMENT,
  thread_id int unsigned NOT NULL,
  user_id int unsigned NOT NULL,
  post_first tinyint(1) NOT NULL DEFAULT 0,               -- the opening post of its thread
  post_body text NOT NULL,
  post_status varchar(10) NOT NULL DEFAULT 'published',   -- published, pending, hidden, deleted (deleted = by its author)
  post_created int unsigned NOT NULL,
  PRIMARY KEY (post_id),
  KEY post_thread (thread_id, post_status, post_created),
  KEY post_user (user_id, post_created),
  KEY post_status (post_status, post_created)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS forum_report (
  report_id int unsigned NOT NULL AUTO_INCREMENT,
  post_id int unsigned NOT NULL,
  user_id int unsigned NOT NULL,
  report_reason varchar(200) NOT NULL DEFAULT '',
  report_status varchar(10) NOT NULL DEFAULT 'open',      -- open, closed
  report_created int unsigned NOT NULL,
  PRIMARY KEY (report_id),
  UNIQUE KEY report_once (post_id, user_id),
  KEY report_status (report_status, report_created)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO forum_board (board_slug, board_name, board_description, board_order) VALUES
  ('general', 'General', 'Anything food and eating-out related.', 1),
  ('where-should-i-eat', 'Where should I eat?', 'Ask for recommendations: say the city, the occasion and your budget.', 2),
  ('feedback', 'About this site', 'Ideas, problems and questions about Sandwichboard.', 3);
