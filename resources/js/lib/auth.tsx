
import { createContext, ReactNode, useContext, useEffect, useState } from 'react';
import { api } from './api';
import { User } from './types';
interface AuthCtx { user:User|null; updateUser:(u:User)=>void; login:(email:string,password:string)=>Promise<User>; register:(name:string,email:string,password:string,confirm:string)=>Promise<User>; logout:()=>Promise<void> }
const Ctx = createContext<AuthCtx>(null!);
export const useAuth = () => useContext(Ctx);
export function AuthProvider({ children }: { children:ReactNode }) {
  const [user,setUser] = useState<User|null>(()=>{ try { return JSON.parse(localStorage.getItem('teamdesk_user') ?? 'null'); } catch { return null; } });
  useEffect(() => {
    if (!localStorage.getItem('teamdesk_token')) { setUser(null); return; }
    api.get('/me').then((r) => { setUser(r.data.data); localStorage.setItem('teamdesk_user', JSON.stringify(r.data.data)); })
      .catch(() => { localStorage.removeItem('teamdesk_token'); localStorage.removeItem('teamdesk_user'); setUser(null); });
  }, []);
  const save = (u:User, token:string) => { localStorage.setItem('teamdesk_token',token); localStorage.setItem('teamdesk_user',JSON.stringify(u)); setUser(u); return u; };
  const login = async (email:string,password:string) => { const r = await api.post('/login',{email,password}); return save(r.data.data.user, r.data.data.token); };
  const register = async (name:string,email:string,password:string,password_confirmation:string) => { const r = await api.post('/register',{name,email,password,password_confirmation}); return save(r.data.data.user, r.data.data.token); };
  const logout = async () => { try { await api.post('/logout'); } catch { /* token already gone */ } localStorage.removeItem('teamdesk_token'); localStorage.removeItem('teamdesk_user'); setUser(null); };
  const updateUser = (u:User) => { localStorage.setItem('teamdesk_user',JSON.stringify(u)); setUser(u); };
  return <Ctx.Provider value={{user,updateUser,login,register,logout}}>{children}</Ctx.Provider>;
}
