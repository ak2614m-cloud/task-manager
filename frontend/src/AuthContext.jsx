import { createContext, useContext, useEffect, useState } from 'react';
import { api, getToken, setToken } from './api';

// Holds the logged in user so any component can read it with useAuth()
const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  // On page load, if we have a token, ask the API who we are
  useEffect(() => {
    if (!getToken()) {
      setLoading(false);
      return;
    }

    api('/auth/me')
      .then((data) => setUser(data))
      .catch(() => setToken(null))
      .finally(() => setLoading(false));
  }, []);

  async function login(email, password) {
    const data = await api('/auth/login', { method: 'POST', body: { email, password } });
    setToken(data.access_token);
    setUser(data.user);
  }

  async function register(name, email, password, password_confirmation) {
    const data = await api('/auth/register', {
      method: 'POST',
      body: { name, email, password, password_confirmation },
    });
    setToken(data.access_token);
    setUser(data.user);
  }

  async function logout() {
    try {
      await api('/auth/logout', { method: 'POST' });
    } catch {
      // Even if the server call fails, we still log out locally
    }
    setToken(null);
    setUser(null);
  }

  return (
    <AuthContext.Provider value={{ user, loading, login, register, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  return useContext(AuthContext);
}
