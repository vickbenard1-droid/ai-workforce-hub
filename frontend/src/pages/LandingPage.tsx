import { Bot, CheckCircle2, Cpu, GitBranch, ShieldCheck, Users } from 'lucide-react';

export function LandingPage({ onGetStarted }: { onGetStarted: () => void }) {
  return (
    <div className="min-h-screen bg-slate-950 text-slate-100">
      <header className="border-b border-slate-800/80 bg-slate-950/90 backdrop-blur sticky top-0 z-20">
        <div className="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">
          <div className="flex items-center gap-2.5">
            <div className="h-9 w-9 rounded-lg bg-indigo-600 flex items-center justify-center">
              <Bot className="h-5 w-5 text-white" />
            </div>
            <span className="font-bold text-lg tracking-tight text-white">AI Workforce Hub</span>
          </div>
          <nav className="hidden md:flex items-center gap-6 text-sm text-slate-300">
            <a href="#features" className="hover:text-white">Features</a>
            <a href="#employees" className="hover:text-white">AI Employees</a>
            <a href="#pricing" className="hover:text-white">Pricing</a>
            <a href="#security" className="hover:text-white">Security</a>
          </nav>
          <div className="flex items-center gap-3">
            <button onClick={onGetStarted} className="text-sm font-medium text-slate-300 hover:text-white">
              Sign In
            </button>
            <button
              onClick={onGetStarted}
              className="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold text-white"
            >
              Start Free Trial
            </button>
          </div>
        </div>
      </header>

      <section className="max-w-7xl mx-auto px-6 py-20 text-center">
        <span className="inline-block px-3 py-1 rounded-full bg-indigo-500/15 border border-indigo-500/30 text-indigo-300 text-xs font-medium mb-6">
          Multi-Tenant Enterprise AI Workforce Operating System
        </span>
        <h1 className="text-4xl md:text-6xl font-extrabold tracking-tight text-white max-w-4xl mx-auto leading-tight">
          Your AI Workforce. One Intelligent Business Operating System.
        </h1>
        <p className="mt-6 text-lg text-slate-400 max-w-2xl mx-auto">
          Hire, configure, supervise, and coordinate specialized AI employees across Executive Operations, Engineering, Marketing, Finance, Research, and Social Media — with strict tenant isolation and human-in-the-loop governance.
        </p>
        <div className="mt-10 flex flex-wrap justify-center gap-4">
          <button
            onClick={onGetStarted}
            className="px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold text-white shadow-lg shadow-indigo-500/25"
          >
            Launch Your Workspace
          </button>
          <a
            href="#employees"
            className="px-6 py-3 rounded-xl bg-slate-900 hover:bg-slate-800 border border-slate-800 text-sm font-semibold text-slate-200"
          >
            Meet the 7 AI Employees
          </a>
        </div>
      </section>

      <section id="features" className="max-w-7xl mx-auto px-6 py-16 border-t border-slate-900">
        <div className="grid grid-cols-1 md:grid-cols-4 gap-6">
          {[
            { icon: Cpu, title: 'Multi-Provider AI Gateway', desc: 'OpenAI, Anthropic Claude, Google Gemini, Hermes AI, and custom OpenAI-compatible routing with fallback.' },
            { icon: GitBranch, title: 'Visual Workflow Automation', desc: 'Combine triggers, safe conditions, AI agent tasks, and human approval checkpoints.' },
            { icon: Users, title: 'Multi-Agent Collaboration', desc: 'Departmental agent teams with governed delegation, shared organizational memory, and RAG citations.' },
            { icon: ShieldCheck, title: 'Enterprise Governance', desc: 'Backend-enforced tenant isolation, encrypted credentials, scoped API keys, and full audit trails.' },
          ].map((f) => {
            const Icon = f.icon;
            return (
              <div key={f.title} className="bg-slate-900 border border-slate-800 rounded-2xl p-6">
                <Icon className="h-6 w-6 text-indigo-400 mb-3" />
                <h3 className="font-semibold text-white">{f.title}</h3>
                <p className="text-sm text-slate-400 mt-2">{f.desc}</p>
              </div>
            );
          })}
        </div>
      </section>

      <section id="employees" className="max-w-7xl mx-auto px-6 py-16 border-t border-slate-900">
        <h2 className="text-2xl font-bold text-white text-center mb-10">Seven Core Marketplace AI Employees</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {[
            'Executive Assistant',
            'Software Developer',
            'IT Support',
            'Marketing Specialist',
            'Finance Analyst',
            'Research Analyst',
            'Social Media Manager',
          ].map((role) => (
            <div key={role} className="bg-slate-900 border border-slate-800 rounded-xl p-4 flex items-center gap-3">
              <CheckCircle2 className="h-4 w-4 text-emerald-400 shrink-0" />
              <span className="text-sm font-medium text-slate-200">{role}</span>
            </div>
          ))}
        </div>
      </section>

      <footer id="security" className="border-t border-slate-900 py-10 text-center text-xs text-slate-500">
        <p>© {new Date().getFullYear()} AI Workforce Hub • Terms of Service • Privacy Policy (NDPA & GDPR Ready) • Acceptable Use • Security</p>
      </footer>
    </div>
  );
}
