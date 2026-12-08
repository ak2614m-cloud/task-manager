import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../AuthContext';

const STATUSES = ['todo', 'in-progress', 'done'];

export default function Tasks() {
  const { user } = useAuth();
  const isAdmin = user.role === 'admin';

  const [tasks, setTasks] = useState([]);
  const [status, setStatus] = useState(''); // '' means all
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  async function loadTasks() {
    setLoading(true);
    setError('');
    try {
      let url = `/tasks?page=${page}&per_page=10`;
      if (status) url += `&status=${status}`;

      const data = await api(url);
      setTasks(data.data);
      setLastPage(data.last_page);
      setTotal(data.total);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }

  // Reload whenever the page or filter changes
  useEffect(() => {
    loadTasks();
  }, [page, status]);

  function changeFilter(e) {
    setStatus(e.target.value);
    setPage(1); // go back to the first page when the filter changes
  }

  async function changeStatus(task, newStatus) {
    try {
      const updated = await api(`/tasks/${task.id}`, { method: 'PUT', body: { status: newStatus } });

      if (status) {
        // A filter is on, so the task may not belong in this list anymore - reload it
        loadTasks();
      } else {
        // Replace just this one task in the list
        setTasks(tasks.map((t) => (t.id === task.id ? updated : t)));
      }
    } catch (err) {
      alert(err.message);
    }
  }

  async function deleteTask(task) {
    if (!window.confirm(`Delete "${task.title}"?`)) return;

    try {
      await api(`/tasks/${task.id}`, { method: 'DELETE' });
      // If that was the last task on this page, go back one page
      if (tasks.length === 1 && page > 1) {
        setPage(page - 1);
      } else {
        loadTasks();
      }
    } catch (err) {
      alert(err.message);
    }
  }

  return (
    <div>
      <div className="page-header">
        <h1>{isAdmin ? 'All Tasks' : 'My Tasks'}</h1>
        <Link to="/tasks/new" className="button">+ New Task</Link>
      </div>

      <div className="filters">
        <label>
          Status:{' '}
          <select value={status} onChange={changeFilter}>
            <option value="">All</option>
            {STATUSES.map((s) => (
              <option key={s} value={s}>{s}</option>
            ))}
          </select>
        </label>
        <span className="muted">{total} task(s)</span>
      </div>

      {error && <p className="error">{error}</p>}

      {loading ? (
        <p>Loading tasks...</p>
      ) : tasks.length === 0 ? (
        <p className="muted">No tasks found.</p>
      ) : (
        <table>
          <thead>
            <tr>
              <th>Title</th>
              <th>Status</th>
              <th>Priority</th>
              <th>Due</th>
              {isAdmin && <th>Owner</th>}
              <th></th>
            </tr>
          </thead>
          <tbody>
            {tasks.map((task) => (
              <tr key={task.id}>
                <td>
                  <strong>{task.title}</strong>
                  {task.description && <div className="muted small">{task.description}</div>}
                </td>
                <td>
                  <select value={task.status} onChange={(e) => changeStatus(task, e.target.value)}>
                    {STATUSES.map((s) => (
                      <option key={s} value={s}>{s}</option>
                    ))}
                  </select>
                </td>
                <td>
                  <span className={`badge ${task.priority}`}>{task.priority}</span>
                </td>
                <td>{task.due_date || '-'}</td>
                {isAdmin && <td>{task.user?.name}</td>}
                <td className="actions">
                  <Link to={`/tasks/${task.id}/edit`}>Edit</Link>
                  <button className="danger" onClick={() => deleteTask(task)}>Delete</button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}

      <div className="pagination">
        <button disabled={page <= 1 || loading} onClick={() => setPage(page - 1)}>Prev</button>
        <span>Page {page} of {lastPage}</span>
        <button disabled={page >= lastPage || loading} onClick={() => setPage(page + 1)}>Next</button>
      </div>
    </div>
  );
}
