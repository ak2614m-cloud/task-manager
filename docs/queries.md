# Queries and indexes

These are the three main queries the app runs, with `EXPLAIN` output from my local MySQL 8.0.46.

To get realistic plans I loaded about 20,000 tasks spread over 53 users:

```
php artisan migrate:fresh --seed
php artisan db:seed --class=BulkTaskSeeder
```

With only the 30 demo tasks, MySQL often just scans the whole table because it's tiny, so the plans don't tell you much.

## Indexes on `tasks`

| Index | Used by |
|---|---|
| `(user_id, status, created_at)` | A normal user's task list (query 1) and the stats join (query 3) |
| `(status, created_at)` | The admin task list filtered by status (query 2) |

I didn't add a separate index on `user_id` for the foreign key. MySQL can use the composite index for that because `user_id` is its first column. You can see this in `SHOW CREATE TABLE tasks`: there is no `tasks_user_id_foreign` key, only the composite one.

Column order matters. Equality filters go first (`user_id`, `status`) and the sort column goes last (`created_at`). That way MySQL can jump straight to the matching rows and read them already sorted.

---

## 1. A user's tasks, filtered by status (paginated)

From `TaskController@index` when a normal user calls `GET /api/tasks?status=todo`:

```sql
SELECT * FROM tasks
WHERE user_id = 53 AND status = 'todo'
ORDER BY created_at DESC
LIMIT 10 OFFSET 0;
```

| type | key | key_len | ref | rows | Extra |
|---|---|---|---|---|---|
| ref | tasks_user_id_status_created_at_index | 9 | const,const | 153 | Backward index scan |

- `ref` with `const,const` means both `user_id` and `status` were matched using the index.
- **Backward index scan** means the rows come out of the index already in `created_at DESC` order, so there is no sort step. MySQL can stop after 10 rows.

The paginator also runs a count:

```sql
SELECT COUNT(*) FROM tasks WHERE user_id = 53 AND status = 'todo';
```

| type | key | rows | Extra |
|---|---|---|---|
| ref | tasks_user_id_status_created_at_index | 153 | Using index |

**Using index** means MySQL answered from the index alone and never read the table rows.

**For comparison, the same query with the indexes turned off** (`IGNORE INDEX`):

| type | key | rows | Extra |
|---|---|---|---|
| ALL | NULL | 19623 | Using where; Using filesort |

That is a full table scan of about 20k rows plus a sort, just to show 10.

---

## 2. Admin: all tasks with owner info

From `TaskController@index` when an admin calls `GET /api/tasks?status=todo`. Laravel runs it as two queries because of `Task::with('user:id,name,email')`:

```sql
SELECT * FROM tasks WHERE status = 'todo' ORDER BY created_at DESC LIMIT 10 OFFSET 0;
SELECT id, name, email FROM users WHERE id IN (...owner ids from the page...);
```

| query | type | key | rows | Extra |
|---|---|---|---|---|
| tasks | ref | tasks_status_created_at_index | 9811 | Backward index scan |
| users | range | PRIMARY | 3 | Using where |

- The `rows` estimate is high (about half the table is `todo`), but because of the backward index scan and `LIMIT 10`, MySQL reads only the first 10 entries and stops.
- The owners are fetched in **one** extra query by primary key. Without `with('user')`, showing the owner name would run one query per task (the N+1 problem).
- Only `id, name, email` are selected from users, so password hashes are never loaded.

Without the index: `ALL`, 19623 rows, `Using where; Using filesort`.

Without a status filter the admin list is just `ORDER BY created_at DESC LIMIT 10`. On a table this size that scan is fine. If the table got very large, a single index on `created_at` would help, but I left it out because nothing needs it yet.

---

## 3. Task counts per user (admin stats)

From `AdminController@stats` (`GET /api/admin/stats`):

```sql
SELECT users.id AS user_id, users.name, users.email,
       COUNT(tasks.id) AS total,
       COUNT(CASE WHEN tasks.status = 'todo' THEN 1 END)        AS todo,
       COUNT(CASE WHEN tasks.status = 'in-progress' THEN 1 END) AS in_progress,
       COUNT(CASE WHEN tasks.status = 'done' THEN 1 END)        AS done
FROM users
LEFT JOIN tasks ON tasks.user_id = users.id
GROUP BY users.id, users.name, users.email
ORDER BY users.name;
```

| table | type | key | ref | rows | Extra |
|---|---|---|---|---|---|
| users | ALL | NULL | NULL | 53 | Using temporary; Using filesort |
| tasks | ref | tasks_user_id_status_created_at_index | users.id | 6676 | Using index |

- `tasks` is **Using index**: everything the query needs from tasks (`user_id`, `status` and the `id`) is inside the composite index, because InnoDB stores the primary key in every secondary index. The task rows themselves are never read.
- `users` is a full scan, which is expected because we want every user. The temporary table and filesort are for `GROUP BY` and `ORDER BY name` over 53 rows, which is cheap.
- I used `LEFT JOIN` so users with zero tasks still show up with 0s.
- All counts come from one query with `COUNT(CASE ...)` instead of 3 separate `COUNT` queries per status, or loading all tasks into PHP and counting there. `CASE` gives NULL for other statuses and `COUNT` skips NULLs.
- I first wrote this with `SUM(CASE ... THEN 1 ELSE 0 END)`, but on MySQL `SUM` returns a DECIMAL, which came back as a string (`"2"`) in the JSON. `COUNT` always returns an integer.

---

## Other things I did for performance

- **Pagination everywhere.** The list endpoint never returns all rows, and `per_page` is capped at 50.
- **No `SELECT *` on users** when loading the owner, only the columns the UI shows.
- **ENUM for status and priority.** It takes 1 byte per row and rejects invalid values at the database level, on top of the app's own validation.
- **What I'd look at next with much more data:** `OFFSET` gets slow on deep pages (page 5,000 still reads all the skipped rows). Keyset pagination (`WHERE created_at < :last_seen`) would fix that, but it's overkill for this app.
