-- FIGHT CLUB: baza tuzilmasi. Installer va "Tuzatish" tugmasi buni qayta ishga tushirishi mumkin (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  login VARCHAR(64) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(64) PRIMARY KEY,
  v MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS features (
  k VARCHAR(64) PRIMARY KEY,
  enabled TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tg_id BIGINT NOT NULL UNIQUE,
  first_name VARCHAR(128) NULL,
  last_name VARCHAR(128) NULL,
  username VARCHAR(64) NULL,
  phone VARCHAR(32) NULL,
  lang VARCHAR(4) NULL,
  role VARCHAR(16) NOT NULL DEFAULT 'user',
  bio VARCHAR(500) NULL,
  is_blocked TINYINT(1) NOT NULL DEFAULT 0,
  state VARCHAR(64) NULL,
  last_seen DATETIME NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS athletes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(16) NULL UNIQUE,
  parent_user_id INT NOT NULL,
  own_user_id INT NULL,
  last_name VARCHAR(64) NOT NULL,
  first_name VARCHAR(64) NOT NULL,
  middle_name VARCHAR(64) NULL,
  birth_date DATE NOT NULL,
  doc_type VARCHAR(16) NOT NULL DEFAULT 'metrika',
  doc_number VARCHAR(32) NULL,
  phone VARCHAR(32) NULL,
  address VARCHAR(255) NULL,
  parent_name VARCHAR(128) NULL,
  parent_phone VARCHAR(32) NULL,
  photo VARCHAR(80) NULL,
  height SMALLINT NULL,
  weight DECIMAL(5,1) NULL,
  health VARCHAR(500) NULL,
  level VARCHAR(16) NULL,
  shifts_count TINYINT NOT NULL DEFAULT 1,
  paid_until DATE NULL,
  qr_token VARCHAR(48) NOT NULL UNIQUE,
  status VARCHAR(16) NOT NULL DEFAULT 'active',
  consent_at DATETIME NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (parent_user_id), INDEX (own_user_id), INDEX (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shifts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(64) NOT NULL,
  days VARCHAR(20) NOT NULL DEFAULT '1,3,5',
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  capacity INT NOT NULL DEFAULT 20,
  coach_user_id INT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS athlete_shifts (
  athlete_id INT NOT NULL,
  shift_id INT NOT NULL,
  PRIMARY KEY (athlete_id, shift_id),
  INDEX (shift_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  athlete_id INT NOT NULL,
  user_id INT NOT NULL,
  kind VARCHAR(16) NOT NULL DEFAULT 'subscription',
  shifts_count TINYINT NOT NULL DEFAULT 1,
  amount INT NOT NULL,
  file VARCHAR(80) NOT NULL,
  file_hash CHAR(40) NOT NULL UNIQUE,
  status VARCHAR(16) NOT NULL DEFAULT 'pending',
  reason VARCHAR(255) NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (status), INDEX (athlete_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  athlete_id INT NOT NULL,
  shift_id INT NOT NULL DEFAULT 0,
  day DATE NOT NULL,
  check_in DATETIME NOT NULL,
  check_out DATETIME NULL,
  out_auto TINYINT(1) NOT NULL DEFAULT 0,
  marked_by INT NULL,
  UNIQUE KEY one_per_day (athlete_id, day, shift_id),
  INDEX (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS day_plans (
  id INT AUTO_INCREMENT PRIMARY KEY,
  weekday TINYINT NOT NULL,
  shift_id INT NOT NULL DEFAULT 0,
  title VARCHAR(80) NOT NULL,
  note VARCHAR(500) NULL,
  items VARCHAR(1000) NULL,
  UNIQUE KEY wd_shift (weekday, shift_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS card_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  athlete_id INT NOT NULL,
  payment_id INT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'pending',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notif_sent (
  k VARCHAR(120) PRIMARY KEY,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  who VARCHAR(128) NULL,
  action VARCHAR(255) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invites (
  code VARCHAR(32) PRIMARY KEY,
  role VARCHAR(16) NOT NULL,
  created_by INT NULL,
  used_by INT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
