<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class EchangeController
{
    private array $user;
    private \PDO  $db;

    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user = Auth::check();
        $this->db   = Database::get();
        match (true) {
            $method === 'GET'    && !$id => $this->index(),
            $method === 'GET'    && $id  => $this->show($id),
            $method === 'POST'   && !$id => $this->create($body),
            $method === 'PUT'    && $id  => $this->update($id, $body),
            $method === 'DELETE' && $id  => $this->delete($id),
            default => Response::error('Route échange invalide.', 404),
        };
    }

    private function index(): void
    {
        $where  = ['e.user_id = ?'];
        $params = [$this->user['id']];
        if (!empty($_GET['contact_id'])) {
            $where[]  = 'e.contact_id = ?';
            $params[] = (int)$_GET['contact_id'];
        }
        if (!empty($_GET['rappels'])) {
            $where[] = 'e.rappel_le IS NOT NULL AND e.rappel_fait = 0';
        }
        $sql = 'SELECT e.*, c.nom AS contact_nom, t.nom AS type_nom, t.icone
                FROM echanges e
                JOIN contacts c ON c.id = e.contact_id
                LEFT JOIN types_echange t ON t.id = e.type_echange_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY e.date_echange DESC LIMIT 100';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        Response::json($stmt->fetchAll());
    }

    private function show(int $id): void
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, c.nom AS contact_nom
             FROM echanges e JOIN contacts c ON c.id = e.contact_id
             WHERE e.id = ? AND e.user_id = ?'
        );
        $stmt->execute([$id, $this->user['id']]);
        $e = $stmt->fetch();
        if (!$e) Response::error('Échange introuvable.', 404);
        Response::json($e);
    }

    private function create(array $b): void
    {
        if (empty($b['contact_id']) || empty($b['objet'])) {
            Response::error('Contact et objet requis.', 422);
        }
        $this->db->prepare(
            'INSERT INTO echanges (user_id, contact_id, interlocuteur_id, type_echange_id, date_echange, objet, contenu, rappel_le)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([
            $this->user['id'],
            (int)$b['contact_id'],
            $b['interlocuteur_id']  ?: null,
            $b['type_echange_id']   ?: null,
            $b['date_echange']      ?? date('Y-m-d H:i:s'),
            $b['objet'],
            $b['contenu']   ?? null,
            $b['rappel_le'] ?? null,
        ]);
        Response::json(['id' => (int)$this->db->lastInsertId(), 'message' => 'Échange enregistré.'], 201);
    }

    private function update(int $id, array $b): void
    {
        $this->db->prepare(
            'UPDATE echanges SET type_echange_id=?, date_echange=?, objet=?, contenu=?, rappel_le=?, rappel_fait=?
             WHERE id=? AND user_id=?'
        )->execute([
            $b['type_echange_id'] ?: null,
            $b['date_echange']    ?? date('Y-m-d H:i:s'),
            $b['objet'],
            $b['contenu']     ?? null,
            $b['rappel_le']   ?? null,
            (int)($b['rappel_fait'] ?? 0),
            $id,
            $this->user['id'],
        ]);
        Response::json(['message' => 'Échange mis à jour.']);
    }

    private function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM echanges WHERE id = ? AND user_id = ?')
                 ->execute([$id, $this->user['id']]);
        Response::json(['message' => 'Échange supprimé.']);
    }
}
