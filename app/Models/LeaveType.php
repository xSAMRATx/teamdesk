<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveType extends Model {
 protected $fillable=['tenant_id','name','days_per_year'];
 public function requests(){ return $this->hasMany(LeaveRequest::class); }
}
