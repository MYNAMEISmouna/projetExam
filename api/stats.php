<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — api/stats.php                               ║
 * ║  Endpoint AJAX — Statistiques temps réel (Dashboard)        ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 4.2
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/db.php';

// ════════════════════════════════════════════════════════════════════════
// 1. VÉRIFICATION SESSION (Optionnel pour le MVP, obligatoire pour la suite)
// ════════════════════════════════════════════════════════════════════════
session_start();

// Décommenter pour la sécurité en production
/*
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'organizer') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error'   => 'Accès réservé aux organisateurs.'
    ]);
    exit;
}
*/

try {
    $pdo = getDB();
    $stats = getDashboardStats($pdo);
    
    echo json_encode([
        'success' => true,
        'generated_at' => date('Y-m-d H:i:s'),
        'summary' => $stats['summary'],
        'top3' => $stats['top3'],
        'per_event' => $stats['per_event'],
        'registrations_by_day' => $stats['registrations_by_day']
    ]);
    
} catch (Exception $e) {
    error_log('[EventHub] api/stats.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Erreur lors de la récupération des statistiques.'
    ]);
}

/**
 * Récupère toutes les statistiques pour le dashboard
 * 
 * OPTIMISATION : Une seule requête avec sous-requêtes pour éviter N+1
 *
 * @param PDO $pdo
 * @return array
 */
function getDashboardStats(PDO $pdo): array {
    
    // ════════════════════════════════════════════════════════════════════
    // REQUÊTE UNIQUE : Toutes les stats en une seule requête
    // ════════════════════════════════════════════════════════════════════
    $sql = "
        SELECT 
            -- Summary global
            (SELECT COUNT(*) FROM events) AS total_events,
            (SELECT COUNT(*) FROM registrations) AS total_registered,
            (SELECT COUNT(*) FROM registrations 
             WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS new_last_24h,
            
            -- Taux de remplissage moyen
            ROUND(AVG(
                CASE 
                    WHEN e.capacity > 0 
                    THEN (COALESCE(r.cnt, 0) / e.capacity) * 100 
                    ELSE 0 
                END
            )) AS avg_fill_pct,
            
            -- Nombre d'alertes (événements à 80%+)
            SUM(CASE 
                WHEN COALESCE(r.cnt, 0) >= e.capacity * 0.8 
                THEN 1 
                ELSE 0 
            END) AS alert_count,
            
            -- Top 3 événements (données brutes pour classement côté PHP)
            GROUP_CONCAT(
                DISTINCT CONCAT(
                    e.id, '|', 
                    e.title, '|', 
                    e.category, '|',
                    COALESCE(r.cnt, 0), '|',
                    e.capacity
                ) ORDER BY (COALESCE(r.cnt, 0) / e.capacity) DESC LIMIT 3
            ) AS top3_raw,
            
            -- Tous les événements (pour per_event)
            GROUP_CONCAT(
                DISTINCT CONCAT(
                    e.id, '|',
                    e.title, '|',
                    e.category, '|',
                    e.capacity, '|',
                    COALESCE(r.cnt, 0), '|',
                    CASE WHEN COALESCE(r.cnt, 0) >= e.capacity THEN 1 ELSE 0 END
                ) ORDER BY e.event_date ASC
            ) AS per_event_raw
            
        FROM events e
        LEFT JOIN (
            SELECT event_id, COUNT(*) AS cnt
            FROM registrations
            GROUP BY event_id
        ) r ON r.event_id = e.id
    ";
    
    $stmt = $pdo->query($sql);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // ════════════════════════════════════════════════════════════════════
    // 2. TRAITEMENT TOP 3
    // ════════════════════════════════════════════════════════════════════
    $top3 = [];
    if ($row['top3_raw']) {
        $top3Items = explode(',', $row['top3_raw']);
        foreach ($top3Items as $item) {
            list($id, $title, $category, $registered, $capacity) = explode('|', $item);
            $fill_pct = ($capacity > 0) ? round(($registered / $capacity) * 100) : 0;
            $top3[] = [
                'id' => (int)$id,
                'title' => $title,
                'category' => $category,
                'registered' => (int)$registered,
                'capacity' => (int)$capacity,
                'fill_pct' => $fill_pct
            ];
        }
    }
    
    // ════════════════════════════════════════════════════════════════════
    // 3. TRAITEMENT PER_EVENT
    // ════════════════════════════════════════════════════════════════════
    $perEvent = [];
    if ($row['per_event_raw']) {
        $perEventItems = explode(',', $row['per_event_raw']);
        foreach ($perEventItems as $item) {
            list($id, $title, $category, $capacity, $registered, $is_full) = explode('|', $item);
            $fill_pct = ($capacity > 0) ? round(($registered / $capacity) * 100) : 0;
            $perEvent[] = [
                'id' => (int)$id,
                'title' => $title,
                'category' => $category,
                'capacity' => (int)$capacity,
                'registered' => (int)$registered,
                'fill_pct' => $fill_pct,
                'is_full' => (bool)$is_full
            ];
        }
    }
    
    // ════════════════════════════════════════════════════════════════════
    // 4. REQUÊTE REGISTRATIONS_BY_DAY (7 derniers jours)
    // ════════════════════════════════════════════════════════════════════
    $registrationsByDay = [];
    $sqlDays = "
        SELECT 
            DATE(registered_at) AS day,
            COUNT(*) AS count
        FROM registrations
        WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(registered_at)
        ORDER BY day ASC
    ";
    $stmtDays = $pdo->query($sqlDays);
    $registrationsByDay = $stmtDays->fetchAll(PDO::FETCH_ASSOC);
    
    // ════════════════════════════════════════════════════════════════════
    // 5. CONSTRUCTION DU RÉSULTAT FINAL
    // ════════════════════════════════════════════════════════════════════
    return [
        'summary' => [
            'total_events' => (int)$row['total_events'],
            'total_registered' => (int)$row['total_registered'],
            'new_last_24h' => (int)$row['new_last_24h'],
            'avg_fill_pct' => (int)$row['avg_fill_pct'],
            'alert_count' => (int)$row['alert_count']
        ],
        'top3' => $top3,
        'per_event' => $perEvent,
        'registrations_by_day' => $registrationsByDay
    ];
}