"""
Export deployable transfer-learning artifacts after retraining.

Your notebook currently saves only:
  - meta_learner.pkl
  - label_encoder.pkl
  - oof_statistical.npy
  - oof_yamnet.npy

For uploaded-audio prediction, also save the fitted production objects trained on
the full training set:
  - statistical_model.pkl
  - statistical_selector.pkl
  - statistical_scaler.pkl
  - yamnet_model.pkl
  - yamnet_scaler.pkl

Add joblib.dump(...) calls in the notebook after fitting final full-data base
models. Do not save only cross-validation fold objects unless you intentionally
serve a fold ensemble.
"""

from pathlib import Path


def print_required_artifacts(output_dir="models/transfer"):
    root = Path(output_dir)
    required = [
        "meta_learner.pkl",
        "label_encoder.pkl",
        "statistical_model.pkl",
        "statistical_selector.pkl",
        "statistical_scaler.pkl",
        "yamnet_model.pkl",
        "yamnet_scaler.pkl",
    ]
    for name in required:
        status = "OK" if (root / name).exists() else "MISSING"
        print(f"{status:8} {root / name}")


if __name__ == "__main__":
    print_required_artifacts()
