<?php
namespace App\Http\Controllers\Api;
use App\Enums\TenantPlan;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class SuperAdminController extends ApiController {
 public function __construct(private AuditService $audit) {}
 public function dashboard(): JsonResponse {
  return $this->ok([
   'stats'=>[
    'tenants'=>Tenant::count(),
    'users'=>User::count(),
    'paid_tenants'=>Tenant::where('plan','!=',TenantPlan::Free)->count(),
    'suspended_tenants'=>Tenant::where('status',TenantStatus::Suspended)->count(),
   ],
   'tenants'=>Tenant::with('owner:id,name,email')->withCount('members')->latest()->paginate(50),
  ]);
 }
 public function updateTenant(Request $request, Tenant $tenant): JsonResponse {
  $data = $request->validate(['status'=>['required',Rule::enum(TenantStatus::class)]]);
  $tenant->update($data);
  $this->audit->log($tenant->id,$request->user()->id,'workspace.'.$data['status']);
  return $this->ok($this->tenantData($tenant->loadCount('members')),'Workspace '.$data['status'].'.');
 }
}
