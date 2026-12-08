-- Task Manager schema (MySQL 8)
-- The real tables are created by the Laravel migrations in database/migrations.
-- This file is the same schema written as plain SQL, taken from SHOW CREATE TABLE.
-- (Laravel's own tables like cache, jobs, sessions are left out.)

CREATE TABLE roles (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(50) NOT NULL,             -- 'admin' or 'user'
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY roles_name_unique (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name              VARCHAR(255) NOT NULL,
  email             VARCHAR(255) NOT NULL,
  email_verified_at TIMESTAMP NULL DEFAULT NULL,
  password          VARCHAR(255) NOT NULL,     -- bcrypt hash, never plain text
  role_id           BIGINT UNSIGNED NOT NULL,
  remember_token    VARCHAR(100) DEFAULT NULL,
  created_at        TIMESTAMP NULL DEFAULT NULL,
  updated_at        TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY users_email_unique (email),       -- login looks users up by email
  KEY users_role_id_foreign (role_id),
  -- can't delete a role while users still have it
  CONSTRAINT users_role_id_foreign FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     BIGINT UNSIGNED NOT NULL,        -- owner
  title       VARCHAR(255) NOT NULL,
  description TEXT,
  status      ENUM('todo','in-progress','done') NOT NULL DEFAULT 'todo',
  priority    ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  due_date    DATE DEFAULT NULL,
  created_at  TIMESTAMP NULL DEFAULT NULL,
  updated_at  TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  -- "my tasks with status X, newest first". Also serves the user_id foreign key.
  KEY tasks_user_id_status_created_at_index (user_id, status, created_at),
  -- admin list: "all tasks with status X, newest first"
  KEY tasks_status_created_at_index (status, created_at),
  -- deleting a user deletes their tasks
  CONSTRAINT tasks_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relationships:
--   roles 1 --- * users      (each user has exactly one role)
--   users 1 --- * tasks      (each task has exactly one owner)
