// Runs the real SQL from init.sql and tasks.js against PGlite,
// which is Postgres compiled to WebAssembly (no server needed).
// Run with: npm test

const { test, before } = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const jwt = require('jsonwebtoken');
const { validate, listTasks } = require('../tasks');
const { requireAuth } = require('../auth');

let db;

before(async () => {
  const { PGlite } = await import('@electric-sql/pglite');
  db = new PGlite();
  await db.exec(fs.readFileSync(path.join(__dirname, '..', 'init.sql'), 'utf8'));
});

const alice = { id: 2, role: 'user' };
const admin = { id: 1, role: 'admin' };

test('a user only sees their own tasks', async () => {
  const result = await listTasks(db, alice, {});

  assert.strictEqual(result.total, 3);
  assert.ok(result.data.every((t) => t.user_id === 2));
  assert.strictEqual(result.data[0].user.name, 'Alice');
});

test('an admin sees all tasks and can filter by user', async () => {
  assert.strictEqual((await listTasks(db, admin, {})).total, 6);
  assert.strictEqual((await listTasks(db, admin, { user_id: '3' })).total, 2);
});

test('a normal user cannot use user_id to see other tasks', async () => {
  const result = await listTasks(db, alice, { user_id: '3' });
  assert.ok(result.data.every((t) => t.user_id === 2));
});

test('filter by status and paginate', async () => {
  const done = await listTasks(db, alice, { status: 'done' });
  assert.strictEqual(done.total, 1);
  assert.strictEqual(done.data[0].status, 'done');

  const page2 = await listTasks(db, admin, { per_page: '4', page: '2' });
  assert.strictEqual(page2.data.length, 2);
  assert.strictEqual(page2.last_page, 2);
});

test('newest tasks come first and dates look like Laravel', async () => {
  const result = await listTasks(db, admin, {});
  assert.strictEqual(result.data[0].title, 'Plan team lunch');
  assert.match(result.data[0].due_date, /^\d{4}-\d{2}-\d{2}$/);
});

test('bad query values are rejected', () => {
  assert.deepStrictEqual(Object.keys(validate({ status: 'bogus', per_page: '1000' })), ['status', 'per_page']);
  assert.deepStrictEqual(validate({ status: 'todo', per_page: '10' }), {});
});

test('the database rejects an invalid status', async () => {
  await assert.rejects(db.query("INSERT INTO tasks (user_id, title, status) VALUES (2, 'x', 'later')"));
});

// ----- auth middleware -----

function runAuth(authorization) {
  const req = { headers: { authorization } };
  const res = {
    statusCode: 200,
    status(code) { this.statusCode = code; return this; },
    json() { return this; },
  };
  let nextCalled = false;
  requireAuth(req, res, () => { nextCalled = true; });
  return { req, res, nextCalled };
}

test('auth accepts a token signed like Laravel does', () => {
  process.env.JWT_SECRET = 'test-secret';
  // Laravel's token has "sub" as a string and our custom "role" claim
  const token = jwt.sign({ sub: '2', role: 'user' }, 'test-secret', { algorithm: 'HS256', expiresIn: 900 });

  const { req, nextCalled } = runAuth(`Bearer ${token}`);
  assert.ok(nextCalled);
  assert.deepStrictEqual(req.user, { id: 2, role: 'user' });
});

test('auth rejects missing, wrong and expired tokens', () => {
  process.env.JWT_SECRET = 'test-secret';
  const wrong = jwt.sign({ sub: '2' }, 'other-secret');
  const expired = jwt.sign({ sub: '2', exp: Math.floor(Date.now() / 1000) - 60 }, 'test-secret');

  assert.strictEqual(runAuth(undefined).res.statusCode, 401);
  assert.strictEqual(runAuth(`Bearer ${wrong}`).res.statusCode, 401);
  assert.strictEqual(runAuth(`Bearer ${expired}`).res.statusCode, 401);
});

test('bad user_id and page values are rejected instead of crashing', () => {
  assert.ok(validate({ user_id: 'abc' }).user_id);
  assert.ok(validate({ user_id: '1.5' }).user_id);
  assert.ok(validate({ user_id: ['2', '3'] }).user_id);
  assert.ok(validate({ page: '1e30' }).page);
  assert.ok(validate({ page: '99999999999999999999' }).page);
  assert.deepStrictEqual(validate({ user_id: '3', page: '2' }), {});
});
