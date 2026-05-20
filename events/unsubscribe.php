<?php
/**
 * EventHub Pro — events/unsubscribe.php
 * Gestion de la désinscription avec token
 */

require_once __DIR__ . '/../config/db.php';

$token = $_GET['token'] ?? '';

if (empty($token)) {
    die("Token manquant.");
}

try {
    $pdo = getDB();
    
    // Vérifier le token
    $stmt = $pdo->prepare("
        SELECT r.*, e.title, e.event_date, e.capacity,
               (SELECT COUNT(*) FROM registrations WHERE event_id = e.id) as current_count
        FROM registrations r
        JOIN events e ON e.id = r.event_id
        WHERE r.token = :token
    ");
    $stmt->execute([':token' => $token]);
    $registration = $stmt->fetch();
    
    if (!$registration) {
        die("Token invalide ou inscription déjà annulée.");
    }
    
    // Traitement de la désinscription
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Supprimer l'inscription
        $stmt = $pdo->prepare("DELETE FROM registrations WHERE token = :token");
        $stmt->execute([':token' => $token]);
        
        header('Location: unsubscribe.php?success=1');
        exit;
    }
    
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Désinscription - <?= htmlspecialchars($registration['title']) ?></title>
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="bg-slate-50">
        <div class="max-w-md mx-auto mt-20 p-6 bg-white rounded-2xl shadow-sm border border-slate-200">
            <?php if (isset($_GET['success'])): ?>
                <div class="text-center">
                    <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                        <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                    </div>
                    <h1 class="text-2xl font-bold text-slate-900 mb-2">Désinscription confirmée</h1>
                    <p class="text-slate-600 mb-6">Vous êtes bien désinscrit de l'événement.</p>
                    <a href="/eventhub/index.php" class="inline-block px-6 py-2 bg-blue-600 text-white rounded-xl">Retour aux événements</a>
                </div>
            <?php else: ?>
                <div class="text-center">
                    <div class="w-16 h-16 bg-amber-100 rounded-full flex items-center justify-center mx-auto mb-4">
                        <span class="text-3xl">⚠️</span>
                    </div>
                    <h1 class="text-xl font-bold text-slate-900 mb-2">Annuler mon inscription</h1>
                    <p class="text-slate-600 mb-2">Êtes-vous sûr de vouloir vous désinscrire de :</p>
                    <p class="font-bold text-lg text-slate-900 mb-4">"<?= htmlspecialchars($registration['title']) ?>"</p>
                    <p class="text-sm text-slate-500 mb-6">📅 le <?= date('d/m/Y', strtotime($registration['event_date'])) ?></p>
                    
                    <form method="POST" class="space-y-3">
                        <button type="submit" class="w-full px-6 py-3 bg-red-600 text-white rounded-xl font-bold">
                            ✓ Confirmer ma désinscription
                        </button>
                        <a href="/eventhub/index.php" class="inline-block w-full px-6 py-3 bg-slate-200 text-slate-700 rounded-xl font-bold text-center">
                            ← Retour
                        </a>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </body>
    </html>
    <?php
} catch (PDOException $e) {
    die("Erreur : " . $e->getMessage());
}