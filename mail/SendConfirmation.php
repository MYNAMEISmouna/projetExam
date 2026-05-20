<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — mail/SendConfirmation.php                   ║
 * ║  Email de confirmation d'inscription                        ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 2.1
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';

class SendConfirmation
{
    /**
     * Envoie l'email de confirmation d'inscription.
     *
     * @param  PDO    $pdo
     * @param  array  $event   Données de l'événement (depuis la BD)
     * @param  string $name    Nom du participant
     * @param  string $email   Email du participant
     * @param  string $token   Token unique de désinscription
     * @return bool            true si envoi réussi, false sinon
     */
    public static function send(PDO $pdo, array $event, string $name, string $email, string $token): bool
    {
        // ════════════════════════════════════════════════════════════════
        // 2.1.A — Charger et personnaliser le template HTML
        // ════════════════════════════════════════════════════════════════
        
        // Chargement du template
        $templatePath = __DIR__ . '/templates/confirmation.html';
        
        if (!file_exists($templatePath)) {
            error_log("Template non trouvé: " . $templatePath);
            logMailError($pdo, 'confirmation', $email, "Template non trouvé");
            return false;
        }
        
        $html = file_get_contents($templatePath);
        
        if ($html === false) {
            logMailError($pdo, 'confirmation', $email, "Impossible de lire le template");
            return false;
        }
        
        // Formatage de la date en français
        $dateFormatted = self::formatDateFrench($event['event_date']);
        
        // Construction des URLs
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $baseUrl = $protocol . $host;
        
        $unsubscribeLink = $baseUrl . "/unsubscribe.php?token=" . urlencode($token);
        $ticketLink = $baseUrl . "/ticket.php?token=" . urlencode($token);
        
        // Remplacement des placeholders
        $html = str_replace('{{PARTICIPANT_NAME}}', htmlspecialchars($name), $html);
        $html = str_replace('{{EVENT_TITLE}}', htmlspecialchars($event['title']), $html);
        $html = str_replace('{{EVENT_DATE}}', $dateFormatted, $html);
        $html = str_replace('{{EVENT_LOCATION}}', htmlspecialchars($event['location']), $html);
        $html = str_replace('{{UNSUBSCRIBE_LINK}}', $unsubscribeLink, $html);
        $html = str_replace('{{TICKET_LINK}}', $ticketLink, $html);
        $html = str_replace('{{YEAR}}', date('Y'), $html);
        
        // ════════════════════════════════════════════════════════════════
        // 2.1.B — Envoyer avec PHPMailer
        // ════════════════════════════════════════════════════════════════
        
        try {
            $mail = createMailer();
            $mail->addAddress($email, $name);
            $mail->Subject = 'Votre inscription — ' . $event['title'];
            $mail->Body    = $html;
            $mail->AltBody = strip_tags($html); // version texte brut
            
            // TODO 3.1 — Attacher le ticket PDF généré
            // $pdfPath = generateTicketPDF($pdo, $registrationId, $token, 'F', $tempPath);
            // $mail->addAttachment($pdfPath, 'ticket_' . $event['id'] . '.pdf');
            
            $mail->send();
            
            // Log de succès (optionnel)
            self::logSuccess($pdo, $email, $event['id']);
            
            return true;
            
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            logMailError($pdo, 'confirmation', $email, $e->getMessage());
            return false;
        }
    }
    
    /**
     * Formate une date en français
     */
    private static function formatDateFrench(string $date): string
    {
        $timestamp = strtotime($date);
        $jours = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
        $mois = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
                 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
        
        return sprintf('%s %d %s %d à %s',
            $jours[date('w', $timestamp)],
            date('d', $timestamp),
            $mois[date('n', $timestamp) - 1],
            date('Y', $timestamp),
            date('H\hi', $timestamp)
        );
    }
    
    /**
     * Log le succès de l'envoi
     */
    private static function logSuccess(PDO $pdo, string $email, ?int $eventId): void
    {
        try {
            $sql = "INSERT INTO mail_logs (type, recipient, event_id, created_at) 
                    VALUES ('confirmation', :email, :event_id, NOW())";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':email' => $email, ':event_id' => $eventId]);
        } catch (PDOException $e) {
            // Échec silencieux du log
        }
    }
}