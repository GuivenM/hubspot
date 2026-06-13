<?php

declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class EquipeController
{
    private array $user;
    private \PDO  $db;

    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user = Auth::check();
        if ($this->user['role'] !== 'admin') Response::error('Accès réservé aux admins.', 403);
        $this->db = Database::get();
        match (true) {
            $method === 'GET'    && !$id => $this->index(),
            $method === 'POST'   && !$id => $this->create($body),
            $method === 'PUT'    && $id  => $this->update($id, $body),
            $method === 'DELETE' && $id  => $this->toggle($id),
            default => Response::error('Route équipe invalide.', 404),
        };
    }

    private function index(): void
    {
        $stmt = $this->db->prepare(
            'SELECT id, nom, prenom, email, role, actif, created_at
             FROM users WHERE admin_id = ? OR id = ?
             ORDER BY role ASC, nom ASC'
        );
        // Fix : réécrire proprement
        $stmt = $this->db->prepare(
            'SELECT id, nom, prenom, email, role, actif, created_at
             FROM users WHERE (admin_id = ? OR id = ?)
             ORDER BY role ASC, nom ASC'
        );
        $stmt->execute([$this->user['id'], $this->user['id']]);
        Response::json($stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    private function create(array $b): void
    {
        if (empty($b['nom']) || empty($b['email']) || empty($b['password'])) {
            Response::error('Nom, email et mot de passe requis.', 422);
        }
        $stmt = $this->db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$b['email']]);
        if ($stmt->fetch()) Response::error('Email déjà utilisé.', 409);

        $hash = password_hash($b['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        $this->db->prepare(
            'INSERT INTO users (nom, prenom, email, password_hash, role, admin_id, created_by, actif)
             VALUES (?,?,?,?,?,?,?,1)'
        )->execute([
            trim($b['nom']),
            trim($b['prenom'] ?? ''),
            strtolower(trim($b['email'])),
            $hash,
            'technicien',
            $this->user['id'],
            $this->user['id'],
        ]);
        Response::json(['id' => (int)$this->db->lastInsertId(), 'message' => 'Technicien créé.'], 201);
    }

    private function update(int $id, array $b): void
    {
        $this->checkOwner($id);
        $sets  = ['nom=?', 'prenom=?'];
        $params = [trim($b['nom']), trim($b['prenom'] ?? '')];
        if (!empty($b['password'])) {
            $sets[]   = 'password_hash=?';
            $params[] = password_hash($b['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        }
        $params[] = $id;
        $this->db->prepare('UPDATE users SET ' . implode(',', $sets) . ' WHERE id=?')
            ->execute($params);
        Response::json(['message' => 'Technicien mis à jour.']);
    }

    private function toggle(int $id): void
    {
        $this->checkOwner($id);
        $this->db->prepare('UPDATE users SET actif = NOT actif WHERE id=?')->execute([$id]);
        Response::json(['message' => 'Statut modifié.']);
    }

    private function checkOwner(int $id): void
    {
        $stmt = $this->db->prepare('SELECT id FROM users WHERE id=? AND admin_id=? LIMIT 1');
        $stmt->execute([$id, $this->user['id']]);
        if (!$stmt->fetch()) Response::error('Technicien introuvable.', 404);
    }
}
