<?php
namespace App\Services;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantPlan;
use App\Models\PaymentTransaction;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class BillingService {
 public function checkout(Tenant $tenant, TenantPlan $plan): array {
  $def = $plan->definition();
  if ($def['price_cents'] <= 0) {
   throw ValidationException::withMessages(['plan' => ['This plan is free and needs no checkout.']]);
  }
  $tx = PaymentTransaction::create([
   'tenant_id'=>$tenant->id,'plan'=>$plan,'amount_cents'=>$def['price_cents'],'currency'=>$def['currency'],
   'status'=>PaymentStatus::Pending,'idempotency_key'=>(string) Str::uuid(),
  ]);
  $secret = config('services.stripe.secret');
  if (! $secret) {
   $tx->update(['provider_session_id'=>'demo_'.$tx->id.'_'.Str::random(12)]);
   return ['transaction_id'=>$tx->id,'checkout_url'=>url('/billing/demo/'.$tx->id),'demo'=>true];
  }
  $response = Http::withToken($secret)->asForm()
   ->withHeaders(['Idempotency-Key'=>$tx->idempotency_key])
   ->post('https://api.stripe.com/v1/checkout/sessions', [
    'mode'=>'payment',
    'success_url'=>url('/billing/success?session_id={CHECKOUT_SESSION_ID}'),
    'cancel_url'=>url('/billing/cancel'),
    'client_reference_id'=>(string) $tx->id,
    'metadata[transaction_id]'=>(string) $tx->id,
    'metadata[tenant_id]'=>(string) $tenant->id,
    'metadata[plan]'=>$plan->value,
    'line_items[0][quantity]'=>1,
    'line_items[0][price_data][currency]'=>$def['currency'],
    'line_items[0][price_data][unit_amount]'=>$def['price_cents'],
    'line_items[0][price_data][product_data][name]'=>'TeamDesk '.$def['name'].' plan (1 month)',
   ]);
  if ($response->failed()) {
   $tx->update(['status'=>PaymentStatus::Failed]);
   throw ValidationException::withMessages(['plan' => ['Payment provider could not start checkout. Please try again.']]);
  }
  $tx->update(['provider_session_id'=>$response->json('id')]);
  return ['transaction_id'=>$tx->id,'checkout_url'=>$response->json('url'),'demo'=>false];
 }
 public function verifySignature(string $payload, ?string $header, ?string $secret): bool {
  if (! $header || ! $secret) return false;
  $parts = [];
  foreach (explode(',', $header) as $part) {
   [$k,$v] = array_pad(explode('=', $part, 2), 2, '');
   $parts[trim($k)] = trim($v);
  }
  if (! isset($parts['t'], $parts['v1'])) return false;
  if (abs(time() - (int) $parts['t']) > 300) return false;
  $expected = hash_hmac('sha256', $parts['t'].'.'.$payload, $secret);
  return hash_equals($expected, $parts['v1']);
 }
 public function handleEvent(array $event): void {
  $type = $event['type'] ?? '';
  $object = $event['data']['object'] ?? [];
  if (in_array($type, ['checkout.session.completed','checkout.session.async_payment_succeeded'], true)) {
   if (($object['payment_status'] ?? null) !== 'paid') return;
   $this->markPaid($event['id'] ?? null, $object);
  }
  if ($type === 'charge.refunded') $this->markRefunded($event['id'] ?? null, $object);
 }
 private function markPaid(?string $eventId, array $session): void {
  DB::transaction(function () use ($eventId, $session) {
   $tx = PaymentTransaction::where('provider_session_id', $session['id'] ?? '')
    ->orWhere('id', $session['metadata']['transaction_id'] ?? 0)
    ->lockForUpdate()->first();
   if (! $tx || $tx->status === PaymentStatus::Paid) return;
   if ((int) ($session['amount_total'] ?? -1) !== $tx->amount_cents) return;
   if (strtolower((string) ($session['currency'] ?? '')) !== strtolower($tx->currency)) return;
   if ((int) ($session['metadata']['tenant_id'] ?? $tx->tenant_id) !== $tx->tenant_id) return;
   $tx->update(['status'=>PaymentStatus::Paid,'provider_event_id'=>$eventId]);
   $tenant = Tenant::lockForUpdate()->findOrFail($tx->tenant_id);
   $tenant->update(['plan'=>$tx->plan]);
   Subscription::create([
    'tenant_id'=>$tenant->id,'plan'=>$tx->plan,'status'=>SubscriptionStatus::Active,
    'current_period_end'=>now()->addMonth(),
   ]);
  });
 }
 private function markRefunded(?string $eventId, array $charge): void {
  $sessionId = $charge['metadata']['session_id'] ?? null;
  if (! $sessionId) return;
  DB::transaction(function () use ($eventId, $sessionId) {
   $tx = PaymentTransaction::where('provider_session_id', $sessionId)->lockForUpdate()->first();
   if (! $tx || $tx->status !== PaymentStatus::Paid) return;
   $tx->update(['status'=>PaymentStatus::Refunded,'provider_event_id'=>$eventId]);
   $tenant = Tenant::lockForUpdate()->findOrFail($tx->tenant_id);
   $tenant->update(['plan'=>TenantPlan::Free]);
   $tenant->subscription()?->update(['status'=>SubscriptionStatus::Cancelled]);
  });
 }
 public function demoPayload(PaymentTransaction $tx): array {
  return [
   'id'=>'evt_demo_'.$tx->id.'_'.Str::random(8),
   'type'=>'checkout.session.completed',
   'data'=>['object'=>[
    'id'=>$tx->provider_session_id,'payment_status'=>'paid',
    'amount_total'=>$tx->amount_cents,'currency'=>$tx->currency,
    'metadata'=>['transaction_id'=>(string) $tx->id,'tenant_id'=>(string) $tx->tenant_id,'plan'=>$tx->plan->value],
   ]],
  ];
 }
}
