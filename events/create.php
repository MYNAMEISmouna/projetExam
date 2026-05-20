<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — events/create.php                           ║
 * ║  Création d'un événement                                    ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 1.2
 *
 * CORRECTIONS EFFECTUÉES :
 *   1. Requêtes préparées (anti-injection SQL)
 *   2. Validation complète des données entrantes
 *   3. Gestion des exceptions PDO
 *   4. Retour de l'ID inséré (lastInsertId)
 *   5. Assainissement des données (sanitization)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

require_once __DIR__ . '/../config/db.php';

// ── Point d'entrée ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée. Utilisez POST.']);
    exit;
}

// Lecture du body JSON
$body = file_get_contents('php://input');
$data = json_decode($body, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Données JSON invalides.']);
    exit;
}

// ═════════════════════════════════════════════════════════════════════════
// VALIDATION DES DONNÉES (Partie 1.2)
// ═════════════════════════════════════════════════════════════════════════

$errors = [];

// Vérification des champs obligatoires
$required = ['title', 'description', 'date', 'location', 'capacity', 'category', 'organizer_email'];
foreach ($required as $field) {
    if (empty($data[$field])) {
        $errors[] = "Le champ '$field' est obligatoire.";
    }
}

// Validation spécifique
if (!empty($data['capacity']) && (!is_numeric($data['capacity']) || $data['capacity'] <= 0)) {
    $errors[] = "La capacité doit être un nombre positif.";
}

if (!empty($data['date']) && !strtotime($data['date'])) {
    $errors[] = "La date n'est pas valide.";
}

if (!empty($data['organizer_email']) && !filter_var($data['organizer_email'], FILTER_VALIDATE_EMAIL)) {
    $errors[] = "L'email de l'organisateur n'est pas valide.";
}

if (!empty($data['category'])) {
    $allowedCategories = ['tech', 'design', 'business', 'science'];
    if (!in_array(strtolower($data['category']), $allowedCategories)) {
        $errors[] = "Catégorie invalide. Acceptées : " . implode(', ', $allowedCategories);
    }
}

// En cas d'erreurs, retourner immédiatement
if (!empty($errors)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Validation échouée',
        'details' => $errors
    ]);
    exit;
}

// ═════════════════════════════════════════════════════════════════════════
// ASSAINISSEMENT DES DONNÉES (sanitization)
// ═════════════════════════════════════════════════════════════════════════
$sanitized = [
    'title'            => trim(htmlspecialchars($data['title'], ENT_QUOTES, 'UTF-8')),
    'description'      => trim(htmlspecialchars($data['description'], ENT_QUOTES, 'UTF-8')),
    'event_date'       => date('Y-m-d H:i:s', strtotime($data['date'])),
    'location'         => trim(htmlspecialchars($data['location'], ENT_QUOTES, 'UTF-8')),
    'capacity'         => (int)$data['capacity'],
    'category'         => strtolower(trim($data['category'])),
    'organizer_email'  => filter_var(trim($data['organizer_email']), FILTER_SANITIZE_EMAIL),
    'organizer_id'     => $data['organizer_id'] ?? null
];

try {
    $pdo = getDB();
    $eventId = createEvent($pdo, $sanitized);
    
    echo json_encode([
        'success'  => true,
        'event_id' => $eventId,
        'message'  => 'Événement créé avec succès.'
    ]);
    
} catch (PDOException $e) {
    error_log('[EventHub] events/create.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'error' => 'Erreur lors de la création de l\'événement.'
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}


// ═════════════════════════════════════════════════════════════════════════
// FONCTION CORRIGÉE — Partie 1.2
// ═════════════════════════════════════════════════════════════════════════

/**
 * Insère un nouvel événement en base de données.
 *
 * ✅ CORRECTIONS APPORTÉES :
 * 
 * 1. REQUÊTE PRÉPARÉE (anti-injection SQL)
 *    → AVANT : Concaténation directe '" . $data['title'] . "'
 *    → APRÈS  : Utilisation de prepare() avec marqueurs nominatifs :title
 *    → JUSTIFICATION : Empêche toute injection SQL même si les données contiennent
 *                      des caractères malveillants (ex: '; DROP TABLE events; --)
 * 
 * 2. EXECUTION AVEC BINDING
 *    → AVANT : $pdo->query($sql) — exécution directe dangereuse
 *    → APRÈS  : $stmt->execute($bindings) — sépare la requête des données
 *    → JUSTIFICATION : Les données sont liées en toute sécurité, PHP/MySQL
 *                      les traite comme des valeurs, jamais comme du code SQL
 * 
 * 3. GESTION DES EXCEPTIONS
 *    → AVANT : Aucune gestion, l'erreur faisait planter le script
 *    → APRÈS  : try/catch dans la fonction appelante
 *    → JUSTIFICATION : Permet de loguer l'erreur et retourner un message propre
 * 
 * 4. RETOUR DE L'ID GÉNÉRÉ
 *    → AVANT : Retournait toujours true (bug)
 *    → APRÈS  : Retourne $pdo->lastInsertId()
 *    → JUSTIFICATION : L'ID est utile pour rediriger ou générer un PDF
 * 
 * 5. VALEURS PAR DÉFAUT
 *    → AJOUT  : created_at = NOW() géré par MySQL
 *    → JUSTIFICATION : Horodatage automatique pour traçabilité
 *
 * @param  PDO   $pdo   Connexion à la base
 * @param  array $data  Données assainies (title, description, event_date, location, capacity, category, organizer_email, organizer_id)
 * @return int          ID du nouvel événement
 * @throws PDOException En cas d'erreur SQL
 */
function createEvent(PDO $pdo, array $data): int
{
    // ✅ CORRECTION 1 & 2 : Requête préparée avec marqueurs nominatifs
    $sql = "INSERT INTO events (
                title, 
                description, 
                event_date, 
                location, 
                capacity, 
                category, 
                organizer_email, 
                organizer_id, 
                created_at,
                alert_sent
            ) VALUES (
                :title, 
                :description, 
                :event_date, 
                :location, 
                :capacity, 
                :category, 
                :organizer_email, 
                :organizer_id, 
                NOW(),
                0
            )";
    
    // Préparation de la requête
    $stmt = $pdo->prepare($sql);
    
    // Association des valeurs (binding)
    $stmt->execute([
        ':title'            => $data['title'],
        ':description'      => $data['description'],
        ':event_date'       => $data['event_date'],
        ':location'         => $data['location'],
        ':capacity'         => $data['capacity'],
        ':category'         => $data['category'],
        ':organizer_email'  => $data['organizer_email'],
        ':organizer_id'     => $data['organizer_id']
    ]);
    
    // ✅ CORRECTION 4 : Retourne le vrai ID inséré
    return (int)$pdo->lastInsertId();
}


// ═════════════════════════════════════════════════════════════════════════
// FONCTION UTILITAIRE POUR LE FORMULAIRE (appelée par la vue HTML)
// ═════════════════════════════════════════════════════════════════════════

/**
 * Affiche le formulaire de création d'événement.
 * À inclure dans une page HTML ou à appeler directement.
 */
function showCreateEventForm(): void
{
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Créer un événement - EventHub Pro</title>
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="bg-slate-50">
        <div class="container mx-auto px-4 py-8 max-w-2xl">
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
                <h1 class="text-2xl font-bold font-display text-slate-800 mb-6">📅 Créer un événement</h1>
                
                <form id="event-form" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Titre *</label>
                        <input type="text" name="title" required
                               class="w-full px-4 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Description *</label>
                        <textarea name="description" rows="4" required
                               class="w-full px-4 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500"></textarea>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Date et heure *</label>
                        <input type="datetime-local" name="date" required
                               class="w-full px-4 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Lieu *</label>
                        <input type="text" name="location" required
                               class="w-full px-4 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Capacité *</label>
                        <input type="number" name="capacity" min="1" required
                               class="w-full px-4 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Catégorie *</label>
                        <select name="category" required
                                class="w-full px-4 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500">
                            <option value="">Sélectionner</option>
                            <option value="tech">Tech</option>
                            <option value="design">Design</option>
                            <option value="business">Business</option>
                            <option value="science">Science</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Email organisateur *</label>
                        <input type="email" name="organizer_email" required
                               class="w-full px-4 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <button type="submit"
                            class="w-full py-3 bg-blue-600 text-white font-bold rounded-xl hover:bg-blue-700 transition">
                        Créer l'événement →
                    </button>
                </form>
            </div>
        </div>
        
        <div id="toast-container" class="fixed bottom-4 right-4 z-50"></div>
        
        <script>
            document.getElementById('event-form').addEventListener('submit', async (e) => {
                e.preventDefault();
                
                const formData = new FormData(e.target);
                const data = Object.fromEntries(formData.entries());
                
                const btn = e.target.querySelector('button[type="submit"]');
                const originalText = btn.textContent;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner"></span> Création en cours...';
                
                try {
                    const response = await fetch('events/create.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(data)
                    });
                    
                    const result = await response.json();
                    
                    if (result.success) {
                        showToast('✅ Événement créé avec succès !', 'success');
                        setTimeout(() => {
                            window.location.href = 'index.php';
                        }, 1500);
                    } else {
                        showToast(result.error || 'Erreur lors de la création', 'error');
                    }
                } catch (err) {
                    showToast('Erreur réseau', 'error');
                } finally {
                    btn.disabled = false;
                    btn.textContent = originalText;
                }
            });
            
            function showToast(message, type) {
                const container = document.getElementById('toast-container');
                const toast = document.createElement('div');
                toast.className = `toast ${type}`;
                toast.textContent = message;
                container.appendChild(toast);
                setTimeout(() => toast.remove(), 3000);
            }
        </script>
        
        <style>
            .toast {
                padding: 12px 20px;
                border-radius: 12px;
                margin-top: 10px;
                font-weight: 500;
                animation: slideIn 0.3s ease;
            }
            .toast.success { background: #10B981; color: white; }
            .toast.error { background: #EF4444; color: white; }
            .spinner {
                display: inline-block;
                width: 16px;
                height: 16px;
                border: 2px solid white;
                border-top-color: transparent;
                border-radius: 50%;
                animation: spin 0.6s linear infinite;
                margin-right: 8px;
            }
            @keyframes spin { to { transform: rotate(360deg); } }
            @keyframes slideIn {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
        </style>
    </body>
    </html>
    <?php
}

// Si appelé sans méthode POST (GET), afficher le formulaire
if ($_SERVER['REQUEST_METHOD'] === 'GET' && (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] !== 'XMLHttpRequest')) {
    showCreateEventForm();
    exit;
}