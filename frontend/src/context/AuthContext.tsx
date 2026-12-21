import React, { createContext, useContext, useEffect, useState } from 'react';
import { apiRequest, type AuthUser, type WorkspaceSummary } from '../lib/api';

interface AuthContextValue {
  user: AuthUser | null;
  activeWorkspace: WorkspaceSummary | null;
  loading: boolean;
  login: (email: string, password: string) => Promise<void>;
  registerBusiness: (payload: {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    business_name: string;
    industry: string;
  }) => Promise<void>;
  logout: () => Promise<void>;
  selectWorkspace: (tenantId: number) => void;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [activeTenantId, setActiveTenantId] = useState<number | null>(() => {
    const saved = localStorage.getItem('awh_tenant_id');
    return saved ? Number(saved) : null;
  });
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const token = localStorage.getItem('awh_token');
    if (!token) {
      setLoading(false);
      return;
    }

    apiRequest<{ user: AuthUser }>('/auth/me')
      .then((res) => {
        setUser(res.user);
        if (!activeTenantId && res.user.workspaces.length > 0) {
          setActiveTenantId(res.user.workspaces[0].tenant_id);
        }
      })
      .catch(() => {
        localStorage.removeItem('awh_token');
      })
      .finally(() => setLoading(false));
  }, []);

  const activeWorkspace =
    user?.workspaces.find((w) => w.tenant_id === activeTenantId) ??
    user?.workspaces[0] ??
    null;

  const login = async (email: string, password: string) => {
    const res = await apiRequest<{ token: string; user: AuthUser }>('/auth/login', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    });
    localStorage.setItem('awh_token', res.token);
    setUser(res.user);
    if (res.user.workspaces.length > 0) {
      const tid = res.user.workspaces[0].tenant_id;
      setActiveTenantId(tid);
      localStorage.setItem('awh_tenant_id', String(tid));
    }
  };

  const registerBusiness = async (payload: {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    business_name: string;
    industry: string;
  }) => {
    const res = await apiRequest<{ token: string; user: AuthUser }>('/auth/register-business', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
    localStorage.setItem('awh_token', res.token);
    setUser(res.user);
    if (res.user.workspaces.length > 0) {
      const tid = res.user.workspaces[0].tenant_id;
      setActiveTenantId(tid);
      localStorage.setItem('awh_tenant_id', String(tid));
    }
  };

  const logout = async () => {
    try {
      await apiRequest('/auth/logout', { method: 'POST' });
    } catch {
      // ignore
    }
    localStorage.removeItem('awh_token');
    localStorage.removeItem('awh_tenant_id');
    setUser(null);
    setActiveTenantId(null);
  };

  const selectWorkspace = (tenantId: number) => {
    setActiveTenantId(tenantId);
    localStorage.setItem('awh_tenant_id', String(tenantId));
  };

  return (
    <AuthContext.Provider
      value={{ user, activeWorkspace, loading, login, registerBusiness, logout, selectWorkspace }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
