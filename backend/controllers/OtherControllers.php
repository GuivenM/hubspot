<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

// ---------------------------------------------------------------
//  ProduitController
// ---------------------------------------------------------------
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
        $where  = ['user_id = ?'];
        $params = [$this->user['id']];
        if ($search) { $where[] = '(designation LIKE ? OR reference LIKE ?)'; $s = "%{$search}%"; array_push($params, $s, $s); }
        if ($cat)    { $where[] = 'categorie_id = ?'; $params[] = (int)$cat; }
        $sql = 'SELECT p.*, c.nom AS categorie_nom FROM produits p LEFT JOIN categories_produit c ON c.id = p.categorie_id WHERE ' . implode(' AND ', $where) . ' ORDER BY p.designation ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        Response::json($stmt->fetchAll());
    }

    private function show(int $id): void
    {
        $stmt = $this->db->prepare('SELECT * FROM produits WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $this->user['id']]);
        $p = $stmt->fetch();
        if (!$p) Response::error('Produit introuvable.', 404);
        Response::json($p);
    }

    private function create(array $b): void
    {
        if (empty($b['designation'])) Response::error('Désignation requise.', 422);
        $this->db->prepare('INSERT INTO produits (user_id, categorie_id, reference, designation, description, prix_ht, tva_taux, unite) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$this->user['id'], $b['categorie_id'] ?: null, $b['reference'] ?? null, $b['designation'], $b['description'] ?? null, (float)($b['prix_ht'] ?? 0), (float)($b['tva_taux'] ?? 20), $b['unite'] ?? null]);
        Response::json(['id' => (int)$this->db->lastInsertId(), 'message' => 'Produit créé.'], 201);
    }

    private function update(int $id, array $b): void
    {
        $stmt = $this->db->prepare('SELECT id FROM produits WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $this->user['id']]);
        if (!$stmt->fetch()) Response::error('Produit introuvable.', 404);
        $this->db->prepare('UPDATE produits SET categorie_id=?, reference=?, designation=?, description=?, prix_ht=?, tva_taux=?, unite=?, actif=? WHERE id=? AND user_id=?')
            ->execute([$b['categorie_id'] ?: null, $b['reference'] ?? null, $b['designation'], $b['description'] ?? null, (float)($b['prix_ht'] ?? 0), (float)($b['tva_taux'] ?? 20), $b['unite'] ?? null, (int)($b['actif'] ?? 1), $id, $this->user['id']]);
        Response::json(['message' => 'Produit mis à jour.']);
    }

    private function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM produits WHERE id = ? AND user_id = ?')->execute([$id, $this->user['id']]);
        Response::json(['message' => 'Produit supprimé.']);
    }
}


// ---------------------------------------------------------------
//  EchangeController
// ---------------------------------------------------------------
class EchangeController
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
            default => Response::error('Route échange invalide.', 404),
        };
    }

    private function index(): void
    {
        $where  = ['e.user_id = ?'];
        $params = [$this->user['id']];
        if (!empty($_GET['contact_id'])) { $where[] = 'e.contact_id = ?'; $params[] = (int)$_GET['contact_id']; }
        if (!empty($_GET['rappels']))    { $where[] = 'e.rappel_le IS NOT NULL AND e.rappel_fait = 0'; }
        $sql = 'SELECT e.*, c.nom AS contact_nom, t.nom AS type_nom, t.icone FROM echanges e JOIN contacts c ON c.id = e.contact_id LEFT JOIN types_echange t ON t.id = e.type_echange_id WHERE ' . implode(' AND ', $where) . ' ORDER BY e.date_echange DESC LIMIT 100';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        Response::json($stmt->fetchAll());
    }

    private function show(int $id): void
    {
        $stmt = $this->db->prepare('SELECT e.*, c.nom AS contact_nom FROM echanges e JOIN contacts c ON c.id = e.contact_id WHERE e.id = ? AND e.user_id = ?');
        $stmt->execute([$id, $this->user['id']]);
        $e = $stmt->fetch();
        if (!$e) Response::error('Échange introuvable.', 404);
        Response::json($e);
    }

    private function create(array $b): void
    {
        if (empty($b['contact_id']) || empty($b['objet'])) Response::error('Contact et objet requis.', 422);
        $this->db->prepare('INSERT INTO echanges (user_id, contact_id, interlocuteur_id, type_echange_id, date_echange, objet, contenu, rappel_le) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$this->user['id'], (int)$b['contact_id'], $b['interlocuteur_id'] ?: null, $b['type_echange_id'] ?: null, $b['date_echange'] ?? date('Y-m-d H:i:s'), $b['objet'], $b['contenu'] ?? null, $b['rappel_le'] ?? null]);
        Response::json(['id' => (int)$this->db->lastInsertId(), 'message' => 'Échange enregistré.'], 201);
    }

    private function update(int $id, array $b): void
    {
        $this->db->prepare('UPDATE echanges SET type_echange_id=?, date_echange=?, objet=?, contenu=?, rappel_le=?, rappel_fait=? WHERE id=? AND user_id=?')
            ->execute([$b['type_echange_id'] ?: null, $b['date_echange'] ?? date('Y-m-d H:i:s'), $b['objet'], $b['contenu'] ?? null, $b['rappel_le'] ?? null, (int)($b['rappel_fait'] ?? 0), $id, $this->user['id']]);
        Response::json(['message' => 'Échange mis à jour.']);
    }

    private function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM echanges WHERE id = ? AND user_id = ?')->execute([$id, $this->user['id']]);
        Response::json(['message' => 'Échange supprimé.']);
    }
}


// ---------------------------------------------------------------
//  PaiementController
// ---------------------------------------------------------------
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
        $stmt = $this->db->prepare('SELECT p.* FROM paiements p JOIN documents d ON d.id = p.document_id WHERE p.document_id = ? AND d.user_id = ? ORDER BY p.date_paiement ASC');
        $stmt->execute([(int)$docId, $this->user['id']]);
        Response::json($stmt->fetchAll());
    }

    private function create(array $b): void
    {
        if (empty($b['document_id']) || empty($b['montant'])) Response::error('document_id et montant requis.', 422);

        // Vérifier l'ownership
        $stmt = $this->db->prepare('SELECT total_ttc, montant_regle, statut FROM documents WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([(int)$b['document_id'], $this->user['id']]);
        $doc = $stmt->fetch();
        if (!$doc) Response::error('Document introuvable.', 404);

        $montant = (float)$b['montant'];
        $this->db->prepare('INSERT INTO paiements (document_id, user_id, date_paiement, montant, mode, reference, note) VALUES (?,?,?,?,?,?,?)')
            ->execute([(int)$b['document_id'], $this->user['id'], $b['date_paiement'] ?? date('Y-m-d'), $montant, $b['mode'] ?? null, $b['reference'] ?? null, $b['note'] ?? null]);

        // Mettre à jour montant_regle et statut
        $newRegle = round((float)$doc['montant_regle'] + $montant, 4);
        $newStatut = $newRegle >= (float)$doc['total_ttc'] ? 'regle' : 'partiel';
        $this->db->prepare('UPDATE documents SET montant_regle = ?, statut = ? WHERE id = ?')
            ->execute([$newRegle, $newStatut, (int)$b['document_id']]);

        Response::json(['message' => 'Paiement enregistré.', 'statut' => $newStatut], 201);
    }

    private function delete(int $id): void
    {
        $stmt = $this->db->prepare('SELECT p.*, d.user_id, d.total_ttc, d.montant_regle FROM paiements p JOIN documents d ON d.id = p.document_id WHERE p.id = ?');
        $stmt->execute([$id]);
        $p = $stmt->fetch();
        if (!$p || $p['user_id'] !== $this->user['id']) Response::error('Paiement introuvable.', 404);
        $this->db->prepare('DELETE FROM paiements WHERE id = ?')->execute([$id]);
        $newRegle  = max(0, round((float)$p['montant_regle'] - (float)$p['montant'], 4));
        $newStatut = $newRegle <= 0 ? 'en_attente' : 'partiel';
        $this->db->prepare('UPDATE documents SET montant_regle = ?, statut = ? WHERE id = ?')
            ->execute([$newRegle, $newStatut, $p['document_id']]);
        Response::json(['message' => 'Paiement supprimé.']);
    }
}


// ---------------------------------------------------------------
//  AlerteController
// ---------------------------------------------------------------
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
        $stmt = $this->db->prepare('SELECT a.*, c.nom AS contact_nom, d.numero AS doc_numero FROM alertes a LEFT JOIN contacts c ON c.id = a.contact_id LEFT JOIN documents d ON d.id = a.document_id WHERE a.user_id = ? AND a.faite = ? ORDER BY a.date_alerte ASC');
        $stmt->execute([$this->user['id'], $faites]);
        Response::json($stmt->fetchAll());
    }

    private function create(array $b): void
    {
        if (empty($b['titre']) || empty($b['date_alerte'])) Response::error('Titre et date requis.', 422);
        $this->db->prepare('INSERT INTO alertes (user_id, contact_id, document_id, type, titre, description, date_alerte, recurrente, recurrence) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$this->user['id'], $b['contact_id'] ?: null, $b['document_id'] ?: null, $b['type'] ?? 'tache', $b['titre'], $b['description'] ?? null, $b['date_alerte'], (int)($b['recurrente'] ?? 0), $b['recurrence'] ?? null]);
        Response::json(['id' => (int)$this->db->lastInsertId(), 'message' => 'Alerte créée.'], 201);
    }

    private function update(int $id, array $b): void
    {
        $this->db->prepare('UPDATE alertes SET titre=?, description=?, date_alerte=?, faite=?, date_faite=? WHERE id=? AND user_id=?')
            ->execute([$b['titre'], $b['description'] ?? null, $b['date_alerte'], (int)($b['faite'] ?? 0), $b['faite'] ? date('Y-m-d H:i:s') : null, $id, $this->user['id']]);
        Response::json(['message' => 'Alerte mise à jour.']);
    }

    private function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM alertes WHERE id = ? AND user_id = ?')->execute([$id, $this->user['id']]);
        Response::json(['message' => 'Alerte supprimée.']);
    }
}


// ---------------------------------------------------------------
//  DashboardController
// ---------------------------------------------------------------
class DashboardController
{
    private array $user;
    private \PDO  $db;

    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user = Auth::check();
        $this->db   = Database::get();
        $this->stats();
    }

    private function stats(): void
    {
        $uid = $this->user['id'];

        // CA mois courant
        $caMois = $this->db->prepare("SELECT COALESCE(SUM(total_ttc),0) AS ca FROM documents WHERE user_id=? AND type='facture' AND statut!='annule' AND MONTH(date_document)=MONTH(CURDATE()) AND YEAR(date_document)=YEAR(CURDATE())");
        $caMois->execute([$uid]);

        // CA mois précédent
        $caPrev = $this->db->prepare("SELECT COALESCE(SUM(total_ttc),0) AS ca FROM documents WHERE user_id=? AND type='facture' AND statut!='annule' AND MONTH(date_document)=MONTH(DATE_SUB(CURDATE(),INTERVAL 1 MONTH)) AND YEAR(date_document)=YEAR(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))");
        $caPrev->execute([$uid]);

        // Impayés
        $imp = $this->db->prepare("SELECT COUNT(*) AS nb, COALESCE(SUM(total_ttc-montant_regle),0) AS total FROM documents WHERE user_id=? AND type='facture' AND statut IN ('envoye','en_attente','partiel')");
        $imp->execute([$uid]);

        // En retard
        $ret = $this->db->prepare("SELECT COUNT(*) AS nb, COALESCE(SUM(total_ttc-montant_regle),0) AS total FROM documents WHERE user_id=? AND type='facture' AND statut IN ('envoye','en_attente','partiel') AND date_echeance < CURDATE()");
        $ret->execute([$uid]);

        // Devis en attente
        $devis = $this->db->prepare("SELECT COUNT(*) AS nb FROM documents WHERE user_id=? AND type='devis' AND statut IN ('brouillon','envoye')");
        $devis->execute([$uid]);

        // Alertes à venir (7j)
        $alertes = $this->db->prepare("SELECT COUNT(*) AS nb FROM alertes WHERE user_id=? AND faite=0 AND date_alerte <= DATE_ADD(NOW(), INTERVAL 7 DAY)");
        $alertes->execute([$uid]);

        // CA par mois (12 derniers mois)
        $caMensuel = $this->db->prepare("SELECT YEAR(date_document) AS annee, MONTH(date_document) AS mois, COALESCE(SUM(total_ht),0) AS ca_ht, COALESCE(SUM(total_ttc),0) AS ca_ttc, COUNT(*) AS nb FROM documents WHERE user_id=? AND type='facture' AND statut!='annule' AND date_document >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) GROUP BY YEAR(date_document), MONTH(date_document) ORDER BY annee, mois");
        $caMensuel->execute([$uid]);

        // Top 5 clients
        $top = $this->db->prepare("SELECT c.nom, COALESCE(SUM(d.total_ttc),0) AS total FROM documents d JOIN contacts c ON c.id=d.contact_id WHERE d.user_id=? AND d.type='facture' AND d.statut!='annule' AND YEAR(d.date_document)=YEAR(CURDATE()) GROUP BY d.contact_id ORDER BY total DESC LIMIT 5");
        $top->execute([$uid]);

        // Derniers documents
        $derniers = $this->db->prepare("SELECT d.id, d.numero, d.type, d.statut, d.total_ttc, d.date_document, c.nom AS contact_nom FROM documents d JOIN contacts c ON c.id=d.contact_id WHERE d.user_id=? ORDER BY d.created_at DESC LIMIT 8");
        $derniers->execute([$uid]);

        Response::json([
            'ca_mois'       => (float)$caMois->fetchColumn(),
            'ca_mois_prec'  => (float)$caPrev->fetchColumn(),
            'impayes'       => $imp->fetch(),
            'retard'        => $ret->fetch(),
            'devis_attente' => (int)$devis->fetchColumn(),
            'alertes'       => (int)$alertes->fetchColumn(),
            'ca_mensuel'    => $caMensuel->fetchAll(),
            'top_clients'   => $top->fetchAll(),
            'derniers_docs' => $derniers->fetchAll(),
        ]);
    }
}


// ---------------------------------------------------------------
//  ParamController
// ---------------------------------------------------------------
class ParamController
{
    private array $user;
    private \PDO  $db;

    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $this->user = Auth::check();
        $this->db   = Database::get();
        match (true) {
            $method === 'GET'            => $this->get(),
            $method === 'PUT'            => $this->updateProfile($body),
            $method === 'POST' && isset($body['cle']) => $this->setParam($body),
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
        $this->db->prepare('
            UPDATE users SET nom=?, prenom=?, societe=?, siret=?, adresse=?, code_postal=?, ville=?,
              pays=?, tel=?, email_contact=?, site_web=?, tva_intracommunautaire=?, mention_tva=?,
              pied_de_page=?, monnaie=?, taux_tva_defaut=?, prefixe_devis=?, prefixe_facture=?,
              prefixe_commande=?, prefixe_livraison=?, delai_paiement=?
            WHERE id=?
        ')->execute([
            $b['nom'] ?? '', $b['prenom'] ?? '', $b['societe'] ?? null,
            $b['siret'] ?? null, $b['adresse'] ?? null, $b['code_postal'] ?? null,
            $b['ville'] ?? null, $b['pays'] ?? 'France', $b['tel'] ?? null,
            $b['email_contact'] ?? null, $b['site_web'] ?? null,
            $b['tva_intracommunautaire'] ?? null, $b['mention_tva'] ?? null,
            $b['pied_de_page'] ?? null, $b['monnaie'] ?? 'EUR',
            (float)($b['taux_tva_defaut'] ?? 20),
            $b['prefixe_devis'] ?? 'D', $b['prefixe_facture'] ?? 'F',
            $b['prefixe_commande'] ?? 'BC', $b['prefixe_livraison'] ?? 'BL',
            (int)($b['delai_paiement'] ?? 30),
            $this->user['id'],
        ]);
        Response::json(['message' => 'Profil mis à jour.']);
    }

    private function setParam(array $b): void
    {
        $this->db->prepare('INSERT INTO parametres (user_id, cle, valeur) VALUES (?,?,?) ON DUPLICATE KEY UPDATE valeur=?')
            ->execute([$this->user['id'], $b['cle'], $b['valeur'], $b['valeur']]);
        Response::json(['message' => 'Paramètre enregistré.']);
    }
}
