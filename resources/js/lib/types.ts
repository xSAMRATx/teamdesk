export interface User { id:number; name:string; email:string; is_super_admin:boolean }
export interface Workspace { id:number; name:string; slug:string; plan:string; plan_name:string; member_limit:number; status:string; role:string|null; members_count:number }
export interface Member { id:number; name:string; email:string; role:string; job_title:string|null; phone:string|null; joined_at:string|null; department:{id:number;name:string}|null }
export interface Department { id:number; name:string; description:string|null; profiles_count?:number }
export interface Attendance { id:number; date:string; check_in_at:string|null; check_out_at:string|null; user?:{id:number;name:string;email:string} }
export interface LeaveType { id:number; name:string; days_per_year:number; used:number; balance:number }
export interface Leave { id:number; start_date:string; end_date:string; reason:string|null; status:string; user?:{id:number;name:string;email?:string}; type?:{id:number;name:string}; reviewer?:{id:number;name:string}|null }
export interface Announcement { id:number; title:string; body:string; is_pinned:boolean; created_at:string; author?:{id:number;name:string} }
export interface Plan { key:string; name:string; member_limit:number; price_cents:number; currency:string; features:string[] }
export interface Paginated<T> { data:T[]; current_page:number; last_page:number; total:number }
export interface AuditLog { id:number; action:string; meta:Record<string,unknown>|null; created_at:string; user?:{id:number;name:string}|null }
export interface DashboardData { workspace:Workspace; stats:{members:number;departments:number;present_today:number;pending_leaves:number}; my_attendance:Attendance|null; announcements:Announcement[]; pending_leave_list:Leave[] }
export interface BillingTransaction { id:number; plan:string; amount_cents:number; currency:string; status:string; created_at:string }
export interface SuperAdminTenant { id:number; name:string; slug:string; plan:string; status:string; members_count:number; owner?:{name:string;email:string}|null }
