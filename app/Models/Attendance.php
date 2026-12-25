<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
class Attendance extends Model {
 protected $fillable=['tenant_id','user_id','date','check_in_at','check_out_at'];
 protected function casts(): array { return ['date'=>'date:Y-m-d','check_in_at'=>'datetime','check_out_at'=>'datetime']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
