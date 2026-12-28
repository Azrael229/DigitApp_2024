"""Prepara una versión antes del commit autorizado. No ejecuta commit ni push."""
import argparse
import datetime
import json
from pathlib import Path
import re
import subprocess

root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument("nivel", choices=["correccion", "menor", "mayor"])
parser.add_argument("resumen")
args = parser.parse_args()
config = root / "backend/auth/config.php"
source = config.read_text(encoding="utf-8")
pattern = r"(?<=const DIGITAPP_VERSION = ')[0-9]+\.[0-9]+\.[0-9]+(?=';)"
match = re.search(pattern, source)
if not match:
    raise SystemExit("No se encontró una versión válida.")
major, minor, patch = map(int, match.group().split("."))
if args.nivel == "mayor":
    major, minor, patch = major + 1, 0, 0
elif args.nivel == "menor":
    minor, patch = minor + 1, 0
else:
    patch += 1
version = f"{major}.{minor}.{patch}"
raw = subprocess.check_output(["git", "log", "--date=short", "--format=%H%x09%ad%x09%s"], cwd=root, encoding="utf-8")
history = [dict(zip(("commit", "fecha", "mensaje"), line.split("\t", 2))) for line in raw.splitlines()]
config.write_text(source[:match.start()] + version + source[match.end():], encoding="utf-8")
(root / "docs/historial-git.json").write_text(json.dumps(history, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
log = root / "CHANGELOG.md"
content = log.read_text(encoding="utf-8")
heading, rest = content.split("\n", 1)
log.write_text(f"{heading}\n\n## {version} — {datetime.date.today().isoformat()}\n\n{args.resumen}\n{rest}", encoding="utf-8")
print(version)
