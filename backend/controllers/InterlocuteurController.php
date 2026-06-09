<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class InterlocuteurController
{
    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $user = Auth::check();
        $db   = Database::get();

        match ($method) {
            'POST'   => $this->create($db, $user['id'], $body),
            'PUT'    => $this->update($db, $user['id'], $id, $body),
            'DELETE' => $this->delete($db, $user['id'], $id),
            default  => Response::error('Méthode non autorisée.', 405),
        };
    }

    private function create(\PDO $db, int $uid, array $b): void
    {
        if (empty($b['nom']))        Response::error('Nom requis.', 422);
        if (empty($b['contact_id'])) Response::error('contact_id requis.', 422);

        // Vérifier que le contact appartient à l'utilisateur
        $stmt = $db->prepare('SELECT id FROM contacts WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([(int)$b['contact_id'], $uid]);
        if (!$stmt->fetch()) Response::error('Contact introuvable.', 404);

        $db->prepare(
            'INSERT INTO interlocuteurs
               (contact_id, civilite, prenom, nom, poste, tel, portable, email, principal, note)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            (int)$b['contact_id'],
            $b['civilite']  ?? null,
            $b['prenom']    ?? null,
            trim($b['nom']),
            $b['poste']     ?? null,
            $b['tel']       ?? null,
            $b['portable']  ?? null,
            $b['email']     ?? null,
            (int)($b['principal'] ?? 0),
            $b['note']      ?? null,
        ]);

        Response::json(['id' => (int)$db->lastInsertId(), 'message' => 'Interlocuteur créé.'], 201);
    }

    private function update(\PDO $db, int $uid, ?int $id, array $b): void
    {
        if (!$id) Response::error('ID requis.', 422);

        // Vérifier ownership via le contact
        $stmt = $db->prepare(
            'SELECT i.id FROM interlocuteurs i
             JOIN contacts c ON c.id = i.contact_id
             WHERE i.id = ? AND c.user_id = ? LIMIT 1'
        );
        $stmt->execute([$id, $uid]);
        if (!$stmt->fetch()) Response::error('Interlocuteur introuvable.', 404);

        $db->prepare(
            'UPDATE interlocuteurs SET
               civilite=?, prenom=?, nom=?, poste=?, tel=?, portable=?, email=?, principal=?, note=?
             WHERE id=?'
        )->execute([
            $b['civilite']  ?? null,
            $b['prenom']    ?? null,
            trim($b['nom'] ?? ''),
            $b['poste']     ?? null,
            $b['tel']       ?? null,
            $b['portable']  ?? null,
            $b['email']     ?? null,
            (int)($b['principal'] ?? 0),
            $b['note']      ?? null,
            $id,
        ]);

        Response::json(['message' => 'Interlocuteur mis à jour.']);
    }

    private function delete(\PDO $db, int $uid, ?int $id): void
    {
        if (!$id) Response::error('ID requis.', 422);

        $stmt = $db->prepare(
            'SELECT i.id FROM interlocuteurs i
             JOIN contacts c ON c.id = i.contact_id
             WHERE i.id = ? AND c.user_id = ? LIMIT 1'
        );
        $stmt->execute([$id, $uid]);
        if (!$stmt->fetch()) Response::error('Interlocuteur introuvable.', 404);

        $db->prepare('DELETE FROM interlocuteurs WHERE id = ?')->execute([$id]);
        Response::json(['message' => 'Interlocuteur supprimé.']);
    }
}
