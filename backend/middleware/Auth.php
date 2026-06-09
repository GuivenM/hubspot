<?php
declare(strict_types=1);

namespace Middleware;

use Helpers\JWT;
use Helpers\Response;
use Config\Database;

class Auth
{
    public static function check(): array
    {
        $token = self::extractToken();
        if (!$token) Response::error('Non authentifié — token manquant.', 401);

        try {
            $payload = JWT::decode($token);
        } catch (\RuntimeException $e) {
            Response::error('Token invalide : ' . $e->getMessage(), 401);
        }

        if (empty($payload['sub'])) {
            Response::error('Payload JWT invalide.', 401);
        }

        $db = Database::get();

        // Mode développement : bypass vérification session en base
        if (CFG['app']['env'] === 'development') {
            $stmt = $db->prepare(
                'SELECT id, nom, prenom, email, role FROM users WHERE id = ? AND actif = 1 LIMIT 1'
            );
            $stmt->execute([$payload['sub']]);
            $user = $stmt->fetch();
            if (!$user) Response::error('Utilisateur introuvable.', 401);
            return $user;
        }

        // Production : vérification complète session
        $hash = hash('sha256', $token);
        $stmt = $db->prepare(
            'SELECT id FROM sessions WHERE token_hash = ? AND expire_at > NOW() LIMIT 1'
        );
        $stmt->execute([$hash]);
        if (!$stmt->fetch()) Response::error('Session expirée ou révoquée.', 401);

        $stmt = $db->prepare(
            'SELECT id, nom, prenom, email, role FROM users WHERE id = ? AND actif = 1 LIMIT 1'
        );
        $stmt->execute([$payload['sub']]);
        $user = $stmt->fetch();
        if (!$user) Response::error('Utilisateur introuvable.', 401);

        return $user;
    }

    private static function extractToken(): ?string
    {
        // 1. Header standard HTTP_AUTHORIZATION (Nginx, PHP-FPM)
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return trim($m[1]);
        }

        // 2. Apache via RewriteRule [E=HTTP_AUTHORIZATION:%1]
        $redirect = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(.+)$/i', $redirect, $m)) {
            return trim($m[1]);
        }

        // 3. Apache mod_fcgid / getallheaders()
        if (function_exists('getallheaders')) {
            $allHeaders = getallheaders();
            // Chercher case-insensitive
            foreach ($allHeaders as $key => $value) {
                if (strtolower($key) === 'authorization') {
                    if (preg_match('/^Bearer\s+(.+)$/i', $value, $m)) {
                        return trim($m[1]);
                    }
                }
            }
        }

        // 4. Fallback cookie
        return $_COOKIE['hs_token'] ?? null;
    }
}
