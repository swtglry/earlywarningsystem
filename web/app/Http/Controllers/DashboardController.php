<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Prediction;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $studentIds = Student::query();
        $classQuery = SchoolClass::query();

        if ($user->role === 'wali_kelas') {
            $studentIds->where('class_id', $user->class_id ?? 0);
            $classQuery->where('id', $user->class_id ?? 0);
        }

        $attendance = Attendance::query()->whereIn('student_id', (clone $studentIds)->select('id'));
        $latest = (clone $attendance)->max('tanggal');

        $recap = array_fill_keys(Attendance::STATUSES, 0);
        if ($latest) {
            $rows = (clone $attendance)->where('tanggal', $latest)
                ->select('status', DB::raw('count(*) as total'))
                ->groupBy('status')->pluck('total', 'status');
            foreach ($rows as $status => $total) {
                $recap[$status] = (int) $total;
            }
        }

        // ringkasan risiko pada tanggal prediksi terbaru
        $riskDate = Prediction::max('tanggal_ref');
        $risk = ['tanggal' => $riskDate, 'counts' => array_fill_keys(['Rendah', 'Sedang', 'Tinggi'], 0)];
        if ($riskDate) {
            $rows = Prediction::where('tanggal_ref', $riskDate)
                ->whereIn('student_id', (clone $studentIds)->select('id'))
                ->select('risiko', DB::raw('count(*) as total'))->groupBy('risiko')->pluck('total', 'risiko');
            foreach ($rows as $level => $total) {
                $risk['counts'][$level] = (int) $total;
            }
        }

        return Inertia::render('Dashboard', [
            'stats' => [
                'siswa' => (clone $studentIds)->count(),
                'kelas' => $classQuery->count(),
                'catatan' => (clone $attendance)->count(),
            ],
            'latest_date' => $latest,
            'recap' => $recap,
            'risk' => $risk,
            'unread' => $user->unreadNotifications()->count(),
            'role' => $user->role,
        ]);
    }
}
