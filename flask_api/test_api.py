"""
Uji otomatis Flask API (tanpa Postman). Jalankan:   python test_api.py
Hasilnya bisa dijadikan lampiran pengujian di Bab V.
"""
import os
import sys
import json

os.environ.setdefault("API_KEY", "kunci-uji")
os.environ.setdefault("DATA_SOURCE", "csv")
import numpy as np
import pandas as pd
import app as A
import features as F

c = A.app.test_client()
H = {"X-API-KEY": os.environ["API_KEY"]}
hasil = []


def cek(nama, kondisi, info=""):
    hasil.append((nama, bool(kondisi)))
    print(("LULUS  " if kondisi else "GAGAL  ") + nama + (f"  [{info}]" if info else ""))


r = c.get("/health").get_json()
cek("GET /health mengembalikan ok & 15 fitur", r["ok"] and r["n_features"] == 15, f"sklearn_match={r['sklearn_match']}")

r = c.post("/predict-batch", json={})
cek("POST /predict-batch tanpa API key -> 401", r.status_code == 401)

r = c.post("/predict-batch", json={"tanggal_ref": "bukan-tanggal"}, headers=H)
cek("tanggal_ref salah format -> 400", r.status_code == 400)

r = c.post("/predict-batch", json={"tanggal_ref": "2000-01-01"}, headers=H)
cek("tanggal_ref sebelum data -> 404", r.status_code == 404)

r = c.post("/predict-batch", json={"tanggal_ref": "2026-06-05"}, headers=H)
j = r.get_json()
cek("predict-batch 2026-06-05 -> 200", r.status_code == 200)
cek("jumlah siswa = jumlah di ringkasan", j["jumlah_siswa"] == sum(j["ringkasan"].values()), str(j["ringkasan"]))
cek("probabilitas di rentang 0..1", all(0 <= x["probabilitas"] <= 1 for x in j["hasil"]))
cek("level risiko sesuai threshold", all(
    x["risiko"] == ("Tinggi" if x["probabilitas"] >= j["threshold"]["tinggi"] else "Sedang" if x["probabilitas"] >= j["threshold"]["sedang"] else "Rendah")
    for x in j["hasil"]))
cek("hasil terurut dari risiko tertinggi", all(j["hasil"][i]["probabilitas"] >= j["hasil"][i + 1]["probabilitas"] for i in range(len(j["hasil"]) - 1)))

# tanggal bukan hari sekolah (Sabtu) -> memakai hari sekolah terakhir sebelumnya
r = c.post("/predict-batch", json={"tanggal_ref": "2026-06-06", "include_features": False}, headers=H).get_json()
cek("Sabtu 2026-06-06 dipetakan ke hari sekolah sebelumnya", r["tanggal_ref"] == "2026-06-05", r["tanggal_ref"])

sid = j["hasil"][0]["student_id"]
r = c.post("/predict", json={"student_id": sid, "tanggal_ref": "2026-06-05"}, headers=H).get_json()
cek("POST /predict satu siswa konsisten dengan batch", r["hasil"]["student_id"] == sid and r["hasil"]["probabilitas"] == j["hasil"][0]["probabilitas"])

r = c.post("/predict", json={"student_id": 999999, "tanggal_ref": "2026-06-05"}, headers=H)
cek("student_id tidak ada -> 404", r.status_code == 404)

# Uji fidelitas: sama dengan hasil model di dataset training/evaluasi (tanpa kebocoran)
ds = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "ml", "dataset_siswa_minggu.csv")
if os.path.exists(ds):
    d = pd.read_csv(ds, parse_dates=["tanggal_ref"])
    ref = pd.Timestamp("2026-06-05")
    sub = d[d.tanggal_ref == ref].set_index("student_id")
    if len(sub):
        p_nb = pd.Series(A.MODEL.predict_proba(sub[F.FEATURES])[:, 1], index=sub.index)
        p_api = pd.Series({x["student_id"]: x["probabilitas"] for x in j["hasil"]})
        selisih = float((p_api.reindex(p_nb.index) - p_nb).abs().max())
        cek("Probabilitas API = probabilitas notebook (selisih maks < 1e-3)", selisih < 1e-3, f"selisih={selisih:.6f}")
    else:
        print("LEWAT  uji fidelitas: tanggal 2026-06-05 tidak ada di dataset")
else:
    print("LEWAT  uji fidelitas: ml/dataset_siswa_minggu.csv tidak ditemukan")

print(f"\nRingkasan: {sum(ok for _, ok in hasil)}/{len(hasil)} lulus")
sys.exit(0 if all(ok for _, ok in hasil) else 1)
