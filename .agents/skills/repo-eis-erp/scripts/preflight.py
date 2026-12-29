import argparse
from pathlib import Path


def main():
    parser = argparse.ArgumentParser(description="Read-only EIS-ERP structure check; exits 0 ready, 2 missing/invalid.")
    parser.add_argument("--repo", default=".", help="Repository root")
    args = parser.parse_args()
    root = Path(args.repo).resolve()
    expected = ["public/supplies", "public/procure", "tests", "database/migrations"]
    missing = [item for item in expected if not (root / item).is_dir()]
    for item in missing:
        print("Missing: " + item)
    if not missing:
        print("Repository structure ready; no application code executed.")
    return 2 if missing else 0


if __name__ == "__main__":
    raise SystemExit(main())
