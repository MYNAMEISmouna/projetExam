<?php
session_start();
require_once __DIR__ . '/../config/db.php';

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

$pdo = getDB();

// Récupérer les événements
$stmt = $pdo->prepare("
    SELECT e.*, 
           COUNT(r.id) as registrations_count
    FROM events e
    LEFT JOIN registrations r ON e.id = r.event_id
    GROUP BY e.id
    ORDER BY e.event_date ASC
");
$stmt->execute();
$events = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - EventHub Pro</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: Arial, sans-serif;
            background: #f5f5f5;
        }
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }
        .card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .event-item {
            border-left: 4px solid #667eea;
            margin-bottom: 15px;
        }
        .event-title {
            font-size: 18px;
            font-weight: bold;
        }
        .stats {
            display: flex;
            gap: 20px;
            margin-top: 10px;
            flex-wrap: wrap;
        }
        .stat {
            background: #f0f0f0;
            padding: 8px 15px;
            border-radius: 8px;
        }
        .logout {
            color: white;
            text-decoration: none;
            background: rgba(255,255,255,0.2);
            padding: 8px 16px;
            border-radius: 8px;
        }
        h2 {
            margin-bottom: 20px;
        }
        .success {
            background: #d4edda;
            color: #155724;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>📊 Dashboard Organisateur</h1>
        <a href="../auth/logout.php" class="logout">🚪 Déconnexion</a>
    </div>
    
    <div class="container">
        <?php if (isset($_SESSION['user_name'])): ?>
            <div class="card">
                <h2>👋 Bonjour, <?= htmlspecialchars($_SESSION['user_name']) ?></h2>
                <p>Email: <?= htmlspecialchars($_SESSION['user_email']) ?></p>
                <p>Rôle: <?= htmlspecialchars($_SESSION['user_role']) ?></p>
            </div>
        <?php endif; ?>
        
        <h2>📅 Mes événements</h2>
        
        <?php if (empty($events)): ?>
            <div class="card">
                <p>Aucun événement trouvé.</p>
                <p><a href="../events/create.php">➕ Créer un événement</a></p>
            </div>
        <?php else: ?>
            <?php foreach ($events as $event): ?>
                <div class="card event-item">
                    <div class="event-title"><?= htmlspecialchars($event['title']) ?></div>
                    <div class="stats">
                        <div class="stat">📅 <?= date('d/m/Y', strtotime($event['event_date'])) ?></div>
                        <div class="stat">📍 <?= htmlspecialchars($event['location']) ?></div>
                        <div class="stat">👥 <?= $event['registrations_count'] ?? 0 ?>/<?= $event['capacity'] ?></div>
                        <div class="stat">📧 <?= htmlspecialchars($event['organizer_email']) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>
</html>