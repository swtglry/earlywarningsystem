<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('tanggal_ref');                       // tanggal observasi (hari sekolah terakhir)
            $table->decimal('probabilitas', 6, 4);             // 0.0000 - 1.0000
            $table->string('risiko', 10);                      // Rendah | Sedang | Tinggi
            $table->json('fitur')->nullable();                 // 15 fitur saat prediksi (penjelasan)
            $table->string('model_version', 20)->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'tanggal_ref']);
            $table->index(['tanggal_ref', 'risiko']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('predictions');
    }
};
