<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('inventory_survey_items');
        Schema::dropIfExists('inventory_surveys');
        DB::table('asset_audit_logs')->whereIn('action', [
            'survey_pending', 'survey_found', 'survey_missing',
            'survey_followup_open', 'survey_followup_in_progress', 'survey_followup_resolved',
        ])->delete();
    }

    public function down(): void
    {
        Schema::create('inventory_surveys', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('inventory_survey_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_survey_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('pending');
            $table->text('note')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['inventory_survey_id', 'asset_id']);
            $table->index(['inventory_survey_id', 'status']);
            $table->string('resolution_status')->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
        });
    }
};
