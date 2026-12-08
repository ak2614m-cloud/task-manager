import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { api } from '../api';

const emptyTask = {
  title: '',
  description: '',
  status: 'todo',
  priority: 'medium',
  due_date: '',
};

// One form for both "new task" and "edit task".
// If the URL has an :id we are editing.
export default function TaskForm() {
  const { id } = useParams();
  const isEdit = Boolean(id);
  const navigate = useNavigate();

  const [form, setForm] = useState(emptyTask);
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(isEdit);
  const [saving, setSaving] = useState(false);

  // For the AI helper
  const [aiText, setAiText] = useState('');
  const [aiLoading, setAiLoading] = useState(false);
  const [aiError, setAiError] = useState('');

  // When editing, load the task first
  useEffect(() => {
    if (!isEdit) return;

    api(`/tasks/${id}`)
      .then((task) => {
        setForm({
          title: task.title,
          description: task.description || '',
          status: task.status,
          priority: task.priority,
          due_date: task.due_date || '',
        });
      })
      .catch((err) => setMessage(err.message))
      .finally(() => setLoading(false));
  }, [id]);

  function handleChange(e) {
    setForm({ ...form, [e.target.name]: e.target.value });
  }

  // Same rules as the server (TaskRequest.php)
  function validate() {
    const errs = {};
    if (!form.title.trim()) errs.title = 'Title is required.';
    if (form.title.length > 255) errs.title = 'Title must be 255 characters or less.';
    if (form.description.length > 5000) errs.description = 'Description is too long.';
    return errs;
  }

  async function handleSubmit(e) {
    e.preventDefault();
    setMessage('');

    const errs = validate();
    setErrors(errs);
    if (Object.keys(errs).length > 0) return;

    // Send null instead of empty strings for optional fields
    const body = {
      ...form,
      description: form.description || null,
      due_date: form.due_date || null,
    };

    setSaving(true);
    try {
      if (isEdit) {
        await api(`/tasks/${id}`, { method: 'PUT', body });
      } else {
        await api('/tasks', { method: 'POST', body });
      }
      navigate('/');
    } catch (err) {
      const serverErrors = {};
      for (const field in err.errors) {
        serverErrors[field] = err.errors[field][0];
      }
      setErrors(serverErrors);
      setMessage(err.message);
    } finally {
      setSaving(false);
    }
  }

  // Ask the API (which asks Claude) to turn a sentence into task fields
  async function askAi() {
    if (!aiText.trim()) return;

    setAiLoading(true);
    setAiError('');
    try {
      const draft = await api('/ai/parse-task', { method: 'POST', body: { text: aiText } });
      // Fill the form, the user can still change things before saving
      setForm({
        ...form,
        title: draft.title,
        description: draft.description || '',
        priority: draft.priority,
        due_date: draft.due_date || '',
      });
    } catch (err) {
      setAiError(err.message);
    } finally {
      setAiLoading(false);
    }
  }

  if (loading) {
    return <p>Loading task...</p>;
  }

  return (
    <div className="card">
      <h1>{isEdit ? 'Edit Task' : 'New Task'}</h1>

      {!isEdit && (
        <div className="ai-box">
          <label>
            Describe your task and let AI fill in the form
            <textarea
              rows="2"
              placeholder="e.g. remind me to file my taxes by Friday, it's urgent"
              value={aiText}
              onChange={(e) => setAiText(e.target.value)}
            />
          </label>
          <button type="button" onClick={askAi} disabled={aiLoading || !aiText.trim()}>
            {aiLoading ? 'Thinking...' : 'Ask AI'}
          </button>
          {aiError && <p className="error">{aiError}</p>}
        </div>
      )}

      {message && <p className="error">{message}</p>}

      <form onSubmit={handleSubmit}>
        <label>
          Title *
          <input name="title" value={form.title} onChange={handleChange} maxLength={255} />
          {errors.title && <span className="field-error">{errors.title}</span>}
        </label>

        <label>
          Description
          <textarea name="description" rows="4" value={form.description} onChange={handleChange} />
          {errors.description && <span className="field-error">{errors.description}</span>}
        </label>

        <div className="row">
          <label>
            Status
            <select name="status" value={form.status} onChange={handleChange}>
              <option value="todo">todo</option>
              <option value="in-progress">in-progress</option>
              <option value="done">done</option>
            </select>
          </label>

          <label>
            Priority
            <select name="priority" value={form.priority} onChange={handleChange}>
              <option value="low">low</option>
              <option value="medium">medium</option>
              <option value="high">high</option>
            </select>
          </label>

          <label>
            Due date
            <input type="date" name="due_date" value={form.due_date} onChange={handleChange} />
            {errors.due_date && <span className="field-error">{errors.due_date}</span>}
          </label>
        </div>

        <div className="form-buttons">
          <button type="submit" disabled={saving}>
            {saving ? 'Saving...' : 'Save'}
          </button>
          <button type="button" className="secondary" onClick={() => navigate('/')}>
            Cancel
          </button>
        </div>
      </form>
    </div>
  );
}
