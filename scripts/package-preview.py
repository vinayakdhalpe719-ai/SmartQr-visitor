"""Build a reproducible V2 deployment ZIP using only allowlisted tracked files."""

import argparse
import re
import subprocess
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo


ROOT = Path(__file__).resolve().parents[1]
ROOT_FILES = {
    ".htaccess", "index.php", "register.php", "pass.php", "privacy.php", "staff-access.php", "kiosk.php", "invitation.php",
    "config/database.php", "config/settings.php",
}
RUNTIME_FILES = re.compile(
    r"(?:admin|includes)/[a-z-]+\.php|assets/css/[a-z-]+\.css|"
    r"assets/js/(?:vendor/)?[a-zA-Z-]+\.(?:js|LICENSE)|"
    r"assets/fonts/[a-z-]+\.(?:woff2|LICENSE)"
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    output = parser.parse_args().output.resolve()
    tracked = subprocess.check_output(["git", "ls-files", "-z"], cwd=ROOT)
    files = sorted(path for path in tracked.decode().split("\0")
                   if path in ROOT_FILES or RUNTIME_FILES.fullmatch(path))
    if set(files).intersection(ROOT_FILES) != ROOT_FILES:
        parser.error("Checkout is missing a required runtime path")
    if output.exists():
        parser.error("Output already exists")
    for path in files:
        source = ROOT / path
        if source.is_symlink() or not source.is_file():
            parser.error(f"Expected a regular source file at {path}")
    with ZipFile(output, mode="x", compression=ZIP_DEFLATED) as archive:
        for path in files:
            entry = ZipInfo(path)
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, (ROOT / path).read_bytes(), compress_type=ZIP_DEFLATED)
    print(f"Packaged {len(files)} tracked runtime and license files.")


if __name__ == "__main__":
    main()
