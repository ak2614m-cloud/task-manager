import { Navigate } from 'react-router-dom';
import { useAuth } from '../AuthContext';

// Shows the page only if someone is logged in, otherwise sends them to /login
export default function ProtectedRoute({ children }) {
  const { user, loading } = useAuth();

  if (loading) {
    return <p>Loading...</p>;
  }

  if (!user) {
    return <Navigate to="/login" />;
  }

  return children;
}
