<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prediction_runs', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal_ref')->nullable();
            $table->string('status', 12);                      // berjalan | selesai | gagal
            $table->unsignedInteger('jumlah_siswa')->default(0);
            $table->unsignedInteger('rendah')->default(0);
            $table->unsignedInteger('sedang')->default(0);
            $table->unsignedInteger('tinggi')->default(0);
            $table->string('notifikasi', 255)->nullable();
            $table->text('pesan')->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prediction_runs');
    }
};
