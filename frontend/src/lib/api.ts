const API_BASE = import.meta.env.VITE_API_URL || '/api/v1';

export interface WorkspaceSummary {
  tenant_id: number;
  tenant_uuid: string;
  tenant_name: string;
  tenant_slug: string;
  role: string;
  role_display: string;
  permissions: string[];
}

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  is_super_admin: boolean;
  status: string;
  workspaces: WorkspaceSummary[];
}

export async function apiRequest<T = any>(
  path: string,
  options: RequestInit = {},
  tenantId?: number | null
): Promise<T> {
  const token = localStorage.getItem('awh_token');
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(options.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }),
    ...(options.headers as Record<string, string>),
  };

  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }
  if (tenantId) {
    headers['X-Tenant-ID'] = String(tenantId);
  }

  const res = await fetch(`${API_BASE}${path}`, {
    ...options,
    headers,
  });

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const msg = data?.message || 'Request failed';
    throw new Error(msg);
  }

  return data as T;
}
