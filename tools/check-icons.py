#!/usr/bin/env python3
"""Lists every icon name the store uses and checks each one against the icon service's published list.

Usage:  python3 tools/check-icons.py path/to/techzeeland-icons-docs.md
(Download the docs file from https://icons.rayaz.org — it ends with "All icon names".)
Names reported as MISSING are the ones to upload to the service (see icons-to-upload/).
"""
import re, sys, pathlib

root = pathlib.Path(__file__).resolve().parent.parent
used = {}
pats = [r"ui_icon\(\s*(?:\$[A-Za-z_]+\s*\?\s*)?'([a-z0-9-]+)'(?:\s*:\s*'([a-z0-9-]+)')?",
        r"social_icon\(\s*'([a-z0-9-]+)'", r"ico\('([a-z0-9-]+)'\)", r"(?<![-\w])zi-([a-z0-9-]+)\b",
        r"icon_names\(\)"]
for f in list((root / 'src').rglob('*.php')) + list((root / 'src').rglob('*.js')):
    t = f.read_text(encoding='utf8', errors='ignore')
    for p in pats[:4]:
        for m in re.finditer(p, t):
            for g in m.groups():
                if g and g not in ('x', 'zi'):
                    used.setdefault(g, set()).add(f.relative_to(root).as_posix())
            # always count 'x'
    for m in re.finditer(r"ui_icon\(\s*'x'|ico\('x'\)|zi-x\b", t):
        used.setdefault('x', set()).add(f.relative_to(root).as_posix())
# dynamic names used via variables (listed here so they are checked too)
for n in ('heart', 'heart-filled', 'snowflake', 'snowflake-off', 'google', 'facebook', 'instagram', 'youtube', 'tiktok', 'signal', 'whatsapp', 'messenger'):
    used.setdefault(n, set()).add('(dynamic)')

known = set()
if len(sys.argv) > 1:
    doc = pathlib.Path(sys.argv[1]).read_text(encoding='utf8')
    doc = doc[doc.index('## All icon names'):]
    known = set(re.findall(r'`(?:zi-)?([a-z0-9-]+)`', doc))
missing = sorted(n for n in used if known and n not in known)
print(f'{len(used)} icon names used by the store.')
for n in sorted(used):
    flag = '  MISSING' if n in missing else ''
    print(f'  {n:24s}{flag}')
if known:
    print('\nAll present in the service.' if not missing else f'\n{len(missing)} missing: ' + ', '.join(missing))
else:
    print('\n(no docs file given — pass the icons docs .md to check names)')
