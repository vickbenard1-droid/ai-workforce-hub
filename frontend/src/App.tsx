import { AuthProvider, useAuth } from './context/AuthContext';
import { AuthPage } from './pages/AuthPage';
import { AdminDashboard } from './pages/AdminDashboard';
import { WorkspaceDashboard } from './pages/WorkspaceDashboard';

function AppRouter() {
  const { user, loading } = useAuth();

  if (loading) {
    return (
      <div className="min-h-screen bg-slate-950 flex items-center justify-center text-slate-400 text-sm">
        Loading AI Workforce Hub...
      </div>
    );
  }

  if (!user) {
    return <AuthPage />;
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
