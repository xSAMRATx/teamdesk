<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Enums\TenantPlan; use App\Enums\TenantStatus;
use Illuminate\Database\Eloquent\Model;
class Tenant extends Model {
 protected $attributes=['plan'=>'free','status'=>'active'];
 protected $fillable=['name','slug','plan','status','owner_id'];
 protected function casts(): array { return ['plan'=>TenantPlan::class,'status'=>TenantStatus::class]; }
 public function owner(): BelongsTo { return $this->belongsTo(User::class,'owner_id'); }
 public function members(): BelongsToMany { return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps(); }
 public function departments(): HasMany { return $this->hasMany(Department::class); }
 public function subscription(): HasOne { return $this->hasOne(Subscription::class)->latestOfMany(); }
}
