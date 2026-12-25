<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
class Announcement extends Model {
 protected $fillable=['tenant_id','author_id','title','body','is_pinned'];
 protected function casts(): array { return ['is_pinned'=>'boolean']; }
 public function author(): BelongsTo { return $this->belongsTo(User::class,'author_id'); }
}
