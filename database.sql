CREATE TABLE IF NOT EXISTS waitlist_signups (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(150) NOT NULL, email VARCHAR(254) NOT NULL, category VARCHAR(80) NOT NULL, country VARCHAR(100) NOT NULL, business_name VARCHAR(150) NULL, ip_hash CHAR(64) NULL, user_agent VARCHAR(500) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_waitlist_email(email), KEY idx_waitlist_created(created_at), KEY idx_waitlist_country(country)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS site_visits (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, path VARCHAR(255) NOT NULL DEFAULT '/', country VARCHAR(100) NULL, region VARCHAR(120) NULL, city VARCHAR(120) NULL, ip_hash CHAR(64) NULL, user_agent VARCHAR(500) NULL, referrer VARCHAR(500) NULL, visited_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_visits_time(visited_at), KEY idx_visits_country(country), KEY idx_visits_path(path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
