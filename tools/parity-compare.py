#!/usr/bin/env python3
"""Compare parity snapshots: base1 and base2 (host site alone) against `with` (Ace Events loaded).

usage: parity-compare.py <snap-dir> [ignore-file] [--handover Name ...]
(expects base1/, base2/, with/ made by a run script, each with state.json, optional admin.json
and pages/; ignore-file holds one regex per line,
host-specific noise such as rotating panels, removed from pages before comparing; each
--handover name marks host callbacks that may be unhooked when a piece moves to Ace Events,
whose own callbacks and the host's configuration file may then appear)

A difference counts only when base1 and base2 agree and `with` differs: anything that already
moves between two plain runs is noise (time, nonces, rotation) and is reported as such.
"""
import json, re, sys, pathlib

NOISE = [
    (re.compile(r'DTSTAMP:\d{8}T\d{6}Z'), 'DTSTAMP:X'),
    (re.compile(r'(nonce["\'=:\s]+)[0-9a-f]{10}', re.I), r'\1X'),
    (re.compile(r'"_?wpnonce"?\s*[:=]\s*"?[0-9a-f]{10}', re.I), 'nonce=X'),
    (re.compile(r'([?&]ver=)[\w.-]+'), r'\1X'),
]

EXTRA = []
HANDOVER = []

def ours(x):
    return 'ace-events' in x.lower() or 'AceEvents' in x

def norm(text):
    for rx, rep in NOISE + EXTRA:
        text = rx.sub(rep, text)
    return text

def flat(obj, path='', out=None):
    out = {} if out is None else out
    if isinstance(obj, dict):
        for k, v in obj.items():
            flat(v, f'{path}/{k}', out)
    elif isinstance(obj, list) and path.startswith('/hooks'):
        out[path] = sorted(map(str, obj))
    elif isinstance(obj, list):
        for i, v in enumerate(obj):
            flat(v, f'{path}[{i}]', out)
    else:
        out[path] = obj
    return out

def main(d):
    d = pathlib.Path(d)
    def load(k):
        data = json.loads((d / k / 'state.json').read_text() or '{}')
        admin = d / k / 'admin.json'  # Admin menus and list-table columns, when captured.
        if admin.exists():
            data['admin'] = json.loads(admin.read_text() or '{}')
        return flat(data)
    s = {k: load(k) for k in ('base1', 'base2', 'with')}
    real, noise, ours_list = [], [], []
    for key in sorted(set().union(*s.values())):
        b1, b2, w = (s[k].get(key, '<absent>') for k in ('base1', 'base2', 'with'))
        if b1 != b2:
            noise.append(key)
        elif b1 == '<absent>' and ('ace-events' in key or key.startswith('/hooks/ace_events_')):
            ours_list.append(f'{key}: {w}')
        elif w != b1:
            if isinstance(w, list) or isinstance(b1, list):
                before = set(b1 if isinstance(b1, list) else [])
                after = set(w if isinstance(w, list) else [])
                added, removed = after - before, before - after
                if all(ours(x) for x in added) and all(any(h in x for h in HANDOVER) for x in removed):
                    ours_list.append(f'{key}: +{sorted(added)} -{sorted(removed)}')
                    continue
            real.append(f'{key}\n    before: {str(b1)[:300]}\n    with:   {str(w)[:300]}')
    pages = sorted((d / 'base1' / 'pages').glob('*.url'))
    for u in pages:
        n = u.stem
        url = u.read_text().strip()
        b1, b2, w = (norm((d / k / 'pages' / f'{n}.out').read_text(errors='replace')) for k in ('base1', 'base2', 'with'))
        if b1 != b2:
            noise.append(f'page {url}')
        elif w != b1:
            real.append(f'page {url} ({len(b1)} -> {len(w)} bytes)')
        elif not b1.strip():
            real.append(f'page {url} rendered empty in every run')
    print(f'state keys: {len(s["base1"])}, pages: {len(pages)}')
    print(f'\nREAL DIFFERENCES ({len(real)})'); [print(' -', r) for r in real]
    print(f'\nAce Events and hand-over hooks only ({len(ours_list)})'); [print(' -', r) for r in ours_list]
    print(f'\nNOISE between two plain runs ({len(noise)})'); [print(' -', r) for r in noise[:60]]
    return 1 if real else 0

if __name__ == '__main__':
    argv = sys.argv[1:]
    if '--handover' in argv:
        i = argv.index('--handover')
        HANDOVER[:] = argv[i + 1:]
        argv = argv[:i]
    sys.argv = [sys.argv[0]] + argv
    if len(sys.argv) > 2:
        EXTRA[:] = [(re.compile(l.rstrip('\n'), re.S), '') for l in open(sys.argv[2]) if l.strip() and not l.startswith('#')]
    sys.exit(main(sys.argv[1]))
