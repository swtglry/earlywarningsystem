<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Prediction extends Model
{
    protected $fillable = ['student_id', 'tanggal_ref', 'probabilitas', 'risiko', 'fitur', 'model_version'];

    protected $casts = [
        'probabilitas' => 'float',
        'fitur' => 'array',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
