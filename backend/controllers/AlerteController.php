<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class AlerteController
{
    private array $user;
    private \PDO  $db;

    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user = Auth::check();
        $this->db   = Database::get();
        match (true) {
            $method === 'GET'    && !$id => $this->index(),
            $method === 'POST'   && !$id => $this->create($body),
            $method === 'PUT'    && $id  => $this->update($id, $body),
            $method === 'DELETE' && $id  => $this->delete($id),
            default => Response::error('Route alerte invalide.', 404),
        };
    }

    private function index(): void
    {
        $faites = (int)($_GET['faites'] ?? 0);
        $stmt   = $this->db->prepare(
            'SELECT a.*, c.nom AS contact_nom, d.numero AS doc_numero
             FROM alertes a
             LEFT JOIN contacts  c ON c.id = a.contact_id
             LEFT JOIN documents d ON d.id = a.document_id
             WHERE a.user_id = ? AND a.faite = ?
             ORDER BY a.date_alerte ASC'
        );
        $stmt->execute([$this->user['id'], $faites]);
        Response::json($stmt->fetchAll());
    }

    private function create(array $b): void
    {
        if (empty($b['titre']) || empty($b['date_alerte'])) {
            Response::error('Titre et date requis.', 422);
        }
        $this->db->prepare(
            'INSERT INTO alertes (user_id, contact_id, document_id, type, titre, description, date_alerte, recurrente, recurrence)
             VALUES (?,?,?,?,?,?,?,?,?)'
        )->execute([
            $this->user['id'],
            $b['contact_id']  ?: null,
            $b['document_id'] ?: null,
            $b['type']        ?? 'tache',
            $b['titre'],
            $b['description'] ?? null,
            $b['date_alerte'],
            (int)($b['recurrente'] ?? 0),
            $b['recurrence'] ?? null,
        ]);
        Response::json(['id' => (int)$this->db->lastInsertId(), 'message' => 'Alerte créée.'], 201);
    }

    private function update(int $id, array $b): void
    {
        $this->db->prepare(
            'UPDATE alertes SET titre=?, description=?, date_alerte=?, faite=?, date_faite=?
             WHERE id=? AND user_id=?'
        )->execute([
            $b['titre'],
            $b['description'] ?? null,
            $b['date_alerte'],
            (int)($b['faite'] ?? 0),
            !empty($b['faite']) ? date('Y-m-d H:i:s') : null,
            $id,
            $this->user['id'],
        ]);
        Response::json(['message' => 'Alerte mise à jour.']);
    }

    private function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM alertes WHERE id = ? AND user_id = ?')
                 ->execute([$id, $this->user['id']]);
        Response::json(['message' => 'Alerte supprimée.']);
    }
}
