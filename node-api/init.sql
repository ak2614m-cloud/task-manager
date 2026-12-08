-- PostgreSQL version of the schema (same tables as the MySQL one in docs/schema.sql).
-- Docker runs this file automatically the first time the postgres container starts.

CREATE TABLE roles (
  id   BIGSERIAL PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE users (
  id      BIGSERIAL PRIMARY KEY,
  name    VARCHAR(255) NOT NULL,
  email   VARCHAR(255) NOT NULL UNIQUE,
  role_id BIGINT NOT NULL REFERENCES roles (id) ON DELETE RESTRICT
);

-- Postgres has no inline ENUM column type like MySQL, so we use CHECK constraints
CREATE TABLE tasks (
  id          BIGSERIAL PRIMARY KEY,
  user_id     BIGINT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  title       VARCHAR(255) NOT NULL,
  description TEXT,
  status      VARCHAR(20) NOT NULL DEFAULT 'todo'
              CHECK (status IN ('todo', 'in-progress', 'done')),
  priority    VARCHAR(10) NOT NULL DEFAULT 'medium'
              CHECK (priority IN ('low', 'medium', 'high')),
  due_date    DATE,
  created_at  TIMESTAMP NOT NULL DEFAULT NOW(),
  updated_at  TIMESTAMP NOT NULL DEFAULT NOW()
);

-- Same indexes as MySQL. Postgres does NOT index foreign keys by itself,
-- but the first one starts with user_id so it covers that too.
CREATE INDEX tasks_user_id_status_created_at_index ON tasks (user_id, status, created_at);
CREATE INDEX tasks_status_created_at_index ON tasks (status, created_at);

-- Sample data. The user ids match the Laravel seeder (1 = admin, 2 = alice, 3 = bob)
-- so a token from the Laravel API works here too.
INSERT INTO roles (id, name) VALUES (1, 'admin'), (2, 'user');

INSERT INTO users (id, name, email, role_id) VALUES
  (1, 'Admin', 'admin@example.com', 1),
  (2, 'Alice', 'alice@example.com', 2),
  (3, 'Bob',   'bob@example.com',   2);

INSERT INTO tasks (user_id, title, status, priority, due_date, created_at) VALUES
  (1, 'Review new sign ups',       'todo',        'medium', NULL,         NOW() - INTERVAL '5 days'),
  (2, 'Buy groceries',             'todo',        'low',    CURRENT_DATE, NOW() - INTERVAL '4 days'),
  (2, 'Finish project report',     'in-progress', 'high',   CURRENT_DATE + 3, NOW() - INTERVAL '3 days'),
  (2, 'Call the bank',             'done',        'medium', NULL,         NOW() - INTERVAL '2 days'),
  (3, 'Fix bike',                  'todo',        'low',    NULL,         NOW() - INTERVAL '1 day'),
  (3, 'Plan team lunch',           'in-progress', 'medium', CURRENT_DATE + 7, NOW());

-- We inserted fixed ids, so move the id counters past them
SELECT setval('roles_id_seq', (SELECT MAX(id) FROM roles));
SELECT setval('users_id_seq', (SELECT MAX(id) FROM users));
