import { Navigate } from 'react-router-dom';
import { useAuth } from '../AuthContext';

// Like ProtectedRoute, but the user must also be an admin.
// (The API checks this too - hiding the page is just for a nicer UI.)
export default function AdminRoute({ children }) {
  const { user, loading } = useAuth();

  if (loading) {
    return <p>Loading...</p>;
  }

  if (!user) {
    return <Navigate to="/login" />;
  }

  if (user.role !== 'admin') {
    return <Navigate to="/" />;
  }

  return children;
}
