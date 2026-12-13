"""
Flask API  -  layanan prediksi risiko ketidakhadiran (Random Forest)
Endpoint:
  GET  /health            -> status layanan & model (tanpa API key)
  POST /predict-batch     -> prediksi semua siswa (atau sebagian) pada satu tanggal observasi
  POST /predict           -> prediksi satu siswa

Fitur dihitung oleh features.py (file yang SAMA dengan saat training).
Sumber data: CSV (uji) atau database MySQL/SQLAlchemy (tabel attendances: student_id, tanggal, status).
"""
import os
import re
import logging
import joblib
import numpy as np
import pandas as pd
import sklearn
from functools import wraps
from flask import Flask, request, jsonify
from dotenv import load_dotenv
from sqlalchemy import create_engine, text

import features as F

load_dotenv()
BASE = os.path.dirname(os.path.abspath(__file__))
MODEL_PATH = os.getenv("MODEL_PATH", os.path.join(BASE, "model.joblib"))
DATA_SOURCE = os.getenv("DATA_SOURCE", "csv").lower()
CSV_PATH = os.getenv("CSV_PATH", os.path.join(BASE, "..", "data", "attendances.csv"))
DATABASE_URL = os.getenv("DATABASE_URL", "")
ATT_TABLE = os.getenv("ATT_TABLE", "attendances")
API_KEY = os.getenv("API_KEY", "")

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
log = logging.getLogger("ews")

app = Flask(__name__)
app.json.sort_keys = False

bundle = joblib.load(MODEL_PATH)
MODEL = bundle["model"]
FEATS = bundle["features"]
TH = bundle["thresholds"]                       # {'sedang': .., 'tinggi': ..}
if FEATS != F.FEATURES:
    raise RuntimeError("Daftar fitur di model.joblib berbeda dengan features.py. Salin features.py yang sama dari Colab.")
SK_MATCH = bundle.get("sklearn_version") == sklearn.__version__
if not SK_MATCH:
    log.warning("Versi scikit-learn berbeda: model=%s, server=%s", bundle.get("sklearn_version"), sklearn.__version__)

ENGINE = None
if DATA_SOURCE == "mysql":
    if not re.fullmatch(r"[A-Za-z0-9_]+", ATT_TABLE):
        raise RuntimeError("ATT_TABLE tidak valid")
    ENGINE = create_engine(DATABASE_URL, pool_pre_ping=True)


class ApiError(Exception):
    def __init__(self, status, message):
        self.status, self.message = status, message


@app.errorhandler(ApiError)
def handle_api_error(e):
    return jsonify({"ok": False, "error": e.message}), e.status


@app.errorhandler(Exception)
def handle_unexpected(e):
    log.exception("Kesalahan tak terduga")
    return jsonify({"ok": False, "error": "Kesalahan internal server"}), 500


def require_key(fn):
    @wraps(fn)
    def wrapper(*a, **kw):
        if API_KEY and request.headers.get("X-API-KEY") != API_KEY:
            raise ApiError(401, "API key tidak valid")
        return fn(*a, **kw)
    return wrapper


def load_attendance(ref_str):
    if DATA_SOURCE == "mysql":
        sql = f"SELECT student_id, tanggal, status FROM {ATT_TABLE}"
        params = {}
        if ref_str:
            sql += " WHERE tanggal <= :ref"
            params["ref"] = ref_str
        with ENGINE.connect() as con:
            df = pd.read_sql(text(sql), con, params=params)
    else:
        df = pd.read_csv(CSV_PATH, usecols=["student_id", "tanggal", "status"])
    df["tanggal"] = pd.to_datetime(df["tanggal"])
    return df


def risk_level(p):
    return "Tinggi" if p >= TH["tinggi"] else ("Sedang" if p >= TH["sedang"] else "Rendah")


def run_prediction(ref_str, student_ids=None, include_features=True):
    if ref_str:
        try:
            pd.Timestamp(ref_str)
        except Exception:
            raise ApiError(400, "Format tanggal_ref harus YYYY-MM-DD")
    att = load_attendance(ref_str)
    if att.empty:
        raise ApiError(404, "Data kehadiran kosong")

    dates = sorted(att["tanggal"].dt.date.unique())
    ref = pd.Timestamp(ref_str).date() if ref_str else dates[-1]
    cand = [d for d in dates if d <= ref]
    if not cand:
        raise ApiError(404, "Tidak ada data kehadiran pada atau sebelum tanggal_ref")
    ref_used = cand[-1]
    att = att[att["tanggal"].dt.date <= ref_used]

    warnings = []
    n_hist = len({d for d in dates if d <= ref_used})
    if n_hist < F.MIN_HISTORY_DAYS:
        warnings.append(f"Riwayat hanya {n_hist} hari sekolah (< {F.MIN_HISTORY_DAYS}); prediksi kurang andal")
    n_students = att["student_id"].nunique()
    n_today = att[att["tanggal"].dt.date == ref_used]["student_id"].nunique()
    if n_today < n_students:
        warnings.append(f"{n_students - n_today} siswa belum tercatat kehadirannya pada {ref_used}; dianggap hadir")

    feats = F.compute_features(att, ref_dates=[ref_used], with_label=False)
    if student_ids:
        wanted = set(int(s) for s in student_ids)
        missing = sorted(wanted - set(feats["student_id"]))
        feats = feats[feats["student_id"].isin(wanted)]
        if missing:
            warnings.append(f"student_id tidak ditemukan: {missing}")
    if feats.empty:
        raise ApiError(404, "Tidak ada siswa yang cocok")

    proba = MODEL.predict_proba(feats[FEATS])[:, 1]
    results = []
    for (_, row), p in zip(feats.iterrows(), proba):
        item = {"student_id": int(row["student_id"]), "probabilitas": round(float(p), 4), "risiko": risk_level(float(p))}
        if include_features:
            item["fitur"] = {k: (round(float(row[k]), 4)) for k in FEATS}
        results.append(item)
    results.sort(key=lambda r: -r["probabilitas"])

    summary = {lv: sum(1 for r in results if r["risiko"] == lv) for lv in ("Rendah", "Sedang", "Tinggi")}
    return {
        "ok": True,
        "tanggal_ref": str(ref_used),
        "horizon": "5 hari sekolah berikutnya",
        "model_version": bundle.get("version"),
        "threshold": TH,
        "jumlah_siswa": len(results),
        "ringkasan": summary,
        "peringatan": warnings,
        "hasil": results,
    }


@app.get("/health")
def health():
    return jsonify({
        "ok": True, "model_version": bundle.get("version"), "scenario": bundle.get("scenario"),
        "thresholds": TH, "n_features": len(FEATS), "data_source": DATA_SOURCE,
        "sklearn_server": sklearn.__version__, "sklearn_model": bundle.get("sklearn_version"), "sklearn_match": SK_MATCH,
    })


@app.post("/predict-batch")
@require_key
def predict_batch():
    body = request.get_json(silent=True) or {}
    return jsonify(run_prediction(body.get("tanggal_ref"), body.get("student_ids"), body.get("include_features", True)))


@app.post("/predict")
@require_key
def predict_one():
    body = request.get_json(silent=True) or {}
    if "student_id" not in body:
        raise ApiError(400, "student_id wajib diisi")
    out = run_prediction(body.get("tanggal_ref"), [body["student_id"]], True)
    out["hasil"] = out["hasil"][0]
    return jsonify(out)


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=int(os.getenv("PORT", "5000")), debug=False)
