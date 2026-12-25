<?php
namespace App\Enums;
enum MemberRole: string { case Owner='owner'; case Admin='admin'; case Manager='manager'; case Employee='employee'; public function canManage(): bool { return in_array($this,[self::Owner,self::Admin],true); } public function canApprove(): bool { return $this!==self::Employee; } }
