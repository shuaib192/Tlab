<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Only set once the owner has typed in a code sent to that number.
            $table->string('verified_phone', 20)->nullable()->unique()->after('phone');
            // True after a reset by SMS, which the Edfrica account server does not know about.
            $table->boolean('password_is_local')->default(false)->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['verified_phone']);
            $table->dropColumn(['verified_phone', 'password_is_local']);
        });
    }
};
