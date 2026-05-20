<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — config/db.php                               ║
 * ║  Connexion à la base de données via PDO                     ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Avec fonctions de logging
 */

// ── Configuration ─────────────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'eventhub_db');   // Nom de votre base de données
define('DB_USER', 'root');          // Votre utilisateur MySQL
define('DB_PASS', '');              // Votre mot de passe MySQL
define('DB_CHARSET', 'utf8mb4');

/**
 * Retourne une instance PDO configurée et prête à l'emploi.
 *
 * @return PDO
 * @throws PDOException si la connexion échoue
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('[EventHub] DB Connection failed: ' . $e->getMessage());
            http_response_code(500);
            die(json_encode([
                'success' => false,
                'error'   => 'Erreur de connexion à la base de données.'
            ]));
        }
    }

    return $pdo;
}

/**
 * Alias de getDB() pour compatibilité avec les autres fichiers
 * Certains fichiers utilisent getPDOConnection()
 * 
 * @return PDO
 */
function getPDOConnection(): PDO
{
    return getDB();
}

/**
 * Enregistre une erreur d'envoi d'email en base de données
 *
 * @param PDO|null $pdo
 * @param string $type Type d'email ('confirmation', 'capacity_alert', etc.)
 * @param string $recipient Destinataire
 * @param string $errorMessage Message d'erreur
 * @param int|null $eventId ID de l'événement (optionnel)
 */
function logMailError(?PDO $pdo, string $type, string $recipient, string $errorMessage, ?int $eventId = null): void
{
    try {
        // Si PDO n'est pas fourni, on le récupère
        if ($pdo === null) {
            $pdo = getDB();
        }
        
        $sql = "INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at) 
                VALUES (:type, :recipient, :event_id, :error_message, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':type' => $type,
            ':recipient' => $recipient,
            ':event_id' => $eventId,
            ':error_message' => substr($errorMessage, 0, 1000)
        ]);
    } catch (PDOException $e) {
        // Échec silencieux du log - on écrit dans error_log de PHP
        error_log("[EventHub] logMailError failed: " . $e->getMessage());
        error_log("[EventHub] Original error: " . $errorMessage);
    }
}

/**
 * Enregistre un succès d'envoi d'email en base de données
 *
 * @param PDO|null $pdo
 * @param string $type Type d'email
 * @param string $recipient Destinataire
 * @param int|null $eventId ID de l'événement (optionnel)
 */
function logMailSuccess(?PDO $pdo, string $type, string $recipient, ?int $eventId = null): void
{
    try {
        if ($pdo === null) {
            $pdo = getDB();
        }
        
        $sql = "INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at) 
                VALUES (:type, :recipient, :event_id, NULL, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':type' => $type,
            ':recipient' => $recipient,
            ':event_id' => $eventId
        ]);
    } catch (PDOException $e) {
        error_log("[EventHub] logMailSuccess failed: " . $e->getMessage());
    }
}

/**
 * Vérifie la connexion à la base de données
 *
 * @return array ['success' => bool, 'message' => string]
 */
function testDatabaseConnection(): array
{
    try {
        $pdo = getDB();
        $stmt = $pdo->query("SELECT 1 as test");
        $result = $stmt->fetch();
        return ['success' => true, 'message' => 'Connexion DB OK'];
    } catch (PDOException $e) {
        return ['success' => false, 'message' => $e->getMessage()];
    }
}
?>