<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireRole(ROLE_ADMIN);

$format = $_GET['format'] ?? 'excel';
$dateDebut = $_GET['date_debut'] ?? date('Y-m-01');
$dateFin = $_GET['date_fin'] ?? date('Y-m-d');

// Récupérer toutes les données nécessaires
$stmt = $pdo->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN type = 'entrant' THEN 1 ELSE 0 END) as entrants,
    SUM(CASE WHEN type = 'sortant' THEN 1 ELSE 0 END) as sortants,
    SUM(CASE WHEN type = 'interne' THEN 1 ELSE 0 END) as internes,
    SUM(CASE WHEN statut = 'en_attente' THEN 1 ELSE 0 END) as en_attente,
    SUM(CASE WHEN statut = 'en_cours' THEN 1 ELSE 0 END) as en_cours,
    SUM(CASE WHEN statut = 'traite' THEN 1 ELSE 0 END) as traites,
    SUM(CASE WHEN statut = 'archive' THEN 1 ELSE 0 END) as archives
    FROM courriers 
    WHERE DATE(date_creation) BETWEEN ? AND ?");
$stmt->execute([$dateDebut, $dateFin]);
$stats = $stmt->fetch();

// Courriers par service
$stmt = $pdo->prepare("SELECT u.service, COUNT(DISTINCT a.courrier_id) as nombre
                       FROM affectations a
                       INNER JOIN utilisateurs u ON a.utilisateur_id = u.id
                       INNER JOIN courriers c ON a.courrier_id = c.id
                       WHERE DATE(c.date_creation) BETWEEN ? AND ?
                       AND u.service IS NOT NULL
                       GROUP BY u.service
                       ORDER BY nombre DESC");
$stmt->execute([$dateDebut, $dateFin]);
$parService = $stmt->fetchAll();

// Courriers par utilisateur
$stmt = $pdo->prepare("SELECT u.nom, u.prenom, 
                       COUNT(a.id) as total_affectes,
                       SUM(CASE WHEN a.statut = 'traite' THEN 1 ELSE 0 END) as traites
                       FROM affectations a
                       INNER JOIN utilisateurs u ON a.utilisateur_id = u.id
                       INNER JOIN courriers c ON a.courrier_id = c.id
                       WHERE DATE(c.date_creation) BETWEEN ? AND ?
                       GROUP BY u.id, u.nom, u.prenom
                       ORDER BY total_affectes DESC");
$stmt->execute([$dateDebut, $dateFin]);
$parUtilisateur = $stmt->fetchAll();

// Temps moyen de traitement
$stmt = $pdo->prepare("SELECT AVG(DATEDIFF(a.traite_le, a.date_affectation)) as temps_moyen
                       FROM affectations a
                       INNER JOIN courriers c ON a.courrier_id = c.id
                       WHERE a.statut = 'traite' 
                       AND a.traite_le IS NOT NULL
                       AND DATE(c.date_creation) BETWEEN ? AND ?");
$stmt->execute([$dateDebut, $dateFin]);
$tempsMoyen = $stmt->fetch()['temps_moyen'] ?? 0;

// Courriers par priorité
$stmt = $pdo->prepare("SELECT priorite, COUNT(*) as nombre
                       FROM courriers
                       WHERE DATE(date_creation) BETWEEN ? AND ?
                       GROUP BY priorite
                       ORDER BY 
                       CASE priorite
                           WHEN 'urgente' THEN 1
                           WHEN 'haute' THEN 2
                           WHEN 'normale' THEN 3
                           WHEN 'basse' THEN 4
                       END");
$stmt->execute([$dateDebut, $dateFin]);
$parPriorite = $stmt->fetchAll();

// Liste détaillée des courriers
$stmt = $pdo->prepare("SELECT c.*, u.prenom, u.nom as createur_nom
                       FROM courriers c
                       LEFT JOIN utilisateurs u ON c.cree_par = u.id
                       WHERE DATE(c.date_creation) BETWEEN ? AND ?
                       ORDER BY c.date_creation DESC");
$stmt->execute([$dateDebut, $dateFin]);
$courriers = $stmt->fetchAll();

// Générer le rapport selon le format
switch ($format) {
    case 'excel':
        exportExcel($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin);
        break;
    case 'pdf':
        exportPDF($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin);
        break;
    case 'doc':
        exportDOC($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin);
        break;
    case 'image':
        exportImage($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin);
        break;
    default:
        die('Format non supporté');
}

function exportExcel($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin) {
    $filename = 'rapport_courriers_' . date('Y-m-d') . '.csv';
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $output = fopen('php://output', 'w');
    
    // BOM UTF-8 pour Excel
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // En-tête
    fputcsv($output, [APP_NAME . ' - Rapport des courriers'], ';');
    fputcsv($output, ['Période: ' . $dateDebut . ' à ' . $dateFin], ';');
    fputcsv($output, ['Généré le: ' . date('d/m/Y H:i:s')], ';');
    fputcsv($output, [], ';');
    
    // Statistiques générales
    fputcsv($output, ['STATISTIQUES GÉNÉRALES'], ';');
    fputcsv($output, ['Total courriers', $stats['total']], ';');
    fputcsv($output, ['Entrants', $stats['entrants']], ';');
    fputcsv($output, ['Sortants', $stats['sortants']], ';');
    fputcsv($output, ['Internes', $stats['internes']], ';');
    fputcsv($output, ['En attente', $stats['en_attente']], ';');
    fputcsv($output, ['En cours', $stats['en_cours']], ';');
    fputcsv($output, ['Traités', $stats['traites']], ';');
    fputcsv($output, ['Archivés', $stats['archives']], ';');
    fputcsv($output, ['Temps moyen de traitement (jours)', round($tempsMoyen, 2)], ';');
    fputcsv($output, [], ';');
    
    // Par service
    if (!empty($parService)) {
        fputcsv($output, ['COURRIERS PAR SERVICE'], ';');
        fputcsv($output, ['Service', 'Nombre'], ';');
        foreach ($parService as $service) {
            fputcsv($output, [$service['service'], $service['nombre']], ';');
        }
        fputcsv($output, [], ';');
    }
    
    // Par utilisateur
    if (!empty($parUtilisateur)) {
        fputcsv($output, ['PERFORMANCE PAR UTILISATEUR'], ';');
        fputcsv($output, ['Utilisateur', 'Affectés', 'Traités', 'Taux (%)'], ';');
        foreach ($parUtilisateur as $user) {
            $taux = $user['total_affectes'] > 0 ? round(($user['traites'] / $user['total_affectes']) * 100, 1) : 0;
            fputcsv($output, [
                $user['prenom'] . ' ' . $user['nom'],
                $user['total_affectes'],
                $user['traites'],
                $taux . '%'
            ], ';');
        }
        fputcsv($output, [], ';');
    }
    
    // Par priorité
    if (!empty($parPriorite)) {
        fputcsv($output, ['COURRIERS PAR PRIORITÉ'], ';');
        fputcsv($output, ['Priorité', 'Nombre'], ';');
        foreach ($parPriorite as $priorite) {
            fputcsv($output, [ucfirst($priorite['priorite']), $priorite['nombre']], ';');
        }
        fputcsv($output, [], ';');
    }
    
    // Liste détaillée
    fputcsv($output, ['LISTE DÉTAILLÉE DES COURRIERS'], ';');
    fputcsv($output, ['Numéro', 'Type', 'Objet', 'Service', 'Destinataire', 'Statut', 'Priorité', 'Date création', 'Créé par'], ';');
    foreach ($courriers as $courrier) {
        $serviceMap = [
            'DEREG' => 'DEREG',
            'dsc' => 'DSC',
            'DAF' => 'DAF',
            'PPP' => 'PPP'
        ];
        $serviceDisplay = isset($serviceMap[$courrier['service']]) ? $serviceMap[$courrier['service']] : ($courrier['service'] ?? '');
        fputcsv($output, [
            $courrier['numero'],
            ucfirst($courrier['type']),
            $courrier['objet'],
            $serviceDisplay,
            $courrier['destinataire'] ?? '',
            ucfirst(str_replace('_', ' ', $courrier['statut'])),
            ucfirst($courrier['priorite']),
            date('d/m/Y', strtotime($courrier['date_creation'])),
            ($courrier['prenom'] ?? '') . ' ' . ($courrier['createur_nom'] ?? '')
        ], ';');
    }
    
    fclose($output);
    exit;
}

function exportPDF($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin) {
    // Générer un HTML optimisé pour conversion en PDF
    $html = generateHTMLReport($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin);
    
    // Ajouter des styles d'impression optimisés
    $html = str_replace('<style>', '<style>
        @media print {
            body { margin: 0; padding: 10px; }
            .stats { page-break-inside: avoid; }
            table { page-break-inside: auto; }
            tr { page-break-inside: avoid; page-break-after: auto; }
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }
        }', $html);
    
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="rapport_courriers_' . date('Y-m-d') . '.html"');
    
    // Note: Ouvrir ce fichier HTML dans un navigateur et utiliser "Imprimer > Enregistrer en PDF"
    // ou utiliser un service de conversion en ligne pour obtenir un vrai PDF
    echo $html;
    exit;
}

function exportDOC($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin) {
    // Générer un document Word (format RTF/HTML)
    $html = generateHTMLReport($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin);
    
    header('Content-Type: application/msword; charset=utf-8');
    header('Content-Disposition: attachment; filename="rapport_courriers_' . date('Y-m-d') . '.doc"');
    echo $html;
    exit;
}

function exportImage($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin) {
    // Vérifier si GD est disponible
    if (!function_exists('imagecreatetruecolor')) {
        // Si GD n'est pas disponible, générer un HTML qui peut être sauvegardé comme image
        $html = generateHTMLReport($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin);
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: attachment; filename="rapport_courriers_' . date('Y-m-d') . '.html"');
        echo $html;
        exit;
    }
    
    // Générer une image PNG avec les statistiques principales
    $width = 1000;
    $height = 1400;
    $image = imagecreatetruecolor($width, $height);
    
    // Couleurs
    $white = imagecolorallocate($image, 255, 255, 255);
    $black = imagecolorallocate($image, 0, 0, 0);
    $blue = imagecolorallocate($image, 79, 70, 229);
    $darkBlue = imagecolorallocate($image, 67, 56, 202);
    $gray = imagecolorallocate($image, 107, 114, 128);
    $lightGray = imagecolorallocate($image, 243, 244, 246);
    
    // Fond blanc
    imagefilledrectangle($image, 0, 0, $width, $height, $white);
    
    // En-tête avec fond bleu
    imagefilledrectangle($image, 0, 0, $width, 80, $blue);
    
    // Titre
    $fontSize = 5;
    $title = APP_NAME . ' - Rapport des courriers';
    $titleWidth = strlen($title) * imagefontwidth($fontSize);
    $x = ($width - $titleWidth) / 2;
    imagestring($image, $fontSize, $x, 30, $title, $white);
    
    $y = 100;
    $fontSize = 4;
    
    // Informations de période
    imagestring($image, $fontSize, 50, $y, 'Période: ' . date('d/m/Y', strtotime($dateDebut)) . ' a ' . date('d/m/Y', strtotime($dateFin)), $black);
    $y += 40;
    imagestring($image, $fontSize, 50, $y, 'Genere le: ' . date('d/m/Y H:i:s'), $gray);
    $y += 60;
    
    // Ligne de séparation
    imageline($image, 50, $y, $width - 50, $y, $lightGray);
    $y += 30;
    
    // Statistiques générales
    imagestring($image, 5, 50, $y, 'STATISTIQUES GENERALES', $darkBlue);
    $y += 50;
    $fontSize = 3;
    
    $statsData = [
        ['Total courriers', $stats['total']],
        ['Entrants', $stats['entrants']],
        ['Sortants', $stats['sortants']],
        ['Internes', $stats['internes']],
        ['En attente', $stats['en_attente']],
        ['En cours', $stats['en_cours']],
        ['Traites', $stats['traites']],
        ['Archives', $stats['archives']],
        ['Temps moyen (jours)', round($tempsMoyen, 2)]
    ];
    
    foreach ($statsData as $row) {
        imagestring($image, $fontSize, 70, $y, $row[0] . ':', $black);
        imagestring($image, $fontSize, 400, $y, (string)$row[1], $blue);
        $y += 35;
    }
    
    // Par service
    if (!empty($parService)) {
        $y += 30;
        imageline($image, 50, $y, $width - 50, $y, $lightGray);
        $y += 30;
        imagestring($image, 5, 50, $y, 'COURRIERS PAR SERVICE', $darkBlue);
        $y += 50;
        
        foreach ($parService as $service) {
            imagestring($image, $fontSize, 70, $y, $service['service'] . ':', $black);
            imagestring($image, $fontSize, 400, $y, (string)$service['nombre'], $blue);
            $y += 35;
        }
    }
    
    // Par utilisateur
    if (!empty($parUtilisateur)) {
        $y += 30;
        imageline($image, 50, $y, $width - 50, $y, $lightGray);
        $y += 30;
        imagestring($image, 5, 50, $y, 'PERFORMANCE PAR UTILISATEUR', $darkBlue);
        $y += 50;
        
        foreach ($parUtilisateur as $user) {
            $taux = $user['total_affectes'] > 0 ? round(($user['traites'] / $user['total_affectes']) * 100, 1) : 0;
            $userName = $user['prenom'] . ' ' . $user['nom'];
            imagestring($image, $fontSize, 70, $y, $userName . ':', $black);
            imagestring($image, $fontSize, 300, $y, 'Affectes: ' . $user['total_affectes'], $gray);
            imagestring($image, $fontSize, 500, $y, 'Traites: ' . $user['traites'], $gray);
            imagestring($image, $fontSize, 700, $y, 'Taux: ' . $taux . '%', $blue);
            $y += 35;
        }
    }
    
    header('Content-Type: image/png');
    header('Content-Disposition: attachment; filename="rapport_courriers_' . date('Y-m-d') . '.png"');
    imagepng($image);
    imagedestroy($image);
    exit;
}

function generateHTMLReport($stats, $parService, $parUtilisateur, $parPriorite, $courriers, $tempsMoyen, $dateDebut, $dateFin) {
    ob_start();
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Rapport des courriers</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            h1 { color: #4f46e5; text-align: center; }
            h2 { color: #1f2937; border-bottom: 2px solid #4f46e5; padding-bottom: 5px; }
            table { width: 100%; border-collapse: collapse; margin: 20px 0; }
            th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
            th { background-color: #4f46e5; color: white; }
            tr:nth-child(even) { background-color: #f9fafb; }
            .stats { display: flex; flex-wrap: wrap; gap: 20px; margin: 20px 0; }
            .stat-box { border: 2px solid #4f46e5; padding: 15px; border-radius: 8px; min-width: 200px; }
            .stat-value { font-size: 24px; font-weight: bold; color: #4f46e5; }
        </style>
    </head>
    <body>
        <h1><?php echo APP_NAME; ?> - Rapport des courriers</h1>
        <p><strong>Période:</strong> <?php echo date('d/m/Y', strtotime($dateDebut)); ?> à <?php echo date('d/m/Y', strtotime($dateFin)); ?></p>
        <p><strong>Généré le:</strong> <?php echo date('d/m/Y H:i:s'); ?></p>
        
        <h2>Statistiques générales</h2>
        <div class="stats">
            <div class="stat-box">
                <div>Total courriers</div>
                <div class="stat-value"><?php echo $stats['total']; ?></div>
            </div>
            <div class="stat-box">
                <div>Entrants</div>
                <div class="stat-value"><?php echo $stats['entrants']; ?></div>
            </div>
            <div class="stat-box">
                <div>Sortants</div>
                <div class="stat-value"><?php echo $stats['sortants']; ?></div>
            </div>
            <div class="stat-box">
                <div>Internes</div>
                <div class="stat-value"><?php echo $stats['internes']; ?></div>
            </div>
            <div class="stat-box">
                <div>Traités</div>
                <div class="stat-value"><?php echo $stats['traites']; ?></div>
            </div>
            <div class="stat-box">
                <div>En attente</div>
                <div class="stat-value"><?php echo $stats['en_attente']; ?></div>
            </div>
            <div class="stat-box">
                <div>Temps moyen (jours)</div>
                <div class="stat-value"><?php echo round($tempsMoyen, 2); ?></div>
            </div>
        </div>
        
        <?php if (!empty($parService)): ?>
        <h2>Courriers par service</h2>
        <table>
            <tr><th>Service</th><th>Nombre</th></tr>
            <?php foreach ($parService as $service): ?>
            <tr><td><?php echo htmlspecialchars($service['service']); ?></td><td><?php echo $service['nombre']; ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <?php if (!empty($parUtilisateur)): ?>
        <h2>Performance par utilisateur</h2>
        <table>
            <tr><th>Utilisateur</th><th>Affectés</th><th>Traités</th><th>Taux (%)</th></tr>
            <?php foreach ($parUtilisateur as $user): 
                $taux = $user['total_affectes'] > 0 ? round(($user['traites'] / $user['total_affectes']) * 100, 1) : 0;
            ?>
            <tr>
                <td><?php echo htmlspecialchars($user['prenom'] . ' ' . $user['nom']); ?></td>
                <td><?php echo $user['total_affectes']; ?></td>
                <td><?php echo $user['traites']; ?></td>
                <td><?php echo $taux; ?>%</td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <?php if (!empty($parPriorite)): ?>
        <h2>Courriers par priorité</h2>
        <table>
            <tr><th>Priorité</th><th>Nombre</th></tr>
            <?php foreach ($parPriorite as $priorite): ?>
            <tr><td><?php echo ucfirst($priorite['priorite']); ?></td><td><?php echo $priorite['nombre']; ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <h2>Liste des courriers</h2>
        <table>
            <tr>
                <th>Numéro</th><th>Type</th><th>Objet</th><th>Service</th><th>Destinataire</th><th>Statut</th><th>Priorité</th><th>Date création</th><th>Créé par</th>
            </tr>
            <?php foreach ($courriers as $courrier): ?>
            <tr>
                <td><?php echo $courrier['numero']; ?></td>
                <td><?php echo ucfirst($courrier['type']); ?></td>
                <td><?php echo htmlspecialchars($courrier['objet']); ?></td>
                <td><?php $s = $courrier['service'] ?? ''; $serviceMap = ['DEREG'=>'DEREG','dsc'=>'DSC','DAF'=>'DAF','PPP'=>'PPP']; echo htmlspecialchars($serviceMap[$s] ?? $s); ?></td>
                <td><?php echo htmlspecialchars($courrier['destinataire'] ?? '-'); ?></td>
                <td><?php echo ucfirst(str_replace('_', ' ', $courrier['statut'])); ?></td>
                <td><?php echo ucfirst($courrier['priorite']); ?></td>
                <td><?php echo date('d/m/Y', strtotime($courrier['date_creation'])); ?></td>
                <td><?php echo htmlspecialchars(($courrier['prenom'] ?? '') . ' ' . ($courrier['createur_nom'] ?? '')); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </body>
    </html>
    <?php
    return ob_get_clean();
}
?>

