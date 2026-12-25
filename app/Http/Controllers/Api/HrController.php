<?php
namespace App\Http\Controllers\Api;
use App\Enums\LeaveStatus;
use App\Enums\MemberRole;
use App\Mail\WorkspaceMail;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class HrController extends ApiController {
 public function __construct(private TenantContext $ctx, private AuditService $audit) {}
 public function dashboard(Request $request, Tenant $tenant): JsonResponse {
  $role = $this->ctx->active($request->user(), $tenant);
  $today = now()->toDateString();
  $myAttendance = Attendance::where('tenant_id',$tenant->id)->where('user_id',$request->user()->id)->whereDate('date',$today)->first();
  return $this->ok([
   'workspace'=>$this->tenantData($tenant->loadCount('members'), $role->value),
   'stats'=>[
    'members'=>$tenant->members()->count(),
    'departments'=>$tenant->departments()->count(),
    'present_today'=>Attendance::where('tenant_id',$tenant->id)->whereDate('date',$today)->whereNotNull('check_in_at')->count(),
    'pending_leaves'=>LeaveRequest::where('tenant_id',$tenant->id)->where('status',LeaveStatus::Pending)->count(),
   ],
   'my_attendance'=>$myAttendance,
   'announcements'=>Announcement::with('author:id,name')->where('tenant_id',$tenant->id)
    ->orderByDesc('is_pinned')->latest()->limit(5)->get(),
   'pending_leave_list'=> $role->canApprove()
    ? LeaveRequest::with(['user:id,name','type:id,name'])->where('tenant_id',$tenant->id)
      ->where('status',LeaveStatus::Pending)->latest()->limit(5)->get()
    : [],
  ]);
 }
 public function departments(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->active($request->user(), $tenant);
  return $this->ok(Department::withCount('profiles')->where('tenant_id',$tenant->id)->orderBy('name')->get());
 }
 public function storeDepartment(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  $data = $request->validate(['name'=>['required','string','max:100',Rule::unique('departments','name')->where('tenant_id',$tenant->id)],'description'=>['nullable','string','max:255']]);
  $dept = Department::create(['tenant_id'=>$tenant->id] + $data);
  return $this->ok($dept,'Department created.',201);
 }
 public function updateDepartment(Request $request, Tenant $tenant, Department $department): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  abort_if($department->tenant_id !== $tenant->id, 404);
  $data = $request->validate(['name'=>['required','string','max:100',Rule::unique('departments','name')->where('tenant_id',$tenant->id)->ignore($department->id)],'description'=>['nullable','string','max:255']]);
  $department->update($data);
  return $this->ok($department,'Department updated.');
 }
 public function deleteDepartment(Request $request, Tenant $tenant, Department $department): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  abort_if($department->tenant_id !== $tenant->id, 404);
  $department->delete();
  return $this->ok(null,'Department deleted.');
 }
 public function updateEmployee(Request $request, Tenant $tenant, User $member): JsonResponse {
  $role = $this->ctx->active($request->user(), $tenant);
  $this->ctx->role($member, $tenant);
  abort_unless($role->canManage() || $member->id === $request->user()->id, 403, 'You can only edit your own profile.');
  $data = $request->validate([
   'job_title'=>['nullable','string','max:100'],
   'phone'=>['nullable','string','max:30'],
   'department_id'=>['nullable','integer'],
   'joined_at'=>['nullable','date'],
  ]);
  if (! empty($data['department_id']) && ! Department::where('tenant_id',$tenant->id)->whereKey($data['department_id'])->exists()) {
   throw ValidationException::withMessages(['department_id'=>['Department not found in this workspace.']]);
  }
  if (! $role->canManage()) unset($data['department_id'],$data['joined_at']);
  $profile = EmployeeProfile::updateOrCreate(
   ['tenant_id'=>$tenant->id,'user_id'=>$member->id], $data
  );
  return $this->ok($profile->load('department'),'Employee profile updated.');
 }
 public function checkIn(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->active($request->user(), $tenant);
  $attendance = Attendance::firstOrCreate(
   ['tenant_id'=>$tenant->id,'user_id'=>$request->user()->id,'date'=>now()->toDateString()],
   ['check_in_at'=>now()]
  );
  if (! $attendance->wasRecentlyCreated && $attendance->check_in_at) {
   throw ValidationException::withMessages(['attendance'=>['You already checked in today.']]);
  }
  if (! $attendance->check_in_at) $attendance->update(['check_in_at'=>now()]);
  return $this->ok($attendance,'Checked in.');
 }
 public function checkOut(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->active($request->user(), $tenant);
  $attendance = Attendance::where('tenant_id',$tenant->id)->where('user_id',$request->user()->id)
   ->whereDate('date',now()->toDateString())->first();
  if (! $attendance?->check_in_at) {
   throw ValidationException::withMessages(['attendance'=>['Check in first.']]);
  }
  if ($attendance->check_out_at) {
   throw ValidationException::withMessages(['attendance'=>['You already checked out today.']]);
  }
  $attendance->update(['check_out_at'=>now()]);
  return $this->ok($attendance,'Checked out.');
 }
 public function attendance(Request $request, Tenant $tenant): JsonResponse {
  $role = $this->ctx->active($request->user(), $tenant);
  $request->validate(['date'=>['nullable','date_format:Y-m-d'],'month'=>['nullable','date_format:Y-m']]);
  $query = Attendance::with('user:id,name,email')->where('tenant_id',$tenant->id);
  if (! $role->canApprove()) $query->where('user_id',$request->user()->id);
  if ($request->filled('date')) $query->whereDate('date',$request->date('date'));
  if ($request->filled('month')) {
   $month = $request->string('month')->toString();
   $query->whereYear('date',substr($month,0,4))->whereMonth('date',substr($month,5,2));
  }
  $rows = $query->latest('date')->paginate(50);
  $summary = Attendance::where('tenant_id',$tenant->id)->where('user_id',$request->user()->id)
   ->whereYear('date',now()->year)->whereMonth('date',now()->month)
   ->selectRaw('COUNT(*) as days, SUM(CASE WHEN check_out_at IS NOT NULL THEN 1 ELSE 0 END) as completed')
   ->first();
  return $this->ok(['rows'=>$rows,'my_month_summary'=>['days'=>(int) $summary->days,'completed'=>(int) $summary->completed]]);
 }
 public function leaveTypes(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->active($request->user(), $tenant);
  $types = LeaveType::where('tenant_id',$tenant->id)->orderBy('name')->get()->map(function ($type) use ($request,$tenant) {
   $used = LeaveRequest::where('tenant_id',$tenant->id)->where('user_id',$request->user()->id)
    ->where('leave_type_id',$type->id)->where('status',LeaveStatus::Approved)
    ->whereYear('start_date',now()->year)->get()->sum(fn ($r) => $r->days());
   return ['id'=>$type->id,'name'=>$type->name,'days_per_year'=>$type->days_per_year,'used'=>$used,'balance'=>max(0,$type->days_per_year-$used)];
  });
  return $this->ok($types);
 }
 public function storeLeaveType(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  $data = $request->validate(['name'=>['required','string','max:100',Rule::unique('leave_types','name')->where('tenant_id',$tenant->id)],'days_per_year'=>['required','integer','min:0','max:365']]);
  return $this->ok(LeaveType::create(['tenant_id'=>$tenant->id]+$data),'Leave type created.',201);
 }
 public function updateLeaveType(Request $request, Tenant $tenant, LeaveType $leaveType): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  abort_if($leaveType->tenant_id !== $tenant->id, 404);
  $data = $request->validate(['name'=>['required','string','max:100',Rule::unique('leave_types','name')->where('tenant_id',$tenant->id)->ignore($leaveType->id)],'days_per_year'=>['required','integer','min:0','max:365']]);
  $leaveType->update($data);
  return $this->ok($leaveType,'Leave type updated.');
 }
 public function leaves(Request $request, Tenant $tenant): JsonResponse {
  $role = $this->ctx->active($request->user(), $tenant);
  $request->validate(['status'=>['nullable',Rule::enum(LeaveStatus::class)]]);
  $query = LeaveRequest::with(['user:id,name,email','type:id,name','reviewer:id,name'])->where('tenant_id',$tenant->id);
  if (! $role->canApprove()) $query->where('user_id',$request->user()->id);
  if ($request->filled('status')) $query->where('status',$request->string('status'));
  return $this->ok($query->latest()->paginate(50));
 }
 public function applyLeave(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->active($request->user(), $tenant);
  $data = $request->validate([
   'leave_type_id'=>['required','integer'],
   'start_date'=>['required','date'],
   'end_date'=>['required','date','after_or_equal:start_date'],
   'reason'=>['nullable','string','max:255'],
  ]);
  $type = LeaveType::where('tenant_id',$tenant->id)->find($data['leave_type_id']);
  abort_if(! $type, 404, 'Leave type not found.');
  $overlap = LeaveRequest::where('tenant_id',$tenant->id)->where('user_id',$request->user()->id)
   ->whereIn('status',[LeaveStatus::Pending,LeaveStatus::Approved])
   ->whereDate('start_date','<=',$data['end_date'])->whereDate('end_date','>=',$data['start_date'])->exists();
  if ($overlap) throw ValidationException::withMessages(['start_date'=>['You already have a leave request overlapping these dates.']]);
  $leave = LeaveRequest::create(['tenant_id'=>$tenant->id,'user_id'=>$request->user()->id,'status'=>LeaveStatus::Pending]+$data);
  $approvers = $tenant->members()->wherePivotIn('role',[MemberRole::Owner->value,MemberRole::Admin->value,MemberRole::Manager->value])
   ->where('users.id','!=',$request->user()->id)->pluck('users.email');
  foreach ($approvers as $email) {
   Mail::to($email)->queue(new WorkspaceMail('New leave request in '.$tenant->name,'Leave request from '.$request->user()->name,
    $type->name.': '.$data['start_date'].' to '.$data['end_date'],url('/w/'.$tenant->slug),'Review leave'));
  }
  return $this->ok($leave->load(['user:id,name','type:id,name']),'Leave request submitted.',201);
 }
 public function reviewLeave(Request $request, Tenant $tenant, LeaveRequest $leave): JsonResponse {
  $role = $this->ctx->active($request->user(), $tenant);
  abort_if($leave->tenant_id !== $tenant->id, 404);
  abort_unless($role->canApprove(), 403, 'Manager, admin or owner access required.');
  if ($leave->user_id === $request->user()->id && $role !== MemberRole::Owner) {
   throw ValidationException::withMessages(['leave'=>['You cannot review your own leave request.']]);
  }
  $data = $request->validate([
   'status'=>['required',Rule::in([LeaveStatus::Approved->value,LeaveStatus::Rejected->value])],
   'review_note'=>['nullable','string','max:255'],
  ]);
  $leave = DB::transaction(function () use ($request,$tenant,$leave,$data) {
   Tenant::lockForUpdate()->findOrFail($tenant->id);
   $locked = LeaveRequest::lockForUpdate()->findOrFail($leave->id);
   if ($locked->status !== LeaveStatus::Pending) {
    throw ValidationException::withMessages(['leave'=>['This leave request was already reviewed.']]);
   }
   if ($data['status'] === LeaveStatus::Approved->value) {
    $type = $locked->type;
    $used = LeaveRequest::where('tenant_id',$tenant->id)->where('user_id',$locked->user_id)
     ->where('leave_type_id',$type->id)->where('status',LeaveStatus::Approved)
     ->whereYear('start_date',$locked->start_date->year)->get()->sum(fn ($r) => $r->days());
    if ($used + $locked->days() > $type->days_per_year) {
     throw ValidationException::withMessages(['leave'=>['Leave balance is not enough for this request.']]);
    }
   }
   $locked->update(['status'=>$data['status'],'reviewed_by'=>$request->user()->id,'review_note'=>$data['review_note'] ?? null]);
   return $locked;
  });
  Mail::to($leave->user->email)->queue(new WorkspaceMail('Leave '.$data['status'].' in '.$tenant->name,
   'Your leave was '.$data['status'], $leave->type->name.': '.$leave->start_date->toDateString().' to '.$leave->end_date->toDateString(),
   url('/w/'.$tenant->slug),'Open TeamDesk'));
  $this->audit->log($tenant->id,$request->user()->id,'leave.'.$data['status'],['leave_id'=>$leave->id]);
  return $this->ok($leave->load(['user:id,name','type:id,name']),'Leave '.$data['status'].'.');
 }
 public function cancelLeave(Request $request, Tenant $tenant, LeaveRequest $leave): JsonResponse {
  $this->ctx->active($request->user(), $tenant);
  abort_if($leave->tenant_id !== $tenant->id || $leave->user_id !== $request->user()->id, 404);
  $leave = DB::transaction(function () use ($leave) {
   $locked = LeaveRequest::lockForUpdate()->findOrFail($leave->id);
   if ($locked->status !== LeaveStatus::Pending) {
    throw ValidationException::withMessages(['leave'=>['Only pending leave can be cancelled.']]);
   }
   $locked->update(['status'=>LeaveStatus::Cancelled]);
   return $locked;
  });
  return $this->ok($leave,'Leave cancelled.');
 }
 public function announcements(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->active($request->user(), $tenant);
  return $this->ok(Announcement::with('author:id,name')->where('tenant_id',$tenant->id)
   ->orderByDesc('is_pinned')->latest()->paginate(20));
 }
 public function storeAnnouncement(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  $data = $request->validate(['title'=>['required','string','max:150'],'body'=>['required','string','max:5000'],'is_pinned'=>['boolean']]);
  $announcement = Announcement::create(['tenant_id'=>$tenant->id,'author_id'=>$request->user()->id]+$data);
  return $this->ok($announcement->load('author:id,name'),'Announcement posted.',201);
 }
 public function deleteAnnouncement(Request $request, Tenant $tenant, Announcement $announcement): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  abort_if($announcement->tenant_id !== $tenant->id, 404);
  $announcement->delete();
  return $this->ok(null,'Announcement deleted.');
 }
 public function auditLogs(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  return $this->ok(AuditLog::with('user:id,name')->where('tenant_id',$tenant->id)->latest()->paginate(50));
 }
}
