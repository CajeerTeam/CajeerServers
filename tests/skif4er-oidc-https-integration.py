#!/usr/bin/env python3
"""Local real HTTPS OIDC fixture. Uses stdlib TLS socket, real PHP HTTP transport/OpenSSL verifier."""
import http.server, json, os, pathlib, ssl, subprocess, sys, tempfile, threading, urllib.parse
ROOT = pathlib.Path(__file__).resolve().parents[1]
class Handler(http.server.BaseHTTPRequestHandler):
    def log_message(self, fmt, *args): pass
    def reply(self, body, status=200):
        data=json.dumps(body).encode() if isinstance(body,dict) else body
        self.send_response(status);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(data)));self.end_headers();self.wfile.write(data)
    def do_GET(self):
        if self.path=='/.well-known/openid-configuration':
            issuer=f'https://localhost:{self.server.server_port}'
            self.reply({'issuer':issuer, 'authorization_endpoint':issuer+'/authorize', 'token_endpoint':issuer+'/token',
                        'jwks_uri':issuer+'/jwks', 'response_types_supported':['code'],
                        'id_token_signing_alg_values_supported':['RS256'], 'code_challenge_methods_supported':['S256'],
                        'token_endpoint_auth_methods_supported':['client_secret_basic']})
        elif self.path=='/jwks': self.reply(json.loads((self.server.directory/'jwks.json').read_text()))
        else: self.reply({'error':'not_found'},404)
    def do_POST(self):
        raw=self.rfile.read(int(self.headers.get('Content-Length','0')))
        fields=urllib.parse.parse_qs(raw.decode())
        expected='Basic '+__import__('base64').b64encode(('cajeer-test:'+ (self.server.directory/'client_secret').read_text()).encode()).decode()
        if self.path!='/token' or self.headers.get('Authorization')!=expected or fields.get('grant_type')!=['authorization_code'] or fields.get('code')!=['working-authorization-code'] or 'code_verifier' not in fields:
            self.reply({'error':'invalid_request'},400);return
        self.reply(json.loads((self.server.directory/'token.json').read_text()))
with tempfile.TemporaryDirectory(prefix='cajeer-oidc-tls-') as name:
    directory=pathlib.Path(name)
    result=subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-sha256','-nodes','-days','1',
        '-keyout',str(directory/'tls.key'),'-out',str(directory/'tls.crt'),'-subj','/CN=localhost',
        '-addext','subjectAltName=DNS:localhost'],capture_output=True,text=True)
    if result.returncode: raise RuntimeError(result.stderr)
    server=http.server.ThreadingHTTPServer(('127.0.0.1',0),Handler)
    server.directory=directory
    context=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);context.load_cert_chain(directory/'tls.crt',directory/'tls.key')
    server.socket=context.wrap_socket(server.socket,server_side=True)
    thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start()
    env=os.environ.copy();env['OIDC_FIXTURE_DIR']=str(directory);env['OIDC_FIXTURE_PORT']=str(server.server_port)
    try:
        test=subprocess.run(['php',str(ROOT/'tests/skif4er-oidc-live-local.php')],cwd=ROOT,env=env,capture_output=True,text=True,timeout=45)
        sys.stdout.write(test.stdout);sys.stderr.write(test.stderr)
        if test.returncode: sys.exit(test.returncode)
    finally: server.shutdown();thread.join(timeout=3);server.server_close()
