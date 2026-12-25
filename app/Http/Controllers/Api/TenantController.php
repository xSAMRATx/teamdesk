<?php
namespace App\Http\Controllers\Api;
use App\Enums\MemberRole;
use App\Enums\TenantStatus;
use App\Mail\WorkspaceMail;
use App\Models\EmployeeProfile;
use App\Models\Invitation;
use App\Models\LeaveType;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class TenantController extends ApiController {
 public function __construct(private TenantContext $ctx, private AuditService $audit) {}
 public function index(Request $request): JsonResponse {
  $tenants = $request->user()->tenants()->withCount('members')->orderBy('tenants.name')->get()
   ->map(fn ($t) => $this->tenantData($t, $t->pivot->role));
  return $this->ok($tenants);
 }
 public function store(Request $request): JsonResponse {
  $data = $request->validate(['name'=>['required','string','max:100']]);
  $tenant = DB::transaction(function () use ($request, $data) {
   $base = Str::slug($data['name']) ?: 'workspace';
   $slug = $base; $i = 2;
   while (Tenant::where('slug',$slug)->exists()) $slug = $base.'-'.$i++;
   $tenant = Tenant::create(['name'=>$data['name'],'slug'=>$slug,'owner_id'=>$request->user()->id]);
   $tenant->members()->attach($request->user()->id, ['role'=>MemberRole::Owner->value]);
   EmployeeProfile::create(['tenant_id'=>$tenant->id,'user_id'=>$request->user()->id,'joined_at'=>now()->toDateString()]);
   foreach ([['Annual Leave',20],['Sick Leave',10],['Casual Leave',7]] as [$name,$days]) {
    LeaveType::create(['tenant_id'=>$tenant->id,'name'=>$name,'days_per_year'=>$days]);
   }
   return $tenant;
  });
  $this->audit->log($tenant->id,$request->user()->id,'workspace.created');
  return $this->ok($this->tenantData($tenant, MemberRole::Owner->value),'Workspace created.',201);
 }
 public function show(Request $request, Tenant $tenant): JsonResponse {
  $role = $this->ctx->role($request->user(), $tenant);
  return $this->ok($this->tenantData($tenant->loadCount('members'), $role->value));
 }
 public function update(Request $request, Tenant $tenant): JsonResponse {
  $role = $this->ctx->manage($request->user(), $tenant);
  $data = $request->validate(['name'=>['required','string','max:100']]);
  $tenant->update($data);
  $this->audit->log($tenant->id,$request->user()->id,'workspace.renamed',['name'=>$data['name']]);
  return $this->ok($this->tenantData($tenant->loadCount('members'), $role->value),'Workspace updated.');
 }
 public function members(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->active($request->user(), $tenant);
  $profiles = EmployeeProfile::with('department')->where('tenant_id',$tenant->id)->get()->keyBy('user_id');
  $members = $tenant->members()->orderBy('users.name')->get()->map(function ($u) use ($profiles) {
   $p = $profiles->get($u->id);
   return ['id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'role'=>$u->pivot->role,
    'job_title'=>$p?->job_title,'phone'=>$p?->phone,'joined_at'=>$p?->joined_at?->toDateString(),
    'department'=>$p?->department ? ['id'=>$p->department->id,'name'=>$p->department->name] : null];
  });
  return $this->ok($members);
 }
 public function invite(Request $request, Tenant $tenant): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  $data = $request->validate([
   'email'=>['required','email','max:150'],
   'role'=>['required',Rule::enum(MemberRole::class)],
  ]);
  $email = strtolower(trim($data['email']));
  if (MemberRole::from($data['role']) === MemberRole::Owner) {
   throw ValidationException::withMessages(['role'=>['Owner role cannot be invited.']]);
  }
  if ($tenant->members()->where('users.email',$email)->exists()) {
   throw ValidationException::withMessages(['email'=>['This person is already a member.']]);
  }
  $this->ctx->ensureMemberCapacity($tenant);
  $token = Str::random(48);
  $invitation = Invitation::updateOrCreate(
   ['tenant_id'=>$tenant->id,'email'=>$email,'accepted_at'=>null],
   ['role'=>$data['role'],'token_hash'=>hash('sha256',$token),'expires_at'=>now()->addDays(7)]
  );
  $url = url('/invite/'.$token);
  Mail::to($email)->queue(new WorkspaceMail(
   'You are invited to '.$tenant->name,
   'Join '.$tenant->name.' on TeamDesk',
   $request->user()->name.' invited you as '.MemberRole::from($data['role'])->value.'. This invite expires in 7 days.',
   $url,'Accept invite'
  ));
  $this->audit->log($tenant->id,$request->user()->id,'member.invited',['email'=>$email]);
  return $this->ok(['id'=>$invitation->id,'email'=>$email,'role'=>$data['role'],'invite_url'=>$url,'expires_at'=>$invitation->expires_at],'Invite sent.',201);
 }
 public function acceptInvite(Request $request, string $token): JsonResponse {
  $found = Invitation::where('token_hash',hash('sha256',$token))->first();
  abort_if(! $found, 404, 'Invite is invalid or expired.');
  if (strtolower($request->user()->email) !== $found->email) {
   throw ValidationException::withMessages(['email'=>['This invite was sent to a different email address.']]);
  }
  [$tenant,$role] = DB::transaction(function () use ($request,$found) {
   $tenant = Tenant::lockForUpdate()->findOrFail($found->tenant_id);
   $invitation = Invitation::lockForUpdate()->findOrFail($found->id);
   abort_if($invitation->accepted_at || $invitation->expires_at->isPast(), 404, 'Invite is invalid or expired.');
   abort_if($tenant->status === TenantStatus::Suspended, 403, 'Workspace is suspended. Contact support.');
   $existing = $tenant->members()->whereKey($request->user()->id)->first();
   if (! $existing) {
    $this->ctx->ensureMemberCapacity($tenant);
    $tenant->members()->attach($request->user()->id,['role'=>$invitation->role->value]);
    EmployeeProfile::firstOrCreate(['tenant_id'=>$tenant->id,'user_id'=>$request->user()->id],['joined_at'=>now()->toDateString()]);
   }
   $invitation->update(['accepted_at'=>now()]);
   return [$tenant, $existing?->pivot->role ?? $invitation->role->value];
  });
  $this->audit->log($tenant->id,$request->user()->id,'member.invite_accepted');
  return $this->ok($this->tenantData($tenant->loadCount('members'), $role),'Welcome to '.$tenant->name.'.');
 }
 public function updateMemberRole(Request $request, Tenant $tenant, User $member): JsonResponse {
  $myRole = $this->ctx->manage($request->user(), $tenant);
  $targetRole = $this->ctx->role($member, $tenant);
  $data = $request->validate(['role'=>['required',Rule::enum(MemberRole::class)]]);
  $newRole = MemberRole::from($data['role']);
  if ($targetRole === MemberRole::Owner || $newRole === MemberRole::Owner) {
   throw ValidationException::withMessages(['role'=>['Owner role cannot be changed here.']]);
  }
  if ($member->id === $request->user()->id && $myRole !== MemberRole::Owner) {
   throw ValidationException::withMessages(['role'=>['You cannot change your own role.']]);
  }
  $tenant->members()->updateExistingPivot($member->id,['role'=>$newRole->value]);
  $this->audit->log($tenant->id,$request->user()->id,'member.role_changed',['member_id'=>$member->id,'role'=>$newRole->value]);
  return $this->ok(null,'Role updated.');
 }
 public function removeMember(Request $request, Tenant $tenant, User $member): JsonResponse {
  $this->ctx->manage($request->user(), $tenant);
  $targetRole = $this->ctx->role($member, $tenant);
  if ($targetRole === MemberRole::Owner) {
   throw ValidationException::withMessages(['member'=>['The workspace owner cannot be removed.']]);
  }
  DB::transaction(function () use ($tenant,$member) {
   $tenant->members()->detach($member->id);
   EmployeeProfile::where('tenant_id',$tenant->id)->where('user_id',$member->id)->delete();
  });
  $this->audit->log($tenant->id,$request->user()->id,'member.removed',['member_id'=>$member->id]);
  return $this->ok(null,'Member removed.');
 }
}
