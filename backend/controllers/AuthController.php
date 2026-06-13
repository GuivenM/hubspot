<?php

declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\JWT;
use Helpers\Response;
use Middleware\Auth;

class AuthController
{
    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        match (true) {
            $method === 'POST' && $action === 'login'    => $this->login($body),
            $method === 'POST' && $action === 'register' => $this->register($body),
            $method === 'POST' && $action === 'logout'   => $this->logout(),
            $method === 'GET'  && $action === 'me'       => $this->me(),
            default => Response::error('Action auth inconnue.', 404),
        };
    }

    // POST /api/auth/login
    private function login(array $b): void
    {
        $email = trim($b['email'] ?? '');
        $pass  = $b['password'] ?? '';

        if (!$email || !$pass) Response::error('Email et mot de passe requis.', 422);

        $db   = Database::get();
        $stmt = $db->prepare('SELECT * FROM users WHERE email = ? AND actif = 1 LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($pass, $user['password_hash'])) {
            Response::error('Identifiants incorrects.', 401);
        }

        $token = JWT::encode(['sub' => $user['id'], 'role' => $user['role']]);
        $hash  = hash('sha256', $token);
        $ttl   = CFG['jwt']['ttl'];

        $db->prepare('INSERT INTO sessions (user_id, token_hash, ip, user_agent, expire_at) VALUES (?,?,?,?,DATE_ADD(NOW(), INTERVAL ? SECOND))')
            ->execute([$user['id'], $hash, $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null, $ttl]);

        unset($user['password_hash'], $user['token_reset'], $user['token_reset_expire']);
        Response::json(['token' => $token, 'user' => $user]);
    }

    // POST /api/auth/register
    private function register(array $b): void
    {
        $errors = [];
        if (empty($b['nom']))      $errors[] = 'Nom requis.';
        if (empty($b['prenom']))   $errors[] = 'Prénom requis.';
        if (empty($b['email']) || !filter_var($b['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email invalide.';
        if (empty($b['password']) || strlen($b['password']) < 8) $errors[] = 'Mot de passe : 8 caractères minimum.';
        if ($errors) Response::error('Données invalides.', 422, $errors);

        $db = Database::get();

        // Vérifier si appelé par un admin authentifié (création d'un technicien)
        $callerAdminId = null;
        try {
            $caller = Auth::check();
            if ($caller['role'] === 'admin') $callerAdminId = $caller['id'];
        } catch (\Throwable) {
        }

        // Sinon : premier compte = admin (inscription publique)
        $role    = $callerAdminId ? ($b['role'] ?? 'technicien') : 'admin';
        $adminId = $callerAdminId ?? null;

        $stmt = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$b['email']]);
        if ($stmt->fetch()) Response::error('Cet email est déjà utilisé.', 409);

        $hash = password_hash($b['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        $db->prepare('INSERT INTO users (nom, prenom, email, password_hash, societe, taux_tva_defaut, role, admin_id, created_by) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([
                trim($b['nom']),
                trim($b['prenom']),
                strtolower(trim($b['email'])),
                $hash,
                $b['societe'] ?? null,
                (float)($b['taux_tva_defaut'] ?? 20),
                $role,
                $adminId,
                $callerAdminId,
            ]);

        $userId = (int)$db->lastInsertId();

        // Seed uniquement pour les admins
        if ($role === 'admin') $this->seedDefaults($db, $userId);

        Response::json(['message' => 'Compte créé avec succès.', 'user_id' => $userId, 'role' => $role], 201);
    }

    // POST /api/auth/logout
    private function logout(): void
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            $hash = hash('sha256', $m[1]);
            Database::get()->prepare('DELETE FROM sessions WHERE token_hash = ?')->execute([$hash]);
        }
        Response::json(['message' => 'Déconnecté.']);
    }

    // GET /api/auth/me
    private function me(): void
    {
        $user = Auth::check();
        $db   = Database::get();
        $stmt = $db->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$user['id']]);
        $full = $stmt->fetch();
        unset($full['password_hash'], $full['token_reset'], $full['token_reset_expire']);
        Response::json($full);
    }

    private function seedDefaults(\PDO $db, int $userId): void
    {
        $familles = [
            ['Client', '#2E7D32', 1],
            ['Prospect', '#1565C0', 2],
            ['Fournisseur', '#E65100', 3],
            ['Partenaire', '#6A1B9A', 4],
            ['Relation', '#37474F', 5],
        ];
        $fStmt = $db->prepare('INSERT INTO familles_contact (user_id, nom, couleur, ordre) VALUES (?,?,?,?)');
        foreach ($familles as $f) $fStmt->execute([$userId, ...$f]);

        $types = [
            ['Téléphone', 'ti-phone', 1],
            ['Email', 'ti-mail', 2],
            ['Courrier', 'ti-mail-opened', 3],
            ['Rendez-vous', 'ti-calendar', 4],
            ['Rencontre', 'ti-users', 5],
            ['Autre', 'ti-dots', 6],
        ];
        $tStmt = $db->prepare('INSERT INTO types_echange (user_id, nom, icone, ordre) VALUES (?,?,?,?)');
        foreach ($types as $t) $tStmt->execute([$userId, ...$t]);

        $cats = [['Prestations de service', 1], ['Produits', 2], ['Frais', 3]];
        $cStmt = $db->prepare('INSERT INTO categories_produit (user_id, nom, ordre) VALUES (?,?,?)');
        foreach ($cats as $c) $cStmt->execute([$userId, ...$c]);
    }
}
