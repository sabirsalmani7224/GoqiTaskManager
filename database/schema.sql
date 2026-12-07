-- =============================================================
-- Task Manager — schema (MySQL 8+, InnoDB, utf8mb4)
-- Run:  mysql -u root < database/schema.sql
-- =============================================================

CREATE DATABASE IF NOT EXISTS task_manager
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE task_manager;

-- Drop in FK-safe order so the script can be re-run.
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS refresh_tokens;
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;

-- -------------------------------------------------------------
-- roles: a lookup table rather than an ENUM on users, so new roles
-- can be added without an ALTER TABLE on a large users table.
-- -------------------------------------------------------------
CREATE TABLE roles (
  id   TINYINT UNSIGNED NOT NULL,
  name VARCHAR(20)      NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_name (name)
) ENGINE=InnoDB;

INSERT INTO roles (id, name) VALUES (1, 'admin'), (2, 'user');

-- -------------------------------------------------------------
-- users
-- -------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  name          VARCHAR(100)     NOT NULL,
  email         VARCHAR(190)     NOT NULL,          -- stored lower-cased by the API
  password_hash VARCHAR(255)     NOT NULL,          -- password_hash() output (bcrypt/argon2)
  role_id       TINYINT UNSIGNED NOT NULL DEFAULT 2,
  created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),               -- login lookup + duplicate guard
  KEY idx_users_role (role_id),                    -- FK index
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- tasks
-- -------------------------------------------------------------
CREATE TABLE tasks (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,                -- owner
  title       VARCHAR(200) NOT NULL,
  description TEXT         NULL,
  status      ENUM('todo','in-progress','done') NOT NULL DEFAULT 'todo',
  priority    ENUM('low','medium','high')       NOT NULL DEFAULT 'medium',
  due_date    DATE         NULL,
  completed_at DATETIME    NULL,                    -- set when status becomes 'done', cleared otherwise
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),

  -- "My tasks [by status], newest first" — the most common query.
  -- Leftmost prefix (user_id) also serves the FK and the per-user counts.
  -- InnoDB appends the PK (id) to every secondary index, so the
  -- ORDER BY created_at DESC, id DESC tie-breaker is covered too.
  KEY idx_tasks_user_status_created (user_id, status, created_at),

  -- Admin view filtered by status, newest first.
  KEY idx_tasks_status_created (status, created_at),

  -- Admin view with no filter, newest first (avoids a filesort).
  KEY idx_tasks_created (created_at),

  CONSTRAINT fk_tasks_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT chk_tasks_title_not_blank CHECK (CHAR_LENGTH(TRIM(title)) > 0)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- refresh_tokens (bonus): long-lived, revocable, rotated on use.
-- Only a SHA-256 hash of the token is stored, never the token itself.
-- -------------------------------------------------------------
CREATE TABLE refresh_tokens (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  token_hash  CHAR(64)     NOT NULL,
  expires_at  DATETIME     NOT NULL,
  revoked_at  DATETIME     NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_refresh_tokens_hash (token_hash),
  KEY idx_refresh_tokens_user (user_id),
  CONSTRAINT fk_refresh_tokens_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- audit_logs (bonus): records admin actions on other users' tasks.
-- actor_id is SET NULL on user delete so the history survives.
-- -------------------------------------------------------------
CREATE TABLE audit_logs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_id    INT UNSIGNED    NULL,
  action      VARCHAR(50)     NOT NULL,            -- e.g. task.update, task.delete
  entity_type VARCHAR(30)     NOT NULL,
  entity_id   INT UNSIGNED    NOT NULL,
  details     JSON            NULL,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_created (created_at),
  KEY idx_audit_actor (actor_id),
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users (id)
    ON DELETE SET NULL
) ENGINE=InnoDB;
