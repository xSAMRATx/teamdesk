<?php
namespace Tests\Feature;
use App\Enums\MemberRole;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\LeaveType;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Workflow: workspace rename -> department CRUD -> leave type CRUD -> profile,
// with duplicate names and cross-tenant ids blocked.
class TeamDeskWorkspaceSettingsTest extends TestCase {
 use RefreshDatabase;
 private User $owner; private User $employee; private Tenant $tenant;
 protected function setUp(): void {
  parent::setUp();
  $this->owner = User::factory()->create();
  $this->employee = User::factory()->create();
  $this->tenant = Tenant::create(['name'=>'Acme','slug'=>'acme','owner_id'=>$this->owner->id]);
  $this->tenant->members()->attach($this->owner->id,['role'=>MemberRole::Owner->value]);
  $this->tenant->members()->attach($this->employee->id,['role'=>MemberRole::Employee->value]);
  EmployeeProfile::create(['tenant_id'=>$this->tenant->id,'user_id'=>$this->owner->id]);
  EmployeeProfile::create(['tenant_id'=>$this->tenant->id,'user_id'=>$this->employee->id]);
 }
 public function test_workspace_rename_owner_only_and_audited(): void {
  $this->actingAs($this->employee,'sanctum')->patchJson('/api/workspaces/acme',['name'=>'Nope'])->assertForbidden();
  $this->actingAs($this->owner,'sanctum')->patchJson('/api/workspaces/acme',['name'=>'Acme Studio'])
   ->assertOk()->assertJsonPath('data.name','Acme Studio')->assertJsonPath('data.slug','acme');
  $this->assertTrue(AuditLog::where('tenant_id',$this->tenant->id)->where('action','workspace.renamed')->exists());
 }
 public function test_department_duplicate_blocked_and_delete_clears_profile(): void {
  $dept = $this->actingAs($this->owner,'sanctum')->postJson('/api/workspaces/acme/departments',['name'=>'Engineering'])
   ->assertCreated()->json('data');
  $this->actingAs($this->owner,'sanctum')->postJson('/api/workspaces/acme/departments',['name'=>'Engineering'])
   ->assertUnprocessable();
  EmployeeProfile::where('user_id',$this->employee->id)->update(['department_id'=>$dept['id']]);
  $this->actingAs($this->owner,'sanctum')->patchJson("/api/workspaces/acme/departments/{$dept['id']}",['name'=>'Product'])
   ->assertOk()->assertJsonPath('data.name','Product');
  $this->actingAs($this->owner,'sanctum')->deleteJson("/api/workspaces/acme/departments/{$dept['id']}")->assertOk();
  $this->assertNull(EmployeeProfile::where('user_id',$this->employee->id)->value('department_id'));
 }
 public function test_leave_type_create_update_duplicate_and_cross_tenant(): void {
  $type = $this->actingAs($this->owner,'sanctum')->postJson('/api/workspaces/acme/leave-types',
   ['name'=>'Annual Leave','days_per_year'=>20])->assertCreated()->json('data');
  $this->actingAs($this->owner,'sanctum')->postJson('/api/workspaces/acme/leave-types',
   ['name'=>'Annual Leave','days_per_year'=>5])->assertUnprocessable();
  $this->actingAs($this->employee,'sanctum')->patchJson("/api/workspaces/acme/leave-types/{$type['id']}",
   ['name'=>'Annual','days_per_year'=>25])->assertForbidden();
  $this->actingAs($this->owner,'sanctum')->patchJson("/api/workspaces/acme/leave-types/{$type['id']}",
   ['name'=>'Annual','days_per_year'=>25])->assertOk()->assertJsonPath('data.days_per_year',25);
  $other = Tenant::create(['name'=>'Beta','slug'=>'beta','owner_id'=>$this->owner->id]);
  $foreign = LeaveType::create(['tenant_id'=>$other->id,'name'=>'Sick','days_per_year'=>10]);
  $this->actingAs($this->owner,'sanctum')->patchJson("/api/workspaces/acme/leave-types/{$foreign->id}",
   ['name'=>'Hacked','days_per_year'=>99])->assertNotFound();
 }
 public function test_profile_name_update(): void {
  $this->actingAs($this->employee,'sanctum')->patchJson('/api/me',['name'=>'New Name'])
   ->assertOk()->assertJsonPath('data.name','New Name');
  $this->assertSame('New Name',$this->employee->fresh()->name);
 }
}
