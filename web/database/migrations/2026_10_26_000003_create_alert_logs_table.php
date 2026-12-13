<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('tanggal_ref');
            $table->string('channel', 12);                     // database | email | telegram
            $table->string('status', 12);                      // terkirim | gagal | dilewati
            $table->unsignedInteger('jumlah_siswa')->default(0);
            $table->text('pesan')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'tanggal_ref', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_logs');
    }
};
