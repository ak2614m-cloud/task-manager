const express = require('express');
const { Pool } = require('pg');
const { requireAuth } = require('./auth');
const { validate, listTasks } = require('./tasks');

if (!process.env.JWT_SECRET) {
  console.error('JWT_SECRET is missing. Use the same value as the Laravel .env');
  process.exit(1);
}

// A pool keeps a few connections open and reuses them, instead of
// connecting to Postgres again on every request (PHP does that per request).
const db = new Pool({
  host: process.env.PG_HOST || '127.0.0.1',
  port: Number(process.env.PG_PORT || 5432),
  database: process.env.PG_DATABASE || 'task_manager',
  user: process.env.PG_USER || 'postgres',
  password: process.env.PG_PASSWORD || '',
  max: 10,
});

const app = express();

app.get('/api/ping', (req, res) => {
  res.json({ status: 'ok', backend: 'node' });
});

// GET /api/tasks?status=done&page=1&per_page=10  (same as the Laravel endpoint)
app.get('/api/tasks', requireAuth, async (req, res) => {
  const errors = validate(req.query);
  if (Object.keys(errors).length > 0) {
    return res.status(422).json({ message: 'The given data was invalid.', errors });
  }

  const result = await listTasks(db, req.user, req.query);
  res.json(result);
});

// Anything else
app.use((req, res) => {
  res.status(404).json({ message: 'Not found.' });
});

// Express 5 sends errors from async routes here
app.use((err, req, res, next) => {
  console.error(err);
  res.status(500).json({ message: 'Server error.' });
});

const port = Number(process.env.PORT || 4000);
app.listen(port, () => {
  console.log(`Node API running on http://localhost:${port}`);
});
