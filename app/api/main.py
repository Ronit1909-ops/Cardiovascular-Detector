"""
CardioSonic — FastAPI ML Inference Server
==========================================
Experiment 1: ANN multiclass (transfer learning + ensemble)

Endpoints:
  POST /predict    — upload audio → prediction JSON
  GET  /health     — environment + model status
  GET  /docs       — Swagger UI
  GET  /redoc      — ReDoc

Start (dev):
  uvicorn app.api.main:app --host 0.0.0.0 --port 8000 --reload

Start (production):
  uvicorn app.api.main:app --host 0.0.0.0 --port 8000 --workers 2
"""

from __future__ import annotations

import importlib
import os
import sys
import tempfile
import time
from pathlib import Path

from fastapi import FastAPI, File, HTTPException, Request, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse

# ─── Project root & script import ───────────────────────────────────────────
ROOT = Path(__file__).resolve().parent.parent.parent
sys.path.insert(0, str(ROOT))

try:
    from scripts.predict_heartbeat import (
        CLASS_DESCRIPTIONS,
        DISCLAIMER,
        NORMALITY_DESCRIPTIONS,
        PIPELINE_STAGES,
        normality_from_multiclass,
        predict_ann_multiclass,
        resolve,
    )
    _IMPORT_OK = True
    _IMPORT_ERR = ""
except ImportError as _exc:
    _IMPORT_OK = False
    _IMPORT_ERR = str(_exc)

    def resolve(p):  # type: ignore
        return Path(p).expanduser().resolve()


# ─── Model paths ─────────────────────────────────────────────────────────────
ANN_MODEL  = resolve(os.environ.get("ANN_MODEL_PATH",  str(ROOT / "models/ann/final_ann_multiclass.keras")))
ANN_BUNDLE = resolve(os.environ.get("ANN_BUNDLE_PATH", str(ROOT / "models/ann/ann_multiclass_bundle.pkl")))

# ─── FastAPI app ─────────────────────────────────────────────────────────────
app = FastAPI(
    title="CardioSonic ML Inference API",
    description=(
        "Cardiovascular disease screening via heart sound audio analysis. "
        "Experiment 1: ANN multiclass with transfer learning and ensemble technique."
    ),
    version="1.0.0",
    docs_url="/docs",
    redoc_url="/redoc",
    contact={"name": "CardioSonic Research"},
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],       # Restrict to your PHP host in production
    allow_methods=["GET", "POST", "OPTIONS"],
    allow_headers=["*"],
    max_age=3600,
)


# ─── Startup ─────────────────────────────────────────────────────────────────
@app.on_event("startup")
async def on_startup() -> None:
    tag = "[CardioSonic]"
    if not _IMPORT_OK:
        print(f"{tag} WARNING — could not import predict_heartbeat: {_IMPORT_ERR}", file=sys.stderr)
        return
    if not ANN_MODEL.exists():
        print(f"{tag} WARNING — model not found: {ANN_MODEL}", file=sys.stderr)
    elif not ANN_BUNDLE.exists():
        print(f"{tag} WARNING — bundle not found: {ANN_BUNDLE}", file=sys.stderr)
    else:
        print(f"{tag} Ready. Model: {ANN_MODEL.name}  Bundle: {ANN_BUNDLE.name}")


# ─── Health check ────────────────────────────────────────────────────────────
RUNTIME_PACKAGES = ["numpy", "scipy", "tensorflow", "librosa"]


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

    model_ok  = ANN_MODEL.exists()
    bundle_ok = ANN_BUNDLE.exists()
    import_ok = _IMPORT_OK

    return {
        "ok":           model_ok and bundle_ok and import_ok,
        "importOk":     import_ok,
        "importError":  _IMPORT_ERR or None,
        "modelExists":  model_ok,
        "bundleExists": bundle_ok,
        "modelPath":    str(ANN_MODEL),
        "bundlePath":   str(ANN_BUNDLE),
        "packages":     packages,
        "pythonVersion": sys.version,
    }


# ─── Predict endpoint ─────────────────────────────────────────────────────────
ALLOWED_EXTENSIONS = {".wav", ".mp3", ".flac", ".ogg", ".webm", ".m4a"}
MAX_UPLOAD_BYTES   = 25 * 1024 * 1024  # 25 MB

MIME_MAP = {
    ".wav":  "audio/wav",
    ".mp3":  "audio/mpeg",
    ".flac": "audio/flac",
    ".ogg":  "audio/ogg",
    ".m4a":  "audio/mp4",
    ".webm": "audio/webm",
}


@app.post(
    "/predict",
    summary="Classify a heart sound audio file",
    tags=["Inference"],
    responses={
        200: {"description": "Successful multiclass prediction"},
        400: {"description": "Validation error (bad file type, empty file, size limit)"},
        422: {"description": "Audio processing or feature extraction failed"},
        503: {"description": "Model artifacts not loaded"},
    },
)
async def predict(
    audio: UploadFile = File(..., description="Heart sound audio (WAV, MP3, FLAC, OGG, WEBM, M4A — max 25 MB)"),
) -> dict:
    started    = time.perf_counter()
    request_id = f"pred_{int(time.time() * 1000)}"

    if not _IMPORT_OK:
        raise HTTPException(status_code=503, detail=f"ML scripts unavailable: {_IMPORT_ERR}")
    if not ANN_MODEL.exists() or not ANN_BUNDLE.exists():
        raise HTTPException(status_code=503, detail="Model artifacts are not present on this server.")

    # ── Validate file type ────────────────────────────────────────
    filename = audio.filename or "upload.wav"
    ext      = Path(filename).suffix.lower()
    if ext not in ALLOWED_EXTENSIONS:
        raise HTTPException(
            status_code=400,
            detail=f"Unsupported file type '{ext}'. Supported: {', '.join(ALLOWED_EXTENSIONS)}",
        )

    # ── Read & size-check ─────────────────────────────────────────
    content = await audio.read()
    if len(content) == 0:
        raise HTTPException(status_code=400, detail="Uploaded file is empty.")
    if len(content) > MAX_UPLOAD_BYTES:
        raise HTTPException(
            status_code=400,
            detail=f"File too large ({len(content) // 1048576} MB). Maximum is 25 MB.",
        )

    # ── Inference via temp file ───────────────────────────────────
    with tempfile.NamedTemporaryFile(suffix=ext, delete=False) as tmp:
        tmp.write(content)
        tmp_path = Path(tmp.name)

    try:
        result    = predict_ann_multiclass(str(tmp_path), ANN_MODEL, ANN_BUNDLE)
        normality = normality_from_multiclass(result["predicted"], result["probability"])
    except RuntimeError as exc:
        raise HTTPException(status_code=422, detail=str(exc))
    except Exception as exc:
        raise HTTPException(status_code=500, detail=f"Inference error: {exc}")
    finally:
        tmp_path.unlink(missing_ok=True)

    latency_ms = int((time.perf_counter() - started) * 1000)

    return {
        "requestId":            request_id,
        "experiment":           "exp1_ann_multiclass",
        "modelArchitecture":    "Transfer learning + ensemble ANN",
        "modelAccuracy":        0.74,
        "predicted":            result["predicted"],
        "predictedDescription": CLASS_DESCRIPTIONS.get(result["predicted"], result["predicted"]),
        "probability":          result["probability"],
        "normality":            normality,
        "normalityDescription": NORMALITY_DESCRIPTIONS.get(normality, ""),
        "outputs":              result["outputs"],
        "audio": {
            "filename":  filename,
            "sizeBytes": len(content),
            "extension": ext,
        },
        "latencyMs":  latency_ms,
        "disclaimer": DISCLAIMER,
        "pipeline":   PIPELINE_STAGES,
    }


# ─── Global exception handler ────────────────────────────────────────────────
@app.exception_handler(Exception)
async def global_exception_handler(request: Request, exc: Exception) -> JSONResponse:
    return JSONResponse(
        status_code=500,
        content={"error": str(exc), "type": type(exc).__name__},
    )


# ─── Dev runner ──────────────────────────────────────────────────────────────
if __name__ == "__main__":
    import uvicorn
    uvicorn.run(
        "app.api.main:app",
        host="0.0.0.0",
        port=int(os.environ.get("PORT", 8000)),
        reload=True,
        log_level="info",
    )
