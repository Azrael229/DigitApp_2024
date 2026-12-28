"""Registra el mensaje del commit y aumenta la versión de corrección."""
import datetime
import json
import os
from pathlib import Path
import re
import subprocess
import sys

root = Path(__file__).resolve().parents[1]
message = os.environ.get("DIGITAPP_RESUMEN", "").strip()
if not message and len(sys.argv) > 1:
    message = next((line.strip() for line in Path(sys.argv[1]).read_text(encoding="utf-8-sig").splitlines()
                    if line.strip() and not line.startswith("#")), "")
if not message:
    files = subprocess.check_output(["git", "diff", "--cached", "--name-only"], cwd=root, encoding="utf-8").splitlines()
    areas = sorted({path.split("/")[1] if path.startswith("backend/") else path.split("/")[0]
                    for path in files if path not in ("CHANGELOG.md", "docs/publicaciones.json", "backend/auth/config.php")})
    message = "Actualización de " + (", ".join(areas) if areas else "la aplicación")
config = root / "backend/auth/config.php"
source = config.read_text(encoding="utf-8")
pattern = r"(?<=const DIGITAPP_VERSION = ')[0-9]+\.[0-9]+\.[0-9]+(?=';)"
match = re.search(pattern, source)
if not match:
    raise SystemExit("No se encontró la versión de DigitApp.")
major, minor, patch = map(int, match.group().split("."))
version = f"{major}.{minor}.{patch + 1}"
releases = root / "docs/publicaciones.json"
entries = json.loads(releases.read_text(encoding="utf-8")) if releases.exists() else []
entries.insert(0, {"version": version, "fecha": datetime.date.today().isoformat(), "mensaje": message})
config.write_text(source[:match.start()] + version + source[match.end():], encoding="utf-8")
releases.write_text(json.dumps(entries, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
log = root / "CHANGELOG.md"
heading, rest = log.read_text(encoding="utf-8").split("\n", 1)
log.write_text(f"{heading}\n\n## {version} — {entries[0]['fecha']}\n\n- {message}\n{rest}", encoding="utf-8")
subprocess.run(["git", "add", "--", "backend/auth/config.php", "docs/publicaciones.json", "CHANGELOG.md"],
               cwd=root, check=True)
