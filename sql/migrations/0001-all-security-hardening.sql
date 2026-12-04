-- Security hardening: rate limiting. See docs/SECURITY-HARDENING.md.

CREATE TABLE IF NOT EXISTS rate_hit (
  rate_id int unsigned NOT NULL AUTO_INCREMENT,
  rate_bucket varchar(30) NOT NULL,          -- what is being limited, e.g. login_ip, login_email, register_ip
  rate_key varchar(64) NOT NULL,             -- the IP (or a hash of the email) it is counted against
  rate_created int unsigned NOT NULL,
  PRIMARY KEY (rate_id),
  KEY rate_lookup (rate_bucket, rate_key, rate_created),
  KEY rate_created (rate_created)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
