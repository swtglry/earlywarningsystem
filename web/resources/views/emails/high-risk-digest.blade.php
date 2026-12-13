<!DOCTYPE html>
<html lang="id">

<body style="font-family: Arial, sans-serif; color: #1f2937;">
    @php($peran = $data['peran'] ?? 'guru_bk')
    @php($tren = $data['tren'] ?? null)

    <h2 style="margin-bottom: 4px;">EWS Kehadiran SMK Negeri 6 Manado</h2>
    <p>Yth. {{ $penerima }},</p>

    @if ($peran === 'wali_kelas')
    <p>
        Berdasarkan data kehadiran sampai <strong>{{ $data['tanggal_ref'] }}</strong>,
        terdapat <strong>{{ $data['jumlah'] }}</strong> siswa di <strong>kelas Anda</strong> dengan
        <strong style="color:#b91c1c;">risiko TINGGI</strong> tidak hadir pada 5 hari sekolah ke depan.
        Mohon segera menghubungi orang tua/wali siswa yang bersangkutan.
    </p>
    @else
    <p>
        Ringkasan mingguan peringatan dini kehadiran per <strong>{{ $data['tanggal_ref'] }}</strong>:
        terdapat <strong>{{ $data['jumlah'] }}</strong> siswa (lintas kelas) dengan
        <strong style="color:#b91c1c;">risiko TINGGI</strong> tidak hadir pada 5 hari sekolah ke depan
        @if ($tren)
        ({{ $tren['arah'] === 'naik' ? 'naik' : ($tren['arah'] === 'turun' ? 'turun' : 'sama') }}
        @if ($tren['arah'] !== 'tetap')
        {{ abs($tren['selisih']) }} dari minggu lalu
        @else
        dengan minggu lalu
        @endif
        )
        @endif
        . Mohon dikoordinasikan dengan wali kelas terkait untuk tindak lanjut konseling.
    </p>

    @if (! empty($data['per_kelas']))
    <p style="margin-bottom:4px;"><strong>Sebaran per kelas:</strong></p>
    <ul style="margin-top:0;">
        @foreach ($data['per_kelas'] as $k)
        <li>{{ $k['kelas'] }}: {{ $k['jumlah'] }} siswa</li>
        @endforeach
    </ul>
    @endif
    @endif

    <table cellpadding="6" cellspacing="0" border="1" style="border-collapse: collapse; border-color: #d1d5db; width: 100%;">
        <thead style="background: #f3f4f6;">
            <tr>
                <th>No</th>
                <th>Nama</th>
                <th>Kelas</th>
                <th>Probabilitas</th>
                @if ($peran === 'wali_kelas')<th>Alasan utama</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($data['siswa'] as $i => $s)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $s['nama'] }}</td>
                <td>{{ $s['kelas'] }}</td>
                <td>{{ $s['probabilitas'] }}%</td>
                @if ($peran === 'wali_kelas')
                <td style="font-size: 12px;">
                    @if (! empty($s['alasan']))
                    @foreach ($s['alasan'] as $a)
                    {{ $a }}<br>
                    @endforeach
                    @else
                    &mdash;
                    @endif
                </td>
                @endif
            </tr>
            @endforeach
        </tbody>
    </table>

    @if ($data['lainnya'] > 0)
    <p>... dan {{ $data['lainnya'] }} siswa lainnya (lihat sistem).</p>
    @endif

    @if ($peran === 'wali_kelas')
    <p>Mohon lakukan tindak lanjut berupa komunikasi langsung dengan orang tua/wali siswa.</p>
    @else
    <p>Mohon dikoordinasikan dengan wali kelas terkait untuk tindak lanjut konseling.</p>
    @endif
    <p style="color: #6b7280; font-size: 12px;">Pesan otomatis dari Sistem Peringatan Dini Kehadiran. Penjelasan "alasan utama" bersifat deskriptif (posisi dibanding siswa lain), bukan sebab-akibat tunggal.</p>
</body>

</html>