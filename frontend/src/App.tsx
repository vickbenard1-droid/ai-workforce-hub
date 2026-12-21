import { useState } from 'react';
import { AuthProvider, useAuth } from './context/AuthContext';
import { AuthPage } from './pages/AuthPage';
import { AdminDashboard } from './pages/AdminDashboard';
import { WorkspaceDashboard } from './pages/WorkspaceDashboard';
import { LandingPage } from './pages/LandingPage';

function AppRouter() {
  const { user, loading } = useAuth();
  const [showAuth, setShowAuth] = useState(false);

  if (loading) {
    return (
      <div className="min-h-screen bg-slate-950 flex items-center justify-center text-slate-400 text-sm">
        Loading AI Workforce Hub...
      </div>
    );
  }

  if (!user) {
    return showAuth ? <AuthPage /> : <LandingPage onGetStarted={() => setShowAuth(true)} />;
  }

  if (user.is_super_admin) {
    return <AdminDashboard />;
  }

  return <WorkspaceDashboard />;
}

export default function App() {
  return (
    <AuthProvider>
      <AppRouter />
    </AuthProvider>
  );
}
