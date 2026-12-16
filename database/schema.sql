-- CBAHI 2027 FMS evidence portal: database and tables.
-- Import once in phpMyAdmin (Import tab) or: mysql -u root < database/schema.sql
-- The standards themselves are loaded automatically by api.php on first use,
-- from database/standards.json. Re-importing this file is safe: it never
-- drops or empties anything.

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS cbahi2027 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cbahi2027;

-- Every standard (parent_code NULL) and sub-standard.
CREATE TABLE IF NOT EXISTS codes (
  code           VARCHAR(20)  NOT NULL PRIMARY KEY,
  parent_code    VARCHAR(20)  NULL,
  title          TEXT         NOT NULL,
  area           VARCHAR(100) NOT NULL,
  is_esr         TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order     INT          NOT NULL DEFAULT 0,
  statement      TEXT         NULL,
  is_ld          TINYINT(1)   NOT NULL DEFAULT 0,
  enabled        TINYINT(1)   NOT NULL DEFAULT 1,
  activity       VARCHAR(255) NULL,
  shared_by      VARCHAR(255) NULL,
  survey_result  VARCHAR(2)   NULL,
  survey_comment TEXT         NULL,
  docs           TEXT         NULL,
  KEY idx_parent (parent_code),
  CONSTRAINT fk_codes_parent FOREIGN KEY (parent_code) REFERENCES codes (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One OneDrive folder link per code.
CREATE TABLE IF NOT EXISTS links (
  code       VARCHAR(20)   NOT NULL PRIMARY KEY,
  url        VARCHAR(2048) NOT NULL,
  updated_by VARCHAR(64)   NOT NULL DEFAULT '',
  updated_at TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_links_code FOREIGN KEY (code) REFERENCES codes (code) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Accounts that can edit. The first one is created from the Manage links page.
CREATE TABLE IF NOT EXISTS admins (
  id            INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(64)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Schema version, used by api.php to upgrade older databases in place.
CREATE TABLE IF NOT EXISTS meta (
  k VARCHAR(40)  NOT NULL PRIMARY KEY,
  v VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Taskforce members. They sign in with their email and a password the admin
-- issues from Admin > Members (they choose their own at first sign-in).
CREATE TABLE IF NOT EXISTS members (
  id            INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  phone         VARCHAR(40)  NULL,
  department    VARCHAR(120) NULL,
  site          VARCHAR(60)  NULL,
  role          VARCHAR(120) NULL,
  active        TINYINT(1)   NOT NULL DEFAULT 1,
  password_hash VARCHAR(255) NULL,
  must_change   TINYINT(1)   NOT NULL DEFAULT 1,
  last_login    TIMESTAMP    NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standards assigned to each member. A standard includes its sub-standards.
CREATE TABLE IF NOT EXISTS member_codes (
  member_id INT         NOT NULL,
  code      VARCHAR(20) NOT NULL,
  PRIMARY KEY (member_id, code),
  CONSTRAINT fk_mc_member FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE CASCADE,
  CONSTRAINT fk_mc_code FOREIGN KEY (code) REFERENCES codes (code) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
