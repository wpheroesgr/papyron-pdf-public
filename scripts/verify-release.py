#!/usr/bin/env python3
"""Verify clean Papyron package bytes against source; emit detached identity evidence."""
import argparse, hashlib, json, pathlib, subprocess, zipfile
p = argparse.ArgumentParser()
p.add_argument('candidate'); p.add_argument('--source', required=True); p.add_argument('--write-manifest', action='store_true')
a = p.parse_args(); candidate = pathlib.Path(a.candidate); source = pathlib.Path(a.source)
roots = {'assets', 'includes', 'languages', 'templates'}
required = {'papyron-pdf.php', 'uninstall.php', 'readme.txt', 'LICENSE'}
def allowed(name):
    parts = pathlib.PurePosixPath(name).parts
    return bool(parts) and '..' not in parts and not name.startswith('/') and (parts[0] in roots or name in required) and not any(x.startswith('.') for x in parts)
def digest(data): return hashlib.sha256(data).hexdigest()
expected = {str(f.relative_to(source)): f.read_bytes() for root in roots for f in (source / root).rglob('*') if f.is_file() and f.name != '.DS_Store'}
expected.update({n: (source / n).read_bytes() for n in required})
if candidate.is_dir():
    actual = {str(f.relative_to(candidate)): f.read_bytes() for f in candidate.rglob('*') if f.is_file()}
else:
    with zipfile.ZipFile(candidate) as z:
        names = [i.filename for i in z.infolist() if not i.is_dir()]
        assert len(names) == len(set(names)), 'Duplicate ZIP entry'
        assert all(n.startswith('papyron-pdf/') for n in names), 'Unexpected ZIP root'
        actual = {n.removeprefix('papyron-pdf/'): z.read(n) for n in names}
assert set(actual) == set(expected), f'Missing/extra files: {set(actual) ^ set(expected)}'
for name, data in actual.items():
    assert allowed(name), f'Forbidden package path: {name}'
    assert data, f'Empty file: {name}'
    assert data == expected[name], f'Copy/archive corruption: {name}'
record = {'files': {n: digest(v) for n, v in sorted(actual.items())}, 'file_count': len(actual)}
try:
    record['commit'] = subprocess.check_output(['git', '-C', str(source), 'rev-parse', 'HEAD'], text=True).strip()
    record['dirty'] = bool(subprocess.check_output(['git', '-C', str(source), 'status', '--porcelain'], text=True).strip())
except subprocess.CalledProcessError:
    record['commit'] = None; record['dirty'] = None
if candidate.is_file():
    record['archive_sha256'] = digest(candidate.read_bytes())
    if a.write_manifest:
        target = pathlib.Path(str(candidate) + '.manifest.json')
        with target.open('x') as out: json.dump(record, out, indent=2); out.write('\n')
        with pathlib.Path(str(candidate) + '.sha256').open('x') as out: out.write(record['archive_sha256'] + '  ' + candidate.name + '\n')
print(f'Verified {len(actual)} nonempty package files, byte-identical to source.')
