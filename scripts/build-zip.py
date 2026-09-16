#!/usr/bin/env python3
"""Build nimdai-cara-chat.zip from the current checkout for upload as a
GitHub Release asset.

Usage: python3 scripts/build-zip.py [output_path]
       defaults to ./nimdai-cara-chat.zip in the repo root.

The zip contains the plugin's runtime files at the zip root, NOT nested
under nimdai-cara-chat/. This is what WordPress expects when you do
"Plugins → Add New → Upload Plugin" — WP unzips and looks for the
plugin header in the top-level PHP file.

Uses Python's stdlib zipfile module instead of the ``zip`` CLI so it
runs on any host with Python3 (no apt-get zip, no BusyBox quirk).
"""
from __future__ import annotations

import os
import sys
import zipfile
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parent.parent
OUTPUT = Path(sys.argv[1]) if len(sys.argv) > 1 else REPO_ROOT / "nimdai-cara-chat.zip"

# Names that should NOT ship in the distribution zip — they're for
# developers working on the repo, not admins installing the plugin.
EXCLUDE_TOP = {
    ".git", ".github", ".gitignore", "scripts",
    "CHANGELOG.md", "CONTRIBUTING.md", "LICENSE", "README.md",
    "tests", "phpunit.xml", "composer.json", "composer.lock",
    "node_modules", "package.json", "package-lock.json",
    "nimdai-cara-chat.zip", "build", "dist",
    ".DS_Store", "Thumbs.db", ".vscode", ".idea",
}

# File extensions to skip anywhere in the tree.
EXCLUDE_EXT = {".zip"}


def main() -> int:
    if OUTPUT.exists():
        OUTPUT.unlink()

    files_added = 0
    with zipfile.ZipFile(OUTPUT, "w", compression=zipfile.ZIP_DEFLATED) as zf:
        # Top-level files and dirs (we recurse into allowed dirs).
        for entry in sorted(REPO_ROOT.iterdir()):
            if entry.name in EXCLUDE_TOP:
                continue
            if entry.is_file():
                if entry.suffix in EXCLUDE_EXT:
                    continue
                zf.write(entry, arcname=entry.name)
                files_added += 1
            elif entry.is_dir():
                for root, dirs, files in os.walk(entry):
                    # Skip excluded dirs in-place to avoid descending into them.
                    dirs[:] = [d for d in dirs if d not in EXCLUDE_TOP]
                    for f in sorted(files):
                        full = Path(root) / f
                        if full.suffix in EXCLUDE_EXT:
                            continue
                        arc = full.relative_to(REPO_ROOT)
                        zf.write(full, arcname=str(arc))
                        files_added += 1

    size = OUTPUT.stat().st_size
    print(f"Built {OUTPUT} ({size:,} bytes, {files_added} files)")
    return 0


if __name__ == "__main__":
    sys.exit(main())