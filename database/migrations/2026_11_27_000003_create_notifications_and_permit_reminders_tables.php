<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('permit_reminder_dispatches', function (Blueprint $table) {
            $table->id();
            $table->string('remindable_type', 100);
            $table->unsignedBigInteger('remindable_id');
            $table->string('reminder_window', 40);
            $table->date('expiry_date');
            $table->timestamp('dispatched_at');
            $table->timestamps();

            $table->unique(
                ['remindable_type', 'remindable_id', 'reminder_window', 'expiry_date'],
                'permit_reminders_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permit_reminder_dispatches');
        Schema::dropIfExists('notifications');
    }
};
