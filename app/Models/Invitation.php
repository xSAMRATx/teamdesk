<?php
namespace App\Models;
use App\Enums\MemberRole; use Illuminate\Database\Eloquent\Model;
class Invitation extends Model {
 protected $fillable=['tenant_id','email','role','token_hash','expires_at','accepted_at'];
 protected $hidden=['token_hash'];
 protected function casts(): array { return ['role'=>MemberRole::class,'expires_at'=>'datetime','accepted_at'=>'datetime']; }
 public function tenant(){ return $this->belongsTo(Tenant::class); }
}
