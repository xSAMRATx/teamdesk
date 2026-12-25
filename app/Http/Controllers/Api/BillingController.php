<?php
namespace App\Http\Controllers\Api;
use App\Enums\MemberRole;
use App\Enums\PaymentStatus;
use App\Enums\TenantPlan;
use App\Models\PaymentTransaction;
use App\Models\Tenant;
use App\Services\AuditService;
use App\Services\BillingService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
class BillingController extends ApiController {
 public function __construct(private TenantContext $ctx, private BillingService $billing, private AuditService $audit) {}
 public function plan(Request $request, Tenant $tenant): JsonResponse {
  $role = $this->ctx->role($request->user(), $tenant);
  return $this->ok([
   'workspace'=>$this->tenantData($tenant->loadCount('members'), $role->value),
   'plans'=>collect(config('plans'))->map(fn ($p,$key) => ['key'=>$key]+$p)->values(),
   'subscription'=>$role->canManage() ? $tenant->subscription : null,
   'transactions'=>$role->canManage()
    ? PaymentTransaction::where('tenant_id',$tenant->id)->latest()->limit(10)->get() : [],
  ]);
 }
 public function checkout(Request $request, Tenant $tenant): JsonResponse {
  $role = $this->ctx->role($request->user(), $tenant);
  abort_unless($role === MemberRole::Owner, 403, 'Only the workspace owner can change the plan.');
  $data = $request->validate(['plan'=>['required',Rule::enum(TenantPlan::class)]]);
  $result = $this->billing->checkout($tenant, TenantPlan::from($data['plan']));
  $this->audit->log($tenant->id,$request->user()->id,'billing.checkout_started',['plan'=>$data['plan']]);
  return $this->ok($result,'Checkout ready.');
 }
 public function webhook(Request $request): Response {
  $payload = $request->getContent();
  $secret = config('services.stripe.webhook_secret');
  if (! $this->billing->verifySignature($payload, $request->header('Stripe-Signature'), $secret)) {
   return response('Invalid signature.', 400);
  }
  $event = json_decode($payload, true);
  if (! is_array($event)) return response('Invalid payload.', 400);
  $this->billing->handleEvent($event);
  return response('OK', 200);
 }
 public function demoConfirm(Request $request, PaymentTransaction $transaction): JsonResponse {
  abort_unless(config('app.env') !== 'production' || config('services.stripe.demo'), 404);
  abort_unless(str_starts_with((string) $transaction->provider_session_id, 'demo_')
   && $transaction->status === PaymentStatus::Pending, 404);
  $role = $this->ctx->role($request->user(), $transaction->tenant);
  abort_unless($role === MemberRole::Owner, 403, 'Only the workspace owner can confirm demo payment.');
  $event = $this->billing->demoPayload($transaction);
  $payload = json_encode($event);
  $secret = config('services.stripe.webhook_secret') ?: 'whsec_demo_local';
  $timestamp = time();
  $signature = 't='.$timestamp.',v1='.hash_hmac('sha256',$timestamp.'.'.$payload,$secret);
  if (! $this->billing->verifySignature($payload,$signature,$secret)) abort(400,'Invalid demo signature.');
  $this->billing->handleEvent($event);
  return $this->ok(['plan'=>$transaction->tenant->fresh()->plan->value],'Demo payment confirmed by webhook handler.');
 }
}
