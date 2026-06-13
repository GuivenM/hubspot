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
                'SELECT r.*, CONCAT(u.prenom," ",u.nom) AS technicien_nom, ct.nom AS contact_nom
                 FROM rapports r 
                 JOIN users u ON u.id = r.user_id 
                 LEFT JOIN contacts ct ON ct.id = r.contact_id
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
        $date = $_POST['date_rapport'] ?? $b['date_rapport'] ?? date('Y-m-d');
        $adminId = $this->user['role'] === 'admin'
            ? $this->user['id']
            : $this->getAdminId();

        // Gérer les photos uploadées
        $photos = [];
        if (!empty($_FILES['photos'])) {
            $uploadDir = ROOT . '/uploads/rapports/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $files = $_FILES['photos'];
            // Normaliser pour multiple files
            if (!is_array($files['name'])) {
                $files = array_map(fn($v) => [$v], $files);
            }
            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
                $ext      = pathinfo($files['name'][$i], PATHINFO_EXTENSION);
                $filename = 'rapport_' . $this->user['id'] . '_' . time() . '_' . $i . '.' . strtolower($ext);
                if (move_uploaded_file($files['tmp_name'][$i], $uploadDir . $filename)) {
                    $photos[] = 'uploads/rapports/' . $filename;
                }
            }
        }

        $photosJson  = !empty($photos) ? json_encode($photos) : null;
        $contactId     = !empty($_POST['contact_id'] ?? $b['contact_id'] ?? '')
            ? (int)($_POST['contact_id'] ?? $b['contact_id'])
            : null;
        $contenu       = $_POST['contenu']       ?? $b['contenu']       ?? '';
        $interventions = $_POST['interventions'] ?? $b['interventions'] ?? null;
        $problemes     = $_POST['problemes']     ?? $b['problemes']     ?? null;

        if (empty($contenu)) Response::error('Contenu requis.', 422);

        // Vérifier si rapport du jour existe déjà
        $stmt = $this->db->prepare('SELECT id, photos FROM rapports WHERE user_id=? AND date_rapport=? LIMIT 1');
        $stmt->execute([$this->user['id'], $date]);
        $existing = $stmt->fetch();

        if ($existing) {
            // Fusionner les photos existantes
            $existingPhotos = json_decode($existing['photos'] ?? '[]', true) ?: [];
            $allPhotos = array_merge($existingPhotos, $photos);
            $this->db->prepare(
                'UPDATE rapports SET contact_id=?, contenu=?, interventions=?, problemes=?, photos=?, updated_at=NOW()
             WHERE id=?'
            )->execute([$contactId, $contenu, $interventions, $problemes, json_encode($allPhotos), $existing['id']]);
            Response::json(['id' => $existing['id'], 'message' => 'Rapport mis à jour.']);
        } else {
            $this->db->prepare(
                'INSERT INTO rapports (user_id, admin_id, contact_id, date_rapport, contenu, interventions, problemes, photos, statut)
             VALUES (?,?,?,?,?,?,?,?,"brouillon")'
            )->execute([$this->user['id'], $adminId, $contactId, $date, $contenu, $interventions, $problemes, $photosJson]);
            Response::json(['id' => (int)$this->db->lastInsertId(), 'message' => 'Rapport créé.']);
        }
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
