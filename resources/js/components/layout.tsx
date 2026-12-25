import { ReactNode, useEffect, useState } from 'react';
import { Link, NavLink, useNavigate } from 'react-router-dom';
import { useAuth } from '../lib/auth';
import { Button } from './ui';
export function useDarkMode() {
  const [dark,setDark] = useState(()=>localStorage.getItem('teamdesk_theme')==='dark');
  useEffect(()=>{ document.documentElement.classList.toggle('dark',dark); localStorage.setItem('teamdesk_theme',dark?'dark':'light'); },[dark]);
  return { dark, toggle:()=>setDark(d=>!d) };
}
export function Layout({ children }: { children:ReactNode }) {
  const { user, logout } = useAuth(); const navigate = useNavigate(); const { dark, toggle } = useDarkMode();
  return <div className="min-h-screen">
    <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-brand-600 focus:px-4 focus:py-2 focus:text-white">Skip to content</a>
    <header className="sticky top-0 z-40 border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-950/90">
      <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3">
        <Link to="/" className="flex items-center gap-2 text-lg font-extrabold"><span className="grid h-9 w-9 place-items-center rounded-xl bg-brand-600 text-white">T</span>TeamDesk</Link>
        <nav className="flex items-center gap-2 text-sm" aria-label="Main">
          {user && <NavLink to="/workspaces" className="hidden rounded-lg px-3 py-2 font-medium hover:bg-zinc-100 dark:hover:bg-zinc-800 sm:block">Workspaces</NavLink>}
          {user && <NavLink to="/profile" className="hidden rounded-lg px-3 py-2 font-medium hover:bg-zinc-100 dark:hover:bg-zinc-800 sm:block">Profile</NavLink>}
          {user?.is_super_admin && <NavLink to="/super-admin" className="hidden rounded-lg px-3 py-2 font-medium hover:bg-zinc-100 dark:hover:bg-zinc-800 sm:block">Super Admin</NavLink>}
          <button onClick={toggle} aria-label="Toggle dark mode" className="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-800">{dark?'☀️':'🌙'}</button>
          {user ? <>
            <span className="hidden max-w-40 truncate text-zinc-500 md:block">{user.name}</span>
            <Button variant="secondary" onClick={async()=>{await logout(); navigate('/');}}>Logout</Button>
          </> : <>
            <Link to="/login"><Button variant="ghost">Login</Button></Link>
            <Link to="/register"><Button>Start free</Button></Link>
          </>}
        </nav>
      </div>
    </header>
    <main id="main" className="mx-auto max-w-7xl px-4 py-8">{children}</main>
    <footer className="border-t border-zinc-200 py-8 text-center text-sm text-zinc-500 dark:border-zinc-800">TeamDesk — personal multi-tenant HR SaaS project. Demo data only.</footer>
  </div>;
}
