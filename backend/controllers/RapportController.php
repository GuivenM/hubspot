<?php
declare(strict_types=1);
namespace Controllers;
use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class RapportController
{
    private array $user;
    private \PDO  $db;

    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user = Auth::check();
        $this->db   = Database::get();
        match (true) {
            $method === 'GET'  && !$id && $action === 'hebdo' => $this->hebdo(),
            $method === 'GET'  && !$id                        => $this->index(),
            $method === 'POST' && !$id                        => $this->save($body),
            $method === 'PUT'  && $id                         => $this->submit($id, $body),
            default => Response::error('Route rapport invalide.', 404),
        };
    }

    // GET /api/rapports — technicien voit les siens, admin voit son équipe
    private function index(): void
    {
        if ($this->user['role'] === 'admin') {
            $stmt = $this->db->prepare(
                'SELECT r.*, CONCAT(u.prenom," ",u.nom) AS technicien_nom
                 FROM rapports r JOIN users u ON u.id = r.user_id
                 WHERE r.admin_id = ?
                 ORDER BY r.date_rapport DESC LIMIT 50'
            );
            $stmt->execute([$this->user['id']]);
        } else {
            $stmt = $this->db->prepare(
                'SELECT * FROM rapports WHERE user_id = ?
                 ORDER BY date_rapport DESC LIMIT 30'
            );
            $stmt->execute([$this->user['id']]);
        }
        Response::json($stmt->fetchAll());
    }

    // GET /api/rapports/hebdo — consolidation semaine courante
    private function hebdo(): void
    {
        if ($this->user['role'] !== 'admin') Response::error('Accès admin requis.', 403);
        $stmt = $this->db->prepare(
            'SELECT r.*, CONCAT(u.prenom," ",u.nom) AS technicien_nom
             FROM rapports r JOIN users u ON u.id = r.user_id
             WHERE r.admin_id = ?
             AND r.date_rapport >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
             AND r.statut = "soumis"
             ORDER BY r.user_id, r.date_rapport ASC'
        );
        $stmt->execute([$this->user['id']]);
        Response::json($stmt->fetchAll());
    }

    // POST /api/rapports — créer ou mettre à jour le rapport du jour
    private function save(array $b): void
    {
        if (empty($b['contenu'])) Response::error('Contenu requis.', 422);
        $date    = $b['date_rapport'] ?? date('Y-m-d');
        $adminId = $this->user['role'] === 'admin'
            ? $this->user['id']
            : $this->getAdminId();

        $this->db->prepare(
            'INSERT INTO rapports (user_id, admin_id, date_rapport, contenu, interventions, problemes, statut)
             VALUES (?,?,?,?,?,?,"brouillon")
             ON DUPLICATE KEY UPDATE contenu=?, interventions=?, problemes=?, updated_at=NOW()'
        )->execute([
            $this->user['id'], $adminId, $date,
            $b['contenu'], $b['interventions'] ?? null, $b['problemes'] ?? null,
            $b['contenu'], $b['interventions'] ?? null, $b['problemes'] ?? null,
        ]);
        Response::json(['message' => 'Rapport sauvegardé.']);
    }

    // PUT /api/rapports/:id — soumettre
    private function submit(int $id, array $b): void
    {
        $this->db->prepare(
            'UPDATE rapports SET statut="soumis", updated_at=NOW() WHERE id=? AND user_id=?'
        )->execute([$id, $this->user['id']]);
        Response::json(['message' => 'Rapport soumis.']);
    }

    private function getAdminId(): int
    {
        $stmt = $this->db->prepare('SELECT admin_id FROM users WHERE id=? LIMIT 1');
        $stmt->execute([$this->user['id']]);
        return (int)$stmt->fetchColumn();
    }
}