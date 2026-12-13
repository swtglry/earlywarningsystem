"""
features.py  -  SATU-SATUNYA tempat fitur dihitung.
Dipakai oleh: notebook Colab (training) DAN Flask API (inferensi).

Masukan : DataFrame kehadiran dengan kolom  student_id, tanggal, status
          status in {Hadir, Terlambat, Sakit, Izin, Alpa}
Keluaran: satu baris per (siswa, tanggal_ref) berisi 15 fitur (+ label bila diminta)

Aturan emas: fitur pada tanggal_ref HANYA memakai data dengan tanggal <= tanggal_ref.
"""
import numpy as np
import pandas as pd

ABSEN = ["Sakit", "Izin", "Alpa"]          # definisi "tidak hadir"
HORIZON = 5                                 # 5 hari sekolah berikutnya (= 7 hari kalender)
MIN_ABSEN_LABEL = 2                         # label=1 bila absen >= 2 hari pada horizon
MIN_HISTORY_DAYS = 20                       # butuh +-4 minggu riwayat

FEATURES = [
    # temporal (3)
    "bulan", "minggu_ke_semester", "minggu_ke_bulan",
    # frekuensi (6)
    "absen_7h", "absen_14h", "absen_30h", "terlambat_30h", "alpa_30h", "persen_hadir_semester",
    # pola perilaku (6)
    "streak_absen_kini", "streak_terpanjang_30h", "rasio_absen_senin_jumat",
    "hari_sejak_absen_terakhir", "tren_absen", "skor_konsistensi_mingguan",
]
assert len(FEATURES) == 15


def _window_sum(cum, idx_end, idx_start):
    """Jumlah pada indeks [idx_start, idx_end] memakai cumsum (kolom pertama = 0)."""
    return cum[:, idx_end + 1] - cum[:, idx_start]


def _semester_start_index(dates):
    """Indeks hari sekolah pertama pada tiap semester (Jul-Des = ganjil, Jan-Jun = genap)."""
    key = np.array([(d.year if d.month >= 7 else d.year - 1, 1 if d.month >= 7 else 2) for d in dates], dtype=object)
    first = {}
    for i, k in enumerate(key):
        first.setdefault(tuple(k), i)
    return np.array([first[tuple(k)] for k in key])


def reference_indices(dates, min_history=MIN_HISTORY_DAYS, with_label=True):
    """Hari sekolah terakhir tiap minggu ISO sebagai titik observasi."""
    iso = [d.isocalendar()[:2] for d in dates]
    idx = [i for i in range(len(dates)) if i == len(dates) - 1 or iso[i] != iso[i + 1]]
    idx = [i for i in idx if i >= min_history]
    if with_label:
        idx = [i for i in idx if i + HORIZON < len(dates)]
    return idx


def compute_features(att, ref_dates=None, with_label=True, student_ids=None):
    """
    att        : DataFrame (student_id, tanggal, status)
    ref_dates  : daftar tanggal observasi (harus ada di kalender hari sekolah). None = akhir tiap minggu.
    with_label : True untuk training/evaluasi, False untuk inferensi (minggu depan belum ada).
    """
    att = att.copy()
    att["tanggal"] = pd.to_datetime(att["tanggal"])
    dates = sorted(att["tanggal"].dt.date.unique())
    date_arr = np.array(dates, dtype="datetime64[D]")
    D = len(dates)

    piv = att.assign(d=att["tanggal"].dt.date).pivot(index="student_id", columns="d", values="status")
    piv = piv.reindex(columns=dates)
    if student_ids is not None:
        piv = piv.reindex(student_ids)
    sids = piv.index.values
    N = len(sids)

    S = piv.values
    A = np.isin(S, ABSEN).astype(np.int16)                 # tidak hadir
    P = (S == "Alpa").astype(np.int16)
    L = (S == "Terlambat").astype(np.int16)
    Hd = (~np.isin(S, ABSEN)).astype(np.int16)             # hadir (termasuk terlambat)
    dow = np.array([d.weekday() for d in dates])
    mf = np.isin(dow, [0, 4]).astype(np.int16)             # Senin/Jumat

    zero = np.zeros((N, 1), dtype=np.int32)
    cA, cP, cL, cH = [np.hstack([zero, np.cumsum(x, axis=1)]) for x in (A, P, L, Hd)]
    cAmf = np.hstack([zero, np.cumsum(A * mf, axis=1)])

    # streak absen berjalan
    streak = np.zeros((N, D), dtype=np.int16)
    for t in range(D):
        streak[:, t] = (streak[:, t - 1] + 1) * A[:, t] if t > 0 else A[:, t]
    # indeks absen terakhir
    last_abs = np.full((N, D), -1, dtype=np.int32)
    for t in range(D):
        last_abs[:, t] = np.where(A[:, t] == 1, t, last_abs[:, t - 1] if t > 0 else -1)

    sem_start = _semester_start_index(dates)

    if ref_dates is None:
        ref_idx = reference_indices(dates, with_label=with_label)
    else:
        pos = {d: i for i, d in enumerate(dates)}
        ref_idx = [pos[pd.Timestamp(r).date()] for r in ref_dates]

    def start_idx(i, days):                                # indeks pertama dengan tanggal > ref - days
        lim = date_arr[i] - np.timedelta64(days, "D")
        return int(np.searchsorted(date_arr, lim, side="right"))

    rows = []
    for i in ref_idx:
        d = dates[i]
        s7, s14, s28, s30, s60 = (start_idx(i, k) for k in (7, 14, 28, 30, 60))
        a7 = _window_sum(cA, i, s7)
        a14 = _window_sum(cA, i, s14)
        a30 = _window_sum(cA, i, s30)
        a_prev14 = _window_sum(cA, s14 - 1, s28) if s14 > s28 else np.zeros(N)
        late30 = _window_sum(cL, i, s30)
        alpa30 = _window_sum(cP, i, s30)

        ss = sem_start[i]
        n_sem = i - ss + 1
        pct_hadir = _window_sum(cH, i, ss) / n_sem

        # streak terpanjang dalam 30 hari (dipotong batas jendela)
        seg = streak[:, s30:i + 1].astype(np.int32)
        cap = np.arange(1, seg.shape[1] + 1)
        longest = np.minimum(seg, cap).max(axis=1)

        a60 = _window_sum(cA, i, s60)
        mf60 = _window_sum(cAmf, i, s60)
        rasio_mf = np.where(a60 > 0, mf60 / np.maximum(a60, 1), 0.0)

        la = last_abs[:, i]
        days_since = np.where(
            la >= 0,
            (date_arr[i] - date_arr[np.maximum(la, 0)]).astype(int),
            60,
        )
        days_since = np.minimum(days_since, 60)

        # konsistensi mingguan: 8 jendela 7-hari ke belakang
        wk = []
        for k in range(8):
            e = start_idx(i, 7 * k) - 1 if k > 0 else i
            b = start_idx(i, 7 * (k + 1))
            wk.append(_window_sum(cA, e, b) if e >= b else np.zeros(N))
        wk = np.stack(wk, axis=1)
        konsistensi = 1.0 / (1.0 + wk.std(axis=1))

        df = pd.DataFrame({
            "student_id": sids, "tanggal_ref": pd.Timestamp(d),
            "bulan": d.month,
            "minggu_ke_semester": (i - ss) // 5 + 1,
            "minggu_ke_bulan": (d.day - 1) // 7 + 1,
            "absen_7h": a7, "absen_14h": a14, "absen_30h": a30,
            "terlambat_30h": late30, "alpa_30h": alpa30, "persen_hadir_semester": pct_hadir,
            "streak_absen_kini": streak[:, i], "streak_terpanjang_30h": longest,
            "rasio_absen_senin_jumat": rasio_mf, "hari_sejak_absen_terakhir": days_since,
            "tren_absen": a14 - a_prev14, "skor_konsistensi_mingguan": konsistensi,
        })
        if with_label:
            nxt = A[:, i + 1:i + 1 + HORIZON].sum(axis=1)
            df["label"] = (nxt >= MIN_ABSEN_LABEL).astype(int)
        rows.append(df)

    out = pd.concat(rows, ignore_index=True)
    return out


def time_split(df, train=0.60, val=0.15, gap_weeks=1):
    """Split berbasis waktu dengan jeda (gap) agar jendela label tidak saling tumpang tindih."""
    weeks = np.sort(df["tanggal_ref"].unique())
    n = len(weeks)
    n_tr = int(round(n * train))
    n_va = int(round(n * val))
    tr = weeks[:n_tr]
    va = weeks[n_tr + gap_weeks:n_tr + gap_weeks + n_va]
    te = weeks[n_tr + gap_weeks + n_va + gap_weeks:]
    split = pd.Series("buang", index=df.index)
    split[df["tanggal_ref"].isin(tr)] = "train"
    split[df["tanggal_ref"].isin(va)] = "val"
    split[df["tanggal_ref"].isin(te)] = "test"
    return split
