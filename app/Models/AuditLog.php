<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
class AuditLog extends Model {
 protected $fillable=['tenant_id','user_id','action','meta'];
 protected function casts(): array { return ['meta'=>'array']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
