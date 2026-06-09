<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class ParamController
{
    private array $user;
    private \PDO  $db;

    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user = Auth::check();
        $this->db   = Database::get();
        match (true) {
            $method === 'GET'                        => $this->get(),
            $method === 'PUT'                        => $this->updateProfile($body),
            $method === 'POST' && isset($body['cle'])=> $this->setParam($body),
            default => Response::error('Route paramètre invalide.', 404),
        };
    }

    private function get(): void
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$this->user['id']]);
        $user = $stmt->fetch();
        unset($user['password_hash'], $user['token_reset'], $user['token_reset_expire']);

        $stmt2 = $this->db->prepare('SELECT cle, valeur FROM parametres WHERE user_id = ?');
        $stmt2->execute([$this->user['id']]);
        $params = [];
        foreach ($stmt2->fetchAll() as $row) $params[$row['cle']] = $row['valeur'];

        $stmt3 = $this->db->prepare('SELECT * FROM familles_contact WHERE user_id = ? ORDER BY ordre');
        $stmt3->execute([$this->user['id']]);

        $stmt4 = $this->db->prepare('SELECT * FROM types_echange WHERE user_id = ? ORDER BY ordre');
        $stmt4->execute([$this->user['id']]);

        $stmt5 = $this->db->prepare('SELECT * FROM categories_produit WHERE user_id = ? ORDER BY ordre');
        $stmt5->execute([$this->user['id']]);

        Response::json([
            'user'               => $user,
            'params'             => $params,
            'familles_contact'   => $stmt3->fetchAll(),
            'types_echange'      => $stmt4->fetchAll(),
            'categories_produit' => $stmt5->fetchAll(),
        ]);
    }

    private function updateProfile(array $b): void
    {
        $this->db->prepare(
            'UPDATE users SET nom=?, prenom=?, societe=?, siret=?, adresse=?, code_postal=?, ville=?,
             pays=?, tel=?, email_contact=?, site_web=?, tva_intracommunautaire=?, mention_tva=?,
             pied_de_page=?, monnaie=?, taux_tva_defaut=?, prefixe_devis=?, prefixe_facture=?,
             prefixe_commande=?, prefixe_livraison=?, delai_paiement=?
             WHERE id=?'
        )->execute([
            $b['nom']    ?? '',
            $b['prenom'] ?? '',
            $b['societe']   ?? null,
            $b['siret']     ?? null,
            $b['adresse']   ?? null,
            $b['code_postal'] ?? null,
            $b['ville']  ?? null,
            $b['pays']   ?? 'France',
            $b['tel']    ?? null,
            $b['email_contact']       ?? null,
            $b['site_web']            ?? null,
            $b['tva_intracommunautaire'] ?? null,
            $b['mention_tva']         ?? null,
            $b['pied_de_page']        ?? null,
            $b['monnaie']             ?? 'EUR',
            (float)($b['taux_tva_defaut'] ?? 20),
            $b['prefixe_devis']     ?? 'D',
            $b['prefixe_facture']   ?? 'F',
            $b['prefixe_commande']  ?? 'BC',
            $b['prefixe_livraison'] ?? 'BL',
            (int)($b['delai_paiement'] ?? 30),
            $this->user['id'],
        ]);
        Response::json(['message' => 'Profil mis à jour.']);
    }

    private function setParam(array $b): void
    {
        $this->db->prepare(
            'INSERT INTO parametres (user_id, cle, valeur) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE valeur=?'
        )->execute([$this->user['id'], $b['cle'], $b['valeur'], $b['valeur']]);
        Response::json(['message' => 'Paramètre enregistré.']);
    }
}
