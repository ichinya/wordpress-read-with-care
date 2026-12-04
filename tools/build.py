"""Stage the installable plugin and build its ZIP and SHA256 for GitHub Actions."""
import hashlib
import os
from pathlib import Path
import shutil
import tempfile
import zipfile

from svn_deploy import MAIN, SLUG, plugin_version, validate


def main():
    root = Path(__file__).resolve().parents[1]
    output = root / "dist"
    output.mkdir(exist_ok=True)
    package = Path(tempfile.mkdtemp(prefix="build-", dir=output)) / SLUG
    package.mkdir()
    for name in (MAIN, "avela.php", "readme.txt", "LICENSE"):
        shutil.copy2(root / name, package / name, follow_symlinks=False)
    for directory in ("includes", "assets", "languages", "blocks", "templates"):
        shutil.copytree(root / directory, package / directory, symlinks=True)

    payload = validate(package)
    version = plugin_version(payload)
    archive = output / f"{SLUG}-{version}.zip"
    with zipfile.ZipFile(archive, "w") as bundle:
        for name, content in sorted(payload.items()):
            entry = zipfile.ZipInfo(f"{SLUG}/{name}")
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            bundle.writestr(entry, content, compress_type=zipfile.ZIP_DEFLATED)
    checksum = hashlib.sha256(archive.read_bytes()).hexdigest()
    archive.with_suffix(".zip.sha256").write_text(f"{checksum}  {archive.name}\n", encoding="ascii")
    print(f"{archive.name}: {len(payload)} files, sha256 {checksum}")
    if "GITHUB_OUTPUT" in os.environ:
        with open(os.environ["GITHUB_OUTPUT"], "a", encoding="utf-8") as result:
            print(f"archive={archive}", f"package={package}", sep="\n", file=result)


if __name__ == "__main__":
    main()
