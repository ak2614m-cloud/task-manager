const jwt = require('jsonwebtoken');

// Express middleware: checks the "Authorization: Bearer <token>" header.
// The token is made by the Laravel API, so we use the same JWT_SECRET.
function requireAuth(req, res, next) {
  const header = req.headers.authorization || '';
  const token = header.startsWith('Bearer ') ? header.slice(7) : null;

  if (!token) {
    return res.status(401).json({ message: 'Unauthenticated.' });
  }

  try {
    // Throws if the signature is wrong or the token has expired
    const payload = jwt.verify(token, process.env.JWT_SECRET, { algorithms: ['HS256'] });

    // Laravel puts the user id in "sub" and we added a custom "role" claim
    req.user = {
      id: Number(payload.sub),
      role: payload.role,
    };

    next();
  } catch (err) {
    return res.status(401).json({ message: 'Unauthenticated.' });
  }
}

module.exports = { requireAuth };
