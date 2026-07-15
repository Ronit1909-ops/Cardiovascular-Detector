import importlib
import json
import sys

PACKAGES = {
    "runtime": {
        "numpy": ("1.26", "2.5"),
        "scipy": ("1.11", "1.17"),
        "sklearn": ("1.5", "1.8"),
        "librosa": ("0.10", "0.12"),
        "tensorflow": ("2.16", "2.22"),
    },
    "training_transfer": {
        "imbalanced-learn": ("imblearn", "0.12", "0.15"),
        "scikit-image": ("skimage", "0.24", "0.26"),
        "tensorflow-hub": ("tensorflow_hub", "0.16", "0.17"),
        "keras-tuner": ("keras_tuner", "1.4", "1.5"),
        "xgboost": ("xgboost", "2.0", "3.3"),
    },
}


def version_tuple(value):
    parts = []
    for piece in str(value).split("."):
        digits = "".join(ch for ch in piece if ch.isdigit())
        if digits == "":
            break
        parts.append(int(digits))
    return tuple(parts)


def main():
    runtime_rows = []
    training_rows = []
    runtime_ok = True
    training_ok = True

    for package, (low, high) in PACKAGES["runtime"].items():
        try:
            module = importlib.import_module(package)
            version = getattr(module, "__version__", "unknown")
            in_range = version_tuple(low) <= version_tuple(version) < version_tuple(high)
            runtime_ok = runtime_ok and in_range
            runtime_rows.append({"package": package, "version": version, "ok": in_range, "range": f">={low},<{high}"})
        except Exception as exc:
            runtime_ok = False
            runtime_rows.append({"package": package, "version": None, "ok": False, "range": f">={low},<{high}", "error": str(exc)})

    for display_name, (module_name, low, high) in PACKAGES["training_transfer"].items():
        try:
            module = importlib.import_module(module_name)
            version = getattr(module, "__version__", "unknown")
            in_range = version_tuple(low) <= version_tuple(version) < version_tuple(high)
            training_ok = training_ok and in_range
            training_rows.append({"package": display_name, "version": version, "ok": in_range, "range": f">={low},<{high}"})
        except Exception as exc:
            training_ok = False
            training_rows.append({"package": display_name, "version": None, "ok": False, "range": f">={low},<{high}", "error": str(exc)})

    print(json.dumps({
        "ok": runtime_ok,
        "runtimeOk": runtime_ok,
        "trainingTransferOk": training_ok,
        "runtime": runtime_rows,
        "trainingTransfer": training_rows,
        "note": "runtime is enough for the copied ANN model; trainingTransfer is needed to retrain/export the transfer-learning stack."
    }, indent=2))
    return 0 if runtime_ok else 1


if __name__ == "__main__":
    sys.exit(main())
