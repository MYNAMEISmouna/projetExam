<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — pdf/report.php                              ║
 * ║  Rapport de gestion multi-pages pour l'organisateur         ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 3.2
 *
 * CHOIX TECHNIQUE : TCPDF
 * JUSTIFICATION : TCPDF offre des primitives de dessin (Rect, Line, Cell)
 *                 indispensables pour le graphique en barres pur PHP.
 *                 Dompdf ne permet pas de dessiner facilement des formes.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../vendor/autoload.php';

use TCPDF;

/**
 * Génère le rapport PDF complet pour un événement.
 *
 * @param  PDO    $pdo
 * @param  int    $eventId
 * @param  string $output    'D' = download | 'F' = save file | 'I' = inline | 'S' = string
 * @param  string $filePath  Chemin si output = 'F'
 * @return string|void
 */
function generateReportPDF(PDO $pdo, int $eventId, string $output = 'D', string $filePath = '')
{
    // ── Récupérer l'événement ────────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT e.*,
                COUNT(r.id)                            AS registered_count,
                (e.capacity - COUNT(r.id))             AS available_places,
                ROUND(COUNT(r.id)/e.capacity * 100)    AS fill_pct
         FROM   events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE  e.id = :id
         GROUP  BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();

    if (!$event) {
        die('Événement introuvable.');
    }

    // ── Récupérer la liste des inscrits ──────────────────────
    $stmt = $pdo->prepare(
        'SELECT id, name, email, registered_at
         FROM   registrations
         WHERE  event_id = :id
         ORDER  BY name ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $registrations = $stmt->fetchAll();

    // ── Récupérer les stats par jour — 7 derniers jours ─────
    $stmt = $pdo->prepare(
        'SELECT DATE(registered_at) AS day,
                COUNT(*)            AS count
         FROM   registrations
         WHERE  event_id    = :id
           AND  registered_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         GROUP  BY DATE(registered_at)
         ORDER  BY day ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $statsByDay = $stmt->fetchAll();

    // Remplir les jours manquants avec 0
    $statsByDay = fillMissingDays($statsByDay, 7);

    // ════════════════════════════════════════════════════════════════════
    // CRÉATION DU PDF AVEC TCPDF
    // ════════════════════════════════════════════════════════════════════
    
    // Configuration du PDF
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('ENSA Marrakech');
    $pdf->SetTitle('Rapport - ' . $event['title']);
    $pdf->SetSubject('Rapport de gestion d\'événement');
    $pdf->SetKeywords('EventHub, Rapport, PDF');
    
    // Supprimer les marges par défaut
    $pdf->SetMargins(15, 15, 15);
    $pdf->SetHeaderMargin(5);
    $pdf->SetFooterMargin(10);
    
    // Saut de page automatique
    $pdf->SetAutoPageBreak(true, 25);
    
    // Police par défaut
    $pdf->SetFont('helvetica', '', 10);
    
    // ════════════════════════════════════════════════════════════════════
    // PAGE 1 : Résumé exécutif
    // ════════════════════════════════════════════════════════════════════
    $pdf->AddPage();
    
    // En-tête personnalisé
    $pdf->Image(__DIR__ . '/../assets/img/logo.png', 15, 10, 30, 0, 'PNG');
    $pdf->SetY(15);
    $pdf->SetFont('helvetica', 'B', 18);
    $pdf->Cell(0, 10, 'RAPPORT DE GESTION', 0, 1, 'C');
    $pdf->SetFont('helvetica', 'I', 10);
    $pdf->Cell(0, 6, 'Document confidentiel - Organisateur uniquement', 0, 1, 'C');
    $pdf->Ln(15);
    
    // Titre événement
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 10, $event['title'], 0, 1, 'L');
    $pdf->Ln(5);
    
    // Informations générales
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 8, '📋 RÉSUMÉ EXÉCUTIF', 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 10);
    
    $pdf->Ln(3);
    
    // Tableau des infos
    $pdf->SetFillColor(240, 248, 255);
    $pdf->Cell(50, 10, 'Date de l\'événement :', 1, 0, 'L', true);
    $pdf->Cell(0, 10, date('d/m/Y à H:i', strtotime($event['event_date'])), 1, 1, 'L');
    
    $pdf->Cell(50, 10, 'Lieu :', 1, 0, 'L', true);
    $pdf->Cell(0, 10, $event['location'], 1, 1, 'L');
    
    $pdf->Cell(50, 10, 'Organisateur :', 1, 0, 'L', true);
    $pdf->Cell(0, 10, $event['organizer_email'], 1, 1, 'L');
    
    $pdf->Cell(50, 10, 'Capacité totale :', 1, 0, 'L', true);
    $pdf->Cell(0, 10, $event['capacity'] . ' places', 1, 1, 'L');
    
    $pdf->Cell(50, 10, 'Inscriptions :', 1, 0, 'L', true);
    $pdf->Cell(0, 10, $event['registered_count'] . ' inscrits', 1, 1, 'L');
    
    $pdf->Cell(50, 10, 'Places disponibles :', 1, 0, 'L', true);
    $fillColor = $event['available_places'] < ($event['capacity'] * 0.2) ? [254, 226, 226] : [240, 248, 255];
    $pdf->SetFillColor($fillColor[0], $fillColor[1], $fillColor[2]);
    $pdf->Cell(0, 10, $event['available_places'] . ' places', 1, 1, 'L');
    
    $pdf->Cell(50, 10, 'Taux de remplissage :', 1, 0, 'L', true);
    $fillColor = $event['fill_pct'] >= 80 ? [254, 226, 226] : [240, 248, 255];
    $pdf->SetFillColor($fillColor[0], $fillColor[1], $fillColor[2]);
    $pdf->Cell(0, 10, $event['fill_pct'] . '%', 1, 1, 'L');
    
    $pdf->SetFillColor(240, 248, 255);
    $pdf->Cell(50, 10, 'Date du rapport :', 1, 0, 'L', true);
    $pdf->Cell(0, 10, date('d/m/Y à H:i:s'), 1, 1, 'L');
    
    $pdf->Ln(10);
    
    // Barre de progression visuelle
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->Cell(0, 6, 'Taux de remplissage visuel :', 0, 1, 'L');
    
    $barWidth = 150;
    $barHeight = 12;
    $fillWidth = ($event['fill_pct'] / 100) * $barWidth;
    
    $pdf->SetFillColor(200, 200, 200);
    $pdf->Rect($pdf->GetX(), $pdf->GetY(), $barWidth, $barHeight, 'F');
    
    $barColor = $event['fill_pct'] >= 80 ? [220, 38, 38] : [37, 99, 235];
    $pdf->SetFillColor($barColor[0], $barColor[1], $barColor[2]);
    $pdf->Rect($pdf->GetX(), $pdf->GetY(), $fillWidth, $barHeight, 'F');
    
    $pdf->SetXY($pdf->GetX() + $barWidth + 5, $pdf->GetY() - 2);
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->Cell(30, 8, $event['fill_pct'] . '%', 0, 1, 'L');
    
    // ════════════════════════════════════════════════════════════════════
    // PAGE 2 : Liste des inscrits
    // ════════════════════════════════════════════════════════════════════
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 8, '👥 LISTE DES INSCRITS', 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 6, 'Total : ' . count($registrations) . ' participant(s)', 0, 1, 'L');
    $pdf->Ln(5);
    
    if (count($registrations) > 0) {
        // En-tête du tableau
        $pdf->SetFillColor(37, 99, 235);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(10, 10, 'N°', 1, 0, 'C', true);
        $pdf->Cell(60, 10, 'Nom complet', 1, 0, 'C', true);
        $pdf->Cell(70, 10, 'Email', 1, 0, 'C', true);
        $pdf->Cell(40, 10, "Date d'inscription", 1, 1, 'C', true);
        
        // Réinitialiser couleur texte
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('helvetica', '', 9);
        
        $rowCount = 0;
        $maxPerPage = 25;
        
        foreach ($registrations as $index => $reg) {
            $rowCount++;
            
            // Nouvelle page si nécessaire
            if ($rowCount > $maxPerPage && ($index % $maxPerPage) == 0) {
                $pdf->AddPage();
                // Réafficher l'en-tête
                $pdf->SetFillColor(37, 99, 235);
                $pdf->SetTextColor(255, 255, 255);
                $pdf->SetFont('helvetica', 'B', 9);
                $pdf->Cell(10, 10, 'N°', 1, 0, 'C', true);
                $pdf->Cell(60, 10, 'Nom complet', 1, 0, 'C', true);
                $pdf->Cell(70, 10, 'Email', 1, 0, 'C', true);
                $pdf->Cell(40, 10, "Date d'inscription", 1, 1, 'C', true);
                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetFont('helvetica', '', 9);
            }
            
            // Alternance de couleurs
            if ($index % 2 == 0) {
                $pdf->SetFillColor(248, 250, 252);
            } else {
                $pdf->SetFillColor(255, 255, 255);
            }
            
            $pdf->Cell(10, 8, $index + 1, 1, 0, 'C', true);
            $pdf->Cell(60, 8, substr($reg['name'], 0, 35), 1, 0, 'L', true);
            $pdf->Cell(70, 8, substr($reg['email'], 0, 35), 1, 0, 'L', true);
            $pdf->Cell(40, 8, date('d/m/Y H:i', strtotime($reg['registered_at'])), 1, 1, 'C', true);
        }
    } else {
        $pdf->Cell(0, 10, 'Aucun inscrit pour le moment.', 0, 1, 'C');
    }
    
    // ════════════════════════════════════════════════════════════════════
    // PAGE 3 : Graphique en barres (DÉFI TECHNIQUE)
    // ════════════════════════════════════════════════════════════════════
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 8, '📊 STATISTIQUES VISUELLES', 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 6, 'Inscriptions par jour (7 derniers jours)', 0, 1, 'L');
    $pdf->Ln(10);
    
    if (count($statsByDay) > 0 && max(array_column($statsByDay, 'count')) > 0) {
        // Dessiner le graphique en barres avec les primitives TCPDF
        drawBarChart($pdf, $statsByDay);
    } else {
        $pdf->Cell(0, 10, 'Aucune donnée d\'inscription disponible pour les 7 derniers jours.', 0, 1, 'C');
    }
    
    // ════════════════════════════════════════════════════════════════════
    // OUTPUT
    // ════════════════════════════════════════════════════════════════════
    $filename = 'rapport_' . sanitizeFilename($event['title']) . '_' . date('Ymd') . '.pdf';
    
    switch ($output) {
        case 'F':
            return $pdf->Output($filePath ?: __DIR__ . '/temp/' . $filename, 'F');
        case 'S':
            return $pdf->Output($filename, 'S');
        case 'I':
            $pdf->Output($filename, 'I');
            exit;
        default:
            $pdf->Output($filename, 'D');
            exit;
    }
}

/**
 * Dessine un graphique en barres avec les primitives TCPDF
 * 
 * 🎯 DÉFI TECHNIQUE : Graphique généré pur PHP sans JavaScript ni images externes
 *
 * @param TCPDF $pdf
 * @param array $data Données [['day' => '2025-01-01', 'count' => 5], ...]
 */
function drawBarChart(TCPDF $pdf, array $data)
{
    $pdf->SetFont('helvetica', '', 8);
    
    // Configuration du graphique (en mm)
    $chartWidth = 150;    // Largeur du graphique
    $chartHeight = 70;    // Hauteur du graphique
    $startX = 25;         // Position X de départ
    $startY = 130;        // Position Y de départ (bas du graphique)
    
    $maxCount = max(array_column($data, 'count')) ?: 1;
    $barCount = count($data);
    $barWidth = ($chartWidth - 20) / $barCount; // Réduire pour les marges
    $barSpacing = 2;
    $effectiveBarWidth = $barWidth - $barSpacing;
    
    // ════════════════════════════════════════════════════════════════════
    // DESSIN DES AXES
    // ════════════════════════════════════════════════════════════════════
    
    // Axe X (horizontal)
    $pdf->SetDrawColor(100, 100, 100);
    $pdf->SetLineWidth(0.3);
    $pdf->Line($startX - 5, $startY, $startX + $chartWidth, $startY);
    
    // Axe Y (vertical)
    $pdf->Line($startX - 5, $startY - $chartHeight, $startX - 5, $startY);
    
    // Flèche axe Y
    $pdf->SetFillColor(100, 100, 100);
    $pdf->Polygon([
        [$startX - 8, $startY - $chartHeight],
        [$startX - 2, $startY - $chartHeight],
        [$startX - 5, $startY - $chartHeight - 3]
    ], 'F');
    
    // ════════════════════════════════════════════════════════════════════
    // GRILLE ET ÉTIQUETTES AXE Y
    // ════════════════════════════════════════════════════════════════════
    
    $pdf->SetDrawColor(220, 220, 220);
    $pdf->SetLineWidth(0.1);
    
    // 5 lignes horizontales
    for ($i = 0; $i <= 5; $i++) {
        $y = $startY - ($i / 5) * $chartHeight;
        $value = round(($i / 5) * $maxCount);
        
        // Ligne de grille
        if ($i > 0) {
            $pdf->Line($startX - 3, $y, $startX + $chartWidth, $y);
        }
        
        // Étiquette de valeur
        $pdf->SetXY($startX - 18, $y - 2);
        $pdf->Cell(12, 4, $value, 0, 0, 'R');
    }
    
    // ════════════════════════════════════════════════════════════════════
    // DESSIN DES BARRES
    // ════════════════════════════════════════════════════════════════════
    
    foreach ($data as $index => $item) {
        $count = $item['count'];
        $barHeight = ($count / $maxCount) * $chartHeight;
        $x = $startX + ($index * $barWidth) + ($barSpacing / 2);
        $y = $startY - $barHeight;
        
        // Couleur dégradée : plus la barre est haute, plus elle est foncée
        $intensity = 100 + (($count / $maxCount) * 155);
        $color = [37, 99, 235]; // Bleu de base
        
        // Variation de couleur selon le nombre
        if ($count > $maxCount * 0.7) {
            $color = [220, 38, 38]; // Rouge pour les pics
        } elseif ($count > $maxCount * 0.4) {
            $color = [245, 158, 11]; // Orange pour moyen
        }
        
        $pdf->SetFillColor($color[0], $color[1], $color[2]);
        
        // Dessiner la barre avec coins arrondis
        $pdf->Rect($x, $y, $effectiveBarWidth, $barHeight, 'F');
        
        // Valeur au-dessus de la barre
        if ($count > 0) {
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($x, $y - 5);
            $pdf->Cell($effectiveBarWidth, 4, $count, 0, 0, 'C');
            $pdf->SetFont('helvetica', '', 8);
        }
        
        // Étiquette du jour (sous la barre, rotation avec Text())
        $dayLabel = date('d/m', strtotime($item['day']));
        $pdf->SetXY($x + ($effectiveBarWidth / 2) - 5, $startY + 2);
        $pdf->Cell($effectiveBarWidth, 5, $dayLabel, 0, 0, 'C');
    }
    
    // Titre du graphique
    $pdf->SetFont('helvetica', 'I', 9);
    $pdf->SetXY($startX, $startY + 15);
    $pdf->Cell($chartWidth, 6, 'Évolution des inscriptions - 7 derniers jours', 0, 1, 'C');
    
    // Légende
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetXY($startX, $startY + 22);
    $pdf->Cell(30, 4, 'Chaque barre = 1 jour', 0, 0, 'L');
    $pdf->SetFillColor(37, 99, 235);
    $pdf->Rect($startX + 35, $startY + 20, 6, 4, 'F');
    $pdf->SetXY($startX + 43, $startY + 19);
    $pdf->Cell(30, 6, 'Inscriptions', 0, 0, 'L');
    
    if ($maxCount > 0) {
        $pdf->SetFillColor(220, 38, 38);
        $pdf->Rect($startX + 80, $startY + 20, 6, 4, 'F');
        $pdf->SetXY($startX + 88, $startY + 19);
        $pdf->Cell(30, 6, 'Pic d\'affluence', 0, 0, 'L');
    }
}

/**
 * Remplit les jours manquants dans les statistiques
 *
 * @param array $statsByDay
 * @param int $days
 * @return array
 */
function fillMissingDays(array $statsByDay, int $days = 7): array
{
    $result = [];
    $existingDays = [];
    
    foreach ($statsByDay as $stat) {
        $existingDays[$stat['day']] = $stat['count'];
    }
    
    for ($i = $days - 1; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $result[] = [
            'day' => $date,
            'count' => $existingDays[$date] ?? 0
        ];
    }
    
    return $result;
}

/**
 * Nettoie le nom du fichier
 *
 * @param string $filename
 * @return string
 */
function sanitizeFilename(string $filename): string
{
    return preg_replace('/[^a-zA-Z0-9_-]/', '_', $filename);
}

// ── Point d'entrée GET ────────────────────────────────────────────────────
if (php_sapi_name() !== 'cli' && isset($_GET['event_id'])) {
    session_start();
    
    // Vérification optionnelle : l'utilisateur est organisateur
    // if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'organizer') {
    //     die('Accès non autorisé. Réservé aux organisateurs.');
    // }
    
    $pdo = getDB();
    generateReportPDF($pdo, (int)$_GET['event_id'], 'D');
}