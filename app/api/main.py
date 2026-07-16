"""
CardioSonic — FastAPI ML Inference Server
==========================================
Architecture: Transfer-learning stacking ensemble
  Statistical XGBoost (340→ANOVA 150) + YAMNet XGBoost (1024-dim) → LogisticRegression

Endpoints:
  POST /predict    — upload audio → stacking ensemble prediction JSON
  GET  /health     — environment + model status
  GET  /docs       — Swagger UI
  GET  /redoc      — ReDoc

Start (dev):
  uvicorn app.api.main:app --host 0.0.0.0 --port 8000 --reload

Start (production):
  uvicorn app.api.main:app --host 0.0.0.0 --port 8000 --workers 1
  (Keep workers=1 — YAMNet singleton is process-local)
"""

from __future__ import annotations

import importlib
import os
import sys
import tempfile
import time
import traceback
from pathlib import Path

from fastapi import FastAPI, File, HTTPException, Request, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse

# ─── Project root & script import ────────────────────────────────────────────
ROOT = Path(__file__).resolve().parent.parent.parent
sys.path.insert(0, str(ROOT))

try:
    from scripts.predict_heartbeat import (
        CLASS_DESCRIPTIONS,
        DISCLAIMER,
        MODEL_ACCURACY,
        MODEL_ARCHITECTURE,
        NORMALITY_DESCRIPTIONS,
        PIPELINE_STAGES,
        load_bundle,
        normality_from_prediction,
        predict_stacking_ensemble,
        resolve,
    )
    _IMPORT_OK  = True
    _IMPORT_ERR = ""
except ImportError as _exc:
    _IMPORT_OK  = False
    _IMPORT_ERR = str(_exc)

    def resolve(p):  # type: ignore[misc]
        return Path(p).expanduser().resolve()

# ─── Bundle path ─────────────────────────────────────────────────────────────
TRANSFER_BUNDLE = resolve(
    os.environ.get(
        "TRANSFER_BUNDLE_PATH",
        str(ROOT / "models/transfer/transfer_bundle.pkl"),
    )
)

# ─── Bundle cache (loaded once at startup) ────────────────────────────────────
_BUNDLE: dict | None = None


def _get_bundle() -> dict:
    """Return the cached bundle, loading it on first call."""
    global _BUNDLE
    if _BUNDLE is None:
        _BUNDLE = load_bundle(TRANSFER_BUNDLE)
    return _BUNDLE


# ─── FastAPI app ──────────────────────────────────────────────────────────────
app = FastAPI(
    title="CardioSonic ML Inference API",
    description=(
        "Cardiovascular disease screening via heart sound audio analysis. "
        "Transfer-learning stacking ensemble: "
        "Statistical XGBoost (ANOVA k=150) + YAMNet XGBoost (1024-dim) "
        "→ LogisticRegression meta-learner with per-class threshold tuning."
    ),
    version="2.0.0",
    docs_url="/docs",
    redoc_url="/redoc",
    contact={"name": "CardioSonic Research"},
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],          # Restrict to your PHP host in production
    allow_methods=["GET", "POST", "OPTIONS"],
    allow_headers=["*"],
    max_age=3600,
)


# ─── Startup ──────────────────────────────────────────────────────────────────
@app.on_event("startup")
async def on_startup() -> None:
    tag = "[CardioSonic]"
    if not _IMPORT_OK:
        print(f"{tag} WARNING — could not import predict_heartbeat: {_IMPORT_ERR}", file=sys.stderr)
        return
    if not TRANSFER_BUNDLE.exists():
        print(f"{tag} WARNING — transfer bundle not found: {TRANSFER_BUNDLE}", file=sys.stderr)
        return
    try:
        b = _get_bundle()
        cls = b.get("class_names", [])
        thresh = b.get("best_thresh", [])
        print(
            f"{tag} Ready — bundle loaded. "
            f"Classes: {cls}  Thresholds: {[round(float(t),2) for t in thresh]}"
        )
    except Exception as exc:
        print(f"{tag} ERROR loading bundle: {exc}", file=sys.stderr)


# ─── Health check ─────────────────────────────────────────────────────────────
RUNTIME_PACKAGES = ["numpy", "scipy", "tensorflow", "librosa", "xgboost", "tensorflow_hub"]


@app.get(
    "/health",
    summary="Environment and model health",
    tags=["Diagnostics"],
)
async def health() -> dict:
    packages: dict[str, str] = {}
    for pkg in RUNTIME_PACKAGES:
        try:
            mod = importlib.import_module(pkg)
            packages[pkg] = getattr(mod, "__version__", "installed")
        except ImportError as exc:
            packages[pkg] = f"MISSING — {exc}"

    bundle_ok  = TRANSFER_BUNDLE.exists()
    bundle_keys: list[str] = []
    bundle_err  = ""
    if bundle_ok and _IMPORT_OK:
        try:
            bundle_keys = list(_get_bundle().keys())
        except Exception as exc:
            bundle_err = str(exc)

    return {
        "ok":             bundle_ok and _IMPORT_OK and not bundle_err,
        "importOk":       _IMPORT_OK,
        "importError":    _IMPORT_ERR or None,
        "bundleExists":   bundle_ok,
        "bundlePath":     str(TRANSFER_BUNDLE),
        "bundleKeys":     bundle_keys,
        "bundleError":    bundle_err or None,
        "packages":       packages,
        "pythonVersion":  sys.version,
        "architecture":   MODEL_ARCHITECTURE if _IMPORT_OK else "unavailable",
    }


# ─── Predict endpoint ─────────────────────────────────────────────────────────
ALLOWED_EXTENSIONS = {".wav", ".mp3", ".flac", ".ogg", ".webm", ".m4a"}
MAX_UPLOAD_BYTES   = 25 * 1024 * 1024   # 25 MB


@app.post(
    "/predict",
    summary="Classify a heart sound audio file",
    tags=["Inference"],
    responses={
        200: {"description": "Successful stacking-ensemble prediction"},
        400: {"description": "Validation error (bad file type, empty file, size limit)"},
        422: {"description": "Audio processing or feature extraction failed"},
        503: {"description": "Model bundle not loaded"},
    },
)
async def predict(
    audio: UploadFile = File(
        ...,
        description="Heart sound audio (WAV, MP3, FLAC, OGG, WEBM, M4A — max 25 MB)",
    ),
) -> dict:
    started    = time.perf_counter()
    request_id = f"pred_{int(time.time() * 1000)}"

    # ── Guard: imports & bundle ──────────────────────────────
    if not _IMPORT_OK:
        raise HTTPException(status_code=503, detail=f"ML scripts unavailable: {_IMPORT_ERR}")
    if not TRANSFER_BUNDLE.exists():
        raise HTTPException(status_code=503, detail="Transfer bundle not found on this server.")

    # ── Validate file extension ──────────────────────────────
    filename = audio.filename or "upload.wav"
    ext      = Path(filename).suffix.lower()
    if ext not in ALLOWED_EXTENSIONS:
        raise HTTPException(
            status_code=400,
            detail=f"Unsupported file type '{ext}'. Supported: {', '.join(sorted(ALLOWED_EXTENSIONS))}",
        )

    # ── Read & size-check ────────────────────────────────────
    content = await audio.read()
    if len(content) == 0:
        raise HTTPException(status_code=400, detail="Uploaded file is empty.")
    if len(content) > MAX_UPLOAD_BYTES:
        raise HTTPException(
            status_code=400,
            detail=f"File too large ({len(content) // 1_048_576} MB). Maximum is 25 MB.",
        )

    # ── Run stacking ensemble inference via temp file ────────
    with tempfile.NamedTemporaryFile(suffix=ext, delete=False) as tmp:
        tmp.write(content)
        tmp_path = Path(tmp.name)

    try:
        bundle = _get_bundle()
        result = predict_stacking_ensemble(
            audio_path=str(tmp_path),
            bundle_path=TRANSFER_BUNDLE,
            _bundle_cache=bundle,
        )
        normality = normality_from_prediction(result["predicted"], result["probability"])

    except RuntimeError as exc:
        tb = traceback.format_exc()
        print(f"[CardioSonic] RuntimeError:\n{tb}", file=sys.stderr)
        raise HTTPException(status_code=422, detail=str(exc))

    except Exception as exc:
        tb = traceback.format_exc()
        print(f"[CardioSonic] Inference error:\n{tb}", file=sys.stderr)
        raise HTTPException(
            status_code=500,
            detail=f"Inference error: {type(exc).__name__}: {exc}",
        )

    finally:
        tmp_path.unlink(missing_ok=True)

    latency_ms = int((time.perf_counter() - started) * 1000)

    return {
        "requestId":             request_id,
        "experiment":            "transfer_stacking_ensemble",
        "modelArchitecture":     MODEL_ARCHITECTURE,
        "modelAccuracy":         MODEL_ACCURACY,
        "predicted":             result["predicted"],
        "predictedDescription":  CLASS_DESCRIPTIONS.get(result["predicted"], result["predicted"]),
        "probability":           result["probability"],
        "normality":             normality,
        "normalityDescription":  NORMALITY_DESCRIPTIONS.get(normality, ""),
        "outputs":               result["outputs"],
        "audio": {
            "filename":  filename,
            "sizeBytes": len(content),
            "extension": ext,
        },
        "latencyMs":  latency_ms,
        "disclaimer": DISCLAIMER,
        "pipeline":   PIPELINE_STAGES,
    }


# ─── Global exception handler ─────────────────────────────────────────────────
@app.exception_handler(Exception)
async def global_exception_handler(request: Request, exc: Exception) -> JSONResponse:
    print(f"[CardioSonic] Unhandled exception:\n{traceback.format_exc()}", file=sys.stderr)
    return JSONResponse(
        status_code=500,
        content={"error": str(exc), "type": type(exc).__name__},
    )


# ─── Dev runner ───────────────────────────────────────────────────────────────
if __name__ == "__main__":
    import uvicorn
    uvicorn.run(
        "app.api.main:app",
        host="0.0.0.0",
        port=int(os.environ.get("PORT", 8000)),
        reload=False,        # reload=True breaks the YAMNet singleton
        workers=1,
        log_level="info",
    )
