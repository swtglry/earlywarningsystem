<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertLog extends Model
{
    protected $fillable = ['user_id', 'tanggal_ref', 'channel', 'status', 'jumlah_siswa', 'pesan'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
