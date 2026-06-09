<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class PaiementController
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
            $method === 'DELETE' && $id  => $this->delete($id),
            default => Response::error('Route paiement invalide.', 404),
        };
    }

    private function index(): void
    {
        $docId = $_GET['document_id'] ?? null;
        if (!$docId) Response::error('document_id requis.', 422);

        $stmt = $this->db->prepare(
            'SELECT p.* FROM paiements p
             JOIN documents d ON d.id = p.document_id
             WHERE p.document_id = ? AND d.user_id = ?
             ORDER BY p.date_paiement ASC'
        );
        $stmt->execute([(int)$docId, $this->user['id']]);
        Response::json($stmt->fetchAll());
    }

    private function create(array $b): void
    {
        if (empty($b['document_id']) || empty($b['montant'])) {
            Response::error('document_id et montant requis.', 422);
        }

        $stmt = $this->db->prepare(
            'SELECT total_ttc, montant_regle, statut FROM documents WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->execute([(int)$b['document_id'], $this->user['id']]);
        $doc = $stmt->fetch();
        if (!$doc) Response::error('Document introuvable.', 404);

        $montant = (float)$b['montant'];
        $this->db->prepare(
            'INSERT INTO paiements (document_id, user_id, date_paiement, montant, mode, reference, note)
             VALUES (?,?,?,?,?,?,?)'
        )->execute([
            (int)$b['document_id'],
            $this->user['id'],
            $b['date_paiement'] ?? date('Y-m-d'),
            $montant,
            $b['mode']      ?? null,
            $b['reference'] ?? null,
            $b['note']      ?? null,
        ]);

        $newRegle  = round((float)$doc['montant_regle'] + $montant, 4);
        $newStatut = $newRegle >= (float)$doc['total_ttc'] ? 'regle' : 'partiel';
        $this->db->prepare('UPDATE documents SET montant_regle = ?, statut = ? WHERE id = ?')
                 ->execute([$newRegle, $newStatut, (int)$b['document_id']]);

        Response::json(['message' => 'Paiement enregistré.', 'statut' => $newStatut], 201);
    }

    private function delete(int $id): void
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, d.user_id, d.total_ttc, d.montant_regle
             FROM paiements p JOIN documents d ON d.id = p.document_id
             WHERE p.id = ?'
        );
        $stmt->execute([$id]);
        $p = $stmt->fetch();
        if (!$p || (int)$p['user_id'] !== (int)$this->user['id']) {
            Response::error('Paiement introuvable.', 404);
        }

        $this->db->prepare('DELETE FROM paiements WHERE id = ?')->execute([$id]);
        $newRegle  = max(0, round((float)$p['montant_regle'] - (float)$p['montant'], 4));
        $newStatut = $newRegle <= 0 ? 'en_attente' : 'partiel';
        $this->db->prepare('UPDATE documents SET montant_regle = ?, statut = ? WHERE id = ?')
                 ->execute([$newRegle, $newStatut, $p['document_id']]);

        Response::json(['message' => 'Paiement supprimé.']);
    }
}
