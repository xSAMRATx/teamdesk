<?php
namespace App\Models;
use App\Enums\TenantPlan; use App\Enums\TenantStatus;
use Illuminate\Database\Eloquent\Model;
class Tenant extends Model {
 protected $attributes=['plan'=>'free','status'=>'active'];
 protected $fillable=['name','slug','plan','status','owner_id'];
 protected function casts(): array { return ['plan'=>TenantPlan::class,'status'=>TenantStatus::class]; }
 public function owner(){ return $this->belongsTo(User::class,'owner_id'); }
 public function members(){ return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps(); }
 public function departments(){ return $this->hasMany(Department::class); }
 public function announcements(){ return $this->hasMany(Announcement::class); }
 public function subscription(){ return $this->hasOne(Subscription::class)->latestOfMany(); }
}
