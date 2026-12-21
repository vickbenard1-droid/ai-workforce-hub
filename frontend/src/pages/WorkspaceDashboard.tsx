import React, { useEffect, useState } from 'react';
import {
  BookOpen,
  Bot,
  CheckCircle2,
  CreditCard,
  GitBranch,
  LayoutDashboard,
  LogOut,
  MessageSquare,
  Plug,
  Settings,
  Store,
  Users,
  UsersRound,
} from 'lucide-react';
import { apiRequest } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { WorkflowBuilder } from '../components/WorkflowBuilder';

type WorkspaceTab =
  | 'overview'
  | 'ai-workspace'
  | 'my-agents'
  | 'marketplace'
  | 'agent-teams'
  | 'tasks'
  | 'knowledge'
  | 'integrations'
  | 'billing'
  | 'team'
  | 'settings';

export function WorkspaceDashboard() {
  const { user, activeWorkspace, logout } = useAuth();
  const tenantId = activeWorkspace?.tenant_id ?? null;

  const [tab, setTab] = useState<WorkspaceTab>('overview');
  const [overview, setOverview] = useState<any>(null);
  const [agents, setAgents] = useState<any[]>([]);
  const [marketplace, setMarketplace] = useState<any[]>([]);
  const [models, setModels] = useState<any[]>([]);
  const [orchestration, setOrchestration] = useState<any>({ tasks: [], workflows: [], pending_approvals: [] });
  const [knowledge, setKnowledge] = useState<any[]>([]);
  const [integrations, setIntegrations] = useState<any[]>([]);
  const [billing, setBilling] = useState<any>(null);
  const [team, setTeam] = useState<any>({ members: [], invitations: [], roles: [] });
  const [credentials, setCredentials] = useState<any>({ credentials: [], providers: [] });
  const [notice, setNotice] = useState<string | null>(null);

  // Forms
  const [agentForm, setAgentForm] = useState({ name: '', department: 'Operations', description: '', system_instructions: '', ai_model_id: '' });
  const [taskForm, setTaskForm] = useState({ title: '', description: '', agent_id: '', priority: 'medium', requires_approval: true });
  const [docForm, setDocForm] = useState({ title: '', content_excerpt: '' });
  const [inviteForm, setInviteForm] = useState({ email: '', role_name: 'member' });
  const [byokForm, setByokForm] = useState({ ai_provider_id: '', api_key: '' });
  const [chatAgentId, setChatAgentId] = useState<string>('');
  const [chatInput, setChatInput] = useState('');
  const [chatHistory, setChatHistory] = useState<any[]>([]);

  const loadTab = async () => {
    if (!tenantId) return;
    try {
      if (tab === 'overview') {
        setOverview(await apiRequest('/workspace/overview', {}, tenantId));
      } else if (tab === 'my-agents' || tab === 'ai-workspace' || tab === 'agent-teams') {
        const [a, m] = await Promise.all([
          apiRequest('/workspace/agents', {}, tenantId),
          apiRequest('/workspace/models', {}, tenantId),
        ]);
        setAgents(a.agents || []);
        setModels(m.models || []);
      } else if (tab === 'marketplace') {
        const res = await apiRequest('/workspace/marketplace', {}, tenantId);
        setMarketplace(res.agents || []);
      } else if (tab === 'tasks') {
        const [o, a] = await Promise.all([
          apiRequest('/workspace/orchestration', {}, tenantId),
          apiRequest('/workspace/agents', {}, tenantId),
        ]);
        setOrchestration(o);
        setAgents(a.agents || []);
      } else if (tab === 'knowledge') {
        const res = await apiRequest('/workspace/knowledge', {}, tenantId);
        setKnowledge(res.documents || []);
      } else if (tab === 'integrations') {
        const res = await apiRequest('/workspace/integrations', {}, tenantId);
        setIntegrations(res.integrations || []);
      } else if (tab === 'billing') {
        setBilling(await apiRequest('/workspace/billing', {}, tenantId));
      } else if (tab === 'team') {
        setTeam(await apiRequest('/workspace/team', {}, tenantId));
      } else if (tab === 'settings') {
        setCredentials(await apiRequest('/workspace/provider-credentials', {}, tenantId));
      }
    } catch (err: any) {
      setNotice(err.message);
    }
  };

  useEffect(() => {
    loadTab();
  }, [tab, tenantId]);

  const navItems: { id: WorkspaceTab; label: string; icon: any }[] = [
    { id: 'overview', label: 'Overview', icon: LayoutDashboard },
    { id: 'ai-workspace', label: 'AI Workspace', icon: MessageSquare },
    { id: 'my-agents', label: 'My Agents', icon: Bot },
    { id: 'marketplace', label: 'Agent Marketplace', icon: Store },
    { id: 'agent-teams', label: 'Agent Teams', icon: UsersRound },
    { id: 'tasks', label: 'Tasks & Workflows', icon: GitBranch },
    { id: 'knowledge', label: 'Knowledge Base', icon: BookOpen },
    { id: 'integrations', label: 'Integrations', icon: Plug },
    { id: 'billing', label: 'Usage & Billing', icon: CreditCard },
    { id: 'team', label: 'Team Members', icon: Users },
    { id: 'settings', label: 'Settings', icon: Settings },
  ];

  const handleCreateAgent = async (e: React.FormEvent) => {
    e.preventDefault();
    setNotice(null);
    await apiRequest('/workspace/agents', {
      method: 'POST',
      body: JSON.stringify({
        ...agentForm,
        ai_model_id: agentForm.ai_model_id ? Number(agentForm.ai_model_id) : null,
      }),
    }, tenantId);
    setAgentForm({ name: '', department: 'Operations', description: '', system_instructions: '', ai_model_id: '' });
    setNotice('Custom AI agent created (v1).');
    loadTab();
  };

  const handleDeployMarketplace = async (id: number) => {
    await apiRequest(`/workspace/marketplace/${id}/deploy`, { method: 'POST' }, tenantId);
    setNotice('Marketplace agent deployed to your workspace.');
  };

  const handleCreateTask = async (e: React.FormEvent) => {
    e.preventDefault();
    await apiRequest('/workspace/tasks', {
      method: 'POST',
      body: JSON.stringify({
        ...taskForm,
        agent_id: taskForm.agent_id ? Number(taskForm.agent_id) : null,
      }),
    }, tenantId);
    setTaskForm({ title: '', description: '', agent_id: '', priority: 'medium', requires_approval: true });
    setNotice('Task created and routed through orchestration controls.');
    loadTab();
  };

  const handleReviewApproval = async (approvalId: number, decision: 'approved' | 'rejected') => {
    await apiRequest(`/workspace/approvals/${approvalId}/review`, {
      method: 'POST',
      body: JSON.stringify({ decision }),
    }, tenantId);
    setNotice(`Approval request ${decision}.`);
    loadTab();
  };

  const handleAddKnowledge = async (e: React.FormEvent) => {
    e.preventDefault();
    await apiRequest('/workspace/knowledge', { method: 'POST', body: JSON.stringify(docForm) }, tenantId);
    setDocForm({ title: '', content_excerpt: '' });
    setNotice('Knowledge document added.');
    loadTab();
  };

  const handleInvite = async (e: React.FormEvent) => {
    e.preventDefault();
    await apiRequest('/workspace/team/invite', { method: 'POST', body: JSON.stringify(inviteForm) }, tenantId);
    setInviteForm({ email: '', role_name: 'member' });
    setNotice('Team invitation sent.');
    loadTab();
  };

  const handleSubscribe = async (planSlug: string, gateway: 'stripe' | 'paystack') => {
    const res = await apiRequest('/workspace/billing/subscribe', {
      method: 'POST',
      body: JSON.stringify({ plan_slug: planSlug, billing_cycle: 'monthly', payment_gateway: gateway }),
    }, tenantId);
    setNotice(`Subscribed via ${gateway.toUpperCase()} (${res.gateway_checkout?.reference}).`);
    loadTab();
  };

  const handleSaveByok = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/workspace/provider-credentials', {
        method: 'POST',
        body: JSON.stringify({ ai_provider_id: Number(byokForm.ai_provider_id), api_key: byokForm.api_key }),
      }, tenantId);
      setByokForm({ ai_provider_id: '', api_key: '' });
      setNotice('BYOK API credential encrypted and saved.');
      loadTab();
    } catch (err: any) {
      setNotice(err.message);
    }
  };

  const handleSendChat = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!chatAgentId || !chatInput.trim()) return;
    const msg = chatInput;
    setChatInput('');
    setChatHistory((prev) => [...prev, { role: 'user', content: msg }]);
    try {
      const res = await apiRequest(`/workspace/agents/${chatAgentId}/chat`, {
        method: 'POST',
        body: JSON.stringify({ message: msg }),
      }, tenantId);
      setChatHistory(res.messages || []);
    } catch (err: any) {
      setChatHistory((prev) => [...prev, { role: 'assistant', content: `Gateway Notice: ${err.message}` }]);
    }
  };

  return (
    <div className="min-h-screen bg-slate-950 flex">
      <aside className="w-64 bg-slate-900 border-r border-slate-800 flex flex-col">
        <div className="p-5 border-b border-slate-800">
          <div className="flex items-center gap-2.5">
            <div className="h-8 w-8 rounded-lg bg-indigo-600 flex items-center justify-center">
              <Bot className="h-4 w-4 text-white" />
            </div>
            <div className="min-w-0">
              <div className="text-sm font-bold text-white truncate">{activeWorkspace?.tenant_name || 'Workspace'}</div>
              <div className="text-xs text-slate-400 capitalize">{activeWorkspace?.role_display}</div>
            </div>
          </div>
        </div>

        <nav className="flex-1 p-3 space-y-1 overflow-y-auto">
          {navItems.map((item) => {
            const Icon = item.icon;
            return (
              <button
                key={item.id}
                onClick={() => setTab(item.id)}
                className={`w-full flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium transition ${
                  tab === item.id
                    ? 'bg-indigo-600 text-white'
                    : 'text-slate-400 hover:bg-slate-800 hover:text-white'
                }`}
              >
                <Icon className="h-4 w-4 shrink-0" />
                <span className="truncate">{item.label}</span>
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
        {notice && (
          <div className="mb-6 rounded-lg bg-indigo-500/10 border border-indigo-500/30 px-4 py-3 text-sm text-indigo-300 flex justify-between">
            <span>{notice}</span>
            <button onClick={() => setNotice(null)} className="text-xs text-slate-400 hover:text-white">Dismiss</button>
          </div>
        )}

        {tab === 'overview' && overview && (
          <div className="space-y-6">
            <div>
              <h2 className="text-2xl font-bold text-white">{overview.workspace?.name} — Overview</h2>
              <p className="text-sm text-slate-400">Isolated multi-tenant workspace • Plan: {overview.subscription?.plan?.name || 'Starter'}</p>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
              {[
                { label: 'Active Agents', value: overview.metrics.active_agents },
                { label: 'Total Tasks', value: overview.metrics.total_tasks },
                { label: 'Pending Approvals', value: overview.metrics.pending_approvals },
                { label: 'Credit Balance', value: overview.metrics.credit_balance },
                { label: 'Team Members', value: overview.metrics.team_members },
                { label: 'Knowledge Docs', value: overview.metrics.knowledge_documents },
                { label: 'AI Executions', value: overview.metrics.total_executions },
                { label: 'Credits Used', value: overview.metrics.credits_used_total },
              ].map((s) => (
                <div key={s.label} className="bg-slate-900 border border-slate-800 rounded-xl p-5">
                  <div className="text-xs text-slate-400">{s.label}</div>
                  <div className="text-2xl font-bold text-white mt-1">{s.value}</div>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === 'ai-workspace' && (
          <div className="space-y-4 max-w-3xl">
            <h2 className="text-2xl font-bold text-white">AI Workspace</h2>
            <select
              value={chatAgentId}
              onChange={(e) => setChatAgentId(e.target.value)}
              className="rounded-lg bg-slate-900 border border-slate-800 px-3 py-2 text-sm text-white"
            >
              <option value="">Select an AI Agent to chat with...</option>
              {agents.map((a) => (
                <option key={a.id} value={a.id}>{a.name} ({a.department})</option>
              ))}
            </select>
            <div className="bg-slate-900 border border-slate-800 rounded-xl p-4 h-96 overflow-y-auto space-y-3">
              {chatHistory.length === 0 && <p className="text-sm text-slate-500">Select an agent and start a governed conversation.</p>}
              {chatHistory.map((m, idx) => (
                <div key={idx} className={`p-3 rounded-lg text-sm ${m.role === 'user' ? 'bg-indigo-600/20 text-indigo-100 ml-12' : 'bg-slate-950 text-slate-200 mr-12'}`}>
                  <div className="text-[10px] uppercase text-slate-400 mb-1">{m.role}</div>
                  {m.content}
                </div>
              ))}
            </div>
            <form onSubmit={handleSendChat} className="flex gap-2">
              <input
                value={chatInput}
                onChange={(e) => setChatInput(e.target.value)}
                placeholder="Send an instruction to your agent..."
                className="flex-1 rounded-lg bg-slate-900 border border-slate-800 px-3 py-2 text-sm text-white"
              />
              <button type="submit" className="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-medium text-white">Send</button>
            </form>
          </div>
        )}

        {tab === 'my-agents' && (
          <div className="space-y-6">
            <h2 className="text-2xl font-bold text-white">My AI Agents</h2>
            <form onSubmit={handleCreateAgent} className="bg-slate-900 border border-slate-800 rounded-xl p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
              <input required placeholder="Agent Name" value={agentForm.name} onChange={(e) => setAgentForm({ ...agentForm, name: e.target.value })} className="rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white" />
              <input required placeholder="Department" value={agentForm.department} onChange={(e) => setAgentForm({ ...agentForm, department: e.target.value })} className="rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white" />
              <select value={agentForm.ai_model_id} onChange={(e) => setAgentForm({ ...agentForm, ai_model_id: e.target.value })} className="rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white">
                <option value="">Default Platform Model</option>
                {models.map((m) => <option key={m.id} value={m.id}>{m.display_name} ({m.provider?.name})</option>)}
              </select>
              <input placeholder="Short Description" value={agentForm.description} onChange={(e) => setAgentForm({ ...agentForm, description: e.target.value })} className="rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white" />
              <textarea required placeholder="System Instructions..." value={agentForm.system_instructions} onChange={(e) => setAgentForm({ ...agentForm, system_instructions: e.target.value })} className="md:col-span-2 rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white" rows={3} />
              <button type="submit" className="md:col-span-2 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold text-white">Create Custom Agent</button>
            </form>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {agents.map((a) => (
                <div key={a.id} className="bg-slate-900 border border-slate-800 rounded-xl p-5">
                  <div className="flex justify-between items-start">
                    <div>
                      <h3 className="font-semibold text-white">{a.name}</h3>
                      <p className="text-xs text-indigo-400">{a.department} • v{a.current_version}</p>
                    </div>
                    <span className="text-xs px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-400">{a.status}</span>
                  </div>
                  <p className="text-sm text-slate-400 mt-2">{a.description || a.system_instructions}</p>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === 'marketplace' && (
          <div className="space-y-4">
            <h2 className="text-2xl font-bold text-white">Agent Marketplace</h2>
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              {marketplace.map((a) => (
                <div key={a.id} className="bg-slate-900 border border-slate-800 rounded-xl p-5 flex flex-col justify-between">
                  <div>
                    <span className="text-xs px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300">{a.department}</span>
                    <h3 className="font-semibold text-white mt-2">{a.name}</h3>
                    <p className="text-sm text-slate-400 mt-1">{a.description}</p>
                  </div>
                  <button onClick={() => handleDeployMarketplace(a.id)} className="mt-4 w-full py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white">
                    Deploy to Workspace
                  </button>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === 'agent-teams' && (
          <div className="space-y-4">
            <h2 className="text-2xl font-bold text-white">Agent Teams</h2>
            <p className="text-sm text-slate-400">Multi-agent departmental rosters ready for Phase 2 autonomous handoffs under human-in-the-loop governance.</p>
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              {Array.from(new Set(agents.map((a) => a.department))).map((dept) => (
                <div key={dept} className="bg-slate-900 border border-slate-800 rounded-xl p-5">
                  <h3 className="font-semibold text-white mb-2">{dept} Team</h3>
                  <ul className="space-y-1 text-sm text-slate-300">
                    {agents.filter((a) => a.department === dept).map((a) => (
                      <li key={a.id}>• {a.name}</li>
                    ))}
                  </ul>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === 'tasks' && (
          <div className="space-y-6">
            <h2 className="text-2xl font-bold text-white">Tasks, Visual Workflows & Approvals</h2>
            <WorkflowBuilder tenantId={tenantId} onSaved={loadTab} />
            <form onSubmit={handleCreateTask} className="bg-slate-900 border border-slate-800 rounded-xl p-5 grid grid-cols-1 md:grid-cols-3 gap-3">
              <input required placeholder="Task Title" value={taskForm.title} onChange={(e) => setTaskForm({ ...taskForm, title: e.target.value })} className="rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white" />
              <select value={taskForm.agent_id} onChange={(e) => setTaskForm({ ...taskForm, agent_id: e.target.value })} className="rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white">
                <option value="">Assign Agent...</option>
                {agents.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
              </select>
              <button type="submit" className="rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold text-white">Create Governed Task</button>
            </form>

            {orchestration.pending_approvals?.length > 0 && (
              <div className="bg-amber-500/10 border border-amber-500/30 rounded-xl p-5 space-y-3">
                <h3 className="text-sm font-semibold text-amber-300">Pending Human-in-the-Loop Approvals</h3>
                {orchestration.pending_approvals.map((ap: any) => (
                  <div key={ap.id} className="flex items-center justify-between bg-slate-950/70 p-3 rounded-lg">
                    <span className="text-sm text-white">{ap.action_summary}</span>
                    <div className="flex gap-2">
                      <button onClick={() => handleReviewApproval(ap.id, 'approved')} className="px-3 py-1 rounded bg-emerald-600 text-xs font-medium text-white">Approve</button>
                      <button onClick={() => handleReviewApproval(ap.id, 'rejected')} className="px-3 py-1 rounded bg-red-600 text-xs font-medium text-white">Reject</button>
                    </div>
                  </div>
                ))}
              </div>
            )}

            <div className="space-y-2">
              {orchestration.tasks?.map((t: any) => (
                <div key={t.id} className="bg-slate-900 border border-slate-800 rounded-xl p-4 flex justify-between items-center">
                  <div>
                    <div className="font-medium text-white">{t.title}</div>
                    <div className="text-xs text-slate-400">Agent: {t.agent?.name || 'Unassigned'} • Priority: {t.priority}</div>
                  </div>
                  <span className="text-xs px-2.5 py-1 rounded-full bg-slate-800 text-indigo-300">{t.status}</span>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === 'knowledge' && (
          <div className="space-y-6">
            <h2 className="text-2xl font-bold text-white">Knowledge Base</h2>
            <form onSubmit={handleAddKnowledge} className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
              <input required placeholder="Document Title" value={docForm.title} onChange={(e) => setDocForm({ ...docForm, title: e.target.value })} className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white" />
              <textarea placeholder="Document content or policy excerpt..." value={docForm.content_excerpt} onChange={(e) => setDocForm({ ...docForm, content_excerpt: e.target.value })} className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white" rows={3} />
              <button type="submit" className="px-4 py-2 rounded-lg bg-indigo-600 text-sm font-semibold text-white">Add Knowledge Document</button>
            </form>
            <div className="space-y-2">
              {knowledge.map((d) => (
                <div key={d.id} className="bg-slate-900 border border-slate-800 rounded-xl p-4">
                  <div className="font-medium text-white">{d.title}</div>
                  <p className="text-xs text-slate-400 mt-1">{d.content_excerpt}</p>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === 'integrations' && (
          <div className="space-y-4">
            <h2 className="text-2xl font-bold text-white">Integrations</h2>
            <p className="text-sm text-slate-400">Connect Slack, HubSpot, Notion, Google Workspace, or custom webhooks for your AI agents.</p>
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              {integrations.length === 0 && <div className="text-sm text-slate-500">No active integrations yet.</div>}
              {integrations.map((i) => (
                <div key={i.id} className="bg-slate-900 border border-slate-800 rounded-xl p-4">
                  <div className="font-medium text-white">{i.name}</div>
                  <div className="text-xs text-emerald-400 mt-1">{i.status}</div>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === 'billing' && billing && (
          <div className="space-y-6">
            <h2 className="text-2xl font-bold text-white">Usage, Credits & Billing</h2>
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div className="bg-slate-900 border border-slate-800 rounded-xl p-5">
                <div className="text-xs text-slate-400">Current Plan</div>
                <div className="text-xl font-bold text-white mt-1">{billing.subscription?.plan?.name || 'None'}</div>
              </div>
              <div className="bg-slate-900 border border-slate-800 rounded-xl p-5">
                <div className="text-xs text-slate-400">Credit Wallet Balance</div>
                <div className="text-xl font-bold text-emerald-400 mt-1">{billing.wallet?.balance ?? 0} credits</div>
              </div>
              <div className="bg-slate-900 border border-slate-800 rounded-xl p-5">
                <div className="text-xs text-slate-400">Lifetime Debited</div>
                <div className="text-xl font-bold text-white mt-1">{billing.wallet?.lifetime_debited ?? 0} credits</div>
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              {billing.plans?.map((p: any) => (
                <div key={p.id} className="bg-slate-900 border border-slate-800 rounded-xl p-5 flex flex-col justify-between">
                  <div>
                    <h3 className="text-lg font-bold text-white">{p.name}</h3>
                    <div className="text-2xl font-bold text-indigo-400 mt-1">${p.monthly_price}/mo</div>
                    <p className="text-xs text-slate-400 mt-2">{p.description}</p>
                    <ul className="mt-3 space-y-1 text-xs text-slate-300">
                      {p.features?.map((f: string) => <li key={f} className="flex items-center gap-1.5"><CheckCircle2 className="h-3.5 w-3.5 text-emerald-400" /> {f}</li>)}
                    </ul>
                  </div>
                  <div className="mt-4 flex gap-2">
                    <button onClick={() => handleSubscribe(p.slug, 'stripe')} className="flex-1 py-2 rounded-lg bg-indigo-600 text-xs font-semibold text-white">Stripe</button>
                    <button onClick={() => handleSubscribe(p.slug, 'paystack')} className="flex-1 py-2 rounded-lg bg-emerald-600 text-xs font-semibold text-white">Paystack</button>
                  </div>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === 'team' && (
          <div className="space-y-6">
            <h2 className="text-2xl font-bold text-white">Team Members & Invitations</h2>
            <form onSubmit={handleInvite} className="bg-slate-900 border border-slate-800 rounded-xl p-5 flex flex-wrap gap-3">
              <input type="email" required placeholder="colleague@company.com" value={inviteForm.email} onChange={(e) => setInviteForm({ ...inviteForm, email: e.target.value })} className="flex-1 rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white" />
              <select value={inviteForm.role_name} onChange={(e) => setInviteForm({ ...inviteForm, role_name: e.target.value })} className="rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white">
                {team.roles?.map((r: any) => <option key={r.id} value={r.name}>{r.display_name}</option>)}
              </select>
              <button type="submit" className="px-4 py-2 rounded-lg bg-indigo-600 text-sm font-semibold text-white">Invite Member</button>
            </form>

            <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-950 text-slate-400 text-xs uppercase">
                  <tr>
                    <th className="px-4 py-3">Member</th>
                    <th className="px-4 py-3">Email</th>
                    <th className="px-4 py-3">Role</th>
                    <th className="px-4 py-3">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-800">
                  {team.members?.map((m: any) => (
                    <tr key={m.id}>
                      <td className="px-4 py-3 text-white">{m.user?.name}</td>
                      <td className="px-4 py-3 text-slate-300">{m.user?.email}</td>
                      <td className="px-4 py-3 text-indigo-300">{m.role?.display_name}</td>
                      <td className="px-4 py-3 text-emerald-400">{m.status}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {tab === 'settings' && (
          <div className="space-y-6 max-w-2xl">
            <h2 className="text-2xl font-bold text-white">Workspace Settings & BYOK Credentials</h2>
            <form onSubmit={handleSaveByok} className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
              <h3 className="text-sm font-semibold text-white">Bring Your Own API Key (Encrypted)</h3>
              <select required value={byokForm.ai_provider_id} onChange={(e) => setByokForm({ ...byokForm, ai_provider_id: e.target.value })} className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white">
                <option value="">Select AI Provider...</option>
                {credentials.providers?.map((p: any) => <option key={p.id} value={p.id}>{p.name}</option>)}
              </select>
              <input type="password" required placeholder="sk-..." value={byokForm.api_key} onChange={(e) => setByokForm({ ...byokForm, api_key: e.target.value })} className="w-full rounded-lg bg-slate-950 border border-slate-800 px-3 py-2 text-sm text-white" />
              <button type="submit" className="px-4 py-2 rounded-lg bg-indigo-600 text-sm font-semibold text-white">Save Encrypted BYOK Key</button>
            </form>
            <div className="space-y-2">
              {credentials.credentials?.map((c: any) => (
                <div key={c.id} className="bg-slate-900 border border-slate-800 rounded-xl p-4 flex justify-between text-sm">
                  <span className="text-white">{c.provider?.name} ({c.label})</span>
                  <span className="font-mono text-slate-400">{c.key_hint}</span>
                </div>
              ))}
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
