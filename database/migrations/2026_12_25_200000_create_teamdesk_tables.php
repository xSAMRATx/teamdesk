<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('tenants', function (Blueprint $table) {
   $table->id(); $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
   $table->string('name'); $table->string('slug')->unique();
   $table->string('plan')->default('free')->index(); $table->string('status')->default('active')->index();
   $table->timestamps();
  });
  Schema::create('tenant_user', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->foreignId('user_id')->constrained()->cascadeOnDelete();
   $table->string('role')->default('employee'); $table->timestamps();
   $table->unique(['tenant_id','user_id']);
  });
  Schema::create('invitations', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->string('email'); $table->string('role')->default('employee');
   $table->string('token_hash')->unique(); $table->timestamp('expires_at'); $table->timestamp('accepted_at')->nullable();
   $table->timestamps(); $table->index(['tenant_id','email']);
  });
  Schema::create('departments', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->string('name'); $table->string('description')->nullable(); $table->timestamps();
   $table->unique(['tenant_id','name']);
  });
  Schema::create('employee_profiles', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->foreignId('user_id')->constrained()->cascadeOnDelete();
   $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
   $table->string('job_title')->nullable(); $table->string('phone')->nullable(); $table->date('joined_at')->nullable();
   $table->timestamps(); $table->unique(['tenant_id','user_id']);
  });
  Schema::create('attendances', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->foreignId('user_id')->constrained()->cascadeOnDelete();
   $table->date('date'); $table->timestamp('check_in_at')->nullable(); $table->timestamp('check_out_at')->nullable();
   $table->string('note')->nullable(); $table->timestamps();
   $table->unique(['tenant_id','user_id','date']); $table->index(['tenant_id','date']);
  });
  Schema::create('leave_types', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->string('name'); $table->unsignedSmallInteger('days_per_year')->default(12); $table->timestamps();
   $table->unique(['tenant_id','name']);
  });
  Schema::create('leave_requests', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->foreignId('user_id')->constrained()->cascadeOnDelete();
   $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
   $table->date('start_date'); $table->date('end_date'); $table->string('reason')->nullable();
   $table->string('status')->default('pending')->index();
   $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
   $table->string('review_note')->nullable(); $table->timestamps();
   $table->index(['tenant_id','status']);
  });
  Schema::create('announcements', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
   $table->string('title'); $table->text('body'); $table->boolean('is_pinned')->default(false);
   $table->timestamps(); $table->index(['tenant_id','is_pinned']);
  });
  Schema::create('subscriptions', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->string('plan'); $table->string('status')->default('active');
   $table->timestamp('current_period_end')->nullable(); $table->string('provider_subscription_id')->nullable();
   $table->timestamps();
  });
  Schema::create('payment_transactions', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
   $table->string('plan'); $table->unsignedInteger('amount_cents'); $table->string('currency',3);
   $table->string('status')->default('pending')->index();
   $table->string('provider_session_id')->nullable()->unique();
   $table->string('provider_event_id')->nullable()->unique();
   $table->string('idempotency_key')->unique(); $table->timestamps();
  });
  Schema::create('audit_logs', function (Blueprint $table) {
   $table->id(); $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
   $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
   $table->string('action'); $table->json('meta')->nullable(); $table->timestamps();
   $table->index(['tenant_id','created_at']);
  });
 }
 public function down(): void {
  foreach (['audit_logs','payment_transactions','subscriptions','announcements','leave_requests','leave_types','attendances','employee_profiles','departments','invitations','tenant_user','tenants'] as $t) Schema::dropIfExists($t);
 }
};
