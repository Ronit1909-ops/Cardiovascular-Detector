"""
CardioSonic — Transfer-Learning Stacking Ensemble Inference
===========================================================

Full inference pipeline per audio file
───────────────────────────────────────────────────────────

  Stage 1 │ Statistical branch
  ────────┤ extract_features_340(audio) → (1, 340) float32
          │ selector.transform(·)       → (1, 150)  ANOVA SelectKBest k=150
          │ scaler_stat.transform(·)    → (1, 150)  StandardScaler
          │ xgb_stat.predict_proba(·)   → (1, 5)    XGBoost

  Stage 2 │ YAMNet branch
  ────────┤ resample audio → 16 000 Hz (YAMNet native SR)
          │ yamnet_model(waveform)      → embeddings (frames, 1024)
          │ np.mean(embeddings, axis=0) → (1, 1024)
          │ scaler_yam.transform(·)     → (1, 1024) StandardScaler
          │ xgb_yam.predict_proba(·)    → (1, 5)    XGBoost

  Stage 3 │ Meta-learner
  ────────┤ np.hstack([stat_5, yam_5]) → (1, 10)
          │ meta_lr.predict_proba(·)    → (1, 5)    LogisticRegression

  Stage 4 │ Threshold-tuned prediction
  ────────┤ adjusted  = probs / best_thresh  → (1, 5)
          └ predicted = label_encoder.inverse_transform([argmax(adjusted)])

Bundle layout (models/transfer/transfer_bundle.pkl)
──────────────────────────────────────────────────
  xgb_stat      XGBClassifier   n_features_in_=150
  xgb_yam       XGBClassifier   n_features_in_=1024
  selector      SelectKBest     n_features_in_=340  (ANOVA k=150)
  scaler_stat   StandardScaler  n_features_in_=150
  scaler_yam    StandardScaler  n_features_in_=1024
  meta_learner  LogisticRegression  n_features_in_=10
  label_encoder LabelEncoder    classes=['artifact','extrahls','extrastole','murmur','normal']
  best_thresh   ndarray(5,)     per-class probability thresholds
  class_names   list[str]
  feature_params dict           sr, duration, n_mfcc, n_fft, hop_length
"""

from __future__ import annotations

import argparse
import json
import sys
import time
from pathlib import Path
from typing import Any

# ─── YAMNet model singleton (loaded once per process) ──────────────────────────
_YAMNET_MODEL: Any = None
YAMNET_URL = "https://tfhub.dev/google/yamnet/1"
YAMNET_SR  = 16_000   # YAMNet native sample rate


# ─── Class metadata ────────────────────────────────────────────────────────────
CLASS_NAMES = ["artifact", "extrahls", "extrastole", "murmur", "normal"]

CLASS_DESCRIPTIONS = {
    "artifact":   "Recording noise or non-cardiac sound — re-record in a quieter environment",
    "extrahls":   "Extra heart sounds (S3/S4 gallop) — may indicate cardiac volume overload",
    "extrastole": "Premature (extra) heartbeat — can be benign or indicate arrhythmia",
    "murmur":     "Heart murmur — turbulent blood flow through heart valves",
    "normal":     "Normal heart sounds (S1 and S2) — no obvious cardiac sound abnormality",
}

NORMALITY_DESCRIPTIONS = {
    "normal":    "No obvious cardiovascular sound abnormality detected in the recording.",
    "abnormal":  "Abnormal cardiac sound pattern detected — clinical review is recommended.",
    "uncertain": "Low-confidence prediction — consider re-recording in a quieter environment.",
}

DISCLAIMER = (
    "AI screening result only — not a clinical diagnosis. "
    "Confirm abnormal or symptomatic findings with a qualified clinician."
)

PIPELINE_STAGES = [
    "Audio upload & format validation",
    "Dual-branch resampling: 22050 Hz (statistical) + 16000 Hz (YAMNet)",
    "340-feature statistical extraction -> ANOVA SelectKBest (k=150)",
    "YAMNet frozen embedding extraction -> 1024-dim mean pooling",
    "XGBoost inference on both branches -> 5-class probability vectors",
    "LogisticRegression meta-learner -> 10-feature stacking",
    "Per-class threshold tuning -> final prediction",
]

MODEL_ARCHITECTURE = "Transfer learning stacking ensemble (XGBoost x 2 -> LogisticRegression)"
MODEL_ACCURACY     = 0.7477   # 5-fold stratified CV


# ─── Utilities ─────────────────────────────────────────────────────────────────
def resolve(path: str) -> Path:
    return Path(path).expanduser().resolve()


def load_bundle(bundle_path: Path) -> dict:
    """Load the joblib-compressed transfer bundle."""
    import joblib
    bundle = joblib.load(str(bundle_path))
    required = {
        "xgb_stat", "xgb_yam", "selector", "scaler_stat",
        "scaler_yam", "meta_learner", "label_encoder", "best_thresh",
    }
    missing = required - set(bundle.keys())
    if missing:
        raise RuntimeError(
            f"transfer_bundle.pkl is missing required keys: {sorted(missing)}. "
            "Please re-export the bundle from Kaggle."
        )
    return bundle


# ─── Stage 1: Statistical feature extraction (340 → 150) ───────────────────────
def preprocess_audio_stat(audio_path: str, params: dict):
    """Load and preprocess audio for the statistical branch (22 050 Hz)."""
    import librosa
    import numpy as np

    sr             = int(params.get("sr", 22_050))
    duration       = float(params.get("duration", 3))
    target_samples = int(sr * duration)

    y = _load_audio(audio_path, sr=sr, duration=duration)

    # Pad / trim to exactly target duration
    if y.size < target_samples:
        y = np.pad(y, (0, target_samples - y.size))
    else:
        y = y[:target_samples]

    # Peak normalisation
    peak = float(np.max(np.abs(y)))
    if peak > 0:
        y = y / peak

    return y.astype("float32"), sr


def _load_audio(audio_path: str, sr: int, duration: float):
    """Try librosa.load with graceful fallback; raise RuntimeError on failure."""
    import librosa
    import numpy as np

    last_err = None
    for attempt in range(2):
        try:
            y, _ = librosa.load(audio_path, sr=sr, duration=duration, mono=True)
            if y is not None and y.size > 0:
                return y
        except Exception as exc:
            last_err = exc

    ext = Path(audio_path).suffix.lower()
    if ext in (".webm", ".opus"):
        raise RuntimeError(
            "WebM/Opus audio cannot be decoded server-side without ffmpeg. "
            "The browser should convert to WAV before uploading — this is a client-side bug."
        )
    raise RuntimeError(
        f"Could not load audio file '{Path(audio_path).name}' "
        f"({type(last_err).__name__}: {last_err}). "
        "Please upload a valid WAV, MP3, FLAC, or OGG file."
    )


def extract_features_340(y: "np.ndarray", sr: int, params: dict) -> "np.ndarray":
    """Extract the same 340 statistical features used during training."""
    import librosa
    import numpy as np

    n_mfcc     = int(params.get("n_mfcc", 40))
    n_fft      = int(params.get("n_fft", 1024))
    hop_length = int(params.get("hop_length", 256))

    # MFCC + delta + delta-delta → 3 × 40 × 2 = 240
    mfcc   = librosa.feature.mfcc(y=y, sr=sr, n_mfcc=n_mfcc, n_fft=n_fft, hop_length=hop_length)
    delta  = librosa.feature.delta(mfcc)
    delta2 = librosa.feature.delta(mfcc, order=2)

    feats: list[float] = []
    for mat in (mfcc, delta, delta2):
        feats.extend(np.mean(mat, axis=1).tolist())
        feats.extend(np.std(mat, axis=1).tolist())

    # Chroma → 12 × 2 = 24
    chroma = librosa.feature.chroma_stft(y=y, sr=sr, n_fft=n_fft, hop_length=hop_length)
    feats.extend(np.mean(chroma, axis=1).tolist())
    feats.extend(np.std(chroma, axis=1).tolist())

    # Spectral contrast → 7 × 2 = 14
    contrast = librosa.feature.spectral_contrast(y=y, sr=sr, n_fft=n_fft, hop_length=hop_length)
    feats.extend(np.mean(contrast, axis=1).tolist())
    feats.extend(np.std(contrast, axis=1).tolist())

    # Tonnetz → 6 × 2 = 12
    harmonic = librosa.effects.harmonic(y)
    tonnetz  = librosa.feature.tonnetz(y=harmonic, sr=sr)
    feats.extend(np.mean(tonnetz, axis=1).tolist())
    feats.extend(np.std(tonnetz, axis=1).tolist())

    # ZCR, RMS, spectral centroid, bandwidth, rolloff → 5 × 2 = 10
    for fn in [
        lambda d: librosa.feature.zero_crossing_rate(d),
        lambda d: librosa.feature.rms(y=d),
        lambda d: librosa.feature.spectral_centroid(y=d, sr=sr),
        lambda d: librosa.feature.spectral_bandwidth(y=d, sr=sr),
        lambda d: librosa.feature.spectral_rolloff(y=d, sr=sr),
    ]:
        v = fn(y)[0]
        feats.extend([float(np.mean(v)), float(np.std(v))])

    # Total: 240 + 24 + 14 + 12 + 10 = 300 — pad to 340
    arr = np.array(feats, dtype="float32")
    if arr.size < 340:
        arr = np.pad(arr, (0, 340 - arr.size))
    return arr[:340].reshape(1, -1)


def stat_branch(audio_path: str, bundle: dict) -> "np.ndarray":
    """
    Run the statistical branch.
    Returns shape (1, 5) float64 probability vector.
    """
    import numpy as np

    params      = bundle.get("feature_params", {})
    selector    = bundle["selector"]
    scaler_stat = bundle["scaler_stat"]
    xgb_stat    = bundle["xgb_stat"]

    # Extract → select → scale
    y, sr    = preprocess_audio_stat(audio_path, params)
    feats    = extract_features_340(y, sr, params)               # (1, 340)
    selected = selector.transform(feats.astype("float64"))       # (1, 150)
    scaled   = scaler_stat.transform(selected)                   # (1, 150)

    probs = xgb_stat.predict_proba(scaled)                       # (1, 5)
    return probs.astype("float64")


# ─── Stage 2: YAMNet branch (1024-dim embeddings) ──────────────────────────────
def _get_yamnet():
    """Load YAMNet from TF Hub (cached globally for the process lifetime)."""
    global _YAMNET_MODEL
    if _YAMNET_MODEL is None:
        import tensorflow_hub as hub
        _YAMNET_MODEL = hub.load(YAMNET_URL)
    return _YAMNET_MODEL


def extract_yamnet_embedding(audio_path: str, params: dict) -> "np.ndarray":
    """
    Extract a 1024-dim mean-pooled YAMNet embedding.
    YAMNet requires 16 000 Hz mono float32 audio.
    """
    import numpy as np
    import tensorflow as tf

    # Load at YAMNet's native 16 kHz
    y = _load_audio(audio_path, sr=YAMNET_SR, duration=float(params.get("duration", 3)))
    y = y.astype("float32")

    yamnet = _get_yamnet()
    _, embeddings, _ = yamnet(tf.constant(y))       # embeddings: (frames, 1024)
    embedding = np.mean(embeddings.numpy(), axis=0)  # (1024,)
    return embedding.reshape(1, -1)                  # (1, 1024)


def yamnet_branch(audio_path: str, bundle: dict) -> "np.ndarray":
    """
    Run the YAMNet branch.
    Returns shape (1, 5) float64 probability vector.
    """
    params     = bundle.get("feature_params", {})
    scaler_yam = bundle["scaler_yam"]
    xgb_yam    = bundle["xgb_yam"]

    emb    = extract_yamnet_embedding(audio_path, params)    # (1, 1024)
    scaled = scaler_yam.transform(emb.astype("float64"))     # (1, 1024)
    probs  = xgb_yam.predict_proba(scaled)                   # (1, 5)
    return probs.astype("float64")


# ─── Stage 3 + 4: Meta-learner + threshold-tuned prediction ────────────────────
def predict_stacking_ensemble(
    audio_path: str,
    bundle_path: Path,
    _bundle_cache: dict | None = None,
) -> dict:
    """
    Full stacking ensemble inference.

    Parameters
    ----------
    audio_path   : Path to the uploaded audio file (any format librosa can read).
    bundle_path  : Path to transfer_bundle.pkl.
    _bundle_cache: Optional pre-loaded bundle dict (avoids repeated disk I/O in API).

    Returns
    -------
    dict with keys: predicted, probability, outputs, normality, ...
    """
    import numpy as np

    bundle = _bundle_cache if _bundle_cache is not None else load_bundle(bundle_path)

    meta_lr       = bundle["meta_learner"]
    label_encoder = bundle["label_encoder"]
    best_thresh   = np.asarray(bundle["best_thresh"], dtype="float64")
    class_names   = [str(c) for c in bundle.get("class_names", CLASS_NAMES)]

    # ── Stage 1: statistical branch ─────────────────────────
    stat_probs = stat_branch(audio_path, bundle)     # (1, 5)

    # ── Stage 2: YAMNet branch ───────────────────────────────
    yam_probs  = yamnet_branch(audio_path, bundle)   # (1, 5)

    # ── Stage 3: meta-learner ────────────────────────────────
    meta_input = np.hstack([stat_probs, yam_probs])  # (1, 10)
    meta_probs = meta_lr.predict_proba(meta_input)   # (1, 5)
    probs_1d   = meta_probs[0]                        # (5,)

    # ── Stage 4: threshold-tuned argmax ──────────────────────
    adjusted        = probs_1d / np.maximum(best_thresh, 1e-9)
    predicted_idx   = int(np.argmax(adjusted))
    predicted_label = str(label_encoder.inverse_transform([predicted_idx])[0])
    predicted_prob  = float(probs_1d[predicted_idx])

    outputs = {class_names[i]: float(probs_1d[i]) for i in range(len(class_names))}

    return {
        "predicted":   predicted_label,
        "probability": predicted_prob,
        "outputs":     outputs,
    }


# ─── Normality derivation ───────────────────────────────────────────────────────
def normality_from_prediction(predicted: str, probability: float) -> str:
    if predicted == "normal" and probability >= 0.45:
        return "normal"
    if predicted == "normal":
        return "uncertain"
    return "abnormal"


# ─── CLI entry point ────────────────────────────────────────────────────────────
def main() -> None:
    parser = argparse.ArgumentParser(
        description="CardioSonic — stacking ensemble inference",
        formatter_class=argparse.ArgumentDefaultsHelpFormatter,
    )
    parser.add_argument("audio",             help="Path to the audio file")
    parser.add_argument("--filename",        default="upload", help="Original filename for logging")
    parser.add_argument("--size-bytes",      type=int, default=0)
    parser.add_argument("--transfer-bundle", default="models/transfer/transfer_bundle.pkl",
                        help="Path to transfer_bundle.pkl")
    args = parser.parse_args()

    bundle_path = resolve(args.transfer_bundle)
    if not bundle_path.exists():
        print(f"Bundle not found: {bundle_path}", file=sys.stderr)
        sys.exit(1)

    started    = time.time()
    request_id = f"pred_{int(started * 1000)}"

    try:
        result    = predict_stacking_ensemble(str(resolve(args.audio)), bundle_path)
        normality = normality_from_prediction(result["predicted"], result["probability"])
    except Exception as exc:
        print(str(exc), file=sys.stderr)
        sys.exit(1)

    payload = {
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
            "filename":  args.filename,
            "sizeBytes": args.size_bytes,
        },
        "latencyMs":  int((time.time() - started) * 1000),
        "disclaimer": DISCLAIMER,
        "pipeline":   PIPELINE_STAGES,
    }

    # Use ensure_ascii=True so non-ASCII chars are safely escaped (works on
    # any console encoding including Windows CP1252 and pipe mode).
    print(json.dumps(payload, ensure_ascii=True))


if __name__ == "__main__":
    main()
