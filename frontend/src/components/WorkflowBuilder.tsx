import React, { useState } from 'react';
import { GitBranch, Play, Plus, ShieldAlert, Zap } from 'lucide-react';
import { apiRequest } from '../lib/api';

interface WorkflowNode {
  id: string;
  type: 'trigger' | 'condition' | 'agent' | 'action' | 'approval';
  label: string;
  config?: Record<string, any>;
}

export function WorkflowBuilder({ tenantId, onSaved }: { tenantId: number | null; onSaved?: () => void }) {
  const [name, setName] = useState('New Business Workflow');
  const [nodes, setNodes] = useState<WorkflowNode[]>([
    { id: 'n1', type: 'trigger', label: 'Manual / Webhook Trigger' },
    { id: 'n2', type: 'agent', label: 'Executive Assistant Analysis', config: { agent: 'Executive Assistant' } },
    { id: 'n3', type: 'approval', label: 'Human Approval Checkpoint', config: { summary: 'Approve workflow output' } },
  ]);
  const [selectedId, setSelectedId] = useState<string>('n1');
  const [statusMsg, setStatusMsg] = useState<string | null>(null);

  const addNode = (type: WorkflowNode['type'], label: string) => {
    const id = `n${nodes.length + 1}`;
    setNodes([...nodes, { id, type, label, config: {} }]);
    setSelectedId(id);
  };

  const selected = nodes.find((n) => n.id === selectedId);

  const saveWorkflow = async () => {
    if (!tenantId) return;
    setStatusMsg(null);
    const edges = nodes.slice(0, -1).map((n, idx) => ({ source: n.id, target: nodes[idx + 1].id }));
    await apiRequest('/workspace/workflows', {
      method: 'POST',
      body: JSON.stringify({
        name,
        definition: { nodes, edges, trigger_config: { type: 'manual' } },
      }),
    }, tenantId);
    setStatusMsg(`Workflow "${name}" saved as v1.`);
    onSaved?.();
  };

  return (
    <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
      <div className="px-4 py-3 bg-slate-950 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-2">
          <GitBranch className="h-4 w-4 text-indigo-400" />
          <input
            value={name}
            onChange={(e) => setName(e.target.value)}
            className="bg-transparent text-sm font-semibold text-white focus:outline-none border-b border-transparent focus:border-indigo-500"
          />
        </div>
        <button
          type="button"
          onClick={saveWorkflow}
          className="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white flex items-center gap-1.5"
        >
          <Play className="h-3.5 w-3.5" /> Save Workflow
        </button>
      </div>

      {statusMsg && <div className="px-4 py-2 bg-emerald-500/10 text-xs text-emerald-300">{statusMsg}</div>}

      <div className="grid grid-cols-1 lg:grid-cols-12 min-h-[300px]">
        {/* Left Panel: Palette */}
        <div className="lg:col-span-3 p-4 border-r border-slate-800 space-y-2">
          <div className="text-xs font-semibold text-slate-400 uppercase mb-2">Add Node</div>
          {[
            { type: 'trigger' as const, label: 'Trigger Node' },
            { type: 'condition' as const, label: 'Condition (AND/OR)' },
            { type: 'agent' as const, label: 'AI Agent Task' },
            { type: 'action' as const, label: 'Integration Action' },
            { type: 'approval' as const, label: 'Approval Gate' },
          ].map((item) => (
            <button
              key={item.type}
              type="button"
              onClick={() => addNode(item.type, item.label)}
              className="w-full flex items-center gap-2 px-3 py-2 rounded-lg bg-slate-950 hover:bg-slate-800 border border-slate-800 text-xs text-slate-200"
            >
              <Plus className="h-3.5 w-3.5 text-indigo-400" /> {item.label}
            </button>
          ))}
        </div>

        {/* Center Canvas */}
        <div className="lg:col-span-6 p-6 bg-slate-950/60 flex flex-col items-center gap-3">
          {nodes.map((node, idx) => (
            <React.Fragment key={node.id}>
              <button
                type="button"
                onClick={() => setSelectedId(node.id)}
                className={`w-full max-w-sm p-3 rounded-xl border text-left transition ${
                  selectedId === node.id
                    ? 'bg-indigo-600/20 border-indigo-500 text-white'
                    : 'bg-slate-900 border-slate-800 text-slate-200 hover:border-slate-700'
                }`}
              >
                <div className="flex items-center justify-between text-[10px] uppercase text-slate-400">
                  <span className="flex items-center gap-1">
                    {node.type === 'approval' ? <ShieldAlert className="h-3 w-3 text-amber-400" /> : <Zap className="h-3 w-3 text-indigo-400" />}
                    {node.type}
                  </span>
                  <span>{node.id}</span>
                </div>
                <div className="text-sm font-medium mt-1">{node.label}</div>
              </button>
              {idx < nodes.length - 1 && <div className="h-4 w-0.5 bg-slate-700" />}
            </React.Fragment>
          ))}
        </div>

        {/* Right Panel: Node Inspector */}
        <div className="lg:col-span-3 p-4 border-l border-slate-800">
          <div className="text-xs font-semibold text-slate-400 uppercase mb-3">Node Settings</div>
          {selected ? (
            <div className="space-y-3">
              <div>
                <label className="block text-xs text-slate-400 mb-1">Label</label>
                <input
                  value={selected.label}
                  onChange={(e) =>
                    setNodes(nodes.map((n) => (n.id === selected.id ? { ...n, label: e.target.value } : n)))
                  }
                  className="w-full rounded-lg bg-slate-950 border border-slate-800 px-2.5 py-1.5 text-xs text-white"
                />
              </div>
              <div className="text-xs text-slate-500">Type: <span className="text-indigo-300 uppercase">{selected.type}</span></div>
            </div>
          ) : (
            <p className="text-xs text-slate-500">Select a node to configure.</p>
          )}
        </div>
      </div>
    </div>
  );
}
