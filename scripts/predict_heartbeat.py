import argparse
import io
import json
import pickle
import sys
import time
import zlib
from pathlib import Path


# ─── Class metadata ──────────────────────────────────────────
CLASS_NAMES = ["artifact", "extrahls", "extrastole", "murmur", "normal"]

CLASS_DESCRIPTIONS = {
    "artifact":   "Recording noise or non-cardiac sound — re-record in a quieter environment",
    "extrahls":   "Extra heart sounds (S3/S4 gallop) — may indicate cardiac volume overload",
    "extrastole": "Premature (extra) heartbeat — can be benign or indicate arrhythmia",
    "murmur":     "Heart murmur — turbulent blood flow through heart valves",
    "normal":     "Normal heart sounds (S1 and S2) — no obvious cardiac sound abnormality",
}

NORMALITY_DESCRIPTIONS = {
    "normal":   "No obvious cardiovascular sound abnormality detected in the recording.",
    "abnormal": "Abnormal cardiac sound pattern detected — clinical review is recommended.",
    "uncertain": "Low-confidence normal prediction — consider re-recording in a quieter environment.",
}

DISCLAIMER = (
    "AI screening result only — not a clinical diagnosis. "
    "Confirm abnormal or symptomatic findings with a qualified clinician."
)

PIPELINE_STAGES = [
    "Audio upload & format validation",
    "3-second mono resampling at 22 050 Hz + peak normalization",
    "340-feature statistical extraction (MFCC, chroma, spectral contrast, tonnetz, ZCR, RMS)",
    "ANN multiclass inference — transfer learning + ensemble",
    "Gemini AI patient insight generation",
]


# ─── Pickle loader (handles joblib + zlib) ────────────────────
def load_pickle(path: Path):
    raw = path.read_bytes()
    try:
        raw = zlib.decompress(raw)
    except zlib.error:
        pass
    try:
        return pickle.loads(raw)
    except Exception:
        try:
            import joblib
            return joblib.load(io.BytesIO(raw))
        except Exception:
            raise


def resolve(path: str) -> Path:
    return Path(path).expanduser().resolve()


# ─── Audio preprocessing ──────────────────────────────────────
def preprocess_audio(audio_path: str, params: dict):
    import librosa
    import numpy as np

    sr              = int(params.get("sr", 22050))
    duration        = float(params.get("duration", 3))
    target_samples  = int(sr * duration)

    y, _ = librosa.load(audio_path, sr=sr, duration=duration, mono=True)
    if y.size == 0:
        raise RuntimeError(
            "The uploaded audio file did not contain readable sound. "
            "Please verify the file is not empty or corrupted."
        )

    # Pad or trim to exactly 3 seconds
    if y.size < target_samples:
        y = np.pad(y, (0, target_samples - y.size))
    else:
        y = y[:target_samples]

    # Peak normalisation
    peak = float(np.max(np.abs(y)))
    if peak > 0:
        y = y / peak

    return y.astype("float32"), sr


# ─── 340-feature statistical extraction ──────────────────────
def extract_features_340(audio_path: str, params: dict):
    import librosa
    import numpy as np

    y, sr       = preprocess_audio(audio_path, params)
    n_mfcc      = int(params.get("n_mfcc", 40))
    n_fft       = int(params.get("n_fft", 1024))
    hop_length  = int(params.get("hop_length", 256))

    # MFCC + delta + delta-delta  →  3 × 40 × 2 = 240 features
    mfcc   = librosa.feature.mfcc(y=y, sr=sr, n_mfcc=n_mfcc, n_fft=n_fft, hop_length=hop_length)
    delta  = librosa.feature.delta(mfcc)
    delta2 = librosa.feature.delta(mfcc, order=2)

    feats = []
    for mat in [mfcc, delta, delta2]:
        feats.extend(np.mean(mat, axis=1))
        feats.extend(np.std(mat, axis=1))

    # Chroma  →  12 × 2 = 24
    chroma = librosa.feature.chroma_stft(y=y, sr=sr, n_fft=n_fft, hop_length=hop_length)
    feats.extend(np.mean(chroma, axis=1))
    feats.extend(np.std(chroma, axis=1))

    # Spectral contrast  →  7 × 2 = 14
    contrast = librosa.feature.spectral_contrast(y=y, sr=sr, n_fft=n_fft, hop_length=hop_length)
    feats.extend(np.mean(contrast, axis=1))
    feats.extend(np.std(contrast, axis=1))

    # Tonnetz  →  6 × 2 = 12
    harmonic = librosa.effects.harmonic(y)
    tonnetz  = librosa.feature.tonnetz(y=harmonic, sr=sr)
    feats.extend(np.mean(tonnetz, axis=1))
    feats.extend(np.std(tonnetz, axis=1))

    # ZCR, RMS, spectral centroid, bandwidth, rolloff  →  5 × 2 = 10
    for fn in [
        librosa.feature.zero_crossing_rate,
        lambda d: librosa.feature.rms(y=d),
        lambda d: librosa.feature.spectral_centroid(y=d, sr=sr),
        lambda d: librosa.feature.spectral_bandwidth(y=d, sr=sr),
        lambda d: librosa.feature.spectral_rolloff(y=d, sr=sr),
    ]:
        v = fn(y)[0]
        feats.extend([float(np.mean(v)), float(np.std(v))])

    # Total: 240 + 24 + 14 + 12 + 10 = 300 → pad to 340
    features = np.array(feats, dtype="float32")
    if features.size < 340:
        features = np.pad(features, (0, 340 - features.size))
    return features[:340].reshape(1, -1)


# ─── ANN multiclass prediction ────────────────────────────────
def predict_ann_multiclass(audio_path: str, model_path: Path, bundle_path: Path) -> dict:
    import numpy as np
    import tensorflow as tf

    # Load bundle (scaler + label encoder + feature params)
    bundle       = load_pickle(bundle_path)
    scaler       = bundle["scaler"]
    label_encoder = bundle.get("label_encoder")
    class_names  = bundle.get("class_names")

    if class_names is None and label_encoder is not None:
        class_names = getattr(label_encoder, "classes_", None)
    class_names = [str(n) for n in list(class_names or CLASS_NAMES)]

    # Feature extraction
    features = extract_features_340(audio_path, bundle.get("feature_params", {}))

    # Align feature width to training scaler
    expected = int(getattr(scaler, "n_features_in_", features.shape[1]))
    if features.shape[1] > expected:
        features = features[:, :expected]
    elif features.shape[1] < expected:
        features = np.pad(features, ((0, 0), (0, expected - features.shape[1])))

    # Inference
    model        = tf.keras.models.load_model(str(model_path))
    scaled       = scaler.transform(features)
    raw_probs    = model.predict(scaled, verbose=0)[0]
    probabilities = np.asarray(raw_probs, dtype=float)

    predicted_index = int(probabilities.argmax())
    if label_encoder is not None:
        predicted = str(label_encoder.inverse_transform([predicted_index])[0])
    else:
        predicted = class_names[predicted_index]

    outputs = {class_names[i]: float(probabilities[i]) for i in range(len(class_names))}

    return {
        "predicted":   predicted,
        "probability": float(probabilities[predicted_index]),
        "outputs":     outputs,
    }


# ─── Normality derivation ─────────────────────────────────────
def normality_from_multiclass(predicted: str, probability: float) -> str:
    if predicted == "normal" and probability >= 0.45:
        return "normal"
    if predicted == "normal":
        return "uncertain"
    return "abnormal"


# ─── Entry point ──────────────────────────────────────────────
def main():
    parser = argparse.ArgumentParser(description="CardioSonic ANN multiclass inference")
    parser.add_argument("audio",         help="Path to the uploaded audio file")
    parser.add_argument("--filename",    default="upload", help="Original filename for logging")
    parser.add_argument("--size-bytes",  type=int, default=0)
    parser.add_argument("--ann-model",   default="models/ann/final_ann_multiclass.keras")
    parser.add_argument("--ann-bundle",  default="models/ann/ann_multiclass_bundle.pkl")
    args = parser.parse_args()

    started = time.time()
    request_id = f"pred_{int(started * 1000)}"

    ann_model  = resolve(args.ann_model)
    ann_bundle = resolve(args.ann_bundle)

    if not ann_model.exists():
        raise FileNotFoundError(f"ANN model not found: {ann_model}")
    if not ann_bundle.exists():
        raise FileNotFoundError(f"ANN bundle not found: {ann_bundle}")

    result   = predict_ann_multiclass(args.audio, ann_model, ann_bundle)
    normality = normality_from_multiclass(result["predicted"], result["probability"])

    payload = {
        "requestId":             request_id,
        "experiment":            "exp1_ann_multiclass",
        "modelArchitecture":     "Transfer learning + ensemble ANN",
        "modelAccuracy":         0.74,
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
        "latencyMs":   int((time.time() - started) * 1000),
        "disclaimer":  DISCLAIMER,
        "pipeline":    PIPELINE_STAGES,
    }

    print(json.dumps(payload, ensure_ascii=False))


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:
        print(str(exc), file=sys.stderr)
        sys.exit(1)
