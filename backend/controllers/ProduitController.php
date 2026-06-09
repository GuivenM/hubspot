<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class ProduitController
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
            default => Response::error('Route produit invalide.', 404),
        };
    }

    private function index(): void
    {
        $search = $_GET['search'] ?? '';
        $cat    = $_GET['categorie_id'] ?? null;

        // Préfixer p.user_id pour éviter l'ambiguïté avec la jointure
        $where  = ['p.user_id = ?'];
        $params = [$this->user['id']];

        if ($search) {
            $where[] = '(p.designation LIKE ? OR p.reference LIKE ?)';
            $s = "%{$search}%";
            array_push($params, $s, $s);
        }
        if ($cat) {
            $where[] = 'p.categorie_id = ?';
            $params[] = (int)$cat;
        }

        $sql = 'SELECT p.*, c.nom AS categorie_nom
                FROM produits p
                LEFT JOIN categories_produit c ON c.id = p.categorie_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY p.designation ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        Response::json($stmt->fetchAll());
    }

    private function show(int $id): void
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM produits WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->execute([$id, $this->user['id']]);
        $p = $stmt->fetch();
        if (!$p) Response::error('Produit introuvable.', 404);
        Response::json($p);
    }

    private function create(array $b): void
    {
        if (empty($b['designation'])) Response::error('Désignation requise.', 422);

        $this->db->prepare(
            'INSERT INTO produits
               (user_id, categorie_id, reference, designation, description, prix_ht, tva_taux, unite)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([
            $this->user['id'],
            !empty($b['categorie_id']) ? (int)$b['categorie_id'] : null,
            $b['reference']   ?? null,
            $b['designation'],
            $b['description'] ?? null,
            (float)($b['prix_ht']  ?? 0),
            (float)($b['tva_taux'] ?? 20),
            $b['unite'] ?? null,
        ]);

        Response::json(['id' => (int)$this->db->lastInsertId(), 'message' => 'Produit créé.'], 201);
    }

    private function update(int $id, array $b): void
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM produits WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->execute([$id, $this->user['id']]);
        if (!$stmt->fetch()) Response::error('Produit introuvable.', 404);

        $this->db->prepare(
            'UPDATE produits SET
               categorie_id=?, reference=?, designation=?, description=?,
               prix_ht=?, tva_taux=?, unite=?, actif=?
             WHERE id=? AND user_id=?'
        )->execute([
            !empty($b['categorie_id']) ? (int)$b['categorie_id'] : null,
            $b['reference']   ?? null,
            $b['designation'],
            $b['description'] ?? null,
            (float)($b['prix_ht']  ?? 0),
            (float)($b['tva_taux'] ?? 20),
            $b['unite'] ?? null,
            (int)($b['actif'] ?? 1),
            $id,
            $this->user['id'],
        ]);

        Response::json(['message' => 'Produit mis à jour.']);
    }

    private function delete(int $id): void
    {
        $this->db->prepare(
            'DELETE FROM produits WHERE id = ? AND user_id = ?'
        )->execute([$id, $this->user['id']]);
        Response::json(['message' => 'Produit supprimé.']);
    }
}