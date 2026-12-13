<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    public const STATUSES = ['Hadir', 'Terlambat', 'Sakit', 'Izin', 'Alpa'];

    /** Status yang dihitung "tidak hadir" (sama dengan features.py di Flask). */
    public const ABSEN = ['Sakit', 'Izin', 'Alpa'];

    protected $fillable = ['student_id', 'tanggal', 'status', 'jam_masuk', 'keterangan', 'recorded_by'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
