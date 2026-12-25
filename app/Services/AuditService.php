<?php
namespace App\Services;
use App\Models\AuditLog;
class AuditService {
 public function log(?int $tenantId, ?int $userId, string $action, array $meta = []): void {
  AuditLog::create(['tenant_id'=>$tenantId,'user_id'=>$userId,'action'=>$action,'meta'=>$meta ?: null]);
 }
}
