<?php
/**
 * EventHub Pro — install.php
 * Script d'installation de la base de données
 */

echo "<pre>=== Installation EventHub Pro ===\n\n";

// Lire le fichier schema.sql
$sqlFile = __DIR__ . '/database/schema.sql';
if (!file_exists($sqlFile)) {
    die("❌ Fichier database/schema.sql introuvable.\n");
}

$sql = file_get_contents($sqlFile);

try {
    require_once __DIR__ . '/config/db.php';
    $pdo = getDB();
    
    // Exécuter les requêtes
    $pdo->exec("DROP DATABASE IF EXISTS eventhub_db");
    $pdo->exec("CREATE DATABASE eventhub_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE eventhub_db");
    
    // Exécuter chaque requête séparément
    $queries = array_filter(array_map('trim', explode(';', $sql)));
    foreach ($queries as $query) {
        if (!empty($query)) {
            $pdo->exec($query);
        }
    }
    
    echo "✅ Base de données installée avec succès !\n";
    echo "📁 Base : eventhub_db\n";
    echo "👤 Utilisateur admin : admin@ensa.ma / password123\n\n";
    echo "⚠️ N'oubliez pas de supprimer ce fichier pour des raisons de sécurité.\n";
    
} catch (PDOException $e) {
    die("❌ Erreur : " . $e->getMessage() . "\n");
}