// The task list query, same rules as TaskController@index in Laravel.
// "db" is anything with a query(text, params) function that returns { rows }
// (the pg Pool in the app, PGlite in the tests).

const STATUSES = ['todo', 'in-progress', 'done'];

// Check the query string. Returns an errors object (empty if all good).
function validate(query) {
  const errors = {};

  if (query.status && !STATUSES.includes(query.status)) {
    errors.status = ['The selected status is invalid.'];
  }

  if (query.per_page !== undefined) {
    const perPage = Number(query.per_page);
    if (!Number.isSafeInteger(perPage) || perPage < 1 || perPage > 50) {
      errors.per_page = ['The per page field must be between 1 and 50.'];
    }
  }

  if (query.page !== undefined) {
    const page = Number(query.page);
    if (!Number.isSafeInteger(page) || page < 1) {
      errors.page = ['The page field must be at least 1.'];
    }
  }

  // Only admins use this, but a bad value should still be a 422, not a database error
  if (query.user_id !== undefined && !Number.isSafeInteger(Number(query.user_id))) {
    errors.user_id = ['The user id field must be an integer.'];
  }

  return errors;
}

async function listTasks(db, user, query) {
  const page = Number(query.page || 1);
  const perPage = Number(query.per_page || 10);

  // Build the WHERE part step by step. Values always go in "params" and are
  // referenced as $1, $2... so user input never ends up inside the SQL text.
  const conditions = [];
  const params = [];

  if (user.role === 'admin') {
    // Admins see everything, and can narrow it down to one user
    if (query.user_id) {
      params.push(Number(query.user_id));
      conditions.push(`t.user_id = $${params.length}`);
    }
  } else {
    // Normal users only ever see their own tasks
    params.push(user.id);
    conditions.push(`t.user_id = $${params.length}`);
  }

  if (query.status) {
    params.push(query.status);
    conditions.push(`t.status = $${params.length}`);
  }

  const where = conditions.length > 0 ? 'WHERE ' + conditions.join(' AND ') : '';

  // Total count for the pagination info
  const countResult = await db.query(`SELECT COUNT(*) AS total FROM tasks t ${where}`, params);
  const total = Number(countResult.rows[0].total); // COUNT(*) comes back as a string in pg

  // One page of tasks, with the owner joined in (no extra query per task)
  const pageParams = [...params, perPage, (page - 1) * perPage];
  const result = await db.query(
    `SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority,
            to_char(t.due_date, 'YYYY-MM-DD') AS due_date,
            t.created_at, t.updated_at,
            json_build_object('id', u.id, 'name', u.name, 'email', u.email) AS "user"
     FROM tasks t
     JOIN users u ON u.id = t.user_id
     ${where}
     ORDER BY t.created_at DESC
     LIMIT $${pageParams.length - 1} OFFSET $${pageParams.length}`,
    pageParams
  );

  // Same shape as Laravel's paginator, so the React app could use either API
  return {
    current_page: page,
    data: result.rows.map((row) => ({ ...row, id: Number(row.id), user_id: Number(row.user_id) })),
    per_page: perPage,
    total,
    last_page: Math.max(1, Math.ceil(total / perPage)),
  };
}

module.exports = { validate, listTasks };
