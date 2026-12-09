-- Event management system: initial schema (MySQL 8 / MariaDB 10.5+, InnoDB, utf8mb4).
-- Derived from the columns the models and controllers read and write.
-- If you already have a database with these tables, compare before running this.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `Branches` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`       VARCHAR(20)  NOT NULL,
  `name`       VARCHAR(150) NOT NULL,
  `address`    VARCHAR(255) NULL,
  `phone`      VARCHAR(30)  NULL,
  `email`      VARCHAR(150) NULL,
  `status`     VARCHAR(20)  NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_branches_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `Branch_User` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `branch_id`         INT UNSIGNED NOT NULL,
  `name`              VARCHAR(150) NOT NULL,
  `phone`             VARCHAR(30)  NULL,
  `email`             VARCHAR(150) NOT NULL,
  `password_hash`     VARCHAR(255) NOT NULL,
  `role`              VARCHAR(20)  NOT NULL DEFAULT 'staff',     -- 'admin' or 'staff'
  `status`            VARCHAR(20)  NOT NULL DEFAULT 'active',    -- only 'active' users can log in
  `totp_secret`       TEXT         NULL,                         -- AES-256-GCM encrypted
  `totp_enabled`      TINYINT(1)   NOT NULL DEFAULT 0,
  `totp_confirmed_at` DATETIME     NULL,
  `backup_codes`      TEXT         NULL,                         -- JSON array of password hashes
  `totp_last_used_at` DATETIME     NULL,                         -- stored in UTC
  `last_login`        DATETIME     NULL,
  `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_branch_user_email` (`email`),
  KEY `idx_branch_user_branch` (`branch_id`),
  CONSTRAINT `fk_branch_user_branch` FOREIGN KEY (`branch_id`) REFERENCES `Branches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `NIC_DATA` (
  `NIC`        VARCHAR(12) NOT NULL,                              -- upper-case, e.g. 902345678V or 199023400123
  `format`     ENUM('old','new') NOT NULL,
  `Gender`     ENUM('male','female') NOT NULL,
  `B_Day`      DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`NIC`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `Events` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `RME_CODE`     VARCHAR(50)  NOT NULL,
  `Q`            VARCHAR(20)  NULL,
  `title`        VARCHAR(200) NULL,
  `description`  TEXT         NULL,
  `event_date`   DATE         NOT NULL,
  `participants` INT UNSIGNED NOT NULL DEFAULT 0,                -- planned / expected head-count
  `conducted_by` VARCHAR(150) NULL,
  `mode`         VARCHAR(50)  NULL,
  `initiated_by` VARCHAR(150) NULL,
  `cost`         DECIMAL(12,2) NOT NULL DEFAULT 0,
  `branch_id`    INT UNSIGNED NOT NULL,
  `status`       VARCHAR(20)  NOT NULL DEFAULT 'planned',
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_events_rme_code` (`RME_CODE`),
  KEY `idx_events_branch_date` (`branch_id`, `event_date`),
  CONSTRAINT `fk_events_branch` FOREIGN KEY (`branch_id`) REFERENCES `Branches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `EventData` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id`    INT UNSIGNED NOT NULL,
  `NIC`         VARCHAR(12)  NULL,
  `TITLE`       VARCHAR(20)  NULL,
  `CLIENT_NAME` VARCHAR(150) NOT NULL,
  `SURNAME`     VARCHAR(100) NULL,
  `OCCUPATION`  VARCHAR(100) NULL,
  `PHONE_NO`    VARCHAR(30)  NULL,
  `ADDRESS1`    VARCHAR(150) NULL,
  `ADDRESS2`    VARCHAR(150) NULL,
  `ADDRESS3`    VARCHAR(150) NULL,
  `TOWN`        VARCHAR(100) NULL,
  `COUNTRY`     VARCHAR(100) NULL,
  `EMAIL`       VARCHAR(150) NULL,
  `status`      VARCHAR(20)  NOT NULL DEFAULT 'active',          -- 'active' or 'removed' (soft delete)
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eventdata_event_nic` (`event_id`, `NIC`),       -- same NIC can't join an event twice (NULLs allowed)
  KEY `idx_eventdata_nic` (`NIC`),
  CONSTRAINT `fk_eventdata_event` FOREIGN KEY (`event_id`) REFERENCES `Events` (`id`),
  CONSTRAINT `fk_eventdata_nic`   FOREIGN KEY (`NIC`)      REFERENCES `NIC_DATA` (`NIC`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
