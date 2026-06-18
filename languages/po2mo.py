#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Compile les fichiers .po de ce dossier en .mo (sans dépendance à gettext/msgfmt).

Usage :
    python3 po2mo.py            # compile tous les .po du dossier courant
    python3 po2mo.py fichier.po # compile un fichier précis

Workflow de traduction :
    1. Éditez les .po (avec Poedit, ou à la main).
    2. Lancez ce script pour régénérer les .mo correspondants.
    3. WordPress charge automatiquement le .mo correspondant à la langue du site.
"""
import os, sys, re, struct, glob

def parse_po(path):
    """Retourne un dict { key_bytes: value_bytes } (clé '' = en-tête)."""
    entries = {}
    msgid = msgid_plural = None
    msgstr = {}
    cur = None  # 'msgid' | 'msgid_plural' | ('msgstr', index)
    buf = []

    def flush():
        nonlocal msgid, msgid_plural, msgstr
        if msgid is None:
            return
        if msgid_plural is not None:
            key = (msgid + '\x00' + msgid_plural).encode('utf-8')
            parts = [msgstr.get(i, '') for i in sorted(msgstr)]
            val = '\x00'.join(parts).encode('utf-8')
        else:
            key = msgid.encode('utf-8')
            val = msgstr.get(0, '').encode('utf-8')
        entries[key] = val
        msgid = msgid_plural = None
        msgstr = {}

    def unquote(line):
        m = re.search(r'"(.*)"\s*$', line)
        if not m:
            return ''
        s = m.group(1)
        return (s.replace('\\n', '\n').replace('\\t', '\t')
                 .replace('\\"', '"').replace('\\\\', '\\'))

    with open(path, encoding='utf-8') as f:
        for raw in f:
            line = raw.rstrip('\n')
            stripped = line.strip()
            if stripped.startswith('#') or stripped == '':
                continue
            if stripped.startswith('msgid_plural'):
                if cur == 'msgid':
                    msgid = ''.join(buf)
                cur = 'msgid_plural'; buf = [unquote(stripped)]
            elif stripped.startswith('msgid'):
                # nouvelle entrée
                if cur is not None:
                    if cur == 'msgid':
                        msgid = ''.join(buf)
                    elif cur == 'msgid_plural':
                        msgid_plural = ''.join(buf)
                    elif isinstance(cur, tuple):
                        msgstr[cur[1]] = ''.join(buf)
                    flush()
                cur = 'msgid'; buf = [unquote(stripped)]
            elif stripped.startswith('msgstr['):
                if cur == 'msgid':
                    msgid = ''.join(buf)
                elif cur == 'msgid_plural':
                    msgid_plural = ''.join(buf)
                elif isinstance(cur, tuple):
                    msgstr[cur[1]] = ''.join(buf)
                idx = int(re.search(r'\[(\d+)\]', stripped).group(1))
                cur = ('msgstr', idx); buf = [unquote(stripped)]
            elif stripped.startswith('msgstr'):
                if cur == 'msgid':
                    msgid = ''.join(buf)
                elif cur == 'msgid_plural':
                    msgid_plural = ''.join(buf)
                cur = ('msgstr', 0); buf = [unquote(stripped)]
            elif stripped.startswith('"'):
                buf.append(unquote(stripped))
        # dernière entrée
        if cur is not None:
            if cur == 'msgid':
                msgid = ''.join(buf)
            elif cur == 'msgid_plural':
                msgid_plural = ''.join(buf)
            elif isinstance(cur, tuple):
                msgstr[cur[1]] = ''.join(buf)
            flush()
    return entries

def write_mo(path, entries):
    items = sorted(entries.items(), key=lambda kv: kv[0])
    n = len(items)
    otable = 28
    ttable = otable + n * 8
    start = ttable + n * 8
    blob = bytearray()
    keytab, valtab = [], []
    for k, _ in items:
        keytab.append((len(k), start + len(blob))); blob += k + b'\x00'
    for _, v in items:
        valtab.append((len(v), start + len(blob))); blob += v + b'\x00'
    out = bytearray()
    out += struct.pack('<IIIIIII', 0x950412de, 0, n, otable, ttable, 0, start)
    for length, off in keytab:
        out += struct.pack('<II', length, off)
    for length, off in valtab:
        out += struct.pack('<II', length, off)
    out += blob
    with open(path, 'wb') as f:
        f.write(out)

def main():
    here = os.path.dirname(os.path.abspath(__file__))
    targets = sys.argv[1:] or sorted(glob.glob(os.path.join(here, '*.po')))
    for po in targets:
        mo = po[:-3] + '.mo'
        entries = parse_po(po)
        write_mo(mo, entries)
        print('compiled %s -> %s (%d strings)' % (os.path.basename(po), os.path.basename(mo), len(entries)))

if __name__ == '__main__':
    main()
