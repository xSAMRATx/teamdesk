<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
class EmployeeProfile extends Model {
 protected $fillable=['tenant_id','user_id','department_id','job_title','phone','joined_at'];
 protected function casts(): array { return ['joined_at'=>'date:Y-m-d']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function department(): BelongsTo { return $this->belongsTo(Department::class); }
}
