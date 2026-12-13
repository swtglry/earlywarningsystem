<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // peran: admin | guru_bk | wali_kelas
            $table->string('role', 20)->default('wali_kelas')->after('email');
            // hanya dipakai wali kelas (kelas yang diampu)
            $table->foreignId('class_id')->nullable()->after('role')->constrained('classes')->nullOnDelete();
            // untuk notifikasi Telegram ke staf (Langkah 6)
            $table->string('telegram_chat_id', 32)->nullable()->after('class_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('class_id');
            $table->dropColumn(['role', 'telegram_chat_id']);
        });
    }
};
