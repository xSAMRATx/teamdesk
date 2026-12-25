import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthProvider, useAuth } from './lib/auth';
import { Layout } from './components/layout';
import { AuthPage, BillingDemoPage, InvitePage, Landing, ProfilePage, SuperAdminPage, WorkspacesPage } from './pages/home';
import { WorkspacePage } from './pages/workspace';
const queryClient = new QueryClient({ defaultOptions:{ queries:{ retry:1, staleTime:30_000 } } });
function Protected({ children }: { children:React.ReactNode }) {
  const { user } = useAuth();
  return user ? <>{children}</> : <Navigate to="/login" replace />;
}
createRoot(document.getElementById('root')!).render(
  <StrictMode><QueryClientProvider client={queryClient}><BrowserRouter><AuthProvider><Layout>
    <Routes>
      <Route path="/" element={<Landing/>} />
      <Route path="/login" element={<AuthPage mode="login"/>} />
      <Route path="/register" element={<AuthPage mode="register"/>} />
      <Route path="/workspaces" element={<Protected><WorkspacesPage/></Protected>} />
      <Route path="/profile" element={<Protected><ProfilePage/></Protected>} />
      <Route path="/w/:slug" element={<Protected><WorkspacePage/></Protected>} />
      <Route path="/invite/:token" element={<InvitePage/>} />
      <Route path="/billing/demo/:id" element={<Protected><BillingDemoPage/></Protected>} />
      <Route path="/billing/success" element={<Protected><WorkspacesPage/></Protected>} />
      <Route path="/billing/cancel" element={<Protected><WorkspacesPage/></Protected>} />
      <Route path="/super-admin" element={<Protected><SuperAdminPage/></Protected>} />
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  </Layout></AuthProvider></BrowserRouter></QueryClientProvider></StrictMode>
);
