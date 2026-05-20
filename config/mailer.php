<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — config/mailer.php                           ║
 * ║  Configuration PHPMailer - Version MAILHOG (local)          ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

// ── CONFIGURATION POUR MAILHOG (SERVEUR SMTP LOCAL) ─────────────────────────
// MailHog est un faux serveur SMTP qui capture tous les emails
// Interface web: http://localhost:8025

define('SMTP_HOST',       'localhost');     // ⚠️ CHANGÉ: localhost au lieu de sandbox
define('SMTP_PORT',       1025);            // ⚠️ CHANGÉ: 1025 au lieu de 2525
define('SMTP_USER',       '');              // ⚠️ VIDÉ - Pas d'authentification
define('SMTP_PASS',       '');              // ⚠️ VIDÉ - Pas d'authentification
define('SMTP_FROM_NAME',  'EventHub Pro — ENSA Marrakech');
define('SMTP_ENCRYPTION', '');              // ⚠️ VIDÉ - Pas de TLS

// ── Chargement PHPMailer ───────────────────────────────────────────────────
$composerAutoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
} else {
    // Option B — inclusion directe (structure alternative)
    $phpmailerPath = __DIR__ . '/../lib/PHPMailer/src/PHPMailer.php';
    if (file_exists($phpmailerPath)) {
        require_once __DIR__ . '/../lib/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../lib/PHPMailer/src/SMTP.php';
        require_once __DIR__ . '/../lib/PHPMailer/src/Exception.php';
    } else {
        // Fallback: essayer sans sous-dossier src
        $phpmailerPath2 = __DIR__ . '/../lib/PHPMailer/PHPMailer.php';
        if (file_exists($phpmailerPath2)) {
            require_once __DIR__ . '/../lib/PHPMailer/PHPMailer.php';
            require_once __DIR__ . '/../lib/PHPMailer/SMTP.php';
            require_once __DIR__ . '/../lib/PHPMailer/Exception.php';
        } else {
            die("❌ PHPMailer manquant. Vérifiez le chemin: lib/PHPMailer/");
        }
    }
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Crée et retourne une instance PHPMailer préconfigurée.
 */
function createMailer(): PHPMailer
{
    $mail = new PHPMailer(true);
    
    // Configuration pour MailHog (pas d'authentification)
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = false;                    // Pas d'auth pour MailHog
    $mail->Username   = '';
    $mail->Password   = '';
    $mail->SMTPSecure = '';                       // Pas de TLS
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';
    
    // Timeout
    $mail->Timeout = 30;
    
    // Expéditeur (utilise un email par défaut si pas configuré)
    $fromEmail = 'no-reply@eventhub-pro.com';
    $mail->setFrom($fromEmail, SMTP_FROM_NAME);
    $mail->isHTML(true);
    
    return $mail;
}

/**
 * Teste la configuration SMTP.
 */
function testMailerConnection(): array
{
    try {
        $mail = createMailer();
        $mail->addAddress('test@example.com');
        $mail->Subject = 'Test de connexion SMTP';
        $mail->Body = 'Ceci est un test de configuration SMTP pour EventHub Pro.';
        $mail->AltBody = strip_tags($mail->Body);
        
        $mail->send();
        return ['success' => true, 'message' => 'Configuration SMTP OK'];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'Erreur SMTP: ' . ($mail->ErrorInfo ?? $e->getMessage())
        ];
    }
}

/**
 * Enregistre une erreur d'email en base de données.
 */
function logMailError(PDO $pdo, string $type, string $to, string $error, ?int $eventId = null): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at)
             VALUES (:type, :to, :event_id, :error, NOW())'
        );
        $stmt->execute([
            ':type'     => $type,
            ':to'       => $to,
            ':event_id' => $eventId,
            ':error'    => substr($error, 0, 1000),
        ]);
    } catch (PDOException $e) {
        error_log('[EventHub] logMailError DB failed: ' . $e->getMessage());
    }
}

/**
 * Enregistre un envoi d'email réussi en base de données.
 */
function logMailSuccess(PDO $pdo, string $type, string $to, ?int $eventId = null): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at)
             VALUES (:type, :to, :event_id, NULL, NOW())'
        );
        $stmt->execute([
            ':type'     => $type,
            ':to'       => $to,
            ':event_id' => $eventId
        ]);
    } catch (PDOException $e) {
        error_log('[EventHub] logMailSuccess DB failed: ' . $e->getMessage());
    }
}

/**
 * Envoie un email avec gestion des erreurs et logging.
 */
function sendEmail(PDO $pdo, string $type, string $to, string $subject, string $htmlBody, string $textBody, ?int $eventId = null, ?array $attachments = null): bool
{
    try {
        $mail = createMailer();
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $textBody;
        
        if ($attachments) {
            foreach ($attachments as $file) {
                if (file_exists($file)) {
                    $mail->addAttachment($file);
                }
            }
        }
        
        $mail->send();
        logMailSuccess($pdo, $type, $to, $eventId);
        return true;
        
    } catch (Exception $e) {
        $error = $mail->ErrorInfo ?? $e->getMessage();
        logMailError($pdo, $type, $to, $error, $eventId);
        error_log("[EventHub] Email failed ($type): $error");
        return false;
    }
}
?>
