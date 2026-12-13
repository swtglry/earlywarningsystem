<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PredictionRun extends Model
{
    protected $fillable = [
        'tanggal_ref', 'status', 'jumlah_siswa', 'rendah', 'sedang', 'tinggi',
        'notifikasi', 'pesan', 'triggered_by', 'started_at', 'finished_at',
    ];
}
