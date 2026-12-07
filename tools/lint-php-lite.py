#!/usr/bin/env python3
"""Very small PHP sanity check (no PHP needed): balanced (), [], {} inside <?php ... ?> blocks and closed strings."""
import sys, pathlib
def check(path):
    t = pathlib.Path(path).read_text(encoding='utf8', errors='ignore')
    i, n, php, stack, line = 0, len(t), False, [], 1
    pairs = {')': '(', ']': '[', '}': '{'}
    while i < n:
        c = t[i]
        if c == '\n': line += 1
        if not php:
            if t.startswith('<?php', i): php = True; i += 5; continue
            if t.startswith('<?=', i): php = True; i += 3; continue
            i += 1; continue
        if t.startswith('?>', i): php = False; i += 2; continue
        if t.startswith('//', i) or c == '#' and not t.startswith('#[', i):
            while i < n and t[i] != '\n' and not t.startswith('?>', i): i += 1
            continue
        if t.startswith('/*', i):
            j = t.find('*/', i + 2); 
            if j < 0: return f'{path}:{line}: unclosed /*'
            line += t.count('\n', i, j); i = j + 2; continue
        if t.startswith('<<<', i):
            import re
            m = re.match(r"<<<\s*['\"]?(\w+)['\"]?\r?\n", t[i:])
            if m:
                end = re.search(r'^\s*' + m.group(1) + r'\b', t[i + m.end():], re.M)
                if not end: return f'{path}:{line}: unclosed heredoc'
                seg = t[i:i + m.end() + end.end()]; line += seg.count('\n'); i += len(seg); continue
        if c in '\'"':
            q = c; j = i + 1
            while j < n and t[j] != q:
                if t[j] == '\\': j += 1
                j += 1
            if j >= n: return f'{path}:{line}: unclosed string'
            line += t.count('\n', i, j); i = j + 1; continue
        if c in '([{': stack.append((c, line))
        elif c in ')]}':
            if not stack or stack[-1][0] != pairs[c]: return f'{path}:{line}: unexpected {c}'
            stack.pop()
        i += 1
    if stack: return f'{path}:{stack[-1][1]}: unclosed {stack[-1][0]}'
    return None
bad = 0
for p in sys.argv[1:] or [str(x) for x in pathlib.Path('src').rglob('*.php')]:
    r = check(p)
    if r: print(r); bad += 1
print('OK' if not bad else f'{bad} file(s) with problems')
