<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Account fields aligned with GW-IRMS: unique lowercase username, organization links,
     * extensible string system_role, account_status, and forced first-login password change.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 40)->unique()->after('name');
            $table->string('profile_photo_path')->nullable()->after('email');
            $table->foreignId('area_id')->nullable()->after('profile_photo_path')->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->after('area_id')->constrained()->nullOnDelete();
            // String (not enum) so future compliance roles can be added without a schema migration.
            $table->string('system_role', 50)->default('dnd')->after('branch_id')->index();
            $table->string('department')->nullable()->after('system_role');
            $table->enum('account_status', ['active', 'inactive', 'suspended'])->default('active')->after('department');

            $table->boolean('must_change_password')->default(true)->after('password');
            $table->timestamp('password_changed_at')->nullable()->after('must_change_password');
            $table->timestamp('temporary_password_generated_at')->nullable()->after('password_changed_at');
            $table->boolean('imported_default_password')->default(false)->after('temporary_password_generated_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['area_id']);
            $table->dropForeign(['branch_id']);
            $table->dropIndex(['system_role']);
            $table->dropUnique(['username']);

            $table->dropColumn([
                'username',
                'profile_photo_path',
                'area_id',
                'branch_id',
                'system_role',
                'department',
                'account_status',
                'must_change_password',
                'password_changed_at',
                'temporary_password_generated_at',
                'imported_default_password',
            ]);
        });
    }
};
