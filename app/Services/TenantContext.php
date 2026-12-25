<?php
namespace App\Services;
use App\Enums\MemberRole;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Validation\ValidationException;
class TenantContext {
 public function role(User $user, Tenant $tenant): MemberRole {
  $member = $tenant->members()->whereKey($user->id)->first();
  abort_if($member === null, 404, 'Workspace not found.');
  return MemberRole::from($member->pivot->role);
 }
 public function active(User $user, Tenant $tenant): MemberRole {
  $role = $this->role($user, $tenant);
  abort_if($tenant->status === TenantStatus::Suspended, 403, 'Workspace is suspended. Contact support.');
  return $role;
 }
 public function manage(User $user, Tenant $tenant): MemberRole {
  $role = $this->active($user, $tenant);
  abort_unless($role->canManage(), 403, 'Owner or admin access required.');
  return $role;
 }
 public function ensureMemberCapacity(Tenant $tenant): void {
  if ($tenant->members()->count() >= $tenant->plan->memberLimit()) {
   throw ValidationException::withMessages(['plan' => ['Member limit reached for the '.$tenant->plan->definition()['name'].' plan. Upgrade to add more members.']]);
  }
 }
}
