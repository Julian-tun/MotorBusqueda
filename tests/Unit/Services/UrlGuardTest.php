<?php

use App\Exceptions\UnsafeUrlException;
use App\Support\UrlGuard;

function guardResolving(array $map): UrlGuard
{
    return new UrlGuard(fn (string $host) => $map[$host] ?? []);
}

it('permite URLs públicas y devuelve la IP a fijar', function () {
    $target = guardResolving(['example.org' => ['93.184.216.34']])->inspect('https://example.org/a.pdf');

    expect($target)->toMatchArray(['host' => 'example.org', 'port' => 443, 'ip' => '93.184.216.34']);
});

it('bloquea destinos internos', function (string $url) {
    $guard = guardResolving([
        'interno.example' => ['10.0.0.5'],
        'mixto.example' => ['93.184.216.34', '192.168.1.1'],
        'v6.example' => ['fd00::1'],
    ]);

    expect(fn () => $guard->inspect($url))->toThrow(UnsafeUrlException::class);
})->with([
    'metadatos' => 'http://169.254.169.254/latest/meta-data',
    'loopback' => 'http://127.0.0.1/',
    'localhost' => 'http://localhost:8080/',
    'ipv6 loopback' => 'http://[::1]/',
    'ipv4 mapeada' => 'http://[::ffff:127.0.0.1]/',
    'privada' => 'http://192.168.0.10/x.pdf',
    'cgnat' => 'http://100.64.1.1/',
    'dns a privada' => 'https://interno.example/',
    'dns mixto' => 'https://mixto.example/',
    'ula ipv6' => 'https://v6.example/',
    'sin resolver' => 'https://no-existe.example/',
    'esquema ftp' => 'ftp://example.org/a.pdf',
    'esquema file' => 'file:///etc/passwd',
    'credenciales' => 'https://user:pass@example.org/',
    'puerto bajo' => 'http://93.184.216.34:22/',
    'basura' => 'no es una url',
]);
