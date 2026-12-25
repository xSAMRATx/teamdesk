<?php

use App\Enums\SubscriptionStatus;
use App\Enums\TenantPlan;
use App\Models\Subscription;
use App\Services\AuditService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('teamdesk:expire-subscriptions', function (): void {
    $expired = Subscription::with('tenant')
        ->where('status', SubscriptionStatus::Active)
        ->whereNotNull('current_period_end')
        ->where('current_period_end', '<', now())
        ->get()
        ->filter(fn (Subscription $s) => $s->tenant->subscription?->id === $s->id);

    foreach ($expired as $subscription) {
        DB::transaction(function () use ($subscription): void {
            $tenant = $subscription->tenant()->lockForUpdate()->first();
            $subscription->update(['status' => SubscriptionStatus::Cancelled]);
            if ($tenant->plan === $subscription->plan) {
                $tenant->update(['plan' => TenantPlan::Free]);
            }
        });
        app(AuditService::class)->log($subscription->tenant_id, null, 'billing.subscription_expired');
    }

    $this->info('Expired subscriptions downgraded: '.$expired->count());
})->purpose('Downgrade workspaces whose paid period has ended');

Schedule::command('teamdesk:expire-subscriptions')->daily();
