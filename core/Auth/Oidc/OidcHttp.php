<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use RuntimeException;

/** Pinned-IP HTTPS transport: no redirects, proxy, cookies, DNS rebinding or private-network access. */
final class OidcHttp
{
    private const MAX_BODY = 131072;
    private const MAX_HEADERS = 16384;
    public function __construct(private readonly string $issuer, private readonly string $caFile = '') {}

    public function request(string $method, string $url, array $fields = [], ?string $basic = null): string
    {
        if (!in_array($method, ['GET','POST'], true)) throw new RuntimeException('Invalid OIDC HTTP method.');
        SkiF4erConfig::assertHttps($url);
        if (!SkiF4erConfig::sameOrigin($this->issuer, $url)) throw new RuntimeException('OIDC endpoint changes issuer origin.');
        $parts=parse_url($url);
        if (!is_array($parts)) throw new RuntimeException('Invalid OIDC URL.');
        $host=strtolower($parts['host']);
        $port=(int)($parts['port']??443);
        $path=($parts['path']??'/');
        if ($path==='') $path='/';
        $body='';
        if ($method==='POST') {
            $body=http_build_query($fields,'','&',PHP_QUERY_RFC3986);
            if (strlen($body)>12000) throw new RuntimeException('OIDC request too large.');
        } elseif ($fields!==[]) throw new RuntimeException('GET cannot have form data.');
        if ($basic!==null && ($method!=='POST' || preg_match('/[^A-Za-z0-9+\/=]/',$basic))) {
            throw new RuntimeException('Invalid OIDC client authentication.');
        }
        $addresses=OidcNetworkPolicy::resolve($host,$this->caFile);
        // All resolved addresses were validated; pin this connection to an exact IP.
        $ip=$addresses[0];
        $target='tls://'.(str_contains($ip,':')?'['.$ip.']':$ip).':'.$port;
        $ssl=['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>$host,'SNI_enabled'=>true,
            'SNI_server_name'=>$host,'disable_compression'=>true,'capture_peer_cert'=>false];
        if ($this->caFile!=='') $ssl['cafile']=$this->caFile;
        $context=stream_context_create(['ssl'=>$ssl]);
        $socket=@stream_socket_client($target,$errno,$errstr,5,STREAM_CLIENT_CONNECT,$context);
        if (!is_resource($socket)) throw new RuntimeException('OIDC TLS request failed.');
        try {
            stream_set_timeout($socket,5);
            $authority=$host.($port!==443?':'.$port:'');
            $headers=$method.' '.$path." HTTP/1.1\r\nHost: ".$authority."\r\nAccept: application/json\r\nConnection: close\r\n";
            if ($method==='POST') $headers.="Content-Type: application/x-www-form-urlencoded\r\nContent-Length: ".strlen($body)."\r\n";
            if ($basic!==null) $headers.="Authorization: Basic ".$basic."\r\n";
            self::write($socket,$headers."\r\n".$body);
            $status=self::line($socket,1024);
            if (preg_match('~^HTTP/1\.[01] ([0-9]{3})\b~',$status,$match)!==1)
                throw new RuntimeException('Invalid OIDC HTTP status.');
            $code=(int)$match[1];
            $responseHeaders=[]; $read=strlen($status);
            do {
                $line=self::line($socket,self::MAX_HEADERS-$read);
                $read+=strlen($line)+2;
                if ($read>self::MAX_HEADERS) throw new RuntimeException('OIDC headers too large.');
                if ($line==='') break;
                if (!preg_match('/^([A-Za-z0-9-]+):\s*(.*?)\s*$/D',$line,$h)) throw new RuntimeException('Invalid OIDC HTTP header.');
                $key=strtolower($h[1]);
                if (isset($responseHeaders[$key])) throw new RuntimeException('Duplicate OIDC response header.');
                $responseHeaders[$key]=$h[2];
            } while (true);
            if ($code<200 || $code>=300) throw new RuntimeException('OIDC provider request rejected (HTTP '.$code.').');
            if (isset($responseHeaders['content-encoding']) && strtolower($responseHeaders['content-encoding'])!=='identity')
                throw new RuntimeException('Compressed OIDC response rejected.');
            if (isset($responseHeaders['transfer-encoding'])) {
                if (strtolower($responseHeaders['transfer-encoding'])!=='chunked' || isset($responseHeaders['content-length']))
                    throw new RuntimeException('Invalid OIDC response framing.');
                return self::chunks($socket);
            }
            if (isset($responseHeaders['content-length'])) {
                if (!ctype_digit($responseHeaders['content-length']) || (int)$responseHeaders['content-length']>self::MAX_BODY)
                    throw new RuntimeException('OIDC response exceeded limit.');
                return self::readExact($socket,(int)$responseHeaders['content-length']);
            }
            $result=stream_get_contents($socket,self::MAX_BODY+1);
            if (!is_string($result) || strlen($result)>self::MAX_BODY || (stream_get_meta_data($socket)['timed_out']??false))
                throw new RuntimeException('OIDC response exceeded limit or timed out.');
            return $result;
        } finally { fclose($socket); }
    }

    /** @param resource $socket */
    private static function write($socket,string $bytes): void
    {
        while ($bytes!=='') {
            $n=@fwrite($socket,$bytes);
            if (!is_int($n) || $n<1 || (stream_get_meta_data($socket)['timed_out']??false))
                throw new RuntimeException('OIDC write timed out.');
            $bytes=substr($bytes,$n);
        }
    }
    /** @param resource $socket */
    private static function line($socket,int $max): string
    {
        if ($max<2) throw new RuntimeException('OIDC header line too long.');
        $line=@fgets($socket,$max+2);
        if (!is_string($line) || !str_ends_with($line,"\n") || (stream_get_meta_data($socket)['timed_out']??false))
            throw new RuntimeException('Incomplete OIDC HTTP line.');
        $line=rtrim($line,"\r\n");
        if (strlen($line)>$max || str_contains($line,"\r") || str_contains($line,"\n"))
            throw new RuntimeException('Invalid OIDC HTTP line.');
        return $line;
    }
    /** @param resource $socket */
    private static function readExact($socket,int $count): string
    {
        $result='';
        while (strlen($result)<$count) {
            $part=@fread($socket,min(8192,$count-strlen($result)));
            if (!is_string($part) || $part==='' || (stream_get_meta_data($socket)['timed_out']??false))
                throw new RuntimeException('Incomplete OIDC response.');
            $result.=$part;
        }
        return $result;
    }
    /** @param resource $socket */
    private static function chunks($socket): string
    {
        $result='';
        while (true) {
            $line=self::line($socket,128);
            if (!preg_match('/^[0-9a-fA-F]{1,8}$/D',$line)) throw new RuntimeException('Invalid OIDC chunk size.');
            $n=hexdec($line);
            if ($n===0) {
                if (self::line($socket,128)!=='') throw new RuntimeException('Unexpected OIDC trailers.');
                return $result;
            }
            if ($n>self::MAX_BODY-strlen($result)) throw new RuntimeException('OIDC response exceeded limit.');
            $result.=self::readExact($socket,$n);
            if (self::readExact($socket,2)!=="\r\n") throw new RuntimeException('Invalid OIDC chunk terminator.');
        }
    }
}
