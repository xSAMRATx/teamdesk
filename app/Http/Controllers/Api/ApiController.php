<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
abstract class ApiController extends Controller {
 protected function ok(mixed $data, string $message = 'Success', int $status = 200): JsonResponse {
  return response()->json(['message'=>$message,'data'=>$data], $status);
 }
 protected function userData(User $user): array {
  return ['id'=>$user->id,'name'=>$user->name,'email'=>$user->email,'is_super_admin'=>(bool) $user->is_super_admin];
 }
 protected function tenantData(Tenant $tenant, ?string $role = null): array {
  return [
   'id'=>$tenant->id,'name'=>$tenant->name,'slug'=>$tenant->slug,
   'plan'=>$tenant->plan->value,'plan_name'=>$tenant->plan->definition()['name'],
   'member_limit'=>$tenant->plan->memberLimit(),'status'=>$tenant->status->value,
   'role'=>$role,'members_count'=>$tenant->members_count ?? $tenant->members()->count(),
   'created_at'=>$tenant->created_at,
  ];
 }
}
