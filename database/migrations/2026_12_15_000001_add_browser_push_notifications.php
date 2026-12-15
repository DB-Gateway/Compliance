<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('desktop_notifications')->nullable();
        });

        Schema::create('browser_push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('endpoint_hash', 64)->unique();
            $table->text('subscription');
            $table->timestamps();
        });

        Schema::create('browser_push_deliveries', function (Blueprint $table) {
            $table->foreignId('subscription_id')->constrained('browser_push_subscriptions')->cascadeOnDelete();
            $table->foreignUuid('notification_id')->constrained('notifications')->cascadeOnDelete();
            $table->timestamp('notification_created_at');
            $table->primary(['subscription_id', 'notification_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('browser_push_deliveries');
        Schema::dropIfExists('browser_push_subscriptions');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('desktop_notifications');
        });
    }
};
