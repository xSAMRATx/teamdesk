<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Enums\LeaveStatus; use Illuminate\Database\Eloquent\Model;
class LeaveRequest extends Model {
 protected $fillable=['tenant_id','user_id','leave_type_id','start_date','end_date','reason','status','reviewed_by','review_note'];
 protected function casts(): array { return ['start_date'=>'date:Y-m-d','end_date'=>'date:Y-m-d','status'=>LeaveStatus::class]; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function type(): BelongsTo { return $this->belongsTo(LeaveType::class,'leave_type_id'); }
 public function reviewer(): BelongsTo { return $this->belongsTo(User::class,'reviewed_by'); }
 public function days(): int { return $this->start_date->diffInDays($this->end_date)+1; }
}
