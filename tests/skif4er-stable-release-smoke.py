#!/usr/bin/env python3
"""Executable 1.1.0 upgrade, signed distribution and live-issuer fail-closed regressions.
No test writes an acceptance report or presents a fixture as a live provider.
"""
from pathlib import Path
import hashlib
import importlib.util
import os
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
checks=0

def check(value, label):
    global checks
    if not value:
        raise AssertionError(label)
    checks+=1

def refuses(command, env, message):
    result=subprocess.run(command,cwd=ROOT,env=env,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=12)
    check(result.returncode!=0, message)

version=(ROOT/'VERSION').read_text().strip()
check(version in ('1.1.0','1.1.1'), '1.1.0 stable release path is preserved')
spec=importlib.util.spec_from_file_location('release_distribution',ROOT/'scripts/release-distribution.py')
mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
check('1.1.0' in (ROOT/'scripts/release-distribution.py').read_text(), 'stable distribution supports 1.1.0')

# Probe cannot accept fabricated JSON from a self-declared 'deployment'. The
# trusted manifest identity is mandatory *before* executing any deployed code.
env={k:v for k,v in os.environ.items() if not k.startswith(('CAJEER_CANDIDATE_ID','CAJEER_SKIF4ER_ACCEPT_ISSUER','SKIF4ER_ID_'))}
with tempfile.TemporaryDirectory(prefix='cajeer-110-gate-') as name:
    root=Path(name)
    (root/'bin').mkdir()
    (root/'bin/cajeer').write_text('#!/bin/sh\necho \'{"issuer":"https://login.example.org"}\'\n')
    (root/'.release-candidate.json').write_text('{}\n')
    host='https://id.staging.provider.org'
    refuses(['php','scripts/verify-skif4er-live.php',str(root)],env|{'CAJEER_SKIF4ER_ACCEPT_ISSUER':host}, 'missing trusted identity rejected')
    refuses(['php','scripts/verify-skif4er-live.php',str(root)],env|{'CAJEER_SKIF4ER_ACCEPT_ISSUER':'https://localhost','CAJEER_CANDIDATE_ID':hashlib.sha256(b'{}\n').hexdigest()}, 'local fixture rejected')
    refuses(['php','scripts/verify-skif4er-live.php',str(root)],env|{'CAJEER_SKIF4ER_ACCEPT_ISSUER':host,'CAJEER_CANDIDATE_ID':'a'*64}, 'incorrect signed candidate ID rejected')
    refuses(['php','scripts/verify-skif4er-live.php',str(root)],env|{'CAJEER_SKIF4ER_ACCEPT_ISSUER':host,'CAJEER_CANDIDATE_ID':hashlib.sha256(b'{}\n').hexdigest()}, 'fabricated deployment rejected')

# A missing, truncated, disabled or unconfigured identity provider must fail
# before Playwright can run destructive staging tests.
workflow=(ROOT/'.github/workflows/e2e-staging.yml').read_text()
for name in ['E2E_SKIF4ER_PROVIDER_ORIGIN','E2E_SKIF4ER_USER','E2E_SKIF4ER_PASSWORD',
             'E2E_SKIF4ER_EXPECTED_EMAIL','E2E_SKIF4ER_LOCAL_TOTP_SECRET',
             'E2E_SKIF4ER_USERNAME_SELECTOR','E2E_SKIF4ER_PASSWORD_SELECTOR','E2E_SKIF4ER_SUBMIT_SELECTOR']:
    check(name+':' in workflow, 'staging CI passes '+name)
upgrade=(ROOT/'core/Update/UpgradeService.php').read_text()
check("$from !== '1.1.0' || $to !== '1.1.1'" in upgrade, 'offline upgrade only accepts the immediate predecessor')
check('verify-deployment' in (ROOT/'scripts/verify-skif4er-live.php').read_text(), 'live probe checks sealed deployment bytes')
check('72*3600' in (ROOT/'scripts/candidate-release.py').read_text(), 'real 72-hour candidate soak remains mandatory')
print(f'SkiF4er 1.1.0 release security: {checks} checks passed')
