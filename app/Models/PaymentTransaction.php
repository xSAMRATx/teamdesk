<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Enums\PaymentStatus; use App\Enums\TenantPlan; use Illuminate\Database\Eloquent\Model;
class PaymentTransaction extends Model {
 protected $fillable=['tenant_id','plan','amount_cents','currency','status','provider_session_id','provider_event_id','idempotency_key'];
 protected function casts(): array { return ['plan'=>TenantPlan::class,'status'=>PaymentStatus::class]; }
 public function tenant(): BelongsTo { return $this->belongsTo(Tenant::class); }
}
