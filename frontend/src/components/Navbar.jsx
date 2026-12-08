import { Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../AuthContext';

export default function Navbar() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();

  async function handleLogout() {
    await logout();
    navigate('/login');
  }

  return (
    <nav className="navbar">
      <Link to="/" className="brand">Task Manager</Link>

      {user && (
        <div className="nav-links">
          <Link to="/">My Tasks</Link>
          <Link to="/tasks/new">New Task</Link>
          {/* Only admins see this link */}
          {user.role === 'admin' && <Link to="/admin/stats">Stats</Link>}
          <span className="muted">
            {user.name} ({user.role})
          </span>
          <button onClick={handleLogout}>Logout</button>
        </div>
      )}
    </nav>
  );
}
