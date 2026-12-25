import { FormEvent, ReactNode, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, apiError } from '../lib/api';
import { useAuth } from '../lib/auth';
import { Announcement, Attendance, AuditLog, BillingTransaction, DashboardData, Department, Leave, LeaveType, Member, Paginated, Plan, Workspace } from '../lib/types';
import { dateOnly, dateTime, money } from '../lib/format';
import { Badge, Button, Card, EmptyState, Input, Modal, Select, SkeletonGrid, StatCard, Textarea, statusTone } from '../components/ui';
type Tab = 'overview'|'employees'|'attendance'|'leave'|'announcements'|'billing'|'audit';
export function WorkspacePage() {
  const { slug } = useParams(); const [tab,setTab]=useState<Tab>('overview');
  const dash = useQuery({ queryKey:['dash',slug], queryFn:async()=>(await api.get(`/workspaces/${slug}/dashboard`)).data.data });
  if (dash.isLoading) return <SkeletonGrid/>;
  if (dash.isError) return <EmptyState title="Workspace not available" text={apiError(dash.error)} />;
  const w = dash.data.workspace as Workspace;
  const canManage = w.role==='owner'||w.role==='admin';
  const tabs: [Tab,string][] = [['overview','Overview'],['employees','Employees'],['attendance','Attendance'],['leave','Leave'],['announcements','Announcements'],['billing','Plan & Billing'],...(canManage ? [['audit','Audit Log'] as [Tab,string]] : [])];
  return <div>
    <div className="flex flex-wrap items-start justify-between gap-3">
      <div><Link to="/workspaces" className="text-sm font-semibold text-brand-600">← All workspaces</Link>
      <h1 className="mt-1 text-3xl font-extrabold">{w.name}</h1>
      <p className="mt-1 capitalize text-zinc-500">{w.role} · {w.plan_name} plan · {w.members_count}/{w.member_limit} members</p></div>
      <Badge tone={w.status==='active'?'green':'red'}>{w.status}</Badge>
    </div>
    <div className="mt-6 flex gap-2 overflow-x-auto pb-1" role="tablist" aria-label="Workspace sections">
      {tabs.map(([key,label])=><button key={key} role="tab" aria-selected={tab===key} onClick={()=>setTab(key)}
        className={`whitespace-nowrap rounded-xl px-4 py-2.5 text-sm font-semibold ${tab===key?'bg-brand-600 text-white':'bg-white hover:bg-zinc-100 dark:bg-zinc-900 dark:hover:bg-zinc-800'}`}>{label}</button>)}
    </div>
    <div className="mt-6">
      {tab==='overview' && <Overview slug={slug!} data={dash.data} workspace={w} />}
      {tab==='employees' && <Employees slug={slug!} workspace={w} />}
      {tab==='attendance' && <AttendanceTab slug={slug!} />}
      {tab==='leave' && <LeaveTab slug={slug!} workspace={w} />}
      {tab==='announcements' && <Announcements slug={slug!} workspace={w} />}
      {tab==='billing' && <Billing slug={slug!} workspace={w} />}
      {tab==='audit' && canManage && <AuditLogs slug={slug!} />}
    </div>
  </div>;
}
function Notice({ error, success }: { error?:string; success?:string }) {
  return <>{error && <p role="alert" className="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{error}</p>}
  {success && <p className="mb-4 rounded-xl bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{success}</p>}</>;
}
function Overview({ slug, data, workspace }: { slug:string; data:DashboardData; workspace:Workspace }) {
  const queryClient = useQueryClient(); const [error,setError]=useState(''); const [success,setSuccess]=useState('');
  const act = useMutation({ mutationFn:async(action:string)=>(await api.post(`/workspaces/${slug}/attendance/${action}`)).data,
    onSuccess:(d)=>{ setSuccess(d.message); setError(''); queryClient.invalidateQueries(); }, onError:(e)=>setError(apiError(e)) });
  const att = data.my_attendance;
  const [wsName,setWsName]=useState(workspace.name);
  const canManage = workspace.role==='owner'||workspace.role==='admin';
  const rename = useMutation({ mutationFn:async()=>(await api.patch(`/workspaces/${slug}`,{name:wsName})).data,
    onSuccess:(d)=>{ setSuccess(d.message); setError(''); queryClient.invalidateQueries(); }, onError:(e)=>setError(apiError(e)) });
  return <div><Notice error={error} success={success}/>
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <StatCard label="Members" value={data.stats.members} hint={`${data.workspace.members_count}/${data.workspace.member_limit} plan limit`} />
      <StatCard label="Departments" value={data.stats.departments} />
      <StatCard label="Present today" value={data.stats.present_today} />
      <StatCard label="Pending leaves" value={data.stats.pending_leaves} />
    </div>
    <div className="mt-6 grid gap-4 lg:grid-cols-2">
      <Card className="p-6"><h2 className="font-bold">My attendance today</h2>
        <p className="mt-2 text-sm text-zinc-500">Check in: {dateTime(att?.check_in_at ?? null)} · Check out: {dateTime(att?.check_out_at ?? null)}</p>
        <div className="mt-4 flex gap-3">
          <Button disabled={act.isPending || !!att?.check_in_at} onClick={()=>act.mutate('check-in')}>Check in</Button>
          <Button variant="secondary" disabled={act.isPending || !att?.check_in_at || !!att?.check_out_at} onClick={()=>act.mutate('check-out')}>Check out</Button>
        </div></Card>
      <Card className="p-6"><h2 className="font-bold">Latest announcements</h2>
        <div className="mt-3 space-y-3">{data.announcements.length===0 ? <p className="text-sm text-zinc-500">No announcements yet.</p> :
          data.announcements.map((a:Announcement)=><div key={a.id}><p className="font-semibold">{a.is_pinned?'📌 ':''}{a.title}</p><p className="text-sm text-zinc-500">{a.body}</p></div>)}</div></Card>
    </div>
    {canManage && <Card className="mt-6 p-6"><h2 className="font-bold">Workspace settings</h2>
      <form className="mt-4 flex flex-col gap-3 sm:flex-row" onSubmit={e=>{e.preventDefault(); rename.mutate();}}>
        <div className="flex-1"><Input label="Workspace name" value={wsName} onChange={e=>setWsName(e.target.value)} required /></div>
        <Button className="self-end" disabled={rename.isPending || wsName===workspace.name}>Rename workspace</Button></form>
      <p className="mt-2 text-xs text-zinc-500">The workspace URL stays the same, so existing links keep working.</p></Card>}
    {data.pending_leave_list.length>0 && <Card className="mt-6 p-6"><h2 className="font-bold">Leaves waiting for review</h2>
      <div className="mt-3 space-y-2">{data.pending_leave_list.map((l:Leave)=><p key={l.id} className="text-sm">{l.user?.name} · {l.type?.name} · {dateOnly(l.start_date)} → {dateOnly(l.end_date)}</p>)}</div></Card>}
  </div>;
}
function Employees({ slug, workspace }: { slug:string; workspace:Workspace }) {
  const queryClient = useQueryClient(); const { user } = useAuth();
  const [error,setError]=useState(''); const [success,setSuccess]=useState('');
  const [inviteEmail,setInviteEmail]=useState(''); const [inviteRole,setInviteRole]=useState('employee'); const [inviteUrl,setInviteUrl]=useState('');
  const [deptName,setDeptName]=useState(''); const [editingDept,setEditingDept]=useState<Department|null>(null);
  const [editing,setEditing]=useState<Member|null>(null);
  const members = useQuery({ queryKey:['members',slug], queryFn:async()=>(await api.get(`/workspaces/${slug}/members`)).data.data as Member[] });
  const depts = useQuery({ queryKey:['depts',slug], queryFn:async()=>(await api.get(`/workspaces/${slug}/departments`)).data.data as Department[] });
  const canManage = workspace.role==='owner'||workspace.role==='admin';
  const refresh = ()=>queryClient.invalidateQueries();
  const invite = useMutation({ mutationFn:async()=>(await api.post(`/workspaces/${slug}/invites`,{email:inviteEmail,role:inviteRole})).data,
    onSuccess:(d)=>{ setInviteUrl(d.data.invite_url); setSuccess('Invite sent. Demo link below.'); setError(''); }, onError:(e)=>setError(apiError(e)) });
  const saveDept = useMutation({ mutationFn:async()=>(editingDept
      ? await api.patch(`/workspaces/${slug}/departments/${editingDept.id}`,{name:deptName})
      : await api.post(`/workspaces/${slug}/departments`,{name:deptName})).data,
    onSuccess:()=>{ setDeptName(''); setEditingDept(null); refresh(); }, onError:(e)=>setError(apiError(e)) });
  const removeDept = useMutation({ mutationFn:async(id:number)=>(await api.delete(`/workspaces/${slug}/departments/${id}`)).data,
    onSuccess:refresh, onError:(e)=>setError(apiError(e)) });
  const roleChange = useMutation({ mutationFn:async({id,role}:{id:number;role:string})=>(await api.patch(`/workspaces/${slug}/members/${id}/role`,{role})).data,
    onSuccess:refresh, onError:(e)=>setError(apiError(e)) });
  const remove = useMutation({ mutationFn:async(id:number)=>(await api.delete(`/workspaces/${slug}/members/${id}`)).data,
    onSuccess:refresh, onError:(e)=>setError(apiError(e)) });
  if (members.isLoading) return <SkeletonGrid/>;
  return <div><Notice error={error} success={success}/>
    {canManage && <div className="mb-6 grid gap-4 lg:grid-cols-2">
      <Card className="p-5"><h2 className="font-bold">Invite member</h2>
        <form className="mt-3 grid gap-3 sm:grid-cols-[1fr_140px_auto]" onSubmit={e=>{e.preventDefault(); invite.mutate();}}>
          <Input label="Email" type="email" value={inviteEmail} onChange={e=>setInviteEmail(e.target.value)} required />
          <Select label="Role" value={inviteRole} onChange={e=>setInviteRole(e.target.value)}>
            <option value="admin">Admin</option><option value="manager">Manager</option><option value="employee">Employee</option></Select>
          <Button className="self-end" disabled={invite.isPending}>Invite</Button></form>
        {inviteUrl && <p className="mt-3 break-all rounded-xl bg-zinc-100 px-3 py-2 text-xs dark:bg-zinc-800">{inviteUrl}</p>}</Card>
      <Card className="p-5"><h2 className="font-bold">Departments</h2>
        <div className="mt-3 space-y-2">{depts.data?.length===0 ? <p className="text-sm text-zinc-500">No departments yet.</p> :
          depts.data?.map(d=><div key={d.id} className="flex flex-wrap items-center gap-2">
            <Badge tone="blue">{d.name} · {d.profiles_count ?? 0}</Badge>
            <Button variant="ghost" onClick={()=>{ setEditingDept(d); setDeptName(d.name); }}>Edit</Button>
            <Button variant="ghost" onClick={()=>{ if(confirm(`Delete department ${d.name}? Members keep their profile, only the department is cleared.`)) removeDept.mutate(d.id); }}>Delete</Button>
          </div>)}</div>
        <form className="mt-4 flex gap-3" onSubmit={e=>{e.preventDefault(); saveDept.mutate();}}>
          <div className="flex-1"><Input label={editingDept?'Rename department':'New department'} value={deptName} onChange={e=>setDeptName(e.target.value)} required /></div>
          <Button className="self-end" disabled={saveDept.isPending}>{editingDept?'Save':'Add'}</Button>
          {editingDept && <Button variant="secondary" className="self-end" onClick={()=>{ setEditingDept(null); setDeptName(''); }}>Cancel</Button>}
        </form></Card>
    </div>}
    <Card className="overflow-x-auto"><table className="w-full min-w-[760px] text-left text-sm">
      <thead className="border-b border-zinc-200 dark:border-zinc-800"><tr>{['Employee','Role','Department','Job title','Joined','Action'].map(h=><th key={h} className="px-4 py-3 font-semibold">{h}</th>)}</tr></thead>
      <tbody>{members.data?.map(m=><tr key={m.id} className="border-b border-zinc-100 dark:border-zinc-800">
        <td className="px-4 py-3 font-semibold">{m.name}<span className="block text-xs font-normal text-zinc-500">{m.email}</span></td>
        <td className="px-4 py-3">{canManage && m.role!=='owner' ?
          <select aria-label={`Role for ${m.name}`} className="rounded-lg border border-zinc-300 bg-white px-2 py-1.5 capitalize dark:border-zinc-700 dark:bg-zinc-900" value={m.role}
            onChange={e=>roleChange.mutate({id:m.id,role:e.target.value})}>
            <option value="admin">Admin</option><option value="manager">Manager</option><option value="employee">Employee</option></select>
          : <Badge tone={statusTone(m.role)}>{m.role}</Badge>}</td>
        <td className="px-4 py-3">{m.department?.name ?? '—'}</td><td className="px-4 py-3">{m.job_title ?? '—'}</td>
        <td className="px-4 py-3">{dateOnly(m.joined_at)}</td>
        <td className="px-4 py-3"><div className="flex gap-2">
          {(canManage || m.id===user?.id) && <Button variant="secondary" onClick={()=>setEditing(m)}>Edit</Button>}
          {canManage && m.role!=='owner' && <Button variant="danger" onClick={()=>{ if(confirm(`Remove ${m.name}?`)) remove.mutate(m.id); }}>Remove</Button>}
        </div></td></tr>)}</tbody></table></Card>
    {editing && <EditEmployee slug={slug} member={editing} departments={depts.data ?? []} canManage={canManage} onClose={()=>setEditing(null)} />}
  </div>;
}
function EditEmployee({ slug, member, departments, canManage, onClose }: { slug:string; member:Member; departments:Department[]; canManage:boolean; onClose:()=>void }) {
  const queryClient = useQueryClient(); const [error,setError]=useState('');
  const [jobTitle,setJobTitle]=useState(member.job_title ?? ''); const [phone,setPhone]=useState(member.phone ?? '');
  const [deptId,setDeptId]=useState(member.department?.id ? String(member.department.id) : '');
  const save = useMutation({ mutationFn:async()=>(await api.patch(`/workspaces/${slug}/employees/${member.id}`,
    {job_title:jobTitle||null,phone:phone||null,department_id:deptId?Number(deptId):null})).data,
    onSuccess:()=>{ queryClient.invalidateQueries(); onClose(); }, onError:(e)=>setError(apiError(e)) });
  return <Modal open title={'Edit '+member.name} onClose={onClose}>
    <form className="space-y-4" onSubmit={e=>{e.preventDefault(); save.mutate();}}>
      <Input label="Job title" value={jobTitle} onChange={e=>setJobTitle(e.target.value)} />
      <Input label="Phone" value={phone} onChange={e=>setPhone(e.target.value)} />
      {canManage && <Select label="Department" value={deptId} onChange={e=>setDeptId(e.target.value)}>
        <option value="">No department</option>{departments.map(d=><option key={d.id} value={d.id}>{d.name}</option>)}</Select>}
      <Notice error={error}/><Button className="w-full" disabled={save.isPending}>Save profile</Button>
    </form></Modal>;
}
function AttendanceTab({ slug }: { slug:string }) {
  const [date,setDate]=useState('');
  const q = useQuery({ queryKey:['attendance',slug,date], queryFn:async()=>(await api.get(`/workspaces/${slug}/attendance`,{params:date?{date}:{}})).data.data });
  if (q.isLoading) return <SkeletonGrid/>;
  if (q.isError) return <EmptyState title="Could not load attendance" text={apiError(q.error)} />;
  const rows = (q.data.rows as Paginated<Attendance>).data;
  return <div>
    <div className="mb-4 grid gap-4 sm:grid-cols-3">
      <StatCard label="My days this month" value={q.data.my_month_summary.days} />
      <StatCard label="Completed days" value={q.data.my_month_summary.completed} />
      <Card className="p-5"><Input label="Filter by date" type="date" value={date} onChange={e=>setDate(e.target.value)} /></Card>
    </div>
    {rows.length===0 ? <EmptyState title="No attendance found" text="Check in from Overview to start today."/> :
    <Card className="overflow-x-auto"><table className="w-full min-w-[640px] text-left text-sm">
      <thead className="border-b border-zinc-200 dark:border-zinc-800"><tr>{['Employee','Date','Check in','Check out'].map(h=><th key={h} className="px-4 py-3 font-semibold">{h}</th>)}</tr></thead>
      <tbody>{rows.map(a=><tr key={a.id} className="border-b border-zinc-100 dark:border-zinc-800">
        <td className="px-4 py-3 font-semibold">{a.user?.name}</td><td className="px-4 py-3">{dateOnly(a.date)}</td>
        <td className="px-4 py-3">{dateTime(a.check_in_at)}</td><td className="px-4 py-3">{dateTime(a.check_out_at)}</td></tr>)}</tbody></table></Card>}
  </div>;
}
function LeaveTab({ slug, workspace }: { slug:string; workspace:Workspace }) {
  const queryClient = useQueryClient(); const { user } = useAuth();
  const [error,setError]=useState(''); const [success,setSuccess]=useState('');
  const [typeId,setTypeId]=useState(''); const [start,setStart]=useState(''); const [end,setEnd]=useState(''); const [reason,setReason]=useState('');
  const types = useQuery({ queryKey:['leave-types',slug], queryFn:async()=>(await api.get(`/workspaces/${slug}/leave-types`)).data.data as LeaveType[] });
  const leaves = useQuery({ queryKey:['leaves',slug], queryFn:async()=>(await api.get(`/workspaces/${slug}/leaves`)).data.data as Paginated<Leave> });
  const refresh=()=>queryClient.invalidateQueries();
  const apply = useMutation({ mutationFn:async()=>(await api.post(`/workspaces/${slug}/leaves`,
    {leave_type_id:Number(typeId || types.data?.[0]?.id),start_date:start,end_date:end,reason:reason||null})).data,
    onSuccess:(d)=>{ setSuccess(d.message); setError(''); refresh(); }, onError:(e)=>setError(apiError(e)) });
  const review = useMutation({ mutationFn:async({id,status}:{id:number;status:string})=>(await api.patch(`/workspaces/${slug}/leaves/${id}/review`,{status})).data,
    onSuccess:refresh, onError:(e)=>setError(apiError(e)) });
  const cancel = useMutation({ mutationFn:async(id:number)=>(await api.post(`/workspaces/${slug}/leaves/${id}/cancel`)).data,
    onSuccess:refresh, onError:(e)=>setError(apiError(e)) });
  const canApprove = workspace.role!=='employee';
  const canManage = workspace.role==='owner'||workspace.role==='admin';
  const [typeName,setTypeName]=useState(''); const [typeDays,setTypeDays]=useState('10');
  const [editingType,setEditingType]=useState<LeaveType|null>(null);
  const saveType = useMutation({ mutationFn:async()=>(editingType
      ? await api.patch(`/workspaces/${slug}/leave-types/${editingType.id}`,{name:typeName,days_per_year:Number(typeDays)})
      : await api.post(`/workspaces/${slug}/leave-types`,{name:typeName,days_per_year:Number(typeDays)})).data,
    onSuccess:(d)=>{ setSuccess(d.message); setError(''); setTypeName(''); setEditingType(null); refresh(); }, onError:(e)=>setError(apiError(e)) });
  return <div><Notice error={error} success={success}/>
    <div className="grid gap-4 sm:grid-cols-3">{types.data?.map(t=>
      <StatCard key={t.id} label={t.name} value={`${t.balance} days`} hint={`${t.used} used of ${t.days_per_year} this year`} />)}</div>
    {canManage && <Card className="mt-6 p-5"><h2 className="font-bold">Leave types</h2>
      <div className="mt-3 space-y-2">{types.data?.map(t=><div key={t.id} className="flex flex-wrap items-center gap-2 text-sm">
        <span className="font-semibold">{t.name}</span><span className="text-zinc-500">{t.days_per_year} days/year</span>
        <Button variant="ghost" onClick={()=>{ setEditingType(t); setTypeName(t.name); setTypeDays(String(t.days_per_year)); }}>Edit</Button>
      </div>)}</div>
      <form className="mt-4 grid gap-3 sm:grid-cols-[1fr_160px_auto]" onSubmit={e=>{e.preventDefault(); saveType.mutate();}}>
        <Input label={editingType?'Leave type name':'New leave type'} placeholder="e.g. Maternity Leave" value={typeName} onChange={e=>setTypeName(e.target.value)} required />
        <Input label="Days per year" type="number" min={0} max={365} value={typeDays} onChange={e=>setTypeDays(e.target.value)} required />
        <Button className="self-end" disabled={saveType.isPending}>{editingType?'Save':'Add'}</Button>
      </form>
      {editingType && <Button variant="secondary" className="mt-3" onClick={()=>{ setEditingType(null); setTypeName(''); }}>Cancel edit</Button>}
    </Card>}
    <Card className="mt-6 p-5"><h2 className="font-bold">Apply for leave</h2>
      <form className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5" onSubmit={e=>{e.preventDefault(); apply.mutate();}}>
        <Select label="Type" value={typeId} onChange={e=>setTypeId(e.target.value)}>
          {types.data?.map(t=><option key={t.id} value={t.id}>{t.name}</option>)}</Select>
        <Input label="Start date" type="date" value={start} onChange={e=>setStart(e.target.value)} required />
        <Input label="End date" type="date" value={end} onChange={e=>setEnd(e.target.value)} required />
        <Input label="Reason" value={reason} onChange={e=>setReason(e.target.value)} />
        <Button className="self-end" disabled={apply.isPending}>Apply</Button></form></Card>
    <div className="mt-6 space-y-3">{leaves.data?.data.length===0 ? <EmptyState title="No leave requests"/> :
      leaves.data?.data.map(l=><Card key={l.id} className="flex flex-wrap items-center justify-between gap-3 p-5">
        <div><p className="font-semibold">{l.user?.name} · {l.type?.name}</p>
        <p className="text-sm text-zinc-500">{dateOnly(l.start_date)} → {dateOnly(l.end_date)}{l.reason?` · ${l.reason}`:''}</p></div>
        <div className="flex items-center gap-2"><Badge tone={statusTone(l.status)}>{l.status}</Badge>
          {l.status==='pending' && canApprove && l.user?.id!==user?.id && <>
            <Button onClick={()=>review.mutate({id:l.id,status:'approved'})}>Approve</Button>
            <Button variant="danger" onClick={()=>review.mutate({id:l.id,status:'rejected'})}>Reject</Button></>}
          {l.status==='pending' && l.user?.id===user?.id && <Button variant="secondary" onClick={()=>cancel.mutate(l.id)}>Cancel</Button>}
        </div></Card>)}</div>
  </div>;
}
function Announcements({ slug, workspace }: { slug:string; workspace:Workspace }) {
  const queryClient = useQueryClient(); const [error,setError]=useState('');
  const [title,setTitle]=useState(''); const [body,setBody]=useState(''); const [pinned,setPinned]=useState(false);
  const q = useQuery({ queryKey:['announcements',slug], queryFn:async()=>(await api.get(`/workspaces/${slug}/announcements`)).data.data as Paginated<Announcement> });
  const canManage = workspace.role==='owner'||workspace.role==='admin';
  const post = useMutation({ mutationFn:async()=>(await api.post(`/workspaces/${slug}/announcements`,{title,body,is_pinned:pinned})).data,
    onSuccess:()=>{ setTitle(''); setBody(''); setPinned(false); queryClient.invalidateQueries(); }, onError:(e)=>setError(apiError(e)) });
  const remove = useMutation({ mutationFn:async(id:number)=>(await api.delete(`/workspaces/${slug}/announcements/${id}`)).data,
    onSuccess:()=>queryClient.invalidateQueries(), onError:(e)=>setError(apiError(e)) });
  return <div><Notice error={error}/>
    {canManage && <Card className="mb-6 p-5"><h2 className="font-bold">Post announcement</h2>
      <form className="mt-4 space-y-3" onSubmit={e=>{e.preventDefault(); post.mutate();}}>
        <Input label="Title" value={title} onChange={e=>setTitle(e.target.value)} required />
        <Textarea label="Message" rows={3} value={body} onChange={e=>setBody(e.target.value)} required />
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={pinned} onChange={e=>setPinned(e.target.checked)} /> Pin this announcement</label>
        <Button disabled={post.isPending}>Post</Button></form></Card>}
    <div className="space-y-3">{q.data?.data.length===0 ? <EmptyState title="No announcements yet"/> :
      q.data?.data.map(a=><Card key={a.id} className="p-5"><div className="flex items-start justify-between gap-3">
        <div><h3 className="font-bold">{a.is_pinned?'📌 ':''}{a.title}</h3>
        <p className="mt-1 text-sm text-zinc-600 dark:text-zinc-300">{a.body}</p>
        <p className="mt-2 text-xs text-zinc-500">{a.author?.name} · {dateTime(a.created_at)}</p></div>
        {canManage && <Button variant="danger" onClick={()=>remove.mutate(a.id)}>Delete</Button>}</div></Card>)}</div>
  </div>;
}
function Billing({ slug, workspace }: { slug:string; workspace:Workspace }) {
  const [error,setError]=useState('');
  const q = useQuery({ queryKey:['billing',slug], queryFn:async()=>(await api.get(`/workspaces/${slug}/billing`)).data.data });
  const checkout = useMutation({ mutationFn:async(plan:string)=>(await api.post(`/workspaces/${slug}/billing/checkout`,{plan})).data.data,
    onSuccess:(d)=>{ window.location.href = d.checkout_url; }, onError:(e)=>setError(apiError(e)) });
  if (q.isLoading) return <SkeletonGrid/>;
  if (q.isError) return <EmptyState title="Could not load billing" text={apiError(q.error)} />;
  const plans = q.data.plans as Plan[];
  return <div><Notice error={error}/>
    <p className="mb-4 text-zinc-500">Current plan: <strong className="capitalize text-zinc-900 dark:text-white">{q.data.workspace.plan_name}</strong> · {q.data.workspace.members_count}/{q.data.workspace.member_limit} members used.
    Only a verified payment webhook upgrades the plan.</p>
    <div className="grid gap-4 sm:grid-cols-2">{plans.map(p=><Card key={p.key} className={`p-6 ${q.data.workspace.plan===p.key?'border-brand-600 ring-2 ring-brand-100 dark:ring-brand-700/30':''}`}>
      <div className="flex items-center justify-between"><h2 className="text-xl font-extrabold">{p.name}</h2>{q.data.workspace.plan===p.key && <Badge tone="green">Current</Badge>}</div>
      <p className="mt-3 text-3xl font-extrabold">{p.price_cents===0?'Free':money(p.price_cents,p.currency)}<span className="text-sm font-normal text-zinc-500">{p.price_cents>0?' / month':''}</span></p>
      <ul className="mt-4 space-y-2 text-sm text-zinc-600 dark:text-zinc-300">{p.features.map(f=><li key={f}>✓ {f}</li>)}</ul>
      {p.price_cents>0 && q.data.workspace.plan!==p.key &&
        <Button className="mt-6 w-full" disabled={checkout.isPending || workspace.role!=='owner'} onClick={()=>checkout.mutate(p.key)}>
          {workspace.role==='owner'?'Upgrade with checkout':'Owner only'}</Button>}
    </Card>)}</div>
    {q.data.transactions.length>0 && <Card className="mt-6 p-5"><h2 className="font-bold">Recent payments</h2>
      <div className="mt-3 space-y-2">{q.data.transactions.map((t:BillingTransaction)=><p key={t.id} className="flex justify-between text-sm">
        <span className="capitalize">{t.plan} · {dateTime(t.created_at)}</span><span>{money(t.amount_cents,t.currency)} · <Badge tone={statusTone(t.status)}>{t.status}</Badge></span></p>)}</div></Card>}
  </div>;
}

function AuditLogs({ slug }: { slug:string }) {
  const q = useQuery({ queryKey:['audit-logs',slug], queryFn:async()=>(await api.get(`/workspaces/${slug}/audit-logs`)).data.data as Paginated<AuditLog> });
  if (q.isLoading) return <SkeletonGrid/>;
  if (q.isError) return <EmptyState title="Could not load audit log" text={apiError(q.error)} />;
  if (!q.data?.data.length) return <EmptyState title="No audit entries yet" text="Workspace actions will appear here." />;
  return <Card className="overflow-x-auto"><table className="w-full min-w-[640px] text-left text-sm">
    <thead className="border-b border-zinc-200 dark:border-zinc-800"><tr>{['Action','By','Details','When'].map(h=><th key={h} className="px-4 py-3 font-semibold">{h}</th>)}</tr></thead>
    <tbody>{q.data.data.map(log=><tr key={log.id} className="border-b border-zinc-100 dark:border-zinc-800">
      <td className="px-4 py-3 font-semibold capitalize">{log.action.replaceAll('.',' · ').replaceAll('_',' ')}</td>
      <td className="px-4 py-3">{log.user?.name ?? 'System'}</td>
      <td className="px-4 py-3 text-zinc-500">{log.meta ? Object.entries(log.meta).map(([k,v])=>`${k}: ${String(v)}`).join(', ') : '—'}</td>
      <td className="px-4 py-3">{dateTime(log.created_at)}</td></tr>)}</tbody></table></Card>;
}
