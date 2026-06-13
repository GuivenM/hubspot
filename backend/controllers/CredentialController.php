<?php

declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class CredentialController
{
    private array $user;
    private \PDO  $db;
    private string $encKey;

    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user   = Auth::check();
        $this->db     = Database::get();
        $this->encKey = substr(hash('sha256', CFG['jwt']['secret']), 0, 32);
        match (true) {
            $method === 'GET'    && !$id => $this->index(),
            $method === 'GET'    && $id  => $this->show($id),
            $method === 'POST'   && !$id => $this->create($body),
            $method === 'PUT'    && $id  => $this->update($id, $body),
            $method === 'DELETE' && $id  => $this->delete($id),
            default => Response::error('Route credential invalide.', 404),
        };
    }

    private function adminId(): int
    {
        if ($this->user['role'] === 'admin') return $this->user['id'];
        $stmt = $this->db->prepare('SELECT admin_id FROM users WHERE id=? LIMIT 1');
        $stmt->execute([$this->user['id']]);
        return (int)$stmt->fetchColumn();
    }

    private function index(): void
    {
        $search = $_GET['search']     ?? '';
        $type   = $_GET['type']       ?? '';
        $contactId = $_GET['contact_id'] ?? '';

        $where  = ['c.admin_id = ?'];
        $params = [$this->adminId()];

        if ($search) {
            $where[]  = '(c.nom LIKE ? OR c.localisation LIKE ?)';
            $s = "%$search%";
            array_push($params, $s, $s);
        }
        if ($type) {
            $where[] = 'c.type = ?';
            $params[] = $type;
        }
        if ($contactId) {
            $where[] = 'c.contact_id = ?';
            $params[] = (int)$contactId;
        }

        $stmt = $this->db->prepare(
            'SELECT c.id, c.nom, c.type, c.ip_adresse, c.port, c.login,
                c.localisation, c.notes, c.contact_id,
                ct.nom AS contact_nom
         FROM credentials c
         LEFT JOIN contacts ct ON ct.id = c.contact_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY c.nom ASC'
        );
        $stmt->execute($params);
        Response::json($stmt->fetchAll());
    }

    private function show(int $id): void
    {
        $stmt = $this->db->prepare('SELECT * FROM credentials WHERE id=? AND admin_id=? LIMIT 1');
        $stmt->execute([$id, $this->adminId()]);
        $c = $stmt->fetch();
        if (!$c) Response::error('Credential introuvable.', 404);
        // Déchiffrer le mot de passe
        if ($c['password_enc']) {
            $c['password_dec'] = $this->decrypt($c['password_enc']);
        }
        Response::json($c);
    }

    private function create(array $b): void
    {
        if (empty($b['nom'])) Response::error('Nom requis.', 422);
        $passEnc = !empty($b['password']) ? $this->encrypt($b['password']) : null;
        $this->db->prepare(
            'INSERT INTO credentials (admin_id, contact_id, nom, type, ip_adresse, port, login, password_enc, notes, localisation)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $this->adminId(),
            $b['contact_id'] ?: null,
            $b['nom'],
            $b['type'] ?? 'autre',
            $b['ip_adresse'] ?? null,
            $b['port'] ?? null,
            $b['login'] ?? null,
            $passEnc,
            $b['notes'] ?? null,
            $b['localisation'] ?? null,
        ]);
        Response::json(['id' => (int)$this->db->lastInsertId(), 'message' => 'Credential créé.'], 201);
    }

    private function update(int $id, array $b): void
    {
        $passEnc = !empty($b['password']) ? $this->encrypt($b['password']) : null;
        $sets  = ['nom=?', 'type=?', 'ip_adresse=?', 'port=?', 'login=?', 'notes=?', 'localisation=?', 'contact_id=?'];
        $params = [$b['nom'], $b['type'] ?? 'autre', $b['ip_adresse'] ?? null, $b['port'] ?? null, $b['login'] ?? null, $b['notes'] ?? null, $b['localisation'] ?? null, $b['contact_id'] ?: null];
        if ($passEnc) {
            $sets[] = 'password_enc=?';
            $params[] = $passEnc;
        }
        $params[] = $id;
        $params[] = $this->adminId();
        $this->db->prepare('UPDATE credentials SET ' . implode(',', $sets) . ' WHERE id=? AND admin_id=?')->execute($params);
        Response::json(['message' => 'Credential mis à jour.']);
    }

    private function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM credentials WHERE id=? AND admin_id=?')->execute([$id, $this->adminId()]);
        Response::json(['message' => 'Credential supprimé.']);
    }

    private function encrypt(string $data): string
    {
        $iv  = random_bytes(16);
        $enc = openssl_encrypt($data, 'AES-256-CBC', $this->encKey, 0, $iv);
        return base64_encode($iv . $enc);
    }

    private function decrypt(string $data): string
    {
        $raw = base64_decode($data);
        $iv  = substr($raw, 0, 16);
        $enc = substr($raw, 16);
        return openssl_decrypt($enc, 'AES-256-CBC', $this->encKey, 0, $iv) ?: '';
    }
}
