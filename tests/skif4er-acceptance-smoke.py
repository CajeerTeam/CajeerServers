#!/usr/bin/env python3
"""Executable fail-closed regression for strict identity acceptance; never claims staging success."""
from pathlib import Path
import os
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
checks=0
def refuse(cmd, env=None):
    global checks
    completed=subprocess.run(cmd,cwd=ROOT,env=env,capture_output=True,text=True,timeout=15)
    if completed.returncode==0:raise RuntimeError('Acceptance incorrectly passed without required input')
    checks+=1

clean={k:v for k,v in os.environ.items() if not k.startswith(('CAJEER_PG_TEST','CAJEER_SKIF4ER_','SKIF4ER_ID_','OIDC_FIXTURE_'))}
refuse(['php','scripts/verify-skif4er-live.php'],clean)
refuse(['php','tests/skif4er-oidc-full-postgres.php'],clean)
refuse(['python3','tests/skif4er-oidc-full-postgres.py'],clean)
with tempfile.TemporaryDirectory(prefix='cajeer-acceptance-gate-') as name:
    root=Path(name)
    (root/'bin').mkdir();(root/'bin/cajeer').write_text('#!/bin/sh\nexit 0\n')
    (root/'.release-candidate.json').write_text('{}\n')
    env=clean|{'CAJEER_SKIF4ER_ACCEPT_ISSUER':'https://localhost'}
    refuse(['php','scripts/verify-skif4er-live.php',str(root)],env)
    env['CAJEER_SKIF4ER_ACCEPT_ISSUER']='https://provider.test'
    refuse(['php','scripts/verify-skif4er-live.php',str(root)],env)
# The Python harness itself also rejects a non-isolated (potentially destructive) DB.
print(f'SkiF4er identity acceptance gate: {checks} fail-closed checks passed.')
