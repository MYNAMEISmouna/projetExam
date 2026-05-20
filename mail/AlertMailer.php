<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — mail/AlertMailer.php                        ║
 * ║  Email d'alerte organisateur (seuil 80%)                    ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 2.2
 *
 * SOLUTION POUR ÉVITER LES ENVOIS MULTIPLES :
 *   → Vérification de la colonne events.alert_sent
 *   → Si déjà envoyé → retour false immédiat
 *   → Après envoi réussi → UPDATE alert_sent = 1
 *   → Protection transactionnelle pour les requêtes concurrentes
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../pdf/report.php';

class AlertMailer
{
    /**
     * Envoie l'email d'alerte de capacité à l'organisateur.
     *
     * ⚠️ PROTECTION CONTRE LES ENVOIS MULTIPLES :
     * 
     * PROBLÈME : Si 3 personnes s'inscrivent en même temps, toutes peuvent
     *            déclencher le seuil 80% avant que le flag alert_sent soit mis à jour.
     * 
     * SOLUTION IMPLÉMENTÉE :
     *   1. Vérification du flag alert_sent en base
     *   2. Utilisation d'une transaction + SELECT FOR UPDATE
     *   3. UPDATE immédiat après envoi réussi
     *   4. Double vérification avant envoi
     *
     * @param  PDO   $pdo
     * @param  array $event   Données complètes de l'événement
     * @return bool
     */
    public static function sendCapacityAlert(PDO $pdo, array $event): bool
    {
        // ════════════════════════════════════════════════════════════════
        // PARTIE 2.2.A — Vérifier si l'alerte a déjà été envoyée
        // ════════════════════════════════════════════════════════════════
        
        // Première vérification rapide (sans transaction)
        if ($event['alert_sent'] == 1) {
            error_log("[AlertMailer] Alerte déjà envoyée pour l'événement " . $event['id']);
            return false;
        }
        
        // Calcul du taux de remplissage
        $currentCount = isset($event['registered_count']) ? (int)$event['registered_count'] : 0;
        $capacity = (int)$event['capacity'];
        $fillPercentage = round(($currentCount / $capacity) * 100);
        
        // Vérifier qu'on est bien au-dessus du seuil (évite les envois accidentels)
        if ($fillPercentage < 80) {
            error_log("[AlertMailer] Taux ($fillPercentage%) < 80% pour event " . $event['id']);
            return false;
        }
        
        // ════════════════════════════════════════════════════════════════
        // VÉRIFICATION TRANSACTIONNELLE (anti-race condition)
        // ════════════════════════════════════════════════════════════════
        
        try {
            // Commencer une transaction
            $pdo->beginTransaction();
            
            // Vérifier à nouveau avec verrouillage de ligne (SELECT FOR UPDATE)
            $stmt = $pdo->prepare("
                SELECT alert_sent, 
                       (SELECT COUNT(*) FROM registrations WHERE event_id = :id) as current_count
                FROM events 
                WHERE id = :id 
                FOR UPDATE
            ");
            $stmt->execute([':id' => $event['id']]);
            $check = $stmt->fetch();
            
            // Si l'alerte a déjà été envoyée pendant la transaction, annuler
            if ($check && $check['alert_sent'] == 1) {
                $pdo->rollBack();
                error_log("[AlertMailer] Alerte déjà envoyée (vérification transactionnelle)");
                return false;
            }
            
            // Vérifier le taux à nouveau
            $currentCount = (int)$check['current_count'];
            $fillPercentage = round(($currentCount / $capacity) * 100);
            
            if ($fillPercentage < 80) {
                $pdo->rollBack();
                error_log("[AlertMailer] Taux ($fillPercentage%) < 80% (vérification transactionnelle)");
                return false;
            }
            
            // ════════════════════════════════════════════════════════════
            // PARTIE 2.2.B — Générer le rapport PDF
            // ════════════════════════════════════════════════════════════
            
            // Créer un dossier temporaire si nécessaire
            $tempDir = __DIR__ . '/../pdf/temp';
            if (!file_exists($tempDir)) {
                mkdir($tempDir, 0777, true);
            }
            
            $tempPdf = $tempDir . '/report_event_' . $event['id'] . '_' . date('Ymd_His') . '.pdf';
            
            // Générer le rapport PDF
            $reportGenerated = false;
            if (function_exists('generateOrganizerReport')) {
                $reportGenerated = generateOrganizerReport($pdo, $event['id'], $tempPdf);
            } else {
                // Fallback: utiliser la méthode statique si disponible
                $reportGenerated = ReportGenerator::generate($pdo, $event['id'], $tempPdf);
            }
            
            // ════════════════════════════════════════════════════════════
            // PARTIE 2.2.C — Charger le template et envoyer l'email
            // ════════════════════════════════════════════════════════════
            
            $templatePath = __DIR__ . '/templates/alert.html';
            $htmlTemplate = file_get_contents($templatePath);
            
            // Template par défaut si le fichier n'existe pas
            if (!$htmlTemplate) {
                $htmlTemplate = self::getDefaultTemplate();
            }
            
            // Construction des données pour le template
            $organizerName = $event['organizer_name'] ?? 'Organisateur';
            $remainingPlaces = $capacity - $currentCount;
            $dashboardLink = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
            $dashboardLink .= '/eventhub/dashboard.php';
            
            // Remplacer les placeholders
            $replacements = [
                '{{ORGANIZER_NAME}}' => htmlspecialchars($organizerName),
                '{{EVENT_TITLE}}' => htmlspecialchars($event['title']),
                '{{FILL_PCT}}' => $fillPercentage,
                '{{REGISTERED}}' => $currentCount,
                '{{CAPACITY}}' => $capacity,
                '{{REMAINING}}' => $remainingPlaces,
                '{{EVENT_DATE}}' => date('d/m/Y à H:i', strtotime($event['event_date'])),
                '{{EVENT_LOCATION}}' => htmlspecialchars($event['location']),
                '{{DASHBOARD_LINK}}' => $dashboardLink,
                '{{YEAR}}' => date('Y')
            ];
            
            $htmlBody = str_replace(array_keys($replacements), array_values($replacements), $htmlTemplate);
            $textBody = strip_tags($htmlBody);
            
            // Envoyer l'email
            $mail = createMailer();
            $mail->addAddress($event['organizer_email'], $organizerName);
            $mail->Subject = '⚠️ Alerte capacité - ' . $event['title'] . ' (' . $fillPercentage . '%)';
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody;
            
            // Attacher le PDF si généré avec succès
            if ($reportGenerated && file_exists($tempPdf)) {
                $mail->addAttachment($tempPdf, 'rapport_' . $event['id'] . '_' . date('Ymd') . '.pdf');
            }
            
            $mail->send();
            
            // ════════════════════════════════════════════════════════════
            // MARQUER L'ALERTE COMME ENVOYÉE (dans la transaction)
            // ════════════════════════════════════════════════════════════
            
            $updateStmt = $pdo->prepare("
                UPDATE events 
                SET alert_sent = 1, 
                    updated_at = NOW() 
                WHERE id = :id AND alert_sent = 0
            ");
            $updateStmt->execute([':id' => $event['id']]);
            
            // Valider la transaction
            $pdo->commit();
            
            // Log succès
            logMailSuccess($pdo, 'capacity_alert', $event['organizer_email'], $event['id']);
            
            // Nettoyer le fichier temporaire
            if (file_exists($tempPdf)) {
                @unlink($tempPdf);
            }
            
            error_log("[AlertMailer] Alerte envoyée avec succès pour event " . $event['id']);
            return true;
            
        } catch (PDOException $e) {
            // Erreur base de données - annuler la transaction
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("[AlertMailer] PDO Exception: " . $e->getMessage());
            logMailError($pdo, 'capacity_alert', $event['organizer_email'], $e->getMessage(), $event['id']);
            return false;
            
        } catch (Exception $e) {
            // Erreur email - annuler la transaction (pas de marquage alert_sent)
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("[AlertMailer] Exception: " . $e->getMessage());
            logMailError($pdo, 'capacity_alert', $event['organizer_email'], $e->getMessage(), $event['id']);
            return false;
        }
    }
    
    /**
     * Template HTML par défaut pour l'alerte
     */
    private static function getDefaultTemplate(): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alerte capacité événement</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: linear-gradient(135deg, #F59E0B, #D97706); color: white; padding: 30px 20px; text-align: center; border-radius: 16px 16px 0 0; }
        .header h1 { margin: 0; font-size: 24px; }
        .content { background: #fff; padding: 30px; border: 1px solid #e5e7eb; border-top: none; border-radius: 0 0 16px 16px; }
        .warning { background: #FEF3C7; padding: 20px; border-radius: 12px; margin: 20px 0; border-left: 4px solid #F59E0B; }
        .stats { background: #f3f4f6; padding: 20px; border-radius: 12px; margin: 20px 0; }
        .stat-number { font-size: 32px; font-weight: bold; color: #F59E0B; }
        .stat-label { font-size: 12px; color: #6B7280; margin-top: 5px; }
        .progress-bar { background: #e5e7eb; border-radius: 10px; height: 20px; overflow: hidden; margin: 15px 0; }
        .progress-fill { background: #F59E0B; height: 100%; border-radius: 10px; transition: width 0.5s ease; }
        .btn { display: inline-block; background: #2563EB; color: white; padding: 12px 24px; text-decoration: none; border-radius: 8px; margin: 10px 0; }
        .footer { text-align: center; padding: 20px; font-size: 12px; color: #6B7280; border-top: 1px solid #e5e7eb; margin-top: 20px; }
        .grid-2 { display: flex; gap: 20px; margin: 20px 0; }
        .grid-item { flex: 1; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>⚠️ Alerte de capacité</h1>
            <p style="margin: 10px 0 0; opacity: 0.9;">Votre événement approche de sa capacité maximale</p>
        </div>
        <div class="content">
            <p>Bonjour <strong>{{ORGANIZER_NAME}}</strong>,</p>
            
            <div class="warning">
                <p style="margin: 0; font-size: 18px;">
                    <strong>{{EVENT_TITLE}}</strong> a atteint <strong>{{FILL_PCT}}%</strong> de sa capacité !
                </p>
            </div>
            
            <div class="progress-bar">
                <div class="progress-fill" style="width: {{FILL_PCT}}%;"></div>
            </div>
            
            <div class="stats">
                <div class="grid-2">
                    <div class="grid-item">
                        <div class="stat-number">{{REGISTERED}}</div>
                        <div class="stat-label">Inscriptions</div>
                    </div>
                    <div class="grid-item">
                        <div class="stat-number">{{CAPACITY}}</div>
                        <div class="stat-label">Capacité totale</div>
                    </div>
                    <div class="grid-item">
                        <div class="stat-number">{{REMAINING}}</div>
                        <div class="stat-label">Places restantes</div>
                    </div>
                </div>
            </div>
            
            <div style="margin: 20px 0; padding: 15px; background: #f0f9ff; border-radius: 8px;">
                <p style="margin: 0;"><strong>📅 Date :</strong> {{EVENT_DATE}}</p>
                <p style="margin: 10px 0 0;"><strong>📍 Lieu :</strong> {{EVENT_LOCATION}}</p>
            </div>
            
            <p>📎 <strong>Pièce jointe</strong> : Rapport complet de l'événement (PDF) avec la liste des inscrits.</p>
            
            <p style="text-align: center;">
                <a href="{{DASHBOARD_LINK}}" class="btn">📊 Voir le dashboard en direct</a>
            </p>
            
            <hr style="margin: 30px 0;">
            <p style="font-size: 12px; color: #666; text-align: center;">
                EventHub Pro — Système d'alerte automatique<br>
                Ce message a été généré automatiquement.
            </p>
        </div>
        <div class="footer">
            <p>EventHub Pro — ENSA Marrakech © {{YEAR}}</p>
        </div>
    </div>
</body>
</html>
HTML;
    }
    
    /**
     * Vérifie si une alerte a déjà été envoyée pour un événement
     * 
     * @param PDO $pdo
     * @param int $eventId
     * @return bool
     */
    public static function isAlertSent(PDO $pdo, int $eventId): bool
    {
        $stmt = $pdo->prepare("SELECT alert_sent FROM events WHERE id = :id");
        $stmt->execute([':id' => $eventId]);
        $result = $stmt->fetch();
        return $result && $result['alert_sent'] == 1;
    }
}