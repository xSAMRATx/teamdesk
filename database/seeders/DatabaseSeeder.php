<?php
namespace Database\Seeders;
use App\Enums\LeaveStatus;
use App\Enums\MemberRole;
use App\Enums\TenantPlan;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder {
 public function run(): void {
  $super = User::updateOrCreate(['email'=>'super@teamdesk.test'],['name'=>'Platform Admin','password'=>'password']);
  $super->forceFill(['is_super_admin'=>true])->save();
  $companies = [
   ['name'=>'Acme Studio','slug'=>'acme-studio','plan'=>TenantPlan::Pro,'prefix'=>'acme'],
   ['name'=>'Beta Labs','slug'=>'beta-labs','plan'=>TenantPlan::Free,'prefix'=>'beta'],
  ];
  foreach ($companies as $company) {
   $owner = User::updateOrCreate(['email'=>'owner@'.$company['prefix'].'.test'],['name'=>$company['name'].' Owner','password'=>'password']);
   $tenant = Tenant::updateOrCreate(['slug'=>$company['slug']],['name'=>$company['name'],'owner_id'=>$owner->id,'plan'=>$company['plan']]);
   $dept = Department::updateOrCreate(['tenant_id'=>$tenant->id,'name'=>'Engineering'],['description'=>'Product engineering team']);
   Department::updateOrCreate(['tenant_id'=>$tenant->id,'name'=>'People'],['description'=>'HR and operations']);
   $people = [
    [$owner,MemberRole::Owner,'Founder'],
    [User::updateOrCreate(['email'=>'admin@'.$company['prefix'].'.test'],['name'=>$company['name'].' Admin','password'=>'password']),MemberRole::Admin,'HR Manager'],
    [User::updateOrCreate(['email'=>'manager@'.$company['prefix'].'.test'],['name'=>$company['name'].' Manager','password'=>'password']),MemberRole::Manager,'Engineering Manager'],
    [User::updateOrCreate(['email'=>'employee@'.$company['prefix'].'.test'],['name'=>$company['name'].' Employee','password'=>'password']),MemberRole::Employee,'Software Engineer'],
   ];
   foreach ($people as [$user,$role,$title]) {
    $tenant->members()->syncWithoutDetaching([$user->id=>['role'=>$role->value]]);
    EmployeeProfile::updateOrCreate(['tenant_id'=>$tenant->id,'user_id'=>$user->id],
     ['department_id'=>$dept->id,'job_title'=>$title,'joined_at'=>now()->subMonths(6)->toDateString()]);
    Attendance::updateOrCreate(
     ['tenant_id'=>$tenant->id,'user_id'=>$user->id,'date'=>now()->toDateString()],
     ['check_in_at'=>now()->setTime(9,5)]
    );
   }
   $types = [];
   foreach ([['Annual Leave',20],['Sick Leave',10],['Casual Leave',7]] as [$name,$days]) {
    $types[$name] = LeaveType::updateOrCreate(['tenant_id'=>$tenant->id,'name'=>$name],['days_per_year'=>$days]);
   }
   LeaveRequest::updateOrCreate(
    ['tenant_id'=>$tenant->id,'user_id'=>$people[3][0]->id,'leave_type_id'=>$types['Annual Leave']->id,'start_date'=>now()->addDays(7)->toDateString()],
    ['end_date'=>now()->addDays(9)->toDateString(),'reason'=>'Family trip','status'=>LeaveStatus::Pending]
   );
   Announcement::updateOrCreate(
    ['tenant_id'=>$tenant->id,'title'=>'Welcome to '.$company['name']],
    ['author_id'=>$owner->id,'body'=>'TeamDesk demo workspace. Attendance, leave and announcements live here.','is_pinned'=>true]
   );
  }
 }
}
