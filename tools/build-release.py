#!/usr/bin/env python3
"""Build the Ace Events release ZIP: dist/ace-events-VERSION.zip.

Only the files in MANIFEST go in. Entries are sorted and carry a fixed time and mode, so the same
source always builds the same SHA-256. Prints the path and the SHA-256.

    python3 tools/build-release.py
"""
import hashlib
import pathlib
import re
import sys
import zipfile

ROOT = pathlib.Path(__file__).resolve().parent.parent
MANIFEST = ['LICENSE', 'readme.txt', 'ace-events.php', 'includes', 'assets']
SKIP = re.compile(r'(^|/)(\.|__pycache__|.*\.map$|.*~$)')
STAMP = (2026, 1, 1, 0, 0, 0)


def version() -> str:
    head = (ROOT / 'ace-events.php').read_text(encoding='utf-8')
    found = re.search(r'^\s*\*\s*Version:\s*(\S+)', head, re.M)
    stable = re.search(r'^Stable tag:\s*(\S+)', (ROOT / 'readme.txt').read_text(encoding='utf-8'), re.M)
    const = re.search(r"define\(\s*'ACE_EVENTS_VERSION',\s*'([^']+)'", head)
    values = {found and found.group(1), stable and stable.group(1), const and const.group(1)}
    if len(values) != 1 or None in values:
        sys.exit('Version mismatch between the plugin header, ACE_EVENTS_VERSION and Stable tag: %s' % values)
    return values.pop()


def files() -> list:
    out = []
    for name in MANIFEST:
        path = ROOT / name
        if not path.exists():
            sys.exit('Missing from the manifest: ' + name)
        items = [path] if path.is_file() else [p for p in path.rglob('*') if p.is_file()]
        out += [p for p in items if not SKIP.search(p.relative_to(ROOT).as_posix())]
    return sorted(out, key=lambda p: p.relative_to(ROOT).as_posix())


def main() -> None:
    ver = version()
    dest = ROOT / 'dist' / ('ace-events-%s.zip' % ver)
    dest.parent.mkdir(exist_ok=True)
    with zipfile.ZipFile(dest, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        for path in files():
            info = zipfile.ZipInfo('ace-events/' + path.relative_to(ROOT).as_posix(), STAMP)
            info.external_attr = 0o644 << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            zf.writestr(info, path.read_bytes())
    print(dest)
    print(hashlib.sha256(dest.read_bytes()).hexdigest())


if __name__ == '__main__':
    main()
