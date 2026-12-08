#!/usr/bin/env python3
"""Validate foundation metadata and tracked-file hygiene without running PHP."""
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]

def require(condition, message):
    if not condition:
        raise ValueError(message)

# project.json's "phase" (docs/VERSIONING.md, "project.json's phase"; Phase 6 task 33): what the version is. A test
# build (-rc.N) is "release-candidate" and a release (MAJOR.MINOR.PATCH) "released"; a -dev version, development after
# a release, keeps either.
PHASES = ('release-candidate', 'released')

def phase_problem(version, phase):
    """Why the phase does not fit the version, or None when it does."""
    if phase not in PHASES:
        return 'project.json phase must be one of: ' + ', '.join(PHASES)
    if re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+-rc\.[1-9][0-9]*', version) and phase != 'release-candidate':
        return 'A test build (-rc.N) has the phase release-candidate'
    if re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+', version) and phase != 'released':
        return 'A release (MAJOR.MINOR.PATCH) has the phase released'
    return None

# The approval flags (maintenance task 23, Jim's decisions of 2026-12-05): public game hosting is approved by the
# maintainer as of 1.1.0, so public_game_hosting_approved is true from 1.1.0 on and false before it; the license is
# noncommercial, so commercial_use_approved stays false. Versions compare as docs/VERSIONING.md orders them (and
# Version::compare() in src/Version.php): -dev before its test builds, the test builds in order, the release last.
HOSTING_APPROVED_FROM = '1.1.0'

def version_key(version):
    """The version's place in the order, or None when it is not MAJOR.MINOR.PATCH, -dev or -rc.N."""
    match = re.fullmatch(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:(-dev)|-rc\.([1-9][0-9]*))?', str(version))
    if not match:
        return None
    major, minor, patch, dev, rc = match.groups()
    stage = (0, 0) if dev else (1, int(rc)) if rc else (2, 0)
    return (int(major), int(minor), int(patch)) + stage

def approval_problem(version, hosting, commercial):
    """Why the approval flags do not fit the version, or None when they do."""
    if commercial is not False:
        return 'commercial_use_approved must stay false: the license is noncommercial'
    key = version_key(version)
    if key is None:
        return 'Version must be MAJOR.MINOR.PATCH, -dev or -rc.N'
    approved = key >= version_key(HOSTING_APPROVED_FROM)
    if hosting is not approved:
        return ('public_game_hosting_approved must be ' + ('true' if approved else 'false') + ' for ' + version +
                ': public game hosting is approved by the maintainer as of ' + HOSTING_APPROVED_FROM)
    return None

def validate():
    meta = json.loads((ROOT / 'project.json').read_text())
    require(meta['schema_version'] == 1, 'Unsupported project metadata schema')
    require(meta['name'] == 'Legend of the Green Dragon - Resurrection', 'Project name mismatch')
    require(meta['repository'] == 'jimlunsford/legend-of-the-green-dragon-resurrection', 'Repository mismatch')
    require(meta['intended_visibility'] == 'public' and meta['default_branch'] == 'main', 'Repository policy mismatch')
    # Resurrection's version is set in src/Version.php (docs/VERSIONING.md); tests/tooling/test_version.py checks the docs.
    code = re.findall(r"const string CURRENT = '([^']*)';", (ROOT / 'src/Version.php').read_text())
    require(len(code) == 1 and meta['version'] == code[0], 'project.json version must match src/Version.php')
    require(re.fullmatch(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(-dev|-rc\.[1-9][0-9]*)?', meta['version']) is not None, 'Version must be MAJOR.MINOR.PATCH, -dev or -rc.N')
    problem = phase_problem(meta['version'], meta['phase'])
    require(problem is None, problem)
    problem = approval_problem(meta['version'], meta['public_game_hosting_approved'], meta['commercial_use_approved'])
    require(problem is None, problem)
    require(meta['archive_modules_imported'] == 0, 'Foundation excludes extra archive modules')
    base = json.loads((ROOT / 'docs/provenance/baseline.json').read_text())
    require(base['commit'] == 'bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2', 'Core source SHA mismatch')
    require(base['tree'] == '4013a0ccc5227e87cd7a22de00b7c322d7aa237c' and base['files'] == 417, 'Baseline metadata mismatch')
    require(base['tag'] == meta['baseline_tag'] == 'historical-source-1.1.2', 'Baseline tag mismatch')
    required = ['README.md','docs/PROVENANCE.md','docs/SECURITY.md','docs/CONTRIBUTING.md','LICENSE.txt']
    required += ['docs/'+n+'.md' for n in ['VERSIONING','LICENSING-AND-PROVENANCE','MODULE-POLICY','SECURITY-STATUS','COMPATIBILITY-STATUS','MODERNIZATION-PRINCIPLES','CHARACTERIZATION-PLAN','DESCENDANT-RESEARCH']]
    for name in required:
        require((ROOT/name).is_file(), 'Required document missing: '+name)
    tracked = subprocess.check_output(['git','-C',str(ROOT),'ls-files','-z']).split(b'\0')
    checked = 0
    for raw in tracked:
        if not raw:
            continue
        name = raw.decode(); p = PurePosixPath(name); b = (ROOT/name).read_bytes()
        require(p.name not in {'dbconnect.php','.env','prefixes.php'}, 'Generated configuration tracked: '+name)
        require(not p.name.startswith('sess_') and '.runtime' not in p.parts, 'Runtime state tracked: '+name)
        require(not re.search(r'\.(?:key|pem|sqlite3?|dump|sql\.(?:gz|bz2|xz))$',name,re.I), 'Sensitive data artifact tracked: '+name)
        require(not (p.name.startswith('.env.') and p.name != '.env.example'), 'Environment secrets tracked: '+name)
        # Conservative credential signatures. This is a guardrail, not a secret-scanner certification.
        require(not re.search(rb'-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----',b), 'Private key signature: '+name)
        require(not re.search(rb'\b(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,})\b',b), 'GitHub token signature: '+name)
        require(not re.search(rb'^\s*\$DB_PASS\s*=\s*[\'\"][^\'\"\r\n]+[\'\"]\s*;',b,re.M), 'Literal database credential: '+name)
        if name.endswith('.json'):
            json.loads(b)
        checked += 1
    return {'status':'PASS','tracked_files_checked':checked,'metadata_schema':1,'scope':'foundation integrity and hygiene, not application compatibility or security approval'}

if __name__ == '__main__':
    try:
        print(json.dumps(validate(),indent=2))
    except (ValueError,KeyError,OSError,subprocess.CalledProcessError) as exc:
        print('FAIL: '+str(exc),file=sys.stderr)
        sys.exit(1)
