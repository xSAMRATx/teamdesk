<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Enums\MemberRole; use Illuminate\Database\Eloquent\Model;
class Invitation extends Model {
 protected $fillable=['tenant_id','email','role','token_hash','expires_at','accepted_at'];
 protected $hidden=['token_hash'];
 protected function casts(): array { return ['role'=>MemberRole::class,'expires_at'=>'datetime','accepted_at'=>'datetime']; }
 public function tenant(): BelongsTo { return $this->belongsTo(Tenant::class); }
}
