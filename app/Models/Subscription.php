<?php
namespace App\Models;
use App\Enums\SubscriptionStatus; use App\Enums\TenantPlan; use Illuminate\Database\Eloquent\Model;
class Subscription extends Model {
 protected $fillable=['tenant_id','plan','status','current_period_end','provider_subscription_id'];
 protected function casts(): array { return ['plan'=>TenantPlan::class,'status'=>SubscriptionStatus::class,'current_period_end'=>'datetime']; }
 public function tenant(){ return $this->belongsTo(Tenant::class); }
}
