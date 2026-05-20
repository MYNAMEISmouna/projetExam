<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — api/events.php                              ║
 * ║  Endpoint AJAX — Liste et recherche des événements          ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 1.3 + Partie 4.1
 * ADAPTÉ AU SCHÉMA : eventhub_db
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/db.php';

// ── Lecture des paramètres (GET ou POST JSON) ─────────────────────────────
$params = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body   = file_get_contents('php://input');
    $params = json_decode($body, true) ?? [];
} else {
    $params = $_GET;
}

$keyword   = isset($params['keyword'])   ? trim($params['keyword'])    : '';
$category  = isset($params['category'])  ? trim($params['category'])   : '';
$dateFrom  = isset($params['date_from']) ? trim($params['date_from'])  : '';
$dateTo    = isset($params['date_to'])   ? trim($params['date_to'])    : '';
$hasPlaces = isset($params['has_places']) ? (bool)$params['has_places'] : false;
$page      = isset($params['page'])      ? max(1, (int)$params['page']) : 1;
$perPage   = 6;

try {
    $pdo    = getDB();
    $result = searchEvents($pdo, $keyword, $category, $dateFrom, $dateTo, $hasPlaces, $page, $perPage);

    echo json_encode([
        'success' => true,
        'data'    => $result['events'],
        'meta'    => [
            'total'    => $result['total'],
            'page'     => $page,
            'per_page' => $perPage,
            'pages'    => ceil($result['total'] / $perPage),
        ]
    ]);

} catch (Exception $e) {
    error_log('[EventHub] api/events.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}


/**
 * Recherche des événements avec filtres combinables.
 *
 * ADAPTATION AU SCHÉMA :
 *   → Table events avec colonnes : id, title, description, event_date, location, capacity, category
 *   → Table registrations avec : id, event_id, user_id (ou email selon implémentation)
 *   → Jointure avec registrations pour compter les inscriptions
 *
 * @param PDO    $pdo
 * @param string $keyword     Recherche dans title et description
 * @param string $category    Filtre par catégorie exacte
 * @param string $dateFrom    Date minimum (format Y-m-d)
 * @param string $dateTo      Date maximum (format Y-m-d)
 * @param bool   $hasPlaces   Si true : exclure les événements complets
 * @param int    $page        Numéro de page
 * @param int    $perPage     Résultats par page
 * @return array              ['events' => [...], 'total' => int]
 */
function searchEvents(
    PDO    $pdo,
    string $keyword   = '',
    string $category  = '',
    string $dateFrom  = '',
    string $dateTo    = '',
    bool   $hasPlaces = false,
    int    $page      = 1,
    int    $perPage   = 6
): array {

    $conditions = [];
    $bindings   = [];

    // ════════════════════════════════════════════════════════════════════
    // 1. FILTRE MOT-CLÉ (recherche dans titre ET description)
    // ════════════════════════════════════════════════════════════════════
    if ($keyword !== '') {
        $conditions[] = '(e.title LIKE :keyword OR e.description LIKE :keyword)';
        $bindings[':keyword'] = '%' . $keyword . '%';
    }

    // ════════════════════════════════════════════════════════════════════
    // 2. FILTRE CATÉGORIE (correspondance exacte sur la colonne category)
    // ════════════════════════════════════════════════════════════════════
    if ($category !== '') {
        $conditions[] = 'e.category = :category';
        $bindings[':category'] = $category;
    }

    // ════════════════════════════════════════════════════════════════════
    // 3. FILTRE DATE DE DÉBUT (événements APRÈS cette date)
    // ════════════════════════════════════════════════════════════════════
    if ($dateFrom !== '') {
        $conditions[] = 'DATE(e.event_date) >= :dateFrom';
        $bindings[':dateFrom'] = $dateFrom;
    }

    // ════════════════════════════════════════════════════════════════════
    // 4. FILTRE DATE DE FIN (événements AVANT cette date)
    // ════════════════════════════════════════════════════════════════════
    if ($dateTo !== '') {
        $conditions[] = 'DATE(e.event_date) <= :dateTo';
        $bindings[':dateTo'] = $dateTo;
    }

    // ════════════════════════════════════════════════════════════════════
    // 5. REQUÊTE PRINCIPALE (avec comptage des inscriptions)
    // ════════════════════════════════════════════════════════════════════
    $baseSelect = "SELECT e.id,
                          e.title,
                          e.description,
                          e.event_date,
                          e.location,
                          e.capacity,
                          e.category,
                          e.organizer_email,
                          COALESCE(COUNT(r.id), 0) AS registered_count,
                          (e.capacity - COALESCE(COUNT(r.id), 0)) AS available_places,
                          ROUND(COALESCE(COUNT(r.id), 0) / e.capacity * 100) AS fill_percentage
                   FROM events e
                   LEFT JOIN registrations r ON r.event_id = e.id";

    // Construction des conditions WHERE
    $whereConditions = [];
    $whereBindings = [];
    
    foreach ($conditions as $condition) {
        $whereConditions[] = $condition;
    }
    
    $whereClause = '';
    if (!empty($whereConditions)) {
        $whereClause = ' WHERE ' . implode(' AND ', $whereConditions);
    }

    // ════════════════════════════════════════════════════════════════════
    // 6. REQUÊTE COUNT (pour la pagination)
    // ════════════════════════════════════════════════════════════════════
    $countSql = "SELECT COUNT(DISTINCT e.id) as total
                 FROM events e
                 LEFT JOIN registrations r ON r.event_id = e.id" .
                 $whereClause;
    
    // Ajout du filtre hasPlaces pour le COUNT
    if ($hasPlaces) {
        $countSql .= " GROUP BY e.id HAVING (e.capacity - COALESCE(COUNT(r.id), 0)) > 0";
        $countSql = "SELECT COUNT(*) as total FROM (" . $countSql . ") as filtered";
    }
    
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($bindings);
    $total = $stmt->fetchColumn();

    // ════════════════════════════════════════════════════════════════════
    // 7. REQUÊTE FINALE AVEC GROUP BY ET PAGINATION
    // ════════════════════════════════════════════════════════════════════
    $offset = ($page - 1) * $perPage;
    
    $finalSql = $baseSelect .
                $whereClause .
                " GROUP BY e.id " .
                " ORDER BY e.event_date ASC";
    
    // Application du filtre hasPlaces (nécessite HAVING)
    if ($hasPlaces) {
        $finalSql .= " HAVING (e.capacity - COALESCE(COUNT(r.id), 0)) > 0";
    }
    
    $finalSql .= " LIMIT :limit OFFSET :offset";
    
    $stmt = $pdo->prepare($finalSql);
    
    // Binder tous les paramètres + pagination
    foreach ($bindings as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    
    $stmt->execute();
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'events' => $events,
        'total'  => (int)$total
    ];
}