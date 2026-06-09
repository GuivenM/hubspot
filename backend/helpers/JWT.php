<?php
declare(strict_types=1);

namespace Helpers;

class JWT
{
    // HS256 maison - pas de dépendance Composer requise
    public static function encode(array $payload): string
    {
        $secret = CFG['jwt']['secret'];
        $ttl    = CFG['jwt']['ttl'];
        $issuer = CFG['jwt']['issuer'];

        $header  = self::b64(['alg' => 'HS256', 'typ' => 'JWT']);
        $payload = self::b64(array_merge($payload, [
            'iss' => $issuer,
            'iat' => time(),
            'exp' => time() + $ttl,
        ]));

        $sig = self::sign("{$header}.{$payload}", $secret);
        return "{$header}.{$payload}.{$sig}";
    }

    public static function decode(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) throw new \RuntimeException('Token malformé', 401);

        [$header, $payload, $sig] = $parts;
        $expected = self::sign("{$header}.{$payload}", CFG['jwt']['secret']);

        if (!hash_equals($expected, $sig)) throw new \RuntimeException('Signature invalide', 401);

        $data = json_decode(self::b64d($payload), true);
        if (!$data) throw new \RuntimeException('Payload invalide', 401);
        if (isset($data['exp']) && $data['exp'] < time()) throw new \RuntimeException('Token expiré', 401);

        return $data;
    }

    private static function b64(array $data): string
    {
        return rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
    }

    private static function b64d(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }

    private static function sign(string $data, string $secret): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $data, $secret, true)), '+/', '-_'), '=');
    }
}
