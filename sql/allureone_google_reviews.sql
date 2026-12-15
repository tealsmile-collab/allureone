-- Google review monthly counts pushed from external app via google_reviews_api.php
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS allureone_google_reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id INT NULL,
  branch_name VARCHAR(255) NOT NULL,
  month_year CHAR(7) NOT NULL COMMENT 'mm-yyyy',
  month_start DATE NOT NULL,
  review_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_google_reviews_branch_month (branch_name, month_year),
  KEY idx_google_reviews_branch_id (branch_id),
  KEY idx_google_reviews_month_start (month_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
