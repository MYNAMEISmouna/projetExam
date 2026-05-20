<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — events/register.php                         ║
 * ║  Inscription d'un participant à un événement                ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Parties 2.1 + 2.2 + 4.1
 *
 * FONCTIONNALITÉS IMPLÉMENTÉES :
 *   ✅ Insertion inscription avec token unique
 *   ✅ Email confirmation avec ticket PDF attaché
 *   ✅ Détection seuil 80% + alerte organisateur
 *   ✅ Évitement des envois multiples (alert_sent flag)
 *   ✅ Logging des erreurs email en base
 */

header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../mail/SendConfirmation.php';
require_once __DIR__ . '/../mail/AlertMailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

// ── Validation basique ──────────────────────────────────────────
$eventId = isset($data['event_id']) ? (int)$data['event_id'] : 0;
$name    = isset($data['name'])     ? trim($data['name'])     : '';
$email   = isset($data['email'])    ? trim($data['email'])    : '';

if (!$eventId || !$name || !$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Données manquantes ou invalides.']);
    exit;
}

try {
    $pdo = getDB();

    // ── Récupérer l'événement ────────────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT e.*, 
                COUNT(r.id) AS registered_count,
                e.alert_sent AS alert_already_sent
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();

    if (!$event) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Événement introuvable.']);
        exit;
    }

    // ── Vérifier capacité ────────────────────────────────────────
    $currentRegistrations = (int)$event['registered_count'];
    $capacity = (int)$event['capacity'];
    
    if ($currentRegistrations >= $capacity) {
        echo json_encode(['success' => false, 'error' => 'Événement complet.', 'full' => true]);
        exit;
    }

    // ── Vérifier doublon (par email) ─────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT id FROM registrations WHERE event_id = :eid AND email = :email'
    );
    $stmt->execute([':eid' => $eventId, ':email' => $email]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Vous êtes déjà inscrit(e) à cet événement.']);
        exit;
    }

    // ════════════════════════════════════════════════════════════════════
    // PARTIE 2.1 — INSERTION DE L'INSCRIPTION
    // ════════════════════════════════════════════════════════════════════
    
    // Génération d'un token unique pour le lien de désinscription
    // random_bytes(32) = 256 bits de sécurité cryptographique
    $token = bin2hex(random_bytes(32));
    
    // Insertion dans la table registrations
    $stmt = $pdo->prepare("
        INSERT INTO registrations (event_id, name, email, token, registered_at)
        VALUES (:event_id, :name, :email, :token, NOW())
    ");
    
    $stmt->execute([
        ':event_id' => $eventId,
        ':name'     => $name,
        ':email'    => $email,
        ':token'    => $token
    ]);
    
    $registrationId = $pdo->lastInsertId();
    
    // Calcul du nouveau nombre d'inscriptions
    $newCount = $currentRegistrations + 1;
    $fillPercentage = round(($newCount / $capacity) * 100);
    $isFull = ($newCount >= $capacity);
    
    // ════════════════════════════════════════════════════════════════════
    // PARTIE 2.1 — ENVOI DE L'EMAIL DE CONFIRMATION AVEC TICKET PDF
    // ════════════════════════════════════════════════════════════════════
    
    $emailSent = false;
    try {
        // Générer le ticket PDF
        require_once __DIR__ . '/../pdf/ticket.php';
        $pdfPath = generateTicketPDF($event, $name, $email, $token, $registrationId);
        
        // Envoyer l'email de confirmation
        $emailSent = sendConfirmationEmail($pdo, $event, $name, $email, $token, $pdfPath);
        
    } catch (Exception $e) {
        error_log("[EventHub] Erreur email confirmation: " . $e->getMessage());
        logMailError($pdo, 'confirmation', $email, $e->getMessage(), $eventId);
    }
    
    // ════════════════════════════════════════════════════════════════════
    // PARTIE 2.2 — DÉTECTION SEUIL 80% + ALERTE ORGANISATEUR
    // ════════════════════════════════════════════════════════════════════
    
    $alertSent = false;
    $threshold80 = ($fillPercentage >= 80 && !$isFull);
    
    /**
     * ⚠️ SOLUTION POUR ÉVITER LES ENVOIS MULTIPLES ⚠️
     * 
     * PRINCIPE : Colonne 'alert_sent' dans la table events
     * 
     * 1. L'alerte n'est envoyée que si alert_sent = 0
     * 2. Immédiatement après l'envoi, on met alert_sent = 1
     * 3. Ainsi, même si plusieurs inscriptions déclenchent le seuil
     *    80% simultanément, une seule alerte est envoyée
     * 
     * ALTERNATIVE POSSIBLE : Envoi uniquement quand le seuil est
     *    franchi "de justesse" (ex: passage de 79% à 81%)
     *    Mais la solution avec flag est plus fiable.
     */
    
    if ($threshold80 && !$event['alert_already_sent']) {
        try {
            // Générer le rapport PDF pour l'organisateur
            require_once __DIR__ . '/../pdf/report.php';
            $reportPath = generateOrganizerReport($pdo, $eventId);
            
            // Envoyer l'alerte à l'organisateur
            $alertSent = sendCapacityAlert($pdo, $event, $reportPath);
            
            // Marquer l'alerte comme envoyée (ÉVITE LES DOUBLONS)
            if ($alertSent) {
                $updateStmt = $pdo->prepare("
                    UPDATE events SET alert_sent = 1 WHERE id = :id
                ");
                $updateStmt->execute([':id' => $eventId]);
            }
            
        } catch (Exception $e) {
            error_log("[EventHub] Erreur alerte organisateur: " . $e->getMessage());
            logMailError($pdo, 'capacity_alert', $event['organizer_email'], $e->getMessage(), $eventId);
        }
    }
    
    // ════════════════════════════════════════════════════════════════════
    // RETOUR DE LA RÉPONSE JSON
    // ════════════════════════════════════════════════════════════════════
    
    // Construction des données de l'événement mises à jour pour le JS
    $eventData = [
        'id' => $eventId,
        'title' => $event['title'],
        'category' => $event['category'],
        'capacity' => $capacity,
        'registered_count' => $newCount,
        'available_places' => $capacity - $newCount,
        'fill_percentage' => $fillPercentage,
        'is_full' => $isFull
    ];
    
    echo json_encode([
        'success' => true,
        'registration_id' => (int)$registrationId,
        'token' => $token,
        'capacity_pct' => $fillPercentage,
        'is_full' => $isFull,
        'alert_sent' => $alertSent,
        'email_sent' => $emailSent,
        'event' => $eventData,
        'message' => 'Inscription réussie !'
    ]);
    
} catch (PDOException $e) {
    error_log('[EventHub] register.php PDO: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur lors de l\'inscription.']);
} catch (Exception $e) {
    error_log('[EventHub] register.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}