<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\Response;
use Middleware\Auth;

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
    $uid  = $this->user['id'];
    $role = $this->user['role'];

    if ($role === 'technicien') {
        $this->statsTechnicien($uid);
    } else {
        $this->statsAdmin($uid);
    }
}

private function statsTechnicien(int $uid): void
{
    // Admin parent
    $stmt = $this->db->prepare('SELECT admin_id FROM users WHERE id=? LIMIT 1');
    $stmt->execute([$uid]);
    $adminId = (int)$stmt->fetchColumn();

    // Alertes actives du technicien
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM alertes WHERE user_id=? AND faite=0");
    $stmt->execute([$uid]);
    $alertes = (int)$stmt->fetchColumn();

    // Alertes en retard
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM alertes WHERE user_id=? AND faite=0 AND date_alerte < NOW()");
    $stmt->execute([$uid]);
    $alertesRetard = (int)$stmt->fetchColumn();

    // Rapport du jour
    $stmt = $this->db->prepare("SELECT * FROM rapports WHERE user_id=? AND date_rapport=CURDATE() LIMIT 1");
    $stmt->execute([$uid]);
    $rapportJour = $stmt->fetch() ?: null;

    // Rapports de la semaine
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM rapports WHERE user_id=? AND date_rapport >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
    $stmt->execute([$uid]);
    $rapportsSemaine = (int)$stmt->fetchColumn();

    // Prochaines alertes (5 prochaines)
    $stmt = $this->db->prepare(
        "SELECT a.*, c.nom AS contact_nom FROM alertes a
         LEFT JOIN contacts c ON c.id = a.contact_id
         WHERE a.user_id=? AND a.faite=0
         ORDER BY a.date_alerte ASC LIMIT 5"
    );
    $stmt->execute([$uid]);
    $prochaines = $stmt->fetchAll();

    // Credentials accessibles (de l'admin)
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM credentials WHERE admin_id=?");
    $stmt->execute([$adminId]);
    $credentials = (int)$stmt->fetchColumn();

    // Derniers rapports soumis de l'équipe (admin)
    $stmt = $this->db->prepare(
        "SELECT r.*, CONCAT(u.prenom,' ',u.nom) AS technicien_nom
         FROM rapports r JOIN users u ON u.id=r.user_id
         WHERE r.admin_id=? AND r.statut='soumis'
         ORDER BY r.date_rapport DESC LIMIT 3"
    );
    $stmt->execute([$adminId]);
    $derniersRapports = $stmt->fetchAll();

    Response::json([
        'role'             => 'technicien',
        'alertes'          => $alertes,
        'alertes_retard'   => $alertesRetard,
        'rapport_jour'     => $rapportJour,
        'rapports_semaine' => $rapportsSemaine,
        'prochaines_alertes' => $prochaines,
        'credentials'      => $credentials,
        'derniers_rapports'=> $derniersRapports,
    ]);
}

private function statsAdmin(int $uid): void
{
    // CA mois courant
    $stmt = $this->db->prepare("SELECT COALESCE(SUM(total_ttc),0) FROM documents WHERE user_id=? AND type='facture' AND statut!='annule' AND MONTH(date_document)=MONTH(CURDATE()) AND YEAR(date_document)=YEAR(CURDATE())");
    $stmt->execute([$uid]); $caMois = (float)$stmt->fetchColumn();

    // CA mois précédent
    $stmt = $this->db->prepare("SELECT COALESCE(SUM(total_ttc),0) FROM documents WHERE user_id=? AND type='facture' AND statut!='annule' AND MONTH(date_document)=MONTH(DATE_SUB(CURDATE(),INTERVAL 1 MONTH)) AND YEAR(date_document)=YEAR(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))");
    $stmt->execute([$uid]); $caPrev = (float)$stmt->fetchColumn();

    // Impayés
    $stmt = $this->db->prepare("SELECT COUNT(*) AS nb, COALESCE(SUM(total_ttc-montant_regle),0) AS total FROM documents WHERE user_id=? AND type='facture' AND statut IN ('envoye','en_attente','partiel')");
    $stmt->execute([$uid]); $impayes = $stmt->fetch();

    // En retard
    $stmt = $this->db->prepare("SELECT COUNT(*) AS nb, COALESCE(SUM(total_ttc-montant_regle),0) AS total FROM documents WHERE user_id=? AND type='facture' AND statut IN ('envoye','en_attente','partiel') AND date_echeance < CURDATE()");
    $stmt->execute([$uid]); $retard = $stmt->fetch();

    // Devis en attente
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM documents WHERE user_id=? AND type='devis' AND statut IN ('brouillon','envoye')");
    $stmt->execute([$uid]); $devis = (int)$stmt->fetchColumn();

    // Alertes actives
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM alertes WHERE user_id=? AND faite=0 AND date_alerte <= DATE_ADD(NOW(), INTERVAL 7 DAY)");
    $stmt->execute([$uid]); $alertes = (int)$stmt->fetchColumn();

    // Techniciens actifs
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE admin_id=? AND actif=1 AND role='technicien'");
    $stmt->execute([$uid]); $techniciens = (int)$stmt->fetchColumn();

    // Rapports non lus (brouillons de l'équipe)
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM rapports WHERE admin_id=? AND statut='soumis' AND date_rapport >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
    $stmt->execute([$uid]); $rapportsNouveaux = (int)$stmt->fetchColumn();

    // CA par mois (12 mois)
    $stmt = $this->db->prepare("SELECT YEAR(date_document) AS annee, MONTH(date_document) AS mois, COALESCE(SUM(total_ht),0) AS ca_ht, COALESCE(SUM(total_ttc),0) AS ca_ttc, COUNT(*) AS nb FROM documents WHERE user_id=? AND type='facture' AND statut!='annule' AND date_document >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) GROUP BY YEAR(date_document), MONTH(date_document) ORDER BY annee, mois");
    $stmt->execute([$uid]); $caMensuel = $stmt->fetchAll();

    // Top 5 clients
    $stmt = $this->db->prepare("SELECT c.nom, COALESCE(SUM(d.total_ttc),0) AS total FROM documents d JOIN contacts c ON c.id=d.contact_id WHERE d.user_id=? AND d.type='facture' AND d.statut!='annule' AND YEAR(d.date_document)=YEAR(CURDATE()) GROUP BY d.contact_id ORDER BY total DESC LIMIT 5");
    $stmt->execute([$uid]); $topClients = $stmt->fetchAll();

    // Taux transformation devis→facture
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM documents WHERE user_id=? AND type='devis' AND YEAR(date_document)=YEAR(CURDATE())");
    $stmt->execute([$uid]); $totalDevis = (int)$stmt->fetchColumn();
    $stmt = $this->db->prepare("SELECT COUNT(*) FROM documents WHERE user_id=? AND type='devis' AND statut='transforme' AND YEAR(date_document)=YEAR(CURDATE())");
    $stmt->execute([$uid]); $devisTransformes = (int)$stmt->fetchColumn();
    $tauxTransfo = $totalDevis > 0 ? round($devisTransformes / $totalDevis * 100, 1) : 0;

    // Répartition par type de document (année)
    $stmt = $this->db->prepare("SELECT type, COUNT(*) AS nb FROM documents WHERE user_id=? AND YEAR(date_document)=YEAR(CURDATE()) GROUP BY type");
    $stmt->execute([$uid]); $parType = $stmt->fetchAll();

    // Derniers documents
    $stmt = $this->db->prepare("SELECT d.id, d.numero, d.type, d.statut, d.total_ttc, d.date_document, c.nom AS contact_nom FROM documents d JOIN contacts c ON c.id=d.contact_id WHERE d.user_id=? ORDER BY d.created_at DESC LIMIT 8");
    $stmt->execute([$uid]); $derniersDocs = $stmt->fetchAll();

    // Rapports équipe récents
    $stmt = $this->db->prepare("SELECT r.*, CONCAT(u.prenom,' ',u.nom) AS technicien_nom FROM rapports r JOIN users u ON u.id=r.user_id WHERE r.admin_id=? ORDER BY r.date_rapport DESC LIMIT 5");
    $stmt->execute([$uid]); $rapportsEquipe = $stmt->fetchAll();

    Response::json([
        'role'              => 'admin',
        'ca_mois'           => $caMois,
        'ca_mois_prec'      => $caPrev,
        'impayes'           => $impayes,
        'retard'            => $retard,
        'devis_attente'     => $devis,
        'alertes'           => $alertes,
        'techniciens'       => $techniciens,
        'rapports_nouveaux' => $rapportsNouveaux,
        'ca_mensuel'        => $caMensuel,
        'top_clients'       => $topClients,
        'taux_transfo'      => $tauxTransfo,
        'total_devis'       => $totalDevis,
        'devis_transformes' => $devisTransformes,
        'par_type'          => $parType,
        'derniers_docs'     => $derniersDocs,
        'rapports_equipe'   => $rapportsEquipe,
    ]);
}
}
