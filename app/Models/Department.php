<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;
class Department extends Model {
 protected $fillable=['tenant_id','name','description'];
 public function profiles(): HasMany { return $this->hasMany(EmployeeProfile::class); }
}
