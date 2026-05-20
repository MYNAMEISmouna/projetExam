<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — pdf/ticket.php                              ║
 * ║  Génération du ticket PDF d'inscription                     ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 3.1
 *
 * CHOIX TECHNIQUE : TCPDF
 * JUSTIFICATION : 
 *   - TCPDF offre un meilleur contrôle du positionnement absolu
 *   - Possibilité d'ajouter des formes, bordures et dégradés
 *   - Léger et rapide pour des tickets simples
 *   - Compatible QR Code sans dépendances supplémentaires complexes
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../vendor/autoload.php';

use TCPDF;

// Chargement de la librairie QR Code
require_once __DIR__ . '/../lib/phpqrcode/qrlib.php';

/**
 * Génère le ticket PDF pour une inscription donnée.
 *
 * @param  PDO    $pdo
 * @param  int    $registrationId
 * @param  string $token           Token de désinscription
 * @param  string $output          'D' = download, 'F' = save to file, 'I' = inline, 'S' = string
 * @param  string $filePath        Chemin de sauvegarde si output = 'F'
 * @return string|void             Chemin du fichier si output='F', sinon envoi direct
 */
function generateTicketPDF(
    PDO    $pdo,
    int    $registrationId,
    string $token,
    string $output   = 'D',
    string $filePath = ''
) {
    // ── Récupérer les données de l'inscription ───────────────
    $stmt = $pdo->prepare(
        "SELECT r.id,
                r.name,
                r.email,
                r.registered_at,
                e.id as event_id,
                e.title,
                e.event_date,
                e.location,
                e.category,
                e.capacity
         FROM   registrations r
         JOIN   events e ON e.id = r.event_id
         WHERE  r.id    = :rid
           AND  r.token = :token"
    );
    $stmt->execute([':rid' => $registrationId, ':token' => $token]);
    $data = $stmt->fetch();

    if (!$data) {
        http_response_code(404);
        die('Inscription introuvable ou token invalide.');
    }

    // Nombre d'inscrits (pour le numéro de ticket)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = :eid");
    $stmt->execute([':eid' => $data['event_id']]);
    $registeredCount = $stmt->fetchColumn();
    
    // Numéro de ticket unique (format: EVT-YYYY-XXXXX)
    $ticketNumber = sprintf('EVT-%04d-%05d', $data['event_id'], $data['id']);
    
    // ── Couleurs par catégorie ─────────────────────────────────────────
    $categoryColors = [
        'tech'     => ['primary' => '#2563EB', 'light' => '#DBEAFE', 'dark' => '#1E40AF', 'name' => '🔧 Tech'],
        'design'   => ['primary' => '#7C3AED', 'light' => '#EDE9FE', 'dark' => '#5B21B6', 'name' => '🎨 Design'],
        'business' => ['primary' => '#EA580C', 'light' => '#FEF3C7', 'dark' => '#C2410C', 'name' => '💼 Business'],
        'science'  => ['primary' => '#16A34A', 'light' => '#DCFCE7', 'dark' => '#15803D', 'name' => '🔬 Science'],
    ];
    $colors = $categoryColors[$data['category']] ?? ['primary' => '#0F1F3D', 'light' => '#F8FAFC', 'dark' => '#0F172A', 'name' => '📌 Événement'];
    
    // ── Données du QR Code ─────────────────────────────────────────────
    // Format: eventId|registrationId|token
    $qrData = $data['event_id'] . '|' . $data['id'] . '|' . $token;
    $qrTempFile = sys_get_temp_dir() . '/qr_' . $data['id'] . '_' . time() . '.png';
    
    // Générer le QR Code avec phpqrcode
    QRcode::png($qrData, $qrTempFile, QR_ECLEVEL_M, 6);
    
    // ════════════════════════════════════════════════════════════════════
    // CONSTRUCTION DU PDF AVEC TCPDF
    // ════════════════════════════════════════════════════════════════════
    
    // Format A5 paysage (210mm x 148mm)
    $pdf = new TCPDF('L', 'mm', 'A5', true, 'UTF-8', false);
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('ENSA Marrakech');
    $pdf->SetTitle('Ticket - ' . $data['title']);
    $pdf->SetSubject('Ticket d\'inscription');
    $pdf->SetKeywords('Ticket, EventHub, QR Code');
    
    // Supprimer les en-têtes/pieds de page par défaut
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    
    // Marges
    $pdf->SetMargins(8, 8, 8);
    $pdf->SetAutoPageBreak(false);
    
    // Ajouter une page
    $pdf->AddPage();
    
    // ════════════════════════════════════════════════════════════════════
    // PAGE 1 : BANDEAU COULEUR (élément distinctif)
    // ════════════════════════════════════════════════════════════════════
    
    // Bandeau supérieur avec couleur dynamique
    $pdf->SetFillColor(hexdec(substr($colors['primary'], 1, 2)), hexdec(substr($colors['primary'], 3, 2)), hexdec(substr($colors['primary'], 5, 2)));
    $pdf->Rect(0, 0, 210, 12, 'F');
    
    // Petit bandeau décoratif en bas
    $pdf->SetFillColor(hexdec(substr($colors['dark'], 1, 2)), hexdec(substr($colors['dark'], 3, 2)), hexdec(substr($colors['dark'], 5, 2)));
    $pdf->Rect(0, 140, 210, 8, 'F');
    
    // ════════════════════════════════════════════════════════════════════
    // LOGO EVENTHUB PRO
    // ════════════════════════════════════════════════════════════════════
    $logoPath = __DIR__ . '/../assets/img/logo.png';
    if (file_exists($logoPath)) {
        $pdf->Image($logoPath, 12, 16, 25, 0, 'PNG');
    } else {
        // Fallback texte si logo absent
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(37, 99, 235);
        $pdf->SetXY(12, 20);
        $pdf->Cell(40, 8, 'EventHub Pro', 0, 0, 'L');
    }
    
    // Titre "TICKET"
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetXY(140, 18);
    $pdf->Cell(50, 8, 'TICKET D\'ENTREE', 0, 0, 'R');
    
    // Numéro de ticket
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->SetXY(140, 27);
    $pdf->Cell(50, 5, 'N° ' . $ticketNumber, 0, 0, 'R');
    
    $pdf->Ln(20);
    
    // ════════════════════════════════════════════════════════════════════
    // ZONE PRINCIPALE : SÉPARATION GAUCHE (infos) / DROITE (QR Code)
    // ════════════════════════════════════════════════════════════════════
    
    $pdf->SetY(40);
    
    // --- PARTIE GAUCHE : Informations de l'événement ---
    $pdf->SetX(12);
    
    // Catégorie
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetFillColor(hexdec(substr($colors['light'], 1, 2)), hexdec(substr($colors['light'], 3, 2)), hexdec(substr($colors['light'], 5, 2)));
    $pdf->SetTextColor(hexdec(substr($colors['primary'], 1, 2)), hexdec(substr($colors['primary'], 3, 2)), hexdec(substr($colors['primary'], 5, 2)));
    $pdf->Cell(40, 6, $colors['name'], 0, 1, 'C', true);
    
    $pdf->Ln(4);
    
    // Titre événement
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->MultiCell(130, 7, $data['title'], 0, 'L');
    
    $pdf->Ln(2);
    
    // Date
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(80, 80, 80);
    $pdf->Cell(20, 6, '📅', 0, 0, 'L');
    $pdf->SetX(25);
    $pdf->Cell(100, 6, date('d/m/Y', strtotime($data['event_date'])) . ' à ' . date('H:i', strtotime($data['event_date'])), 0, 1, 'L');
    
    // Lieu
    $pdf->Cell(20, 6, '📍', 0, 0, 'L');
    $pdf->SetX(25);
    $pdf->MultiCell(110, 6, $data['location'], 0, 'L');
    
    $pdf->Ln(4);
    
    // Séparateur
    $pdf->SetDrawColor(200, 200, 200);
    $pdf->Line(12, $pdf->GetY(), 130, $pdf->GetY());
    $pdf->Ln(6);
    
    // --- Informations participant ---
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Cell(130, 7, 'Participant', 0, 1, 'L');
    
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(80, 80, 80);
    
    // Nom
    $pdf->Cell(20, 6, '👤', 0, 0, 'L');
    $pdf->SetX(25);
    $pdf->Cell(100, 6, htmlspecialchars($data['name']), 0, 1, 'L');
    
    // Email
    $pdf->Cell(20, 6, '✉️', 0, 0, 'L');
    $pdf->SetX(25);
    $pdf->Cell(100, 6, htmlspecialchars($data['email']), 0, 1, 'L');
    
    // Date inscription
    $pdf->Cell(20, 6, '📆', 0, 0, 'L');
    $pdf->SetX(25);
    $pdf->Cell(100, 6, 'Inscrit le ' . date('d/m/Y à H:i', strtotime($data['registered_at'])), 0, 1, 'L');
    
    $pdf->Ln(4);
    
    // Séparateur
    $pdf->Line(12, $pdf->GetY(), 130, $pdf->GetY());
    $pdf->Ln(6);
    
    // --- Informations capacité restante (élément distinctif) ---
    $remainingPlaces = $data['capacity'] - $registeredCount;
    $fillPercentage = round(($registeredCount / $data['capacity']) * 100);
    
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell(130, 5, 'Capacité : ' . $registeredCount . '/' . $data['capacity'] . ' inscrits (' . $fillPercentage . '%)', 0, 1, 'L');
    $pdf->Cell(130, 5, 'Places restantes : ' . $remainingPlaces, 0, 1, 'L');
    
    // --- PARTIE DROITE : QR CODE ---
    if (file_exists($qrTempFile)) {
        $pdf->Image($qrTempFile, 145, 45, 50, 50, 'PNG');
        
        // Texte sous le QR Code
        $pdf->SetFont('helvetica', 'I', 7);
        $pdf->SetTextColor(120, 120, 120);
        $pdf->SetXY(145, 98);
        $pdf->Cell(50, 4, 'Scannez pour valider', 0, 0, 'C');
        $pdf->SetXY(145, 103);
        $pdf->Cell(50, 4, 'votre presence', 0, 0, 'C');
    } else {
        // Fallback si QR non généré
        $pdf->SetFont('helvetica', 'I', 8);
        $pdf->SetXY(145, 65);
        $pdf->Cell(50, 20, 'QR Code', 0, 0, 'C');
        $pdf->SetXY(145, 78);
        $pdf->Cell(50, 4, 'indisponible', 0, 0, 'C');
    }
    
    // ════════════════════════════════════════════════════════════════════
    // ÉLÉMENT VISUEL DISTINCTIF : Motif géométrique décoratif
    // ════════════════════════════════════════════════════════════════════
    
    $pdf->SetY(115);
    
    // Petit motif décoratif
    $pdf->SetFillColor(hexdec(substr($colors['light'], 1, 2)), hexdec(substr($colors['light'], 3, 2)), hexdec(substr($colors['light'], 5, 2)));
    for ($i = 0; $i < 6; $i++) {
        $x = 12 + ($i * 18);
        $pdf->Rect($x, 115, 8, 3, 'F');
        $pdf->Rect($x + 10, 115, 3, 8, 'F');
    }
    
    $pdf->SetY(122);
    
    // ════════════════════════════════════════════════════════════════════
    // PIED DE PAGE : Lien de désinscription
    // ════════════════════════════════════════════════════════════════════
    
    $unsubscribeLink = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
    $unsubscribeLink .= '/eventhub/events/unsubscribe.php?token=' . urlencode($token);
    
    $pdf->SetFont('helvetica', 'I', 7);
    $pdf->SetTextColor(150, 150, 150);
    $pdf->Cell(190, 5, 'Vous ne pouvez pas venir ? Désinscrivez-vous :', 0, 1, 'C');
    $pdf->SetFont('helvetica', 'I', 6);
    $pdf->SetTextColor(37, 99, 235);
    $pdf->Cell(190, 4, $unsubscribeLink, 0, 1, 'C');
    
    // Date de génération
    $pdf->SetFont('helvetica', 'I', 6);
    $pdf->SetTextColor(180, 180, 180);
    $pdf->SetY(135);
    $pdf->Cell(190, 4, 'Généré le ' . date('d/m/Y à H:i:s'), 0, 1, 'C');
    
    // ════════════════════════════════════════════════════════════════════
    // OUTPUT
    // ════════════════════════════════════════════════════════════════════
    
    $filename = 'ticket_' . $ticketNumber . '_' . date('Ymd') . '.pdf';
    
    // Nettoyer le fichier QR temporaire
    if (file_exists($qrTempFile)) {
        unlink($qrTempFile);
    }
    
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

// ── Fonction alternative avec HTML pour Dompdf (si choisi) ────────────────
/**
 * Version alternative utilisant Dompdf (basée sur HTML/CSS)
 */
function generateTicketPDFHtml(PDO $pdo, int $registrationId, string $token, string $output = 'D')
{
    // ... même récupération des données ...
    
    // Génération du HTML
    $html = <<<HTML
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Ticket d'inscription</title>
        <style>
            @page { margin: 1cm; }
            body { font-family: Arial, sans-serif; }
            .ticket { border: 2px solid #2563EB; border-radius: 12px; padding: 20px; }
            .header { text-align: center; border-bottom: 2px solid #2563EB; margin-bottom: 20px; }
            .qrcode { text-align: center; margin: 20px 0; }
            .footer { text-align: center; font-size: 10px; color: #666; margin-top: 30px; }
        </style>
    </head>
    <body>
        <div class="ticket">
            <div class="header">
                <h1>EventHub Pro</h1>
                <p>Ticket d'entrée</p>
            </div>
            <!-- Contenu... -->
        </div>
    </body>
    </html>
    HTML;
    
    // Utilisation de Dompdf...
}

// ── Point d'entrée GET (téléchargement direct) ────────────────────────────
if (php_sapi_name() !== 'cli' && isset($_GET['registration_id'], $_GET['token'])) {
    $pdo = getDB();
    generateTicketPDF(
        $pdo,
        (int)$_GET['registration_id'],
        htmlspecialchars($_GET['token']),
        'D'
    );
}