<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireAnyRole([ROLE_ADMIN, ROLE_SECRETARIAT]);

// Récupérer la liste des utilisateurs actifs pour le select destinataire
$stmtUsers = $pdo->prepare("SELECT id, prenom, nom FROM utilisateurs WHERE actif = 1 ORDER BY nom, prenom");
$stmtUsers->execute();
$usersList = $stmtUsers->fetchAll();

$courrierId = $_GET['id'] ?? 0;

if (!$courrierId) {
    redirect('gestion.php', 'Courrier introuvable.', 'danger');
}

// Récupérer le courrier
$stmt = $pdo->prepare("SELECT * FROM courriers WHERE id = ?");
$stmt->execute([$courrierId]);
$courrier = $stmt->fetch();

if (!$courrier) {
    redirect('gestion.php', 'Courrier introuvable.', 'danger');
}

$message = '';
$error = '';

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = sanitize($_POST['type'] ?? '');
    $objet = sanitize($_POST['objet'] ?? '');
    $expediteur = sanitize($_POST['expediteur'] ?? '');
    $service = sanitize($_POST['service'] ?? '');
    $destinataire = '';
    $dest_user_id = intval($_POST['destinataire'] ?? 0);
    if ($dest_user_id > 0) {
        $uStmt = $pdo->prepare("SELECT prenom, nom FROM utilisateurs WHERE id = ? AND actif = 1");
        $uStmt->execute([$dest_user_id]);
        $uRow = $uStmt->fetch();
        if ($uRow) {
            $destinataire = $uRow['prenom'] . ' ' . $uRow['nom'];
        }
    }
    if (empty($destinataire)) {
        if (isset($_POST['destinataire_autre'])) {
            $destinataire = sanitize($_POST['destinataire_autre'] ?? '');
        } else {
            $destinataire = sanitize($_POST['destinataire'] ?? '');
        }
    }
    $date_reception = $_POST['date_reception'] ?? null;
    $date_envoi = $_POST['date_envoi'] ?? null;
    $mode_envoi = sanitize($_POST['mode_envoi'] ?? '');
    $priorite = sanitize($_POST['priorite'] ?? 'normale');
    $statut = sanitize($_POST['statut'] ?? 'en_attente');
    $description = sanitize($_POST['description'] ?? '');
    
    if (empty($type) || empty($objet)) {
        $error = 'Le type et l\'objet sont obligatoires.';
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE courriers SET type = ?, objet = ?, expediteur = ?, destinataire = ?, service = ?, date_reception = ?, date_envoi = ?, mode_envoi = ?, priorite = ?, statut = ?, description = ? WHERE id = ?");
            $stmt->execute([$type, $objet, $expediteur, $destinataire, $service, $date_reception, $date_envoi, $mode_envoi, $priorite, $statut, $description, $courrierId]);
            
            // Enregistrer dans l'historique
            $stmt = $pdo->prepare("INSERT INTO historique_actions (courrier_id, utilisateur_id, action, description) VALUES (?, ?, 'modification', ?)");
            $stmt->execute([$courrierId, $_SESSION['user_id'], "Modification du courrier " . $courrier['numero']]);
            
            redirect('details.php?id=' . $courrierId, 'Courrier modifié avec succès.', 'success');
        } catch (Exception $e) {
            $error = "Erreur lors de la modification : " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier le courrier - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-md-8 offset-md-2">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="bi bi-pencil"></i> Modifier le courrier</h2>
                    <a href="details.php?id=<?php echo $courrierId; ?>" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Retour
                    </a>
                </div>
                
                <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <div class="card">
                    <div class="card-body">
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Numéro</label>
                                    <input type="text" class="form-control" value="<?php echo $courrier['numero']; ?>" disabled>
                                    <small class="text-muted">Le numéro ne peut pas être modifié</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Type de courrier *</label>
                                    <select class="form-select" name="type" required>
                                        <option value="entrant" <?php echo $courrier['type'] === 'entrant' ? 'selected' : ''; ?>>Entrant</option>
                                        <option value="sortant" <?php echo $courrier['type'] === 'sortant' ? 'selected' : ''; ?>>Sortant</option>
                                        <option value="interne" <?php echo $courrier['type'] === 'interne' ? 'selected' : ''; ?>>Interne</option>
                                    </select>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Statut</label>
                                    <select class="form-select" name="statut">
                                        <option value="en_attente" <?php echo $courrier['statut'] === 'en_attente' ? 'selected' : ''; ?>>En attente</option>
                                        <option value="en_cours" <?php echo $courrier['statut'] === 'en_cours' ? 'selected' : ''; ?>>En cours</option>
                                        <option value="traite" <?php echo $courrier['statut'] === 'traite' ? 'selected' : ''; ?>>Traité</option>
                                        <option value="archive" <?php echo $courrier['statut'] === 'archive' ? 'selected' : ''; ?>>Archivé</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Priorité</label>
                                    <select class="form-select" name="priorite">
                                        <option value="basse" <?php echo $courrier['priorite'] === 'basse' ? 'selected' : ''; ?>>Basse</option>
                                        <option value="normale" <?php echo $courrier['priorite'] === 'normale' ? 'selected' : ''; ?>>Normale</option>
                                        <option value="haute" <?php echo $courrier['priorite'] === 'haute' ? 'selected' : ''; ?>>Haute</option>
                                        <option value="urgente" <?php echo $courrier['priorite'] === 'urgente' ? 'selected' : ''; ?>>Urgente</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Objet *</label>
                                <input type="text" class="form-control" name="objet" value="<?php echo htmlspecialchars($courrier['objet']); ?>" required>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Expéditeur</label>
                                    <input type="text" class="form-control" name="expediteur" value="<?php echo htmlspecialchars($courrier['expediteur'] ?? ''); ?>" id="expediteur">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Destinataire</label>
                                    <?php
                                        $currentDest = $courrier['destinataire'] ?? '';
                                        $currentService = $courrier['service'] ?? '';
                                        $selUserId = '';
                                        $otherVal = '';
                                        foreach ($usersList as $u) {
                                            if (trim($u['prenom'] . ' ' . $u['nom']) === trim($currentDest) || trim($u['nom'] . ' ' . $u['prenom']) === trim($currentDest)) {
                                                $selUserId = $u['id'];
                                                break;
                                            }
                                        }
                                        if (empty($selUserId) && $currentDest !== '') {
                                            $selUserId = 'AUTRE';
                                            $otherVal = $currentDest;
                                        }
                                    ?>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <select class="form-select" name="service" id="service-select">
                                                <option value="">-- Sélectionnez le service --</option>
                                                <option value="DEREG" <?php echo $currentService === 'DEREG' ? 'selected' : ''; ?>>DEREG</option>
                                                <option value="dsc" <?php echo $currentService === 'dsc' ? 'selected' : ''; ?>>dsc</option>
                                                <option value="DAF" <?php echo $currentService === 'DAF' ? 'selected' : ''; ?>>DAF</option>
                                                <option value="PPP" <?php echo $currentService === 'PPP' ? 'selected' : ''; ?>>PPP</option>
                                                <option value="AUTRE" <?php echo $currentService === 'AUTRE' ? 'selected' : ''; ?>>Autre (saisir)</option>
                                            </select>
                                            <div class="mt-2" id="service-autre-group" style="display: <?php echo ($currentService === 'AUTRE') ? 'block' : 'none'; ?>;">
                                                <input type="text" class="form-control" name="service_autre" id="service-autre" placeholder="Saisir le service" value="<?php echo htmlspecialchars($courrier['service'] ?? ''); ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <select class="form-select" name="destinataire" id="destinataire-select">
                                                <option value="">-- Sélectionnez un utilisateur --</option>
                                                <?php foreach ($usersList as $u): ?>
                                                <option value="<?php echo $u['id']; ?>" <?php echo ($selUserId == $u['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($u['nom'] . ' ' . $u['prenom']); ?></option>
                                                <?php endforeach; ?>
                                                <option value="AUTRE" <?php echo $selUserId === 'AUTRE' ? 'selected' : ''; ?>>Autre (saisir)</option>
                                            </select>
                                            <div class="mt-2" id="destinataire-autre-group" style="display: <?php echo ($selUserId === 'AUTRE') ? 'block' : 'none'; ?>;">
                                                <input type="text" class="form-control" name="destinataire_autre" id="destinataire-autre" placeholder="Saisir le destinataire" value="<?php echo htmlspecialchars($otherVal ?? ''); ?>">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Date de réception</label>
                                    <input type="date" class="form-control" name="date_reception" value="<?php echo $courrier['date_reception'] ? date('Y-m-d', strtotime($courrier['date_reception'])) : ''; ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Date d'envoi</label>
                                    <input type="date" class="form-control" name="date_envoi" value="<?php echo $courrier['date_envoi'] ? date('Y-m-d', strtotime($courrier['date_envoi'])) : ''; ?>">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Mode d'envoi</label>
                                <input type="text" class="form-control" name="mode_envoi" value="<?php echo htmlspecialchars($courrier['mode_envoi'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea class="form-control" name="description" rows="4"><?php echo htmlspecialchars($courrier['description'] ?? ''); ?></textarea>
                            </div>
                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <a href="details.php?id=<?php echo $courrierId; ?>" class="btn btn-secondary">Annuler</a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save"></i> Enregistrer les modifications
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Afficher/masquer les champs selon le type
        document.querySelector('select[name="type"]').addEventListener('change', function() {
            const type = this.value;
            const expediteur = document.getElementById('expediteur').closest('.col-md-6');
                var destinataireEl = document.getElementById('destinataire-select') || document.getElementById('destinataire');
                const destinataire = destinataireEl.closest('.col-md-6');
            
            if (type === 'entrant') {
                expediteur.style.display = 'block';
                destinataire.style.display = 'none';
            } else if (type === 'sortant') {
                expediteur.style.display = 'none';
                destinataire.style.display = 'block';
            } else {
                expediteur.style.display = 'none';
                destinataire.style.display = 'none';
            }
        });
        
        // Déclencher au chargement
        document.querySelector('select[name="type"]').dispatchEvent(new Event('change'));
        // Gérer l'affichage du champ 'Autre' destinataire et service
        (function(){
            var destSelect = document.getElementById('destinataire-select');
            var destOther = document.getElementById('destinataire-autre-group');
            var serviceSelect = document.getElementById('service-select');
            var serviceOther = document.getElementById('service-autre-group');
            function toggleDest(){
                if (!destSelect) return;
                if (destSelect.value === 'AUTRE') {
                    destOther.style.display = 'block';
                    document.getElementById('destinataire-autre').setAttribute('required','required');
                } else {
                    destOther.style.display = 'none';
                    var el = document.getElementById('destinataire-autre'); if(el) el.removeAttribute('required');
                }
            }
            function toggleService(){
                if (!serviceSelect) return;
                if (serviceSelect.value === 'AUTRE') {
                    serviceOther.style.display = 'block';
                    document.getElementById('service-autre').setAttribute('required','required');
                } else {
                    serviceOther.style.display = 'none';
                    var el = document.getElementById('service-autre'); if(el) el.removeAttribute('required');
                }
            }
            if (destSelect) destSelect.addEventListener('change', toggleDest);
            if (serviceSelect) serviceSelect.addEventListener('change', toggleService);
            toggleDest(); toggleService();
        })();
    </script>
</body>
</html>

