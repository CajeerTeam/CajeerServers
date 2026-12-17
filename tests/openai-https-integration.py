#!/usr/bin/env python3
"""Real TLS wire and RSA-free Responses endpoint fixture (no OpenAI account required)."""
import http.server
import json
from pathlib import Path
import ssl
import subprocess
import tempfile
import threading

ROOT=Path(__file__).resolve().parents[1]
class Handler(http.server.BaseHTTPRequestHandler):
    calls={}
    def log_message(self,*args): pass
    def do_POST(self):
        assert self.path=='/v1/responses'
        assert self.headers.get('Authorization','').startswith('Bearer sk-fixture-')
        assert len(self.headers.get('X-Client-Request-Id',''))==32
        data=json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        assert data['store'] is False and data['model']=='gpt-test-1' and data['max_output_tokens']==64
        assert 'tools' not in data and isinstance(data['input'],str)
        prompt=data['input']
        self.calls[prompt]=self.calls.get(prompt,0)+1
        code=200
        if prompt=='retry' and self.calls[prompt]==1: code=429
        if prompt=='error-401': code=401
        if prompt=='server-failure':code=503
        if prompt=='redirect': code=302
        if code!=200:
            self.send_response(code)
            if code==429: self.send_header('Retry-After','1')
            if code==302: self.send_header('Location','https://evil.invalid/steal')
            self.end_headers();self.wfile.write(b'{"error":"request denied"}')
            return
        self.send_response(200)
        self.send_header('Content-Type','application/json')
        self.send_header('X-Request-Id','req_localfixture')
        self.end_headers()
        if prompt=='oversize':
            try: self.wfile.write(b'x'*1050000)
            except (BrokenPipeError, ConnectionResetError, ssl.SSLError): pass
            return
        reply={'id':'resp_localfixture','status':'completed','output':[{'type':'message','content':[{'type':'output_text','text':'Hello from HTTPS fixture'}]}],
               'usage':{'input_tokens':7,'output_tokens':6}}
        if prompt=='malformed': reply.pop('usage')
        if prompt=='over-budget-response': reply['usage']['output_tokens']=10000
        self.wfile.write(json.dumps(reply).encode())

def main():
    with tempfile.TemporaryDirectory(prefix='openai-tls-') as d:
        d=Path(d)
        pem=d/'certificate.pem';key=d/'key.pem'
        subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-sha256','-nodes','-days','1',
            '-keyout',str(key),'-out',str(pem),'-subj','/CN=localhost',
            '-addext','subjectAltName=DNS:localhost'],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        server=http.server.HTTPServer(('127.0.0.1',0),Handler)
        ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);ctx.load_cert_chain(str(pem),str(key))
        server.socket=ctx.wrap_socket(server.socket,server_side=True)
        t=threading.Thread(target=server.serve_forever,daemon=True);t.start()
        try:
            p=subprocess.run(['php','tests/openai-api-smoke.php',f'https://localhost:{server.server_port}/v1/responses',str(pem)],
                cwd=ROOT,timeout=45,capture_output=True,text=True)
            if p.returncode!=0: raise RuntimeError(f'OpenAI TLS integration failed: {p.stdout}\n{p.stderr}')
            print(p.stdout.strip())
            negative=subprocess.run(['php','tests/openai-tls-negative.php',f'https://localhost:{server.server_port}/v1/responses',
                f'https://127.0.0.1:{server.server_port}/v1/responses',str(pem)],cwd=ROOT,timeout=12,capture_output=True,text=True)
            if negative.returncode!=0: raise RuntimeError(f'TLS trust rejection failed: {negative.stdout} {negative.stderr}')
            print(negative.stdout.strip())
            assert Handler.calls.get('retry')==2
            assert Handler.calls.get('server-failure')==1
            print('OpenAI real TLS wire tests: PASS (status, retries, token accounting and secrets).')
        finally:
            server.shutdown();t.join(timeout=3);server.server_close()
if __name__=='__main__':main()
