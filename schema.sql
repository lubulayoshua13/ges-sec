-- Base de données pour la gestion de courrier
-- Compatible MySQL 5.7+ et MariaDB 10.2+

CREATE DATABASE IF NOT EXISTS gestion_courriers CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gestion_courriers;

-- Table des utilisateurs
CREATE TABLE IF NOT EXISTS utilisateurs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    role ENUM('admin', 'secretariat', 'responsable', 'agent') NOT NULL DEFAULT 'agent',
    service VARCHAR(100) DEFAULT NULL,
    telephone VARCHAR(20) DEFAULT NULL,
    actif TINYINT(1) DEFAULT 1,
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
    date_modification DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_actif (actif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table des courriers
CREATE TABLE IF NOT EXISTS courriers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    numero VARCHAR(50) NOT NULL UNIQUE,
    type ENUM('entrant', 'sortant', 'interne') NOT NULL,
    objet TEXT NOT NULL,
    expediteur VARCHAR(255) DEFAULT NULL,
    destinataire VARCHAR(255) DEFAULT NULL,
    service VARCHAR(100) DEFAULT NULL,
    date_reception DATE DEFAULT NULL,
    date_envoi DATE DEFAULT NULL,
    mode_envoi VARCHAR(50) DEFAULT NULL,
    statut ENUM('en_attente', 'en_cours', 'traite', 'archive') DEFAULT 'en_attente',
    priorite ENUM('basse', 'normale', 'haute', 'urgente') DEFAULT 'normale',
    description TEXT DEFAULT NULL,
    service_origine VARCHAR(100) DEFAULT NULL,
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
    date_modification DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    cree_par INT DEFAULT NULL,
    INDEX idx_numero (numero),
    INDEX idx_type (type),
    INDEX idx_statut (statut),
    INDEX idx_date_reception (date_reception),
    INDEX idx_date_creation (date_creation),
    FOREIGN KEY (cree_par) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table des affectations de courriers
CREATE TABLE IF NOT EXISTS affectations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    courrier_id INT NOT NULL,
    utilisateur_id INT NOT NULL,
    date_affectation DATETIME DEFAULT CURRENT_TIMESTAMP,
    date_limite DATE DEFAULT NULL,
    statut ENUM('en_attente', 'en_cours', 'traite') DEFAULT 'en_attente',
    commentaire TEXT DEFAULT NULL,
    traite_le DATETIME DEFAULT NULL,
    INDEX idx_courrier (courrier_id),
    INDEX idx_utilisateur (utilisateur_id),
    INDEX idx_statut (statut),
    FOREIGN KEY (courrier_id) REFERENCES courriers(id) ON DELETE CASCADE,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table des pièces jointes
CREATE TABLE IF NOT EXISTS pieces_jointes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    courrier_id INT NOT NULL,
    nom_fichier VARCHAR(255) NOT NULL,
    chemin_fichier VARCHAR(500) NOT NULL,
    taille INT DEFAULT NULL,
    type_mime VARCHAR(100) DEFAULT NULL,
    date_upload DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_courrier (courrier_id),
    FOREIGN KEY (courrier_id) REFERENCES courriers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table des commentaires
CREATE TABLE IF NOT EXISTS commentaires (
    id INT AUTO_INCREMENT PRIMARY KEY,
    courrier_id INT NOT NULL,
    utilisateur_id INT NOT NULL,
    commentaire TEXT NOT NULL,
    interne TINYINT(1) DEFAULT 1,
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_courrier (courrier_id),
    INDEX idx_utilisateur (utilisateur_id),
    FOREIGN KEY (courrier_id) REFERENCES courriers(id) ON DELETE CASCADE,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table de l'historique des actions
CREATE TABLE IF NOT EXISTS historique_actions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    courrier_id INT DEFAULT NULL,
    utilisateur_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    description TEXT DEFAULT NULL,
    date_action DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_courrier (courrier_id),
    INDEX idx_utilisateur (utilisateur_id),
    INDEX idx_date_action (date_action),
    FOREIGN KEY (courrier_id) REFERENCES courriers(id) ON DELETE SET NULL,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table du journal des connexions
CREATE TABLE IF NOT EXISTS journal_connexions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    utilisateur_id INT NOT NULL,
    date_connexion DATETIME DEFAULT CURRENT_TIMESTAMP,
    ip VARCHAR(45) DEFAULT NULL,
    INDEX idx_utilisateur (utilisateur_id),
    INDEX idx_date_connexion (date_connexion),
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table des notifications
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    utilisateur_id INT NOT NULL,
    courrier_id INT DEFAULT NULL,
    type VARCHAR(50) NOT NULL,
    message TEXT NOT NULL,
    lu TINYINT(1) DEFAULT 0,
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_utilisateur (utilisateur_id),
    INDEX idx_lu (lu),
    INDEX idx_date_creation (date_creation),
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
    FOREIGN KEY (courrier_id) REFERENCES courriers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insertion d'un administrateur par défaut
-- Email: admin@example.com
-- Mot de passe: Admin123!
INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe, role) VALUES
('Administrateur', 'Système', 'admin@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- Note: Le mot de passe hashé correspond à "Admin123!"
-- Pour générer un nouveau hash, utilisez: password_hash('votre_mot_de_passe', PASSWORD_BCRYPT)

