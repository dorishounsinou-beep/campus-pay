-- ---------------------------------------------------------------------------
-- Campus France Pay — schéma de la base de données
-- MySQL 8+ / MariaDB 10.4+ — moteur InnoDB, encodage utf8mb4
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS utilisateurs (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom             VARCHAR(80)  NOT NULL,
    prenom          VARCHAR(80)  NOT NULL,
    email           VARCHAR(190) NOT NULL,
    telephone       VARCHAR(30)  NOT NULL,
    numero_dossier  VARCHAR(40)  NOT NULL,
    mot_de_passe    VARCHAR(255) NOT NULL,
    role            ENUM('candidat', 'admin') NOT NULL DEFAULT 'candidat',
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_utilisateurs_email (email),
    UNIQUE KEY uq_utilisateurs_dossier (numero_dossier)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS paiements (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    utilisateur_id  INT UNSIGNED NOT NULL,
    reference       VARCHAR(40)  NOT NULL,
    description     VARCHAR(255) NOT NULL,
    montant         INT UNSIGNED NOT NULL,
    montant_frais   INT UNSIGNED NOT NULL DEFAULT 0,
    montant_traitement INT UNSIGNED NOT NULL DEFAULT 0,
    devise          CHAR(3)      NOT NULL DEFAULT 'XOF',
    statut          ENUM('en_attente', 'approuve', 'refuse', 'annule', 'expire', 'rembourse')
                    NOT NULL DEFAULT 'en_attente',
    operateur       VARCHAR(40)  NULL,
    transaction_id  VARCHAR(64)  NULL,
    url_paiement    TEXT         NULL,
    recu_numero     VARCHAR(40)  NULL,
    paye_le         DATETIME     NULL,
    email_envoye_le DATETIME     NULL,
    details_json    JSON         NULL,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    mis_a_jour_le   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_paiements_reference (reference),
    UNIQUE KEY uq_paiements_transaction (transaction_id),
    UNIQUE KEY uq_paiements_recu (recu_numero),
    KEY idx_paiements_utilisateur (utilisateur_id),
    KEY idx_paiements_statut (statut),
    KEY idx_paiements_cree_le (cree_le),
    CONSTRAINT fk_paiements_utilisateur
        FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parametres (
    cle     VARCHAR(60) NOT NULL,
    valeur  TEXT        NOT NULL,
    PRIMARY KEY (cle)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_evenements (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    evenement_id  VARCHAR(100) NOT NULL,
    nom           VARCHAR(100) NOT NULL,
    recu_le       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_webhook_evenements_id (evenement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historique global des mots de passe utilisés : une même empreinte
-- (empreinte HMAC-SHA256 avec APP_SECRET) ne peut jamais être réutilisée,
-- ni par le même compte, ni par un autre compte.
CREATE TABLE IF NOT EXISTS mots_de_passe_historique (
    empreinte      CHAR(64)     NOT NULL,
    utilisateur_id INT UNSIGNED NULL,
    cree_le        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (empreinte),
    KEY idx_mdp_historique_utilisateur (utilisateur_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Paramètres par défaut (modifiables depuis l'espace d'administration)
INSERT IGNORE INTO parametres (cle, valeur) VALUES
    ('frais_montant', '70000'),
    ('frais_traitement', '100'),
    ('frais_devise', 'XOF'),
    ('campagne', 'Campagne 2026-2027'),
    ('libelle_frais', 'Frais d''inscription Campus France Bénin');

-- Compte administrateur par défaut
-- Email : admin@campuspay.bj — Mot de passe : Admin@1234 (à modifier !)
INSERT IGNORE INTO utilisateurs (nom, prenom, email, telephone, numero_dossier, mot_de_passe, role) VALUES
    ('Admin', 'Campus France Pay', 'admin@campuspay.bj', '+22900000000', 'ADMIN-001',
     '$2y$12$ELLu4Y3hvTfKbJ9XeouA8e0JARbxjGFLgHlLPtTA/7KqXIQXs0qGu', 'admin');
