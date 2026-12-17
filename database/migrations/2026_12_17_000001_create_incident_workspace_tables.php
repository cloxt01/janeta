<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table): void {
            $table->string('workflow_status', 24)->default('open')->after('resolved_at');
            $table->string('mark', 32)->nullable()->after('workflow_status');
            $table->foreignId('assigned_to')->nullable()->after('mark')->constrained('users')->nullOnDelete();
            $table->text('root_cause')->nullable()->after('assigned_to');
            $table->text('resolution_notes')->nullable()->after('root_cause');
            $table->timestamp('reviewed_at')->nullable()->after('resolution_notes');
            $table->foreignId('reviewed_by')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
            $table->index(['workflow_status', 'mark']);
        });

        Schema::create('incident_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamp('edited_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['incident_id', 'created_at']);
        });

        Schema::create('incident_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 48);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->index(['incident_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_activity_logs');
        Schema::dropIfExists('incident_comments');

        Schema::table('incidents', function (Blueprint $table): void {
            $table->dropForeign(['assigned_to']);
            $table->dropForeign(['reviewed_by']);
            $table->dropIndex(['workflow_status', 'mark']);
            $table->dropColumn([
                'workflow_status', 'mark', 'assigned_to', 'root_cause',
                'resolution_notes', 'reviewed_at', 'reviewed_by',
            ]);
        });
    }
};
