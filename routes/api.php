<?php
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\HrController;
use App\Http\Controllers\Api\SuperAdminController;
use App\Http\Controllers\Api\TenantController;
use Illuminate\Support\Facades\Route;

// Auth
Route::post('/register', [AuthController::class,'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class,'login'])->middleware('throttle:20,1');

// Billing webhook (verified signature only)
Route::post('/stripe/webhook', [BillingController::class,'webhook']);

Route::middleware('auth:sanctum')->group(function () {
 Route::get('/me', [AuthController::class,'me']);
 Route::patch('/me', [AuthController::class,'updateProfile']);
 Route::post('/logout', [AuthController::class,'logout']);

 // Workspaces
 Route::get('/workspaces', [TenantController::class,'index']);
 Route::post('/workspaces', [TenantController::class,'store']);
 Route::post('/invites/{token}/accept', [TenantController::class,'acceptInvite'])->middleware('throttle:20,1');
 Route::get('/workspaces/{tenant:slug}', [TenantController::class,'show']);
 Route::patch('/workspaces/{tenant:slug}', [TenantController::class,'update']);
 Route::get('/workspaces/{tenant:slug}/members', [TenantController::class,'members']);
 Route::post('/workspaces/{tenant:slug}/invites', [TenantController::class,'invite']);
 Route::patch('/workspaces/{tenant:slug}/members/{member}/role', [TenantController::class,'updateMemberRole']);
 Route::delete('/workspaces/{tenant:slug}/members/{member}', [TenantController::class,'removeMember']);

 // HR module
 Route::get('/workspaces/{tenant:slug}/dashboard', [HrController::class,'dashboard']);
 Route::get('/workspaces/{tenant:slug}/departments', [HrController::class,'departments']);
 Route::post('/workspaces/{tenant:slug}/departments', [HrController::class,'storeDepartment']);
 Route::patch('/workspaces/{tenant:slug}/departments/{department}', [HrController::class,'updateDepartment']);
 Route::delete('/workspaces/{tenant:slug}/departments/{department}', [HrController::class,'deleteDepartment']);
 Route::patch('/workspaces/{tenant:slug}/employees/{member}', [HrController::class,'updateEmployee']);
 Route::post('/workspaces/{tenant:slug}/attendance/check-in', [HrController::class,'checkIn']);
 Route::post('/workspaces/{tenant:slug}/attendance/check-out', [HrController::class,'checkOut']);
 Route::get('/workspaces/{tenant:slug}/attendance', [HrController::class,'attendance']);
 Route::get('/workspaces/{tenant:slug}/leave-types', [HrController::class,'leaveTypes']);
 Route::post('/workspaces/{tenant:slug}/leave-types', [HrController::class,'storeLeaveType']);
 Route::patch('/workspaces/{tenant:slug}/leave-types/{leaveType}', [HrController::class,'updateLeaveType']);
 Route::get('/workspaces/{tenant:slug}/leaves', [HrController::class,'leaves']);
 Route::post('/workspaces/{tenant:slug}/leaves', [HrController::class,'applyLeave']);
 Route::patch('/workspaces/{tenant:slug}/leaves/{leave}/review', [HrController::class,'reviewLeave']);
 Route::post('/workspaces/{tenant:slug}/leaves/{leave}/cancel', [HrController::class,'cancelLeave']);
 Route::get('/workspaces/{tenant:slug}/announcements', [HrController::class,'announcements']);
 Route::post('/workspaces/{tenant:slug}/announcements', [HrController::class,'storeAnnouncement']);
 Route::delete('/workspaces/{tenant:slug}/announcements/{announcement}', [HrController::class,'deleteAnnouncement']);
 Route::get('/workspaces/{tenant:slug}/audit-logs', [HrController::class,'auditLogs']);

 // Billing
 Route::get('/workspaces/{tenant:slug}/billing', [BillingController::class,'plan']);
 Route::post('/workspaces/{tenant:slug}/billing/checkout', [BillingController::class,'checkout']);
 Route::post('/billing/demo/{transaction}/confirm', [BillingController::class,'demoConfirm']);

 // Super admin
 Route::middleware('super-admin')->prefix('super-admin')->group(function () {
  Route::get('/dashboard', [SuperAdminController::class,'dashboard']);
  Route::patch('/workspaces/{tenant}', [SuperAdminController::class,'updateTenant']);
 });
});
