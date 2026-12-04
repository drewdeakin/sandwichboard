-- GayNZ.com events guide. Safe to run more than once.
-- Event categories use the shared `category` table: add them under Manage > Category with Type set to `event`.

CREATE TABLE IF NOT EXISTS event (
  event_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_title VARCHAR(120) NOT NULL,
  event_slug VARCHAR(190) NOT NULL,
  event_description TEXT NULL,
  event_start INT UNSIGNED NOT NULL,                  -- Unix timestamp (UTC)
  event_end INT UNSIGNED NOT NULL,                    -- always set: a missing end is filled in when saved
  event_all_day TINYINT(1) NOT NULL DEFAULT 0,
  event_venue VARCHAR(120) NULL,
  event_address VARCHAR(200) NULL,
  city_id INT UNSIGNED NULL,
  category_id INT UNSIGNED NULL,
  event_cost VARCHAR(60) NULL,                        -- free text: "Free", "$20", "Koha"
  event_link VARCHAR(255) NULL,                       -- tickets or more information
  event_status VARCHAR(12) NOT NULL DEFAULT 'pending',   -- pending, published, rejected, cancelled
  event_contact_name VARCHAR(80) NULL,                -- private: never shown on the site
  event_contact_email VARCHAR(190) NULL,              -- private: used to say the event is live
  user_id INT UNSIGNED NULL,                          -- the member who sent it, if they were signed in
  event_created INT UNSIGNED NOT NULL,
  event_updated INT UNSIGNED NOT NULL,
  event_published INT UNSIGNED NULL,
  PRIMARY KEY (event_id),
  UNIQUE KEY event_slug (event_slug),
  KEY event_guide (event_status, event_end, event_start),
  KEY event_city (city_id),
  KEY event_category (category_id),
  KEY event_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
