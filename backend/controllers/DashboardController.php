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
        $uid = $this->user['id'];

        // CA mois courant
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(total_ttc),0) AS ca FROM documents
             WHERE user_id=? AND type='facture' AND statut!='annule'
             AND MONTH(date_document)=MONTH(CURDATE()) AND YEAR(date_document)=YEAR(CURDATE())"
        );
        $stmt->execute([$uid]);
        $caMois = (float)$stmt->fetchColumn();

        // CA mois précédent
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(total_ttc),0) AS ca FROM documents
             WHERE user_id=? AND type='facture' AND statut!='annule'
             AND MONTH(date_document)=MONTH(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))
             AND YEAR(date_document)=YEAR(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))"
        );
        $stmt->execute([$uid]);
        $caPrev = (float)$stmt->fetchColumn();

        // Impayés
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS nb, COALESCE(SUM(total_ttc-montant_regle),0) AS total
             FROM documents WHERE user_id=? AND type='facture' AND statut IN ('envoye','en_attente','partiel')"
        );
        $stmt->execute([$uid]);
        $impayes = $stmt->fetch();

        // En retard
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS nb, COALESCE(SUM(total_ttc-montant_regle),0) AS total
             FROM documents WHERE user_id=? AND type='facture'
             AND statut IN ('envoye','en_attente','partiel') AND date_echeance < CURDATE()"
        );
        $stmt->execute([$uid]);
        $retard = $stmt->fetch();

        // Devis en attente
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS nb FROM documents
             WHERE user_id=? AND type='devis' AND statut IN ('brouillon','envoye')"
        );
        $stmt->execute([$uid]);
        $devisAttente = (int)$stmt->fetchColumn();

        // Alertes à venir (7j)
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS nb FROM alertes
             WHERE user_id=? AND faite=0 AND date_alerte <= DATE_ADD(NOW(), INTERVAL 7 DAY)"
        );
        $stmt->execute([$uid]);
        $alertes = (int)$stmt->fetchColumn();

        // CA par mois (12 derniers mois)
        $stmt = $this->db->prepare(
            "SELECT YEAR(date_document) AS annee, MONTH(date_document) AS mois,
             COALESCE(SUM(total_ht),0) AS ca_ht, COALESCE(SUM(total_ttc),0) AS ca_ttc, COUNT(*) AS nb
             FROM documents
             WHERE user_id=? AND type='facture' AND statut!='annule'
             AND date_document >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY YEAR(date_document), MONTH(date_document)
             ORDER BY annee, mois"
        );
        $stmt->execute([$uid]);
        $caMensuel = $stmt->fetchAll();

        // Top 5 clients
        $stmt = $this->db->prepare(
            "SELECT c.nom, COALESCE(SUM(d.total_ttc),0) AS total
             FROM documents d JOIN contacts c ON c.id=d.contact_id
             WHERE d.user_id=? AND d.type='facture' AND d.statut!='annule'
             AND YEAR(d.date_document)=YEAR(CURDATE())
             GROUP BY d.contact_id ORDER BY total DESC LIMIT 5"
        );
        $stmt->execute([$uid]);
        $topClients = $stmt->fetchAll();

        // Derniers documents
        $stmt = $this->db->prepare(
            "SELECT d.id, d.numero, d.type, d.statut, d.total_ttc, d.date_document, c.nom AS contact_nom
             FROM documents d JOIN contacts c ON c.id=d.contact_id
             WHERE d.user_id=? ORDER BY d.created_at DESC LIMIT 8"
        );
        $stmt->execute([$uid]);
        $derniersDocs = $stmt->fetchAll();

        Response::json([
            'ca_mois'       => $caMois,
            'ca_mois_prec'  => $caPrev,
            'impayes'       => $impayes,
            'retard'        => $retard,
            'devis_attente' => $devisAttente,
            'alertes'       => $alertes,
            'ca_mensuel'    => $caMensuel,
            'top_clients'   => $topClients,
            'derniers_docs' => $derniersDocs,
        ]);
    }
}
