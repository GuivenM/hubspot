<?php

declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class ContactController
{
    private array $user;
    private \PDO  $db;

    private function effectiveUserId(): int
    {
        if ($this->user['role'] === 'technicien') {
            $stmt = $this->db->prepare('SELECT admin_id FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$this->user['id']]);
            return (int)$stmt->fetchColumn() ?: $this->user['id'];
        }
        return $this->user['id'];
    }
    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user = Auth::check();
        $this->db   = Database::get();

        match (true) {
            $method === 'GET'    && !$id                                        => $this->index(),
            $method === 'GET'    && $id && !$action                             => $this->show($id),
            $method === 'GET'    && $id && $action === 'interlocuteurs'         => $this->interlocuteurs($id),
            $method === 'GET'    && $id && $action === 'documents'              => $this->documents($id),
            $method === 'GET'    && $id && $action === 'echanges'               => $this->echanges($id),
            $method === 'GET'    && !$id && $action === 'familles'              => $this->familles(),
            $method === 'POST'   && !$id                                        => $this->create($body),
            $method === 'PUT'    && $id                                         => $this->update($id, $body),
            $method === 'PATCH'  && $id                                         => $this->update($id, $body),
            $method === 'DELETE' && $id                                         => $this->delete($id),
            default => Response::error('Route contact invalide.', 404),
        };
    }

    // GET /api/contacts
    private function index(): void
    {
        $page    = max(1, (int)($_GET['page']    ?? 1));
        $perPage = min(100, (int)($_GET['per_page'] ?? 25));
        $search  = trim($_GET['search'] ?? '');
        $famille = $_GET['famille_id'] ?? null;
        $type    = $_GET['type'] ?? null;
        $offset  = ($page - 1) * $perPage;

        $where  = ['c.user_id = ?'];
        $params = [$this->effectiveUserId()];

        if ($search) {
            $where[] = '(c.nom LIKE ? OR c.email LIKE ? OR c.ville LIKE ? OR c.tel LIKE ?)';
            $s = "%{$search}%";
            array_push($params, $s, $s, $s, $s);
        }
        if ($famille) {
            $where[] = 'c.famille_id = ?';
            $params[] = (int)$famille;
        }
        if ($type) {
            $where[] = 'c.type = ?';
            $params[] = $type;
        }

        $whereStr = implode(' AND ', $where);

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM contacts c WHERE {$whereStr}"
        );
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT c.*,
                   f.nom AS famille_nom, f.couleur AS famille_couleur,
                   (SELECT COUNT(*) FROM documents d WHERE d.contact_id = c.id
                    AND d.type='facture' AND d.statut NOT IN ('annule','brouillon')) AS nb_factures,
                   (SELECT MAX(e.date_echange) FROM echanges e WHERE e.contact_id = c.id) AS dernier_echange
            FROM contacts c
            LEFT JOIN familles_contact f ON f.id = c.famille_id
            WHERE {$whereStr}
            ORDER BY c.nom ASC
            LIMIT ? OFFSET ?
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([...$params, $perPage, $offset]);
        $items = $stmt->fetchAll();

        Response::paginate($items, $total, $page, $perPage);
    }

    // GET /api/contacts/:id
    private function show(int $id): void
    {
        $stmt = $this->db->prepare('
            SELECT c.*, f.nom AS famille_nom, f.couleur AS famille_couleur
            FROM contacts c
            LEFT JOIN familles_contact f ON f.id = c.famille_id
            WHERE c.id = ? AND c.user_id = ? LIMIT 1
        ');
        $stmt->execute([$id, $this->effectiveUserId()]);
        $contact = $stmt->fetch();
        if (!$contact) Response::error('Contact introuvable.', 404);

        $stmt2 = $this->db->prepare(
            'SELECT * FROM interlocuteurs WHERE contact_id = ? ORDER BY principal DESC, nom ASC'
        );
        $stmt2->execute([$id]);
        $contact['interlocuteurs'] = $stmt2->fetchAll();

        Response::json($contact);
    }

    // GET /api/contacts/:id/interlocuteurs
    private function interlocuteurs(int $id): void
    {
        $this->checkOwner($id);
        $stmt = $this->db->prepare(
            'SELECT * FROM interlocuteurs WHERE contact_id = ? ORDER BY principal DESC, nom ASC'
        );
        $stmt->execute([$id]);
        Response::json($stmt->fetchAll());
    }

    // GET /api/contacts/:id/documents
    private function documents(int $id): void
    {
        $this->checkOwner($id);
        $type = $_GET['type'] ?? null;
        $sql  = 'SELECT d.*, (d.total_ttc - d.montant_regle) AS solde
                 FROM documents d WHERE d.contact_id = ? AND d.user_id = ?';
        $p = [$id, $this->effectiveUserId()];
        if ($type) {
            $sql .= ' AND d.type = ?';
            $p[] = $type;
        }
        $sql .= ' ORDER BY d.date_document DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($p);
        Response::json($stmt->fetchAll());
    }

    // GET /api/contacts/:id/echanges
    private function echanges(int $id): void
    {
        $this->checkOwner($id);
        $stmt = $this->db->prepare('
            SELECT e.*, t.nom AS type_nom, t.icone,
                   CONCAT(IFNULL(i.prenom,""), " ", i.nom) AS interlocuteur_nom
            FROM echanges e
            LEFT JOIN types_echange t ON t.id = e.type_echange_id
            LEFT JOIN interlocuteurs i ON i.id = e.interlocuteur_id
            WHERE e.contact_id = ? AND e.user_id = ?
            ORDER BY e.date_echange DESC
        ');
        $stmt->execute([$id, $this->effectiveUserId()]);
        Response::json($stmt->fetchAll());
    }

    // POST /api/contacts
    private function create(array $b): void
    {
        $errors = $this->validate($b);
        if ($errors) Response::error('Données invalides.', 422, $errors);

        // famille_id : null si non fourni ou vide
        $familleId = !empty($b['famille_id']) ? (int)$b['famille_id'] : null;

        $stmt = $this->db->prepare('
            INSERT INTO contacts
              (user_id, famille_id, type, nom, prenom, civilite, siret, tva_intracommunautaire,
               adresse, complement, code_postal, ville, pays, tel, portable, email,
               site_web, information, remise_defaut, delai_paiement)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ');
        $stmt->execute([
            $$this->effectiveUserId(),
            $familleId,
            $b['type']        ?? 'entreprise',
            trim($b['nom']),
            $b['prenom']      ?? null,
            $b['civilite']    ?? null,
            $b['siret']       ?? null,
            $b['tva_intracommunautaire'] ?? null,
            $b['adresse']     ?? null,
            $b['complement']  ?? null,
            $b['code_postal'] ?? null,
            $b['ville']       ?? null,
            $b['pays']        ?? 'France',
            $b['tel']         ?? null,
            $b['portable']    ?? null,
            $b['email']       ?? null,
            $b['site_web']    ?? null,
            $b['information'] ?? null,
            (float)($b['remise_defaut'] ?? 0),
            !empty($b['delai_paiement']) ? (int)$b['delai_paiement'] : null,
        ]);

        $contactId = (int)$this->db->lastInsertId();

        // Interlocuteurs fournis à la création
        if (!empty($b['interlocuteurs']) && is_array($b['interlocuteurs'])) {
            $iStmt = $this->db->prepare(
                'INSERT INTO interlocuteurs
                   (contact_id, civilite, prenom, nom, poste, tel, portable, email, principal)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            );
            foreach ($b['interlocuteurs'] as $i => $interlo) {
                if (empty($interlo['nom'])) continue;
                $iStmt->execute([
                    $contactId,
                    $interlo['civilite']  ?? null,
                    $interlo['prenom']    ?? null,
                    $interlo['nom'],
                    $interlo['poste']     ?? null,
                    $interlo['tel']       ?? null,
                    $interlo['portable']  ?? null,
                    $interlo['email']     ?? null,
                    $i === 0 ? 1 : 0,
                ]);
            }
        }

        Response::json(['id' => $contactId, 'message' => 'Contact créé.'], 201);
    }

    // PUT/PATCH /api/contacts/:id
    private function update(int $id, array $b): void
    {
        $this->checkOwner($id);
        $errors = $this->validate($b, false);
        if ($errors) Response::error('Données invalides.', 422, $errors);

        $familleId = !empty($b['famille_id']) ? (int)$b['famille_id'] : null;

        $this->db->prepare('
            UPDATE contacts SET
              famille_id = ?, type = ?, nom = ?, prenom = ?, civilite = ?, siret = ?,
              tva_intracommunautaire = ?, adresse = ?, complement = ?, code_postal = ?,
              ville = ?, pays = ?, tel = ?, portable = ?, email = ?, site_web = ?,
              information = ?, remise_defaut = ?, delai_paiement = ?
            WHERE id = ? AND user_id = ?
        ')->execute([
            $familleId,
            $b['type']        ?? 'entreprise',
            trim($b['nom']),
            $b['prenom']      ?? null,
            $b['civilite']    ?? null,
            $b['siret']       ?? null,
            $b['tva_intracommunautaire'] ?? null,
            $b['adresse']     ?? null,
            $b['complement']  ?? null,
            $b['code_postal'] ?? null,
            $b['ville']       ?? null,
            $b['pays']        ?? 'France',
            $b['tel']         ?? null,
            $b['portable']    ?? null,
            $b['email']       ?? null,
            $b['site_web']    ?? null,
            $b['information'] ?? null,
            (float)($b['remise_defaut'] ?? 0),
            !empty($b['delai_paiement']) ? (int)$b['delai_paiement'] : null,
            $id,
            $this->effectiveUserId(),
        ]);

        Response::json(['message' => 'Contact mis à jour.']);
    }

    // DELETE /api/contacts/:id
    private function delete(int $id): void
    {
        $this->checkOwner($id);
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM documents WHERE contact_id = ? AND statut NOT IN ('annule','brouillon')"
        );
        $stmt->execute([$id]);
        if ((int)$stmt->fetchColumn() > 0) {
            Response::error('Impossible : des documents actifs sont liés à ce contact.', 409);
        }
        $this->db->prepare('DELETE FROM contacts WHERE id = ? AND user_id = ?')
            ->execute([$id, $this->effectiveUserId()]);
        Response::json(['message' => 'Contact supprimé.']);
    }

    // GET /api/contacts/familles
    private function familles(): void
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM familles_contact WHERE user_id = ? ORDER BY ordre ASC'
        );
        $stmt->execute([$this->effectiveUserId()]);
        Response::json($stmt->fetchAll());
    }

    // --- helpers ---
    private function validate(array $b, bool $creation = true): array
    {
        $errors = [];
        if ($creation && empty($b['nom'])) $errors[] = 'Le nom est requis.';
        if (!empty($b['email']) && !filter_var($b['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email invalide.';
        }
        return $errors;
    }

    private function checkOwner(int $id): void
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM contacts WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->execute([$id, $this->effectiveUserId()]);
        if (!$stmt->fetch()) Response::error('Contact introuvable.', 404);
    }
}
