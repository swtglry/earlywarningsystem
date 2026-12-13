"""
LANGKAH 1 - Generator data sintetis kehadiran siswa (SMK fiktif, mengikuti pola SMKN 6 Manado)
==========================================================================================
Dipakai di Google Colab maupun lokal. Hasil: 4 file CSV di folder OUT_DIR.

  students.csv     -> 360 siswa (12 kelas x 30)
  classes.csv      -> 12 kelas
  holidays.csv     -> hari libur (perkiraan, ganti dengan kalender sekolah bila ada)
  attendances.csv  -> 1 baris per siswa per hari sekolah (status: Hadir/Terlambat/Sakit/Izin/Alpa)

Pola yang ditanam (bukan aturan pasti, selalu ada noise):
  - kecenderungan absen berbeda tiap siswa (heterogenitas)
  - ~12% siswa "berisiko" (kecenderungan lebih tinggi)
  - ~8% siswa "memburuk" (kecenderungan naik seiring waktu)
  - Monday/Friday effect
  - klaster temporal: absen baru-baru ini & kemarin menaikkan peluang absen hari ini
  - efek musiman ringan (musim hujan Jan-Feb, akhir semester)
  - kondisi acak harian (noise)

Parameter global_shift dikalibrasi otomatis agar label "minggu depan >=2 hari tidak hadir"
berada di sekitar TARGET_POS_RATE (default 15%).
"""
import os
import numpy as np
import pandas as pd
from datetime import date, timedelta

SEED = 42
OUT_DIR = "data"            # di Colab: ganti ke "/content/data" atau path Google Drive
N_PER_CLASS = 30
JURUSAN = ["TKJ", "RPL", "AKL", "OTKP"]       # nama jurusan fiktif/umum
GRADES = ["X", "XI", "XII"]
TARGET_POS_RATE = 0.15
START, END = date(2025, 7, 14), date(2026, 6, 12)

HOLIDAYS = {
    date(2025, 9, 5): "Maulid Nabi (perkiraan)",
    date(2025, 12, 25): "Natal",
    date(2026, 1, 1): "Tahun Baru",
    date(2026, 2, 17): "Tahun Baru Imlek (perkiraan)",
    date(2026, 4, 3): "Jumat Agung (perkiraan)",
    date(2026, 5, 1): "Hari Buruh",
    date(2026, 5, 14): "Kenaikan Yesus Kristus (perkiraan)",
}
BREAKS = [  # (mulai, selesai, nama)
    (date(2025, 12, 22), date(2026, 1, 9), "Libur semester"),
    (date(2026, 3, 16), date(2026, 3, 27), "Libur Lebaran (perkiraan)"),
]

FIRST = ["Aldo", "Bella", "Chelsea", "Dimas", "Eka", "Fanny", "Gilbert", "Hana", "Ivan", "Jessica",
         "Kevin", "Lidya", "Marvel", "Natalia", "Oscar", "Priscilla", "Rafael", "Sarah", "Timothy", "Vania",
         "Yohanes", "Zefanya", "Arya", "Brenda", "Christian", "Debora", "Elisa", "Felix", "Grace", "Hendra"]
LAST = ["Mamahit", "Tumbelaka", "Lumentut", "Waworuntu", "Rumengan", "Sumampouw", "Pangemanan", "Tulung",
        "Karundeng", "Mandagi", "Lengkong", "Wuisan", "Sondakh", "Rondonuwu", "Kawatu", "Mokodompit",
        "Paat", "Manoppo", "Lasut", "Runtuwene"]


def build_calendar():
    days = []
    d = START
    while d <= END:
        in_break = any(a <= d <= b for a, b, _ in BREAKS)
        if d.weekday() < 5 and d not in HOLIDAYS and not in_break:
            days.append(d)
        d += timedelta(days=1)
    return days


def sigmoid(x):
    return 1.0 / (1.0 + np.exp(-x))


def simulate(shift, days, students_df, seed=SEED, return_all=False):
    """Simulasi hari demi hari. Mengembalikan array absen (N x D) dan status."""
    rng = np.random.default_rng(seed)
    N, D = len(students_df), len(days)
    dow = np.array([d.weekday() for d in days])
    month = np.array([d.month for d in days])

    at_risk = students_df["_at_risk"].values
    deter = students_df["_deter"].values
    base = students_df["_base"].values
    trend = students_df["_trend"].values

    dow_eff = np.array([0.85, 0.0, -0.15, 0.0, 0.60])           # Sen..Jum
    month_eff = {1: 0.25, 2: 0.25, 6: 0.20, 12: 0.20, 11: 0.10}

    absent = np.zeros((N, D), dtype=bool)
    for t in range(D):
        recent = absent[:, max(0, t - 5):t].sum(axis=1) if t > 0 else np.zeros(N)
        prev = absent[:, t - 1] if t > 0 else np.zeros(N, dtype=bool)
        # peluang MULAI absen (onset): kecenderungan siswa + tren + hari + musim + klaster ringan + noise
        logit = (base + trend * t + dow_eff[dow[t]] + month_eff.get(month[t], 0.0)
                 + 0.30 * recent + rng.normal(0, 0.35, N) + shift)
        p_onset = np.minimum(sigmoid(logit), 0.60)
        # peluang LANJUT absen bila kemarin absen (episode sakit/absen beberapa hari)
        p_cont = sigmoid(0.3 + 0.9 * at_risk + rng.normal(0, 0.4, N))
        p = np.where(prev, p_cont, p_onset)
        absent[:, t] = rng.random(N) < p
    return absent


def weekly_label_rate(absent, days):
    """Hitung proporsi label (>=2 tidak hadir dalam 5 hari sekolah berikutnya) pada setiap Jumat/akhir pekan."""
    iso = np.array([d.isocalendar()[:2] for d in days])
    ref_idx = [i for i in range(len(days) - 1) if tuple(iso[i]) != tuple(iso[i + 1])]
    ref_idx = [i for i in ref_idx if i >= 20 and i + 5 < len(days)]   # buang 4 minggu awal (riwayat 30 hari)
    labels = np.stack([absent[:, i + 1:i + 6].sum(axis=1) >= 2 for i in ref_idx], axis=1)
    return labels.mean()


def main():
    rng = np.random.default_rng(SEED)
    os.makedirs(OUT_DIR, exist_ok=True)
    days = build_calendar()

    # ---------- classes ----------
    classes = []
    cid = 1
    for g in GRADES:
        for j in JURUSAN:
            classes.append({"class_id": cid, "nama_kelas": f"{g} {j}", "tingkat": g, "jurusan": j})
            cid += 1
    classes_df = pd.DataFrame(classes)

    # ---------- students ----------
    rows = []
    sid = 1
    used = set()
    for c in classes:
        for _ in range(N_PER_CLASS):
            while True:
                nama = f"{rng.choice(FIRST)} {rng.choice(LAST)}"
                if nama not in used or len(used) > 500:
                    used.add(nama)
                    break
            rows.append({
                "student_id": sid,
                "nis": f"2025{sid:04d}",
                "nama": nama,
                "jenis_kelamin": rng.choice(["L", "P"]),
                "class_id": c["class_id"],
                "telegram_chat_id": None,      # diisi saat uji Telegram (Langkah 6)
                "email_wali": f"wali{sid:04d}@example.test",
            })
            sid += 1
    students_df = pd.DataFrame(rows)
    N = len(students_df)

    # ---------- latent traits (disimpan terpisah, TIDAK ikut ke CSV) ----------
    at_risk = rng.random(N) < 0.10
    deter = rng.random(N) < 0.08
    base = rng.normal(-4.7, 0.6, N) + at_risk * rng.normal(2.3, 0.5, N)
    trend = rng.normal(0, 0.0015, N) + deter * rng.uniform(0.004, 0.009, N)
    students_df["_at_risk"], students_df["_deter"] = at_risk, deter
    students_df["_base"], students_df["_trend"] = base, trend

    # ---------- kalibrasi global_shift (bisection) ----------
    lo, hi = -2.0, 2.0
    for _ in range(14):
        mid = (lo + hi) / 2
        rate = weekly_label_rate(simulate(mid, days, students_df), days)
        if rate < TARGET_POS_RATE:
            lo = mid
        else:
            hi = mid
    shift = (lo + hi) / 2
    absent = simulate(shift, days, students_df)
    print(f"global_shift = {shift:.3f}")
    print(f"Rasio label minggu-depan positif : {weekly_label_rate(absent, days):.3f}")
    print(f"Rasio absen harian rata-rata    : {absent.mean():.3f}")

    # ---------- status & jam masuk ----------
    rng2 = np.random.default_rng(SEED + 1)
    recs = []
    p_alpa = np.where(at_risk, 0.50, 0.15)
    p_sakit = np.where(at_risk, 0.30, 0.55)
    for t, d in enumerate(days):
        late_p = np.clip(sigmoid(-2.9 + 0.55 * (base + 4.7) + (1 if d.weekday() == 0 else 0) * 0.4), 0, 0.6)
        u = rng2.random(N)
        u2 = rng2.random(N)
        for i in range(N):
            if absent[i, t]:
                if u[i] < p_alpa[i]:
                    st = "Alpa"
                elif u[i] < p_alpa[i] + p_sakit[i]:
                    st = "Sakit"
                else:
                    st = "Izin"
                jam = None
            else:
                if u2[i] < late_p[i]:
                    st = "Terlambat"
                    m = int(rng2.integers(5, 55))
                    jam = f"07:{m:02d}:00"
                else:
                    st = "Hadir"
                    m = int(rng2.integers(30, 60))
                    jam = f"06:{m:02d}:00"
            recs.append((i + 1, d.isoformat(), st, jam))
    att_df = pd.DataFrame(recs, columns=["student_id", "tanggal", "status", "jam_masuk"])
    att_df.insert(0, "attendance_id", np.arange(1, len(att_df) + 1))

    # ---------- holidays ----------
    hol = [{"tanggal": k.isoformat(), "keterangan": v} for k, v in HOLIDAYS.items()]
    for a, b, nm in BREAKS:
        dd = a
        while dd <= b:
            if dd.weekday() < 5:
                hol.append({"tanggal": dd.isoformat(), "keterangan": nm})
            dd += timedelta(days=1)
    hol_df = pd.DataFrame(hol).sort_values("tanggal")

    # ---------- simpan ----------
    students_df.drop(columns=["_at_risk", "_deter", "_base", "_trend"]).to_csv(f"{OUT_DIR}/students.csv", index=False)
    classes_df.to_csv(f"{OUT_DIR}/classes.csv", index=False)
    hol_df.to_csv(f"{OUT_DIR}/holidays.csv", index=False)
    att_df.to_csv(f"{OUT_DIR}/attendances.csv", index=False)
    # file "kunci jawaban" hanya untuk validasi pribadi, jangan dipakai sebagai fitur model
    students_df[["student_id", "_at_risk", "_deter"]].rename(
        columns={"_at_risk": "at_risk_laten", "_deter": "memburuk_laten"}
    ).to_csv(f"{OUT_DIR}/_ground_truth_laten.csv", index=False)

    print("\nStatus kehadiran:")
    print(att_df["status"].value_counts(normalize=True).round(4))
    print(f"\nTotal baris attendances: {len(att_df):,} | hari sekolah: {len(days)} | siswa: {N}")
    print(f"File tersimpan di folder: {os.path.abspath(OUT_DIR)}")


if __name__ == "__main__":
    main()