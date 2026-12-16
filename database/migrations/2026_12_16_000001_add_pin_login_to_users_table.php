<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Login cepat kasir: kode kasir (ID) + PIN. Sengaja terpisah dari pin_hash,
     * yang dipakai supervisor untuk menyetujui void, supaya satu PIN tidak
     * punya dua arti.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('login_code', 8)->nullable()->unique()->after('username');
            $table->string('login_pin_hash')->nullable()->after('pin_hash');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['login_code', 'login_pin_hash']);
        });
    }
};
