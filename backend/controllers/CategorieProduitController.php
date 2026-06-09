<?php
declare(strict_types=1);
namespace Controllers;
use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class CategorieProduitController {
    public function dispatch(string $method, ?int $id, ?string $action, array $body): void {
        $user = Auth::check();
        $db   = Database::get();
        match($method) {
            'GET'    => $this->index($db, $user['id']),
            'POST'   => $this->create($db, $user['id'], $body),
            'DELETE' => $this->delete($db, $user['id'], $id),
            default  => Response::error('Méthode non autorisée.', 405),
        };
    }
    private function index(\PDO $db, int $uid): void {
        $s = $db->prepare('SELECT * FROM categories_produit WHERE user_id = ? ORDER BY ordre, nom');
        $s->execute([$uid]);
        Response::json($s->fetchAll());
    }
    private function create(\PDO $db, int $uid, array $b): void {
        if (empty($b['nom'])) Response::error('Nom requis.', 422);
        $db->prepare('INSERT INTO categories_produit (user_id, nom) VALUES (?,?)')->execute([$uid, trim($b['nom'])]);
        Response::json(['id' => (int)$db->lastInsertId(), 'message' => 'Catégorie créée.'], 201);
    }
    private function delete(\PDO $db, int $uid, ?int $id): void {
        if (!$id) Response::error('ID requis.', 422);
        $db->prepare('DELETE FROM categories_produit WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
        Response::json(['message' => 'Catégorie supprimée.']);
    }
}