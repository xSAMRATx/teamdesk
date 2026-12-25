<?php
namespace Tests\Feature;
use App\Enums\MemberRole;
use App\Enums\TenantPlan;
use App\Models\EmployeeProfile;
use App\Models\LeaveType;
use App\Models\PaymentTransaction;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
class TeamDeskFlowTest extends TestCase {
 use RefreshDatabase;
 private function workspace(string $email='owner@test.dev', TenantPlan $plan=TenantPlan::Free): array {
  $owner = User::factory()->create(['email'=>$email]);
  $tenant = Tenant::create(['name'=>'Acme','slug'=>'acme-'.$owner->id,'owner_id'=>$owner->id,'plan'=>$plan]);
  $tenant->members()->attach($owner->id,['role'=>MemberRole::Owner->value]);
  EmployeeProfile::create(['tenant_id'=>$tenant->id,'user_id'=>$owner->id]);
  LeaveType::create(['tenant_id'=>$tenant->id,'name'=>'Annual Leave','days_per_year'=>20]);
  return [$owner,$tenant];
 }
 private function addMember(Tenant $tenant, MemberRole $role=MemberRole::Employee): User {
  $user = User::factory()->create();
  $tenant->members()->attach($user->id,['role'=>$role->value]);
  EmployeeProfile::create(['tenant_id'=>$tenant->id,'user_id'=>$user->id]);
  return $user;
 }
 public function test_register_create_workspace_and_dashboard(): void {
  Mail::fake();
  $r = $this->postJson('/api/register',['name'=>'Aziz','email'=>'aziz@test.dev','password'=>'password123','password_confirmation'=>'password123']);
  $r->assertCreated();
  $token = $r->json('data.token');
  $w = $this->withToken($token)->postJson('/api/workspaces',['name'=>'My Company']);
  $w->assertCreated()->assertJsonPath('data.slug','my-company')->assertJsonPath('data.role','owner');
  $this->withToken($token)->getJson('/api/workspaces/my-company/dashboard')
   ->assertOk()->assertJsonPath('data.stats.members',1);
  $this->withToken($token)->getJson('/api/workspaces/my-company/leave-types')->assertOk()->assertJsonCount(3,'data');
 }
 public function test_tenant_isolation_blocks_other_company(): void {
  [$ownerA,$tenantA] = $this->workspace('a@test.dev');
  [$ownerB,$tenantB] = $this->workspace('b@test.dev');
  $this->actingAs($ownerB,'sanctum')->getJson("/api/workspaces/{$tenantA->slug}/dashboard")->assertNotFound();
  $this->actingAs($ownerB,'sanctum')->getJson("/api/workspaces/{$tenantA->slug}/members")->assertNotFound();
  $this->actingAs($ownerB,'sanctum')->postJson("/api/workspaces/{$tenantA->slug}/announcements",['title'=>'x','body'=>'y'])->assertNotFound();
  $dept = $tenantA->departments()->create(['name'=>'Engineering']);
  $this->actingAs($ownerB,'sanctum')->patchJson("/api/workspaces/{$tenantB->slug}/departments/{$dept->id}",['name'=>'Hacked'])->assertNotFound();
  $this->assertSame('Engineering',$dept->fresh()->name);
 }
 public function test_invite_accept_and_plan_limit(): void {
  Mail::fake();
  [$owner,$tenant] = $this->workspace();
  for ($i=0;$i<4;$i++) $this->addMember($tenant);
  $this->actingAs($owner,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/invites",['email'=>'new@test.dev','role'=>'employee'])
   ->assertUnprocessable()->assertJsonValidationErrors('plan');
  $tenant->update(['plan'=>TenantPlan::Pro]);
  $invite = $this->actingAs($owner,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/invites",['email'=>'new@test.dev','role'=>'manager']);
  $invite->assertCreated();
  $token = basename($invite->json('data.invite_url'));
  $wrong = User::factory()->create(['email'=>'wrong@test.dev']);
  $this->actingAs($wrong,'sanctum')->postJson("/api/invites/{$token}/accept")->assertUnprocessable();
  $new = User::factory()->create(['email'=>'new@test.dev']);
  $this->actingAs($new,'sanctum')->postJson("/api/invites/{$token}/accept")->assertOk()->assertJsonPath('data.role','manager');
  $this->assertSame(6,$tenant->members()->count());
 }
 public function test_employee_cannot_manage_or_approve(): void {
  [$owner,$tenant] = $this->workspace();
  $employee = $this->addMember($tenant);
  $this->actingAs($employee,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/departments",['name'=>'Sales'])->assertForbidden();
  $this->actingAs($employee,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/announcements",['title'=>'Hi','body'=>'Body'])->assertForbidden();
  $this->actingAs($employee,'sanctum')->getJson("/api/workspaces/{$tenant->slug}/audit-logs")->assertForbidden();
 }
 public function test_attendance_check_in_out_once(): void {
  [$owner,$tenant] = $this->workspace();
  $this->actingAs($owner,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/attendance/check-out")->assertUnprocessable();
  $this->actingAs($owner,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/attendance/check-in")->assertOk();
  $this->actingAs($owner,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/attendance/check-in")->assertUnprocessable();
  $this->actingAs($owner,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/attendance/check-out")->assertOk();
  $this->actingAs($owner,'sanctum')->getJson("/api/workspaces/{$tenant->slug}/attendance")
   ->assertOk()->assertJsonPath('data.my_month_summary.days',1);
 }
 public function test_leave_apply_approve_balance_and_overlap(): void {
  Mail::fake();
  [$owner,$tenant] = $this->workspace();
  $employee = $this->addMember($tenant);
  $type = LeaveType::where('tenant_id',$tenant->id)->first();
  $leave = $this->actingAs($employee,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/leaves",[
   'leave_type_id'=>$type->id,'start_date'=>now()->addDays(2)->toDateString(),'end_date'=>now()->addDays(4)->toDateString(),'reason'=>'Trip']);
  $leave->assertCreated();
  $id = $leave->json('data.id');
  $this->actingAs($employee,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/leaves",[
   'leave_type_id'=>$type->id,'start_date'=>now()->addDays(3)->toDateString(),'end_date'=>now()->addDays(5)->toDateString()])->assertUnprocessable();
  $this->actingAs($employee,'sanctum')->patchJson("/api/workspaces/{$tenant->slug}/leaves/{$id}/review",['status'=>'approved'])->assertForbidden();
  $this->actingAs($owner,'sanctum')->patchJson("/api/workspaces/{$tenant->slug}/leaves/{$id}/review",['status'=>'approved'])->assertOk();
  $this->actingAs($employee,'sanctum')->getJson("/api/workspaces/{$tenant->slug}/leave-types")
   ->assertOk()->assertJsonPath('data.0.used',3)->assertJsonPath('data.0.balance',17);
 }
 public function test_billing_webhook_only_upgrades_and_is_idempotent(): void {
  config(['services.stripe.secret'=>null,'services.stripe.webhook_secret'=>'whsec_test_secret']);
  [$owner,$tenant] = $this->workspace();
  $checkout = $this->actingAs($owner,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/billing/checkout",['plan'=>'pro']);
  $checkout->assertOk()->assertJsonPath('data.demo',true);
  $this->assertSame(TenantPlan::Free,$tenant->fresh()->plan);
  $tx = PaymentTransaction::first();
  $payload = json_encode(['id'=>'evt_1','type'=>'checkout.session.completed','data'=>['object'=>[
   'id'=>$tx->provider_session_id,'payment_status'=>'paid','amount_total'=>$tx->amount_cents,'currency'=>$tx->currency,
   'metadata'=>['transaction_id'=>(string)$tx->id,'tenant_id'=>(string)$tenant->id,'plan'=>'pro']]]]);
  $this->call('POST','/api/stripe/webhook',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_STRIPE_SIGNATURE'=>'t='.time().',v1=bad'],$payload)->assertStatus(400);
  $t = time(); $sig = 't='.$t.',v1='.hash_hmac('sha256',$t.'.'.$payload,'whsec_test_secret');
  $this->call('POST','/api/stripe/webhook',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_STRIPE_SIGNATURE'=>$sig],$payload)->assertOk();
  $this->assertSame(TenantPlan::Pro,$tenant->fresh()->plan);
  $this->call('POST','/api/stripe/webhook',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_STRIPE_SIGNATURE'=>$sig],$payload)->assertOk();
  $this->assertSame(1,$tenant->subscription()->count());
 }
 public function test_super_admin_suspend_blocks_workspace(): void {
  [$owner,$tenant] = $this->workspace();
  $super = User::factory()->create(['is_super_admin'=>true]);
  $this->actingAs($owner,'sanctum')->getJson('/api/super-admin/dashboard')->assertForbidden();
  $this->actingAs($super,'sanctum')->getJson('/api/super-admin/dashboard')->assertOk()->assertJsonPath('data.stats.tenants',1);
  $this->actingAs($super,'sanctum')->patchJson("/api/super-admin/workspaces/{$tenant->id}",['status'=>'suspended'])->assertOk();
  $this->actingAs($owner,'sanctum')->getJson("/api/workspaces/{$tenant->slug}/dashboard")->assertForbidden();
  $this->actingAs($owner,'sanctum')->getJson("/api/workspaces/{$tenant->slug}/billing")->assertOk();
 }
 public function test_announcement_and_department_crud(): void {
  [$owner,$tenant] = $this->workspace();
  $this->actingAs($owner,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/departments",['name'=>'People'])->assertCreated();
  $this->actingAs($owner,'sanctum')->postJson("/api/workspaces/{$tenant->slug}/announcements",['title'=>'Hello','body'=>'Team update','is_pinned'=>true])->assertCreated();
  $this->actingAs($owner,'sanctum')->getJson("/api/workspaces/{$tenant->slug}/announcements")
   ->assertOk()->assertJsonPath('data.data.0.title','Hello');
 }
}
