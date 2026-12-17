#!/usr/bin/env python3
"""Disposable PostgreSQL + real TLS IdP + RSA/PKCE full flow; no network dependency."""
import base64
import http.server
import json
import os
from pathlib import Path
import ssl
import subprocess
import sys
import tempfile
import threading
from urllib.parse import parse_qs

ROOT = Path(__file__).resolve().parents[1]
if os.getenv('CAJEER_PG_TEST') != '1' or not os.getenv('CAJEER_PG_TEST_DATABASE', '').startswith('cajeer_test_'):
    sys.exit('Refused: run on a disposable CAJEER_PG_TEST database through acceptance-postgres.sh')

class Idp(http.server.BaseHTTPRequestHandler):
    def log_message(self, *_): pass
    def reply(self, body, status=200):
        data=json.dumps(body).encode()
        self.send_response(status)
        self.send_header('Content-Type','application/json')
        self.send_header('Cache-Control','no-store')
        self.send_header('Content-Length',str(len(data)))
        self.end_headers();self.wfile.write(data)
    def do_GET(self):
        issuer=f'https://localhost:{self.server.server_port}'
        if self.path=='/.well-known/openid-configuration':
            self.reply({'issuer':issuer,'authorization_endpoint':issuer+'/authorize',
                        'token_endpoint':issuer+'/token','jwks_uri':issuer+'/jwks',
                        'response_types_supported':['code'],'id_token_signing_alg_values_supported':['RS256'],
                        'code_challenge_methods_supported':['S256'],
                        'token_endpoint_auth_methods_supported':['client_secret_basic'],
                        'backchannel_logout_supported':True})
        elif self.path=='/jwks':
            try:self.reply(json.loads((self.server.directory/'jwks.json').read_text()))
            except FileNotFoundError:self.reply({'error':'unavailable'},503)
        else:self.reply({'error':'not_found'},404)
    def do_POST(self):
        if self.path!='/token':return self.reply({'error':'not_found'},404)
        length=self.headers.get('Content-Length','')
        if not length.isascii() or not length.isdigit() or int(length)>8192:
            return self.reply({'error':'invalid_request'},400)
        form=parse_qs(self.rfile.read(int(length)).decode('utf-8'),strict_parsing=True)
        d=self.server.directory
        secret=(d/'client_secret').read_text()
        authorization='Basic '+base64.b64encode(('cajeer-acceptance:'+secret).encode()).decode()
        verifier=form.get('code_verifier',[''])[0]
        challenge=base64.urlsafe_b64encode(__import__('hashlib').sha256(verifier.encode()).digest()).decode().rstrip('=')
        try:expected=(d/'challenge').read_text()
        except FileNotFoundError:expected=''
        if (self.headers.get('Authorization')!=authorization or
            form.get('grant_type')!=['authorization_code'] or
            form.get('code')!=['acceptance-code'] or
            challenge!=expected or not (43<=len(verifier)<=128)):
            return self.reply({'error':'invalid_grant'},400)
        return self.reply(json.loads((d/'token.json').read_text()))

with tempfile.TemporaryDirectory(prefix='cajeer-full-oidc-') as name:
    d=Path(name)
    key=subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-sha256','-nodes','-days','1',
        '-keyout',str(d/'tls.key'),'-out',str(d/'tls.crt'),'-subj','/CN=localhost',
        '-addext','subjectAltName=DNS:localhost'],capture_output=True,text=True)
    if key.returncode:raise RuntimeError('TLS test certificate failed: '+key.stderr[-600:])
    srv=http.server.ThreadingHTTPServer(('127.0.0.1',0),Idp);srv.directory=d
    tls=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);tls.load_cert_chain(d/'tls.crt',d/'tls.key')
    srv.socket=tls.wrap_socket(srv.socket,server_side=True)
    runner=threading.Thread(target=srv.serve_forever,daemon=True);runner.start()
    env=os.environ.copy();env['OIDC_FIXTURE_DIR']=str(d);env['OIDC_FIXTURE_PORT']=str(srv.server_port)
    try:
        test=subprocess.run(['php','tests/skif4er-oidc-full-postgres.php'],cwd=ROOT,
                            env=env,capture_output=True,text=True,timeout=240)
        sys.stdout.write(test.stdout);sys.stderr.write(test.stderr)
        sys.exit(test.returncode)
    finally:srv.shutdown();runner.join(timeout=3);srv.server_close()
