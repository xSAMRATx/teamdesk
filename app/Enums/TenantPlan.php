<?php
namespace App\Enums;
enum TenantPlan: string { case Free='free'; case Pro='pro'; public function definition(): array { return config('plans.'.$this->value); } public function memberLimit(): int { return $this->definition()['member_limit']; } }
