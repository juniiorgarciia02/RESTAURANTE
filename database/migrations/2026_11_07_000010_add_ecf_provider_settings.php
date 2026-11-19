<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('ecf_provider', 20)->default('sandbox')->after('ecf_enabled');   // sandbox | http
            $table->string('ecf_environment', 10)->default('test')->after('ecf_provider');  // test | cert | prod
            $table->string('ecf_api_url')->nullable()->after('ecf_environment');
            $table->text('ecf_api_key')->nullable()->after('ecf_api_url');                  // cifrado
        });

        foreach (['sales', 'credit_notes'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedSmallInteger('ecf_attempts')->default(0)->after('ecf_response');
                $t->timestamp('ecf_last_attempt_at')->nullable()->after('ecf_attempts');
                $t->index('ecf_status');
            });
        }
    }

    public function down(): void
    {
        foreach (['sales', 'credit_notes'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropIndex(['ecf_status']);
                $t->dropColumn(['ecf_attempts', 'ecf_last_attempt_at']);
            });
        }

        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['ecf_provider', 'ecf_environment', 'ecf_api_url', 'ecf_api_key']);
        });
    }
};
