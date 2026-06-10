<?php

declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

class DocumentController
{
    private array $user;
    private \PDO  $db;

    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user = Auth::check();
        $this->db   = Database::get();

        match (true) {
            $method === 'GET'    && !$id                                 => $this->index(),
            $method === 'GET'    && $id && !$action                      => $this->show($id),
            $method === 'GET'    && $id && $action === 'lignes'          => $this->lignes($id),
            $method === 'POST'   && !$id                                 => $this->create($body),
            $method === 'PUT'    && $id && !$action                      => $this->update($id, $body),
            $method === 'PATCH'  && $id && $action === 'statut'          => $this->updateStatut($id, $body),
            $method === 'POST'   && $id && $action === 'transformer'     => $this->transformer($id, $body),
            $method === 'POST'   && $id && $action === 'dupliquer'       => $this->dupliquer($id),
            $method === 'DELETE' && $id                                   => $this->delete($id),
            default => Response::error('Route document invalide.', 404),
        };
    }

    // GET /api/documents
    private function index(): void
    {
        $page    = max(1, (int)($_GET['page']    ?? 1));
        $perPage = min(100, (int)($_GET['per_page'] ?? 25));
        $offset  = ($page - 1) * $perPage;

        $where  = ['d.user_id = ?'];
        $params = [$this->user['id']];

        if (!empty($_GET['type'])) {
            $where[] = 'd.type = ?';
            $params[] = $_GET['type'];
        }
        if (!empty($_GET['statut'])) {
            $where[] = 'd.statut = ?';
            $params[] = $_GET['statut'];
        }
        if (!empty($_GET['contact_id'])) {
            $where[] = 'd.contact_id = ?';
            $params[] = (int)$_GET['contact_id'];
        }
        if (!empty($_GET['search'])) {
            $s = '%' . $_GET['search'] . '%';
            $where[]  = '(d.numero LIKE ? OR c.nom LIKE ? OR d.reference_client LIKE ?)';
            array_push($params, $s, $s, $s);
        }
        if (!empty($_GET['impayees'])) {
            $where[] = "d.type = 'facture' AND d.statut IN ('envoye','en_attente','partiel') AND d.date_echeance < CURDATE()";
        }

        $whereStr = implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM documents d JOIN contacts c ON c.id = d.contact_id WHERE {$whereStr}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT d.*,
                   c.nom AS contact_nom, c.email AS contact_email, c.ville AS contact_ville,
                   (d.total_ttc - d.montant_regle) AS solde,
                   DATEDIFF(CURDATE(), d.date_echeance) AS jours_retard
            FROM documents d
            JOIN contacts c ON c.id = d.contact_id
            WHERE {$whereStr}
            ORDER BY d.date_document DESC, d.id DESC
            LIMIT ? OFFSET ?
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([...$params, $perPage, $offset]);
        Response::paginate($stmt->fetchAll(), $total, $page, $perPage);
    }

    // GET /api/documents/:id
    private function show(int $id): void
    {
        $stmt = $this->db->prepare('
            SELECT d.*, c.nom AS contact_nom, c.adresse AS contact_adresse,
                   c.code_postal AS contact_cp, c.ville AS contact_ville,
                   c.pays AS contact_pays, c.email AS contact_email,
                   c.tel AS contact_tel, c.siret AS contact_siret,
                   c.tva_intracommunautaire AS contact_tva_intra,
                   u.societe AS user_societe, u.siret AS user_siret,
                   u.adresse AS user_adresse, u.ville AS user_ville,
                   u.tel AS user_tel, u.email_contact AS user_email,
                   u.tva_intracommunautaire AS user_tva_intra,
                   u.pied_de_page AS user_pied,
                   u.logo_path AS user_logo,
                   u.monnaie
            FROM documents d
            JOIN contacts c ON c.id = d.contact_id
            JOIN users u ON u.id = d.user_id
            WHERE d.id = ? AND d.user_id = ? LIMIT 1
        ');
        $baseUrl = rtrim(CFG['app']['url'], '/') . '/';
        $stmt->execute([$baseUrl, $id, $this->user['id']]);
        $doc = $stmt->fetch();
        if ($doc && $doc['user_logo']) {
            $doc['user_logo_url'] = rtrim(CFG['app']['url'], '/') . '/' . $doc['user_logo'];
        }

        // Lignes
        $stmt2 = $this->db->prepare('SELECT * FROM lignes_document WHERE document_id = ? ORDER BY ordre ASC');
        $stmt2->execute([$id]);
        $doc['lignes'] = $stmt2->fetchAll();

        // Paiements
        $stmt3 = $this->db->prepare('SELECT * FROM paiements WHERE document_id = ? ORDER BY date_paiement ASC');
        $stmt3->execute([$id]);
        $doc['paiements'] = $stmt3->fetchAll();

        Response::json($doc);
    }

    // GET /api/documents/:id/lignes
    private function lignes(int $id): void
    {
        $this->checkOwner($id);
        $stmt = $this->db->prepare('SELECT * FROM lignes_document WHERE document_id = ? ORDER BY ordre ASC');
        $stmt->execute([$id]);
        Response::json($stmt->fetchAll());
    }

    // POST /api/documents
    private function create(array $b): void
    {
        $errors = $this->validate($b);
        if ($errors) Response::error('Données invalides.', 422, $errors);

        $this->db->beginTransaction();
        try {
            $numero = $this->genererNumero($b['type']);
            $totaux = $this->calculerTotaux($b['lignes'] ?? []);

            $stmt = $this->db->prepare('
                INSERT INTO documents (user_id, contact_id, interlocuteur_id, type, numero,
                  reference_client, date_document, date_validite, date_echeance, date_livraison,
                  statut, document_origine_id, total_ht, total_remise, total_tva, total_ttc,
                  mode_paiement, conditions, notes_internes, mention_pied)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ');
            $stmt->execute([
                $this->user['id'],
                (int)$b['contact_id'],
                $b['interlocuteur_id'] ?? null,
                $b['type'],
                $numero,
                $b['reference_client'] ?? null,
                $b['date_document'] ?? date('Y-m-d'),
                $b['date_validite'] ?? null,
                $b['date_echeance'] ?? null,
                $b['date_livraison'] ?? null,
                $b['statut'] ?? 'brouillon',
                $b['document_origine_id'] ?? null,
                $totaux['ht'],
                $totaux['remise'],
                $totaux['tva'],
                $totaux['ttc'],
                $b['mode_paiement'] ?? null,
                $b['conditions'] ?? null,
                $b['notes_internes'] ?? null,
                $b['mention_pied'] ?? null,
            ]);

            $docId = (int)$this->db->lastInsertId();
            $this->saveLignes($docId, $b['lignes'] ?? []);
            $this->db->commit();

            Response::json(['id' => $docId, 'numero' => $numero, 'message' => 'Document créé.'], 201);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // PUT /api/documents/:id
    private function update(int $id, array $b): void
    {
        $this->checkOwner($id);
        $this->db->beginTransaction();
        try {
            $totaux = $this->calculerTotaux($b['lignes'] ?? []);

            $this->db->prepare('
                UPDATE documents SET
                  contact_id = ?, interlocuteur_id = ?, reference_client = ?,
                  date_document = ?, date_validite = ?, date_echeance = ?, date_livraison = ?,
                  total_ht = ?, total_remise = ?, total_tva = ?, total_ttc = ?,
                  mode_paiement = ?, conditions = ?, notes_internes = ?, mention_pied = ?
                WHERE id = ? AND user_id = ?
            ')->execute([
                (int)$b['contact_id'],
                $b['interlocuteur_id'] ?: null,
                $b['reference_client'] ?? null,
                $b['date_document'] ?? date('Y-m-d'),
                $b['date_validite'] ?? null,
                $b['date_echeance'] ?? null,
                $b['date_livraison'] ?? null,
                $totaux['ht'],
                $totaux['remise'],
                $totaux['tva'],
                $totaux['ttc'],
                $b['mode_paiement'] ?? null,
                $b['conditions'] ?? null,
                $b['notes_internes'] ?? null,
                $b['mention_pied'] ?? null,
                $id,
                $this->user['id'],
            ]);

            // Remplacer les lignes
            $this->db->prepare('DELETE FROM lignes_document WHERE document_id = ?')->execute([$id]);
            $this->saveLignes($id, $b['lignes'] ?? []);
            $this->db->commit();

            Response::json(['message' => 'Document mis à jour.']);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // PATCH /api/documents/:id/statut
    private function updateStatut(int $id, array $b): void
    {
        $this->checkOwner($id);
        $allowed = ['brouillon', 'envoye', 'accepte', 'refuse', 'en_attente', 'partiel', 'regle', 'annule', 'transforme'];
        $statut  = $b['statut'] ?? '';
        if (!in_array($statut, $allowed)) Response::error('Statut invalide.', 422);

        $this->db->prepare('UPDATE documents SET statut = ?, date_statut = NOW() WHERE id = ? AND user_id = ?')
            ->execute([$statut, $id, $this->user['id']]);
        Response::json(['message' => 'Statut mis à jour.']);
    }

    // POST /api/documents/:id/transformer
    private function transformer(int $id, array $b): void
    {
        $this->checkOwner($id);
        $doc = $this->getDoc($id);

        $typesCibles = [
            'devis'       => ['facture', 'bon_commande', 'bon_livraison'],
            'bon_commande' => ['facture', 'bon_livraison'],
        ];
        $versType = $b['type'] ?? 'facture';
        if (!in_array($versType, $typesCibles[$doc['type']] ?? [])) {
            Response::error("Transformation {$doc['type']} → {$versType} non autorisée.", 422);
        }

        $this->db->beginTransaction();
        try {
            $numero = $this->genererNumero($versType);
            $this->db->prepare('
                INSERT INTO documents (user_id, contact_id, interlocuteur_id, type, numero,
                  reference_client, date_document, date_echeance, statut, document_origine_id,
                  total_ht, total_remise, total_tva, total_ttc, mode_paiement, conditions, mention_pied)
                SELECT user_id, contact_id, interlocuteur_id, ?, ?,
                  reference_client, CURDATE(), DATE_ADD(CURDATE(), INTERVAL u.delai_paiement DAY),
                  ?, id, total_ht, total_remise, total_tva, total_ttc,
                  mode_paiement, conditions, mention_pied
                FROM documents d JOIN users u ON u.id = d.user_id
                WHERE d.id = ?
            ')->execute([$versType, $numero, 'brouillon', $id]);

            $newId = (int)$this->db->lastInsertId();

            // Copier les lignes
            $this->db->prepare('
                INSERT INTO lignes_document (document_id, produit_id, ordre, type_ligne, reference, designation, description, quantite, unite, prix_ht, remise_pct, tva_taux, total_ht, total_tva, total_ttc)
                SELECT ?, produit_id, ordre, type_ligne, reference, designation, description, quantite, unite, prix_ht, remise_pct, tva_taux, total_ht, total_tva, total_ttc
                FROM lignes_document WHERE document_id = ?
            ')->execute([$newId, $id]);

            // Marquer l'original comme transformé
            $this->db->prepare("UPDATE documents SET statut = 'transforme' WHERE id = ?")->execute([$id]);
            $this->db->commit();

            Response::json(['id' => $newId, 'numero' => $numero, 'message' => 'Document transformé.'], 201);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // POST /api/documents/:id/dupliquer
    private function dupliquer(int $id): void
    {
        $this->checkOwner($id);
        $doc = $this->getDoc($id);

        $this->db->beginTransaction();
        try {
            $numero = $this->genererNumero($doc['type']);
            $this->db->prepare('
                INSERT INTO documents (user_id, contact_id, interlocuteur_id, type, numero,
                  reference_client, date_document, date_validite, date_echeance, statut,
                  total_ht, total_remise, total_tva, total_ttc, mode_paiement, conditions, mention_pied)
                VALUES (?,?,?,?,?,?,CURDATE(),?,?,?,?,?,?,?,?,?,?)
            ')->execute([
                $this->user['id'],
                $doc['contact_id'],
                $doc['interlocuteur_id'],
                $doc['type'],
                $numero,
                $doc['reference_client'],
                $doc['date_validite'],
                $doc['date_echeance'],
                'brouillon',
                $doc['total_ht'],
                $doc['total_remise'],
                $doc['total_tva'],
                $doc['total_ttc'],
                $doc['mode_paiement'],
                $doc['conditions'],
                $doc['mention_pied'],
            ]);
            $newId = (int)$this->db->lastInsertId();
            $this->db->prepare('
                INSERT INTO lignes_document (document_id, produit_id, ordre, type_ligne, reference, designation, description, quantite, unite, prix_ht, remise_pct, tva_taux, total_ht, total_tva, total_ttc)
                SELECT ?, produit_id, ordre, type_ligne, reference, designation, description, quantite, unite, prix_ht, remise_pct, tva_taux, total_ht, total_tva, total_ttc
                FROM lignes_document WHERE document_id = ?
            ')->execute([$newId, $id]);
            $this->db->commit();
            Response::json(['id' => $newId, 'numero' => $numero, 'message' => 'Document dupliqué.'], 201);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // DELETE /api/documents/:id
    private function delete(int $id): void
    {
        $this->checkOwner($id);
        $doc = $this->getDoc($id);
        if (in_array($doc['statut'], ['regle', 'transforme'])) {
            Response::error('Impossible de supprimer un document réglé ou transformé.', 409);
        }
        $this->db->prepare('DELETE FROM documents WHERE id = ? AND user_id = ?')->execute([$id, $this->user['id']]);
        Response::json(['message' => 'Document supprimé.']);
    }

    // ---  Utilitaires  ---

    private function genererNumero(string $type): string
    {
        $prefixMap = [
            'devis'           => 'prefixe_devis',
            'facture'         => 'prefixe_facture',
            'bon_commande'    => 'prefixe_commande',
            'bon_livraison'   => 'prefixe_livraison',
            'avoir'           => 'prefixe_facture',
            'facture_acompte' => 'prefixe_facture',
        ];
        $cptMap = [
            'devis'           => 'compteur_devis',
            'facture'         => 'compteur_facture',
            'bon_commande'    => 'compteur_commande',
            'bon_livraison'   => 'compteur_livraison',
            'avoir'           => 'compteur_facture',
            'facture_acompte' => 'compteur_facture',
        ];

        $pField = $prefixMap[$type] ?? 'prefixe_facture';
        $cField = $cptMap[$type]   ?? 'compteur_facture';

        $stmt = $this->db->prepare("SELECT {$pField} AS pfx, {$cField} AS cpt FROM users WHERE id = ? FOR UPDATE");
        $stmt->execute([$this->user['id']]);
        $row = $stmt->fetch();

        $numero = $row['pfx'] . '-' . date('Y') . '-' . str_pad((string)$row['cpt'], 4, '0', STR_PAD_LEFT);
        $this->db->prepare("UPDATE users SET {$cField} = {$cField} + 1 WHERE id = ?")->execute([$this->user['id']]);

        return $numero;
    }

    private function calculerTotaux(array $lignes): array
    {
        $ht = $remise = $tva = 0.0;
        foreach ($lignes as $l) {
            if (($l['type_ligne'] ?? 'produit') !== 'produit') continue;
            $qte      = (float)($l['quantite'] ?? 1);
            $prix     = (float)($l['prix_ht'] ?? 0);
            $rem      = (float)($l['remise_pct'] ?? 0);
            $tvaTaux  = (float)($l['tva_taux'] ?? 20);
            $ligneHT  = $qte * $prix * (1 - $rem / 100);
            $ht      += $ligneHT;
            $remise  += $qte * $prix * ($rem / 100);
            $tva     += $ligneHT * ($tvaTaux / 100);
        }
        return ['ht' => round($ht, 4), 'remise' => round($remise, 4), 'tva' => round($tva, 4), 'ttc' => round($ht + $tva, 4)];
    }

    private function saveLignes(int $docId, array $lignes): void
    {
        $stmt = $this->db->prepare('
            INSERT INTO lignes_document (document_id, produit_id, ordre, type_ligne, reference, designation, description, quantite, unite, prix_ht, remise_pct, tva_taux, total_ht, total_tva, total_ttc)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ');
        foreach ($lignes as $i => $l) {
            $type    = $l['type_ligne'] ?? 'produit';
            $qte     = (float)($l['quantite'] ?? 1);
            $prix    = (float)($l['prix_ht'] ?? 0);
            $rem     = (float)($l['remise_pct'] ?? 0);
            $tva     = (float)($l['tva_taux'] ?? 20);
            $ligneHT = $type === 'produit' ? $qte * $prix * (1 - $rem / 100) : 0;
            $ligneTVA = $type === 'produit' ? $ligneHT * ($tva / 100) : 0;
            $stmt->execute([
                $docId,
                $l['produit_id'] ?? null,
                $i,
                $type,
                $l['reference'] ?? null,
                $l['designation'] ?? '',
                $l['description'] ?? null,
                $qte,
                $l['unite'] ?? null,
                $prix,
                $rem,
                $tva,
                round($ligneHT, 4),
                round($ligneTVA, 4),
                round($ligneHT + $ligneTVA, 4),
            ]);
        }
    }

    private function validate(array $b): array
    {
        $errors = [];
        if (empty($b['contact_id'])) $errors[] = 'Contact requis.';
        if (empty($b['type']))       $errors[] = 'Type de document requis.';
        $types = ['devis', 'facture', 'bon_commande', 'bon_livraison', 'avoir', 'facture_acompte'];
        if (!empty($b['type']) && !in_array($b['type'], $types)) $errors[] = 'Type invalide.';
        return $errors;
    }

    private function checkOwner(int $id): void
    {
        $stmt = $this->db->prepare('SELECT id FROM documents WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $this->user['id']]);
        if (!$stmt->fetch()) Response::error('Document introuvable.', 404);
    }

    private function getDoc(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM documents WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: [];
    }
}
