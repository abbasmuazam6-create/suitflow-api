<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A stable "key" on a role marks the roles that were created from a template
 * (business_admin, warehouse, ...). The name is free text the business can
 * rename; the key is what the code relies on. Custom roles have no key.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roles = config('permission.table_names.roles');
        $team = config('permission.column_names.team_foreign_key');

        Schema::table($roles, function (Blueprint $table) use ($team) {
            $table->string('key', 64)->nullable()->after('name');
            $table->unique([$team, 'key'], 'roles_business_key_unique');
        });
    }

    public function down(): void
    {
        $roles = config('permission.table_names.roles');

        Schema::table($roles, function (Blueprint $table) {
            $table->dropUnique('roles_business_key_unique');
            $table->dropColumn('key');
        });
    }
};
