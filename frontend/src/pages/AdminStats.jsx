import { useEffect, useState } from 'react';
import { api } from '../api';

// Admin only: how many tasks each user has, by status
export default function AdminStats() {
  const [rows, setRows] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    api('/admin/stats')
      .then((data) => setRows(data))
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, []);

  if (loading) return <p>Loading stats...</p>;
  if (error) return <p className="error">{error}</p>;

  return (
    <div>
      <h1>Tasks per user</h1>
      <table>
        <thead>
          <tr>
            <th>User</th>
            <th>Email</th>
            <th>To do</th>
            <th>In progress</th>
            <th>Done</th>
            <th>Total</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.user_id}>
              <td>{row.name}</td>
              <td>{row.email}</td>
              <td>{row.todo}</td>
              <td>{row.in_progress}</td>
              <td>{row.done}</td>
              <td><strong>{row.total}</strong></td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
