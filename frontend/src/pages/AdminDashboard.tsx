import React, { useEffect, useState } from 'react';
import {
  Activity,
  Bot,
  Building2,
  Cpu,
  CreditCard,
  KeyRound,
  LogOut,
  Settings,
  Shield,
  Users,
} from 'lucide-react';
import { apiRequest } from '../lib/api';
import { useAuth } from '../context/AuthContext';

type AdminTab = 'overview' | 'businesses' | 'users' | 'subscriptions' | 'providers' | 'agents' | 'logs' | 'settings';

export function AdminDashboard() {
  const { user, logout } = useAuth();
  const [tab, setTab] = useState<AdminTab>('overview');
  const [overview, setOverview] = useState<any>(null);
  const [businesses, setBusinesses] = useState<any[]>([]);
  const [users, setUsers] = useState<any[]>([]);
  const [subscriptions, setSubscriptions] = useState<any[]>([]);
  const [providers, setProviders] = useState<any[]>([]);
  const [logs, setLogs] = useState<any[]>([]);
  const [statusMsg, setStatusMsg] = useState<string | null>(null);

  const [credProviderId, setCredProviderId] = useState<string>('');
  const [credApiKey, setCredApiKey] = useState<string>('');

  const [agentForm, setAgentForm] = useState({
    name: '',
    department: 'Operations',
    description: '',
    system_instructions: '',
  });

  const loadData = async () => {
    try {
      if (tab === 'overview') {
        setOverview(await apiRequest('/admin/overview'));
      } else if (tab === 'businesses') {
        const res = await apiRequest('/admin/businesses');
        setBusinesses(res.businesses || []);
      } else if (tab === 'users') {
        const res = await apiRequest('/admin/users');
        setUsers(res.users || []);
      } else if (tab === 'subscriptions') {
        const res = await apiRequest('/admin/subscriptions');
        setSubscriptions(res.subscriptions || []);
      } else if (tab === 'providers') {
        const res = await apiRequest('/admin/providers');
        setProviders(res.providers || []);
      } else if (tab === 'logs') {
        const res = await apiRequest('/admin/audit-logs');
        setLogs(res.logs || []);
      }
    } catch (e: any) {
      setStatusMsg(e.message);
    }
  };

  useEffect(() => {
    loadData();
  }, [tab]);

  const savePlatformCredential = async (e: React.FormEvent) => {
    e.preventDefault();
    setStatusMsg(null);
    await apiRequest('/admin/providers/credentials', {
      method: 'POST',
      body: JSON.stringify({ ai_provider_id: Number(credProviderId), api_key: credApiKey }),
    });
    setCredApiKey('');
    setStatusMsg('Platform API credential encrypted and stored.');
    loadData();
  };

  const createPlatformAgent = async (e: React.FormEvent) => {
    e.preventDefault();
    setStatusMsg(null);
    await apiRequest('/admin/agents', {
      method: 'POST',
      body: JSON.stringify(agentForm),
    });
    setAgentForm({ name: '', department: 'Operations', description: '', system_instructions: '' });
    setStatusMsg('Platform marketplace agent published.');
  };

  const navItems: { id: AdminTab; label: string; icon: any }[] = [
    { id: 'overview', label: 'Platform Overview', icon: Activity },
    { id: 'businesses', label: 'Businesses', icon: Building2 },
    { id: 'users', label: 'Users', icon: Users },
    { id: 'subscriptions', label: 'Subscriptions', icon: CreditCard },
    { id: 'providers', label: 'AI Providers & Models', icon: Cpu },
    { id: 'agents', label: 'Platform Agents', icon: Bot },
    { id: 'logs', label: 'System Audit Logs', icon: Shield },
    { id: 'settings', label: 'Platform Config', icon: Settings },
  ];

  return (
    <div className="min-h-screen bg-slate-950 flex">
      <aside className="w-64 bg-slate-900 border-r border-slate-800 flex flex-col">
        <div className="p-5 border-b border-slate-800 flex items-center gap-3">
          <div className="h-9 w-9 rounded-lg bg-amber-500/20 border border-amber-500/40 flex items-center justify-center">
            <Shield className="h-5 w-5 text-amber-400" />
          </div>
          <div>
            <div className="text-sm font-bold text-white">Super Admin</div>
            <div className="text-xs text-slate-400">AI Workforce Hub</div>
          </div>
        </div>

        <nav className="flex-1 p-3 space-y-1">
          {navItems.map((item) => {
            const Icon = item.icon;
            return (
              <button
                key={item.id}
                onClick={() => setTab(item.id)}
                className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition ${
                  tab === item.id
                    ? 'bg-indigo-600 text-white'
                    : 'text-slate-400 hover:bg-slate-800 hover:text-white'
                }`}
              >
                <Icon className="h-4 w-4" />
                {item.label}
              </button>
            );
          })}
        </nav>

        <div className="p-4 border-t border-slate-800">
          <div className="text-xs text-slate-400 truncate mb-2">{user?.email}</div>
          <button
            onClick={logout}
            className="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-medium text-slate-200"
          >
            <LogOut className="h-3.5 w-3.5" /> Sign Out
          </button>
        </div>
      </aside>

      <main className="flex-1 p-8 overflow-y-auto">
        {statusMsg && (
          <div className="mb-6 rounded-lg bg-indigo-500/10 border border-indigo-500/30 px-4 py-3 text-sm text-indigo-300">
            {statusMsg}
          </div>
        )}

        {tab === 'overview' && overview && (
          <div className="space-y-6">
            <h2 className="text-2xl font-bold text-white">Platform Administration Overview</h2>
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
              {[
                { label: 'Total Users', value: overview.metrics.total_users },
                { label: 'Registered Businesses', value: overview.metrics.total_businesses },
                { label: 'Active Subscriptions', value: overview.metrics.active_subscriptions },
                { label: 'Monthly Revenue (MRR)', value: `$${overview.metrics.subscription_revenue}` },
                { label: 'Total Agents', value: overview.metrics.total_agents },
                { label: 'Platform Agents', value: overview.metrics.platform_agents },
                { label: 'AI Executions', value: overview.metrics.total_executions },
                { label: 'Credits Consumed', value: overview.metrics.total_credits_consumed },
              ].map((stat) => (
                <div key={stat.label} className="bg-slate-900 border border-slate-800 rounded-xl p-5">
                  <div className="text-xs text-slate-400">{stat.label}</div>
                  <div className="text-2xl font-bold text-white mt-1">{stat.value}</div>
                </div>
              ))}
            </div>

            <div className="bg-slate-900 border border-slate-800 rounded-xl p-5">
              <h3 className="text-sm font-semibold text-white mb-4">AI Provider Status</h3>
              <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                {overview.providers?.map((p: any) => (
                  <div key={p.id} className="p-3 rounded-lg bg-slate-950 border border-slate-800">
                    <div className="flex items-center justify-between">
                      <span className="text-sm font-medium text-white">{p.name}</span>
                      <span className="text-xs px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-400">
                        {p.status}
                      </span>
                    </div>
                    <div className="text-xs text-slate-400 mt-1">{p.models_count} models configured</div>
                  </div>
                ))}
              </div>
            </div>
          </div>
        )}

        {tab === 'businesses' && (
          <div className="space-y-4">
            <h2 className="text-2xl font-bold text-white">Registered Businesses (Tenants)</h2>
            <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-950 text-slate-400 text-xs uppercase">
                  <tr>
                    <th className="px-4 py-3">Business</th>
                    <th className="px-4 py-3">Owner</th>
                    <th className="px-4 py-3">Plan</th>
                    <th className="px-4 py-3">Credits</th>
                    <th className="px-4 py-3">Agents / Tasks</th>
                    <th className="px-4 py-3">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-800">
                  {businesses.map((b) => (
                    <tr key={b.id}>
                      <td className="px-4 py-3 font-medium text-white">{b.name}</td>
                      <td className="px-4 py-3 text-slate-300">{b.owner?.email}</td>
                      <td className="px-4 py-3 text-indigo-300">{b.active_subscription?.plan?.name || 'None'}</td>
                      <td className="px-4 py-3 text-slate-300">{b.credit_wallet?.balance ?? 0}</td>
                      <td className="px-4 py-3 text-slate-300">{b.agents_count} / {b.tasks_count}</td>
                      <td className="px-4 py-3">
                        <span className="text-xs px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-400">{b.status}</span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {tab === 'users' && (
          <div className="space-y-4">
            <h2 className="text-2xl font-bold text-white">Registered Users</h2>
            <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-950 text-slate-400 text-xs uppercase">
                  <tr>
                    <th className="px-4 py-3">Name</th>
                    <th className="px-4 py-3">Email</th>
                    <th className="px-4 py-3">Role</th>
                    <th className="px-4 py-3">Workspaces</th>
                    <th className="px-4 py-3">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-800">
                  {users.map((u) => (
                    <tr key={u.id}>
                      <td className="px-4 py-3 font-medium text-white">{u.name}</td>
                      <td className="px-4 py-3 text-slate-300">{u.email}</td>
                      <td className="px-4 py-3 text-amber-300">{u.is_super_admin ? 'Super Admin' : 'Customer'}</td>
                      <td className="px-4 py-3 text-slate-300">{u.memberships_count}</td>
                      <td className="px-4 py-3 text-emerald-400">{u.status}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {tab === 'subscriptions' && (
          <div className="space-y-4">
            <h2 className="text-2xl font-bold text-white">Active Subscriptions</h2>
            <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-950 text-slate-400 text-xs uppercase">
                  <tr>
                    <th className="px-4 py-3">Business</th>
                    <th className="px-4 py-3">Plan</th>
                    <th className="px-4 py-3">Cycle</th>
                    <th className="px-4 py-3">Gateway</th>
                    <th className="px-4 py-3">Amount</th>
                    <th className="px-4 py-3">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-800">
                  {subscriptions.map((s) => (
                    <tr key={s.id}>
                      <td className="px-4 py-3 text-white">{s.tenant?.name}</td>
                      <td className="px-4 py-3 text-indigo-300">{s.plan?.name}</td>
                      <td className="px-4 py-3 text-slate-300 capitalize">{s.billing_cycle}</td>
                      <td className="px-4 py-3 text-slate-300 uppercase">{s.payment_gateway}</td>
                      <td className="px-4 py-3 text-white">${s.amount} {s.currency}</td>
                      <td className="px-4 py-3 text-emerald-400">{s.status}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {tab === 'providers' && (
          <div className="space-y-6">
            <h2 className="text-2xl font-bold text-white">AI Providers, Models & Platform Credentials</h2>
            <form onSubmit={savePlatformCredential} className="bg-slate-900 border border-slate-800 rounded-xl p-5 flex flex-wrap gap-3 items-end">
              <div className="flex-1 min-w-48">
                <label className="block text-xs text-slate-400 mb-1">Provider</label>
                <select
                  required
                  value={credProviderId}
                  onChange={(e) => setCredProviderId(e.target.value)}
                  className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white"
                >
                  <option value="">Select Provider</option>
                  {providers.map((p) => (
                    <option key={p.id} value={p.id}>{p.name} ({p.driver})</option>
                  ))}
                </select>
              </div>
              <div className="flex-1 min-w-64">
                <label className="block text-xs text-slate-400 mb-1">Platform API Key (Encrypted at rest)</label>
                <input
                  type="password"
                  required
                  value={credApiKey}
                  onChange={(e) => setCredApiKey(e.target.value)}
                  placeholder="sk-..."
                  className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white"
                />
              </div>
              <button type="submit" className="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-medium text-white flex items-center gap-2">
                <KeyRound className="h-4 w-4" /> Save Encrypted Key
              </button>
            </form>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {providers.map((p) => (
                <div key={p.id} className="bg-slate-900 border border-slate-800 rounded-xl p-5">
                  <div className="flex items-center justify-between mb-3">
                    <div>
                      <h3 className="font-semibold text-white">{p.name}</h3>
                      <p className="text-xs text-slate-400">{p.base_url}</p>
                    </div>
                    <span className="text-xs px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-400">{p.status}</span>
                  </div>
                  <div className="text-xs text-slate-400 mb-2">
                    Platform Credential: {p.credentials?.length ? `Configured (${p.credentials[0].key_hint})` : 'Not configured'}
                  </div>
                  <div className="space-y-1">
                    {p.models?.map((m: any) => (
                      <div key={m.id} className="text-xs px-2.5 py-1.5 rounded bg-slate-950 border border-slate-800 flex justify-between">
                        <span className="text-slate-200">{m.display_name} ({m.model_key})</span>
                        <span className="text-slate-400">{m.credits_per_1k_tokens} cr/1k</span>
                      </div>
                    ))}
                  </div>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === 'agents' && (
          <div className="space-y-6 max-w-2xl">
            <h2 className="text-2xl font-bold text-white">Create Platform Marketplace Agent</h2>
            <form onSubmit={createPlatformAgent} className="bg-slate-900 border border-slate-800 rounded-xl p-6 space-y-4">
              <div>
                <label className="block text-xs text-slate-400 mb-1">Agent Name</label>
                <input
                  required
                  value={agentForm.name}
                  onChange={(e) => setAgentForm({ ...agentForm, name: e.target.value })}
                  className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white"
                />
              </div>
              <div>
                <label className="block text-xs text-slate-400 mb-1">Department</label>
                <input
                  required
                  value={agentForm.department}
                  onChange={(e) => setAgentForm({ ...agentForm, department: e.target.value })}
                  className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white"
                />
              </div>
              <div>
                <label className="block text-xs text-slate-400 mb-1">Description</label>
                <input
                  value={agentForm.description}
                  onChange={(e) => setAgentForm({ ...agentForm, description: e.target.value })}
                  className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white"
                />
              </div>
              <div>
                <label className="block text-xs text-slate-400 mb-1">System Instructions</label>
                <textarea
                  required
                  rows={4}
                  value={agentForm.system_instructions}
                  onChange={(e) => setAgentForm({ ...agentForm, system_instructions: e.target.value })}
                  className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white"
                />
              </div>
              <button type="submit" className="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold text-white">
                Publish Platform Agent
              </button>
            </form>
          </div>
        )}

        {tab === 'logs' && (
          <div className="space-y-4">
            <h2 className="text-2xl font-bold text-white">System Activity & Audit Logs</h2>
            <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-950 text-slate-400 uppercase">
                  <tr>
                    <th className="px-4 py-3">Timestamp</th>
                    <th className="px-4 py-3">Action</th>
                    <th className="px-4 py-3">User</th>
                    <th className="px-4 py-3">Tenant</th>
                    <th className="px-4 py-3">IP</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-800">
                  {logs.map((l) => (
                    <tr key={l.id}>
                      <td className="px-4 py-2.5 text-slate-400">{new Date(l.created_at).toLocaleString()}</td>
                      <td className="px-4 py-2.5 font-mono text-indigo-300">{l.action}</td>
                      <td className="px-4 py-2.5 text-slate-300">{l.user?.email || 'System'}</td>
                      <td className="px-4 py-2.5 text-slate-300">{l.tenant?.name || 'Platform'}</td>
                      <td className="px-4 py-2.5 text-slate-400">{l.ip_address || '-'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {tab === 'settings' && (
          <div className="space-y-4">
            <h2 className="text-2xl font-bold text-white">Platform Configuration</h2>
            <div className="bg-slate-900 border border-slate-800 rounded-xl p-6 text-sm text-slate-300">
              Platform-level security policies, default rate limits, and global provider fallback routing are managed via encrypted environment secrets and `platform_settings`.
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
