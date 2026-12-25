import { FormEvent, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, apiError } from '../lib/api';
import { useAuth } from '../lib/auth';
import { SuperAdminTenant, Workspace } from '../lib/types';
import { Badge, Button, Card, EmptyState, Input, SkeletonGrid } from '../components/ui';
const features = [
  ['Multi-tenant workspaces','Every company gets its own isolated workspace, members and HR data.'],
  ['Attendance & leave','Check in/out, monthly summary, leave balance and manager approval.'],
  ['Roles & plan limits','Owner, admin, manager and employee roles with Free/Pro member limits.'],
  ['Announcements','Pinned company updates for the whole team.'],
  ['Demo billing','Stripe checkout with verified webhook — redirect alone never upgrades a plan.'],
  ['Super admin','Platform view of tenants, plans and suspend/activate control.'],
];
export function Landing() {
  const { user } = useAuth();
  return <div>
    <section className="mx-auto max-w-3xl py-14 text-center">
      <Badge tone="blue">Multi-tenant HR SaaS</Badge>
      <h1 className="mt-5 text-4xl font-extrabold tracking-tight sm:text-6xl">Your whole team, one simple desk.</h1>
      <p className="mt-5 text-lg text-zinc-500">Employees, departments, attendance, leave and announcements — each company in its own secure workspace.</p>
      <div className="mt-8 flex flex-wrap justify-center gap-3">
        <Link to={user?'/workspaces':'/register'}><Button className="px-6 py-3">{user?'Open my workspaces':'Create free workspace'}</Button></Link>
        <Link to="/login"><Button variant="secondary" className="px-6 py-3">Demo login</Button></Link>
      </div>
      <p className="mt-4 text-sm text-zinc-500">Demo: owner@acme.test / password · employee@beta.test / password</p>
    </section>
    <section className="grid gap-4 pb-10 sm:grid-cols-2 lg:grid-cols-3">
      {features.map(([title,text])=><Card key={title} className="p-6"><h2 className="font-bold">{title}</h2><p className="mt-2 text-sm text-zinc-500">{text}</p></Card>)}
    </section>
  </div>;
}
export function AuthPage({ mode }: { mode:'login'|'register' }) {
  const { login, register } = useAuth(); const navigate = useNavigate();
  const [name,setName]=useState(''); const [email,setEmail]=useState(''); const [password,setPassword]=useState(''); const [confirm,setConfirm]=useState('');
  const [error,setError]=useState(''); const [busy,setBusy]=useState(false);
  async function submit(e:FormEvent){ e.preventDefault(); setBusy(true); setError('');
    try { if(mode==='login') await login(email,password); else await register(name,email,password,confirm); navigate('/workspaces'); }
    catch(err){ setError(apiError(err)); } finally { setBusy(false); } }
  return <Card className="mx-auto max-w-md p-8">
    <h1 className="text-2xl font-extrabold">{mode==='login'?'Welcome back':'Create your account'}</h1>
    <p className="mt-1 text-sm text-zinc-500">{mode==='login'?'Login to your TeamDesk workspaces.':'Then create your first company workspace.'}</p>
    <form onSubmit={submit} className="mt-6 space-y-4">
      {mode==='register' && <Input label="Name" value={name} onChange={e=>setName(e.target.value)} required autoComplete="name" />}
      <Input label="Email" type="email" value={email} onChange={e=>setEmail(e.target.value)} required autoComplete="email" />
      <Input label="Password" type="password" value={password} onChange={e=>setPassword(e.target.value)} required autoComplete={mode==='login'?'current-password':'new-password'} />
      {mode==='register' && <Input label="Confirm password" type="password" value={confirm} onChange={e=>setConfirm(e.target.value)} required autoComplete="new-password" />}
      {error && <p role="alert" className="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{error}</p>}
      <Button className="w-full" disabled={busy}>{busy?'Please wait…':mode==='login'?'Login':'Create account'}</Button>
    </form>
    <p className="mt-5 text-center text-sm text-zinc-500">{mode==='login'?<>New here? <Link className="font-semibold text-brand-600" to="/register">Create account</Link></>:<>Already have an account? <Link className="font-semibold text-brand-600" to="/login">Login</Link></>}</p>
  </Card>;
}
export function WorkspacesPage() {
  const queryClient = useQueryClient(); const navigate = useNavigate();
  const [name,setName]=useState(''); const [error,setError]=useState('');
  const q = useQuery({ queryKey:['workspaces'], queryFn:async()=>(await api.get('/workspaces')).data.data as Workspace[] });
  const create = useMutation({ mutationFn:async()=>(await api.post('/workspaces',{name})).data.data as Workspace,
    onSuccess:(w)=>{ queryClient.invalidateQueries({queryKey:['workspaces']}); navigate('/w/'+w.slug); },
    onError:(e)=>setError(apiError(e)) });
  return <div>
    <div className="flex flex-wrap items-end justify-between gap-4"><div><h1 className="text-3xl font-extrabold">My workspaces</h1><p className="mt-1 text-zinc-500">Switch between companies you belong to.</p></div></div>
    <Card className="mt-6 p-5"><form className="flex flex-col gap-3 sm:flex-row" onSubmit={e=>{e.preventDefault(); create.mutate();}}>
      <div className="flex-1"><Input label="New workspace name" placeholder="e.g. Acme Studio" value={name} onChange={e=>setName(e.target.value)} required /></div>
      <Button className="self-end" disabled={create.isPending}>Create workspace</Button></form>
      {error && <p role="alert" className="mt-3 text-sm text-red-600">{error}</p>}</Card>
    <div className="mt-6">{q.isLoading ? <SkeletonGrid/> : q.isError ? <EmptyState title="Could not load workspaces" text={apiError(q.error)} /> : q.data?.length===0 ? <EmptyState title="No workspace yet" text="Create your first company workspace above."/> :
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{q.data?.map(w=>
        <Link key={w.id} to={'/w/'+w.slug}><Card className="h-full p-6 transition hover:border-brand-600">
          <div className="flex items-start justify-between gap-2"><h2 className="text-lg font-bold">{w.name}</h2><Badge tone={w.plan==='pro'?'green':'amber'}>{w.plan_name}</Badge></div>
          <p className="mt-2 text-sm capitalize text-zinc-500">{w.role} · {w.members_count}/{w.member_limit} members</p>
          {w.status!=='active' && <p className="mt-2"><Badge tone="red">{w.status}</Badge></p>}
        </Card></Link>)}</div>}</div>
  </div>;
}
export function InvitePage() {
  const { token } = useParams(); const { user } = useAuth(); const navigate = useNavigate(); const [error,setError]=useState('');
  const accept = useMutation({ mutationFn:async()=>(await api.post('/invites/'+token+'/accept')).data.data as Workspace,
    onSuccess:(w)=>navigate('/w/'+w.slug), onError:(e)=>setError(apiError(e)) });
  return <Card className="mx-auto max-w-md p-8 text-center"><h1 className="text-2xl font-extrabold">Workspace invite</h1>
    <p className="mt-2 text-sm text-zinc-500">{user?'Accept with your logged-in email address.':'Login or register with the invited email first, then open this link again.'}</p>
    {error && <p role="alert" className="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-500/10">{error}</p>}
    <div className="mt-6">{user ? <Button className="w-full" disabled={accept.isPending} onClick={()=>accept.mutate()}>Accept invite</Button>
      : <Link to="/login"><Button className="w-full">Login to accept</Button></Link>}</div></Card>;
}
export function BillingDemoPage() {
  const { id } = useParams(); const navigate = useNavigate(); const [error,setError]=useState(''); const [done,setDone]=useState(false);
  const confirm = useMutation({ mutationFn:async()=>(await api.post('/billing/demo/'+id+'/confirm')).data,
    onSuccess:()=>setDone(true), onError:(e)=>setError(apiError(e)) });
  return <Card className="mx-auto max-w-md p-8 text-center"><Badge tone="amber">Demo checkout</Badge>
    <h1 className="mt-4 text-2xl font-extrabold">Confirm demo payment</h1>
    <p className="mt-2 text-sm text-zinc-500">No real card is charged. Confirming sends a signed webhook event to the same handler Stripe uses — only that upgrades the plan.</p>
    {error && <p role="alert" className="mt-4 text-sm text-red-600">{error}</p>}
    {done ? <><p className="mt-5 font-semibold text-brand-600">Plan upgraded ✅</p><Button className="mt-4 w-full" onClick={()=>navigate('/workspaces')}>Back to workspaces</Button></>
      : <Button className="mt-6 w-full" disabled={confirm.isPending} onClick={()=>confirm.mutate()}>Pay demo & confirm webhook</Button>}
  </Card>;
}
export function SuperAdminPage() {
  const queryClient = useQueryClient();
  const q = useQuery({ queryKey:['super-admin'], queryFn:async()=>(await api.get('/super-admin/dashboard')).data.data });
  const toggle = useMutation({ mutationFn:async({id,status}:{id:number;status:string})=>(await api.patch('/super-admin/workspaces/'+id,{status})).data,
    onSuccess:()=>queryClient.invalidateQueries({queryKey:['super-admin']}) });
  if (q.isLoading) return <SkeletonGrid/>;
  if (q.isError) return <EmptyState title="Super admin only" text={apiError(q.error)} />;
  const d = q.data;
  return <div><h1 className="text-3xl font-extrabold">Super admin</h1>
    <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      {Object.entries(d.stats).map(([k,v])=><Card key={k} className="p-5"><p className="text-sm capitalize text-zinc-500">{k.replaceAll('_',' ')}</p><p className="mt-1 text-3xl font-extrabold">{String(v)}</p></Card>)}
    </div>
    <Card className="mt-6 overflow-x-auto"><table className="w-full min-w-[640px] text-left text-sm">
      <thead className="border-b border-zinc-200 dark:border-zinc-800"><tr>{['Workspace','Owner','Plan','Members','Status','Action'].map(h=><th key={h} className="px-4 py-3 font-semibold">{h}</th>)}</tr></thead>
      <tbody>{d.tenants.data.map((t:SuperAdminTenant)=><tr key={t.id} className="border-b border-zinc-100 dark:border-zinc-800">
        <td className="px-4 py-3 font-semibold">{t.name}<span className="block text-xs font-normal text-zinc-500">/{t.slug}</span></td>
        <td className="px-4 py-3">{t.owner?.name}<span className="block text-xs text-zinc-500">{t.owner?.email}</span></td>
        <td className="px-4 py-3 capitalize">{t.plan}</td><td className="px-4 py-3">{t.members_count}</td>
        <td className="px-4 py-3"><Badge tone={t.status==='active'?'green':'red'}>{t.status}</Badge></td>
        <td className="px-4 py-3"><Button variant="secondary" disabled={toggle.isPending}
          onClick={()=>toggle.mutate({id:t.id,status:t.status==='active'?'suspended':'active'})}>{t.status==='active'?'Suspend':'Activate'}</Button></td>
      </tr>)}</tbody></table></Card></div>;
}

export function ProfilePage() {
  const { user, updateUser } = useAuth();
  const [name,setName]=useState(user?.name ?? ''); const [error,setError]=useState(''); const [success,setSuccess]=useState('');
  const save = useMutation({ mutationFn:async()=>(await api.patch('/me',{name})).data,
    onSuccess:(d)=>{ updateUser(d.data); setSuccess(d.message); setError(''); }, onError:(e)=>setError(apiError(e)) });
  if (!user) return null;
  return <Card className="mx-auto max-w-md p-8">
    <h1 className="text-2xl font-extrabold">My profile</h1>
    <p className="mt-1 text-sm text-zinc-500">{user.email}{user.is_super_admin ? ' · Super admin' : ''}</p>
    <form className="mt-6 space-y-4" onSubmit={e=>{e.preventDefault(); save.mutate();}}>
      <Input label="Name" value={name} onChange={e=>setName(e.target.value)} required autoComplete="name" />
      {error && <p role="alert" className="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{error}</p>}
      {success && <p className="rounded-xl bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{success}</p>}
      <Button className="w-full" disabled={save.isPending || name===user.name}>Save profile</Button>
    </form>
    <p className="mt-4 text-xs text-zinc-500">Job title, phone and department are per workspace — edit them from Employees inside a workspace.</p>
  </Card>;
}
