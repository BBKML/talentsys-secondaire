/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `absences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `absences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `appel_id` bigint unsigned DEFAULT NULL,
  `date_absence` date NOT NULL,
  `demi_journee` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `minutes` smallint unsigned NOT NULL,
  `heure_arrivee` time DEFAULT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `motif_absence_id` bigint unsigned DEFAULT NULL,
  `commentaire` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `justificatif_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `traitee_par` bigint unsigned DEFAULT NULL,
  `traitee_le` datetime DEFAULT NULL,
  `parent_notifie_le` datetime DEFAULT NULL,
  `saisie_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `absences_appel_id_inscription_id_unique` (`appel_id`,`inscription_id`),
  KEY `absences_motif_absence_id_foreign` (`motif_absence_id`),
  KEY `absences_traitee_par_foreign` (`traitee_par`),
  KEY `absences_saisie_par_foreign` (`saisie_par`),
  KEY `absences_inscription_id_date_absence_index` (`inscription_id`,`date_absence`),
  KEY `absences_entite_id_date_absence_statut_index` (`entite_id`,`date_absence`,`statut`),
  CONSTRAINT `absences_appel_id_foreign` FOREIGN KEY (`appel_id`) REFERENCES `appels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `absences_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `absences_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `absences_motif_absence_id_foreign` FOREIGN KEY (`motif_absence_id`) REFERENCES `motifs_absence` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `absences_saisie_par_foreign` FOREIGN KEY (`saisie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `absences_traitee_par_foreign` FOREIGN KEY (`traitee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `absences_personnel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `absences_personnel` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `nature` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_absence` date NOT NULL,
  `heure_debut` time DEFAULT NULL,
  `heure_fin` time DEFAULT NULL,
  `minutes_retard` smallint unsigned DEFAULT NULL,
  `motif` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `justifiee` tinyint(1) NOT NULL DEFAULT '0',
  `saisi_par` bigint unsigned NOT NULL,
  `annulee_le` datetime DEFAULT NULL,
  `annulee_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `absences_personnel_saisi_par_foreign` (`saisi_par`),
  KEY `absences_personnel_annulee_par_foreign` (`annulee_par`),
  KEY `absences_personnel_entite_id_date_absence_index` (`entite_id`,`date_absence`),
  KEY `absences_personnel_personnel_id_date_absence_index` (`personnel_id`,`date_absence`),
  CONSTRAINT `absences_personnel_annulee_par_foreign` FOREIGN KEY (`annulee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `absences_personnel_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `absences_personnel_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `absences_personnel_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `activite_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activite_classe` (
  `activite_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`activite_id`,`classe_id`),
  KEY `activite_classe_classe_id_foreign` (`classe_id`),
  CONSTRAINT `activite_classe_activite_id_foreign` FOREIGN KEY (`activite_id`) REFERENCES `activites` (`id`) ON DELETE CASCADE,
  CONSTRAINT `activite_classe_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `activite_participants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activite_participants` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `activite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `autorisee_le` datetime DEFAULT NULL,
  `autorisee_par` bigint unsigned DEFAULT NULL,
  `autorisation_saisie_par` bigint unsigned DEFAULT NULL,
  `present` tinyint(1) DEFAULT NULL,
  `obligation_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `activite_participants_activite_id_inscription_id_unique` (`activite_id`,`inscription_id`),
  KEY `activite_participants_inscription_id_foreign` (`inscription_id`),
  KEY `activite_participants_autorisee_par_foreign` (`autorisee_par`),
  KEY `activite_participants_autorisation_saisie_par_foreign` (`autorisation_saisie_par`),
  KEY `activite_participants_obligation_id_foreign` (`obligation_id`),
  CONSTRAINT `activite_participants_activite_id_foreign` FOREIGN KEY (`activite_id`) REFERENCES `activites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `activite_participants_autorisation_saisie_par_foreign` FOREIGN KEY (`autorisation_saisie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `activite_participants_autorisee_par_foreign` FOREIGN KEY (`autorisee_par`) REFERENCES `tuteurs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `activite_participants_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `activite_participants_obligation_id_foreign` FOREIGN KEY (`obligation_id`) REFERENCES `obligations` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `activites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activites` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `titre` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_debut` datetime NOT NULL,
  `date_fin` datetime DEFAULT NULL,
  `lieu` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `club_id` bigint unsigned DEFAULT NULL,
  `cible` json DEFAULT NULL,
  `autorisation_requise` tinyint(1) NOT NULL DEFAULT '1',
  `type_frais_id` bigint unsigned DEFAULT NULL,
  `budget` bigint unsigned DEFAULT NULL,
  `bilan` text COLLATE utf8mb4_unicode_ci,
  `statut` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `validee_le` datetime DEFAULT NULL,
  `validee_par` bigint unsigned DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creee_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `activites_club_id_foreign` (`club_id`),
  KEY `activites_type_frais_id_foreign` (`type_frais_id`),
  KEY `activites_validee_par_foreign` (`validee_par`),
  KEY `activites_creee_par_foreign` (`creee_par`),
  KEY `activites_entite_id_date_debut_index` (`entite_id`,`date_debut`),
  CONSTRAINT `activites_club_id_foreign` FOREIGN KEY (`club_id`) REFERENCES `clubs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `activites_creee_par_foreign` FOREIGN KEY (`creee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `activites_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `activites_type_frais_id_foreign` FOREIGN KEY (`type_frais_id`) REFERENCES `types_frais` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `activites_validee_par_foreign` FOREIGN KEY (`validee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `affectations_enseignement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `affectations_enseignement` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `volume_horaire` decimal(4,1) DEFAULT NULL,
  `volume_source` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `volume_statut` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'a_valider',
  `volume_valide_le` datetime DEFAULT NULL,
  `volume_valide_par` bigint unsigned DEFAULT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date DEFAULT NULL,
  `est_remplacement` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `affectations_enseignement_entite_id_foreign` (`entite_id`),
  KEY `affectations_enseignement_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `affectations_enseignement_matiere_id_foreign` (`matiere_id`),
  KEY `affectations_enseignement_personnel_id_annee_scolaire_id_index` (`personnel_id`,`annee_scolaire_id`),
  KEY `affectations_enseignement_classe_id_matiere_id_index` (`classe_id`,`matiere_id`),
  KEY `affectations_enseignement_volume_valide_par_foreign` (`volume_valide_par`),
  CONSTRAINT `affectations_enseignement_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `affectations_enseignement_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `affectations_enseignement_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `affectations_enseignement_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `affectations_enseignement_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `affectations_enseignement_volume_valide_par_foreign` FOREIGN KEY (`volume_valide_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ajustements_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ajustements_roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role` varchar(125) COLLATE utf8mb4_unicode_ci NOT NULL,
  `permission` varchar(125) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sens` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `modifie_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ajustements_roles_role_permission_unique` (`role`,`permission`),
  KEY `ajustements_roles_modifie_par_foreign` (`modifie_par`),
  CONSTRAINT `ajustements_roles_modifie_par_foreign` FOREIGN KEY (`modifie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `allocations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `encaissement_id` bigint unsigned NOT NULL,
  `echeance_id` bigint unsigned NOT NULL,
  `montant` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `allocations_encaissement_id_echeance_id_unique` (`encaissement_id`,`echeance_id`),
  KEY `allocations_echeance_id_index` (`echeance_id`),
  CONSTRAINT `allocations_echeance_id_foreign` FOREIGN KEY (`echeance_id`) REFERENCES `echeances` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `allocations_encaissement_id_foreign` FOREIGN KEY (`encaissement_id`) REFERENCES `encaissements` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `allocations_montant_positif` CHECK ((`montant` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `annees_scolaires`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `annees_scolaires` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `libelle` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date NOT NULL,
  `etat` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `active_unique` tinyint unsigned DEFAULT NULL,
  `cloturee_le` datetime DEFAULT NULL,
  `cloturee_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `annees_scolaires_libelle_unique` (`libelle`),
  UNIQUE KEY `annees_scolaires_active_unique_unique` (`active_unique`),
  KEY `annees_scolaires_cloturee_par_foreign` (`cloturee_par`),
  CONSTRAINT `annees_scolaires_cloturee_par_foreign` FOREIGN KEY (`cloturee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `annonces`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `annonces` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `titre` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contenu` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `cible` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `niveau_id` bigint unsigned DEFAULT NULL,
  `classe_id` bigint unsigned DEFAULT NULL,
  `par_email` tinyint(1) NOT NULL DEFAULT '0',
  `emails_envoyes` int unsigned NOT NULL DEFAULT '0',
  `publiee_par` bigint unsigned NOT NULL,
  `publiee_le` datetime NOT NULL,
  `retiree_par` bigint unsigned DEFAULT NULL,
  `retiree_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `annonces_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `annonces_niveau_id_foreign` (`niveau_id`),
  KEY `annonces_classe_id_foreign` (`classe_id`),
  KEY `annonces_publiee_par_foreign` (`publiee_par`),
  KEY `annonces_retiree_par_foreign` (`retiree_par`),
  KEY `annonces_entite_id_publiee_le_index` (`entite_id`,`publiee_le`),
  CONSTRAINT `annonces_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `annonces_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `annonces_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `annonces_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `annonces_publiee_par_foreign` FOREIGN KEY (`publiee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `annonces_retiree_par_foreign` FOREIGN KEY (`retiree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `appels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `appels` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `date_appel` date NOT NULL,
  `demi_journee` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `heure_debut` time DEFAULT NULL,
  `creneau` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `minutes` smallint unsigned NOT NULL,
  `matiere_id` bigint unsigned DEFAULT NULL,
  `option_id` bigint unsigned DEFAULT NULL,
  `option_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`option_id`,0)) STORED,
  `personnel_id` bigint unsigned DEFAULT NULL,
  `fait_par` bigint unsigned NOT NULL,
  `valide_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `appels_classe_date_creneau_option_unique` (`classe_id`,`date_appel`,`creneau`,`option_cle`),
  KEY `appels_matiere_id_foreign` (`matiere_id`),
  KEY `appels_personnel_id_foreign` (`personnel_id`),
  KEY `appels_fait_par_foreign` (`fait_par`),
  KEY `appels_entite_id_date_appel_index` (`entite_id`,`date_appel`),
  KEY `appels_option_id_foreign` (`option_id`),
  CONSTRAINT `appels_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `appels_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `appels_fait_par_foreign` FOREIGN KEY (`fait_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `appels_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `appels_option_id_foreign` FOREIGN KEY (`option_id`) REFERENCES `options` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `appels_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `appreciations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `appreciations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `periode_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned DEFAULT NULL,
  `texte` varchar(300) COLLATE utf8mb4_unicode_ci NOT NULL,
  `auteur_id` bigint unsigned NOT NULL,
  `matiere_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`matiere_id`,0)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `appreciations_periode_id_inscription_id_matiere_cle_unique` (`periode_id`,`inscription_id`,`matiere_cle`),
  KEY `appreciations_entite_id_foreign` (`entite_id`),
  KEY `appreciations_inscription_id_foreign` (`inscription_id`),
  KEY `appreciations_matiere_id_foreign` (`matiere_id`),
  KEY `appreciations_auteur_id_foreign` (`auteur_id`),
  CONSTRAINT `appreciations_auteur_id_foreign` FOREIGN KEY (`auteur_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `appreciations_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `appreciations_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `appreciations_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `appreciations_periode_id_foreign` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `articles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `articles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `categorie` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `variante` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `variante_cle` varchar(40) COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (ifnull(`variante`,_utf8mb4'')) STORED,
  `unite` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pièce',
  `vendable` tinyint(1) NOT NULL DEFAULT '0',
  `pretable` tinyint(1) NOT NULL DEFAULT '0',
  `type_frais_id` bigint unsigned DEFAULT NULL,
  `seuil_alerte` int unsigned DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `articles_entite_id_libelle_variante_cle_unique` (`entite_id`,`libelle`,`variante_cle`),
  KEY `articles_type_frais_id_foreign` (`type_frais_id`),
  CONSTRAINT `articles_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `articles_type_frais_id_foreign` FOREIGN KEY (`type_frais_id`) REFERENCES `types_frais` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `banque_appreciations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `banque_appreciations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `texte` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `portee` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `moyenne_min` decimal(5,2) DEFAULT NULL,
  `moyenne_max` decimal(5,2) DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bibliotheque_emprunts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bibliotheque_emprunts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `exemplaire_id` bigint unsigned NOT NULL,
  `emprunteur_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `inscription_id` bigint unsigned DEFAULT NULL,
  `personnel_id` bigint unsigned DEFAULT NULL,
  `emprunte_le` datetime NOT NULL,
  `retour_prevu_le` date NOT NULL,
  `prolongations` tinyint unsigned NOT NULL DEFAULT '0',
  `rendu_le` datetime DEFAULT NULL,
  `issue` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `etat_retour` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prete_par` bigint unsigned NOT NULL,
  `recu_par` bigint unsigned DEFAULT NULL,
  `observation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `en_cours_unique` tinyint unsigned GENERATED ALWAYS AS (if((`rendu_le` is null),1,NULL)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bibliotheque_emprunts_en_cours_unique` (`exemplaire_id`,`en_cours_unique`),
  KEY `bibliotheque_emprunts_inscription_id_foreign` (`inscription_id`),
  KEY `bibliotheque_emprunts_personnel_id_foreign` (`personnel_id`),
  KEY `bibliotheque_emprunts_prete_par_foreign` (`prete_par`),
  KEY `bibliotheque_emprunts_recu_par_foreign` (`recu_par`),
  KEY `bibliotheque_emprunts_entite_id_rendu_le_retour_prevu_le_index` (`entite_id`,`rendu_le`,`retour_prevu_le`),
  CONSTRAINT `bibliotheque_emprunts_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_emprunts_exemplaire_id_foreign` FOREIGN KEY (`exemplaire_id`) REFERENCES `bibliotheque_exemplaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_emprunts_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_emprunts_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_emprunts_prete_par_foreign` FOREIGN KEY (`prete_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_emprunts_recu_par_foreign` FOREIGN KEY (`recu_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bibliotheque_exemplaires`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bibliotheque_exemplaires` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `ressource_id` bigint unsigned NOT NULL,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `etat` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bon',
  `retire_le` datetime DEFAULT NULL,
  `retire_par` bigint unsigned DEFAULT NULL,
  `motif_retrait` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bibliotheque_exemplaires_entite_id_code_unique` (`entite_id`,`code`),
  KEY `bibliotheque_exemplaires_ressource_id_foreign` (`ressource_id`),
  KEY `bibliotheque_exemplaires_retire_par_foreign` (`retire_par`),
  CONSTRAINT `bibliotheque_exemplaires_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_exemplaires_ressource_id_foreign` FOREIGN KEY (`ressource_id`) REFERENCES `bibliotheque_ressources` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_exemplaires_retire_par_foreign` FOREIGN KEY (`retire_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bibliotheque_ressource_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bibliotheque_ressource_classe` (
  `ressource_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`ressource_id`,`classe_id`),
  KEY `bibliotheque_ressource_classe_classe_id_foreign` (`classe_id`),
  CONSTRAINT `bibliotheque_ressource_classe_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bibliotheque_ressource_classe_ressource_id_foreign` FOREIGN KEY (`ressource_id`) REFERENCES `bibliotheque_ressources` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bibliotheque_ressources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bibliotheque_ressources` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `nature` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `titre` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `auteurs` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `editeur` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `annee_parution` smallint unsigned DEFAULT NULL,
  `isbn` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cote` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `categorie` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `matiere_id` bigint unsigned DEFAULT NULL,
  `niveau_id` bigint unsigned DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `fichier_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fichier_nom` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fichier_taille` int unsigned DEFAULT NULL,
  `fichier_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lien` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `visibilite` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `publie_par` bigint unsigned NOT NULL,
  `archivee_le` datetime DEFAULT NULL,
  `archivee_par` bigint unsigned DEFAULT NULL,
  `motif_archivage` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `bibliotheque_ressources_matiere_id_foreign` (`matiere_id`),
  KEY `bibliotheque_ressources_niveau_id_foreign` (`niveau_id`),
  KEY `bibliotheque_ressources_publie_par_foreign` (`publie_par`),
  KEY `bibliotheque_ressources_archivee_par_foreign` (`archivee_par`),
  KEY `bibliotheque_ressources_entite_id_nature_archivee_le_index` (`entite_id`,`nature`,`archivee_le`),
  CONSTRAINT `bibliotheque_ressources_archivee_par_foreign` FOREIGN KEY (`archivee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_ressources_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_ressources_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_ressources_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bibliotheque_ressources_publie_par_foreign` FOREIGN KEY (`publie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bourses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bourses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `organisme` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `montant` bigint unsigned NOT NULL,
  `dossier_complet` tinyint(1) NOT NULL DEFAULT '0',
  `versement_attendu_le` date DEFAULT NULL,
  `montant_recu` bigint unsigned DEFAULT NULL,
  `recu_le` date DEFAULT NULL,
  `remise_id` bigint unsigned DEFAULT NULL,
  `bourse_etablissement_id` bigint unsigned DEFAULT NULL,
  `saisie_par` bigint unsigned NOT NULL,
  `annulee_le` datetime DEFAULT NULL,
  `annulee_par` bigint unsigned DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `bourses_entite_id_foreign` (`entite_id`),
  KEY `bourses_remise_id_foreign` (`remise_id`),
  KEY `bourses_saisie_par_foreign` (`saisie_par`),
  KEY `bourses_annulee_par_foreign` (`annulee_par`),
  KEY `bourses_annee_scolaire_id_type_index` (`annee_scolaire_id`,`type`),
  KEY `bourses_inscription_id_index` (`inscription_id`),
  KEY `bourses_bourse_etablissement_id_foreign` (`bourse_etablissement_id`),
  CONSTRAINT `bourses_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bourses_annulee_par_foreign` FOREIGN KEY (`annulee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bourses_bourse_etablissement_id_foreign` FOREIGN KEY (`bourse_etablissement_id`) REFERENCES `bourses_etablissement` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bourses_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bourses_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bourses_remise_id_foreign` FOREIGN KEY (`remise_id`) REFERENCES `remises` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bourses_saisie_par_foreign` FOREIGN KEY (`saisie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bourses_etablissement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bourses_etablissement` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `libelle` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mode` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `montant` bigint unsigned DEFAULT NULL,
  `pourcentage` decimal(5,2) DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `creee_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bourses_etablissement_entite_id_libelle_unique` (`entite_id`,`libelle`),
  KEY `bourses_etablissement_creee_par_foreign` (`creee_par`),
  CONSTRAINT `bourses_etablissement_creee_par_foreign` FOREIGN KEY (`creee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bourses_etablissement_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `budgets_coges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budgets_coges` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `lignes` json DEFAULT NULL,
  `adopte_le` date DEFAULT NULL,
  `reunion_id` bigint unsigned DEFAULT NULL,
  `rapport_valide_le` datetime DEFAULT NULL,
  `rapport_valide_par` bigint unsigned DEFAULT NULL,
  `rapport_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rapport_empreinte` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `budgets_coges_entite_id_annee_scolaire_id_unique` (`entite_id`,`annee_scolaire_id`),
  KEY `budgets_coges_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `budgets_coges_rapport_valide_par_foreign` (`rapport_valide_par`),
  KEY `budgets_coges_reunion_id_foreign` (`reunion_id`),
  CONSTRAINT `budgets_coges_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `budgets_coges_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `budgets_coges_rapport_valide_par_foreign` FOREIGN KEY (`rapport_valide_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `budgets_coges_reunion_id_foreign` FOREIGN KEY (`reunion_id`) REFERENCES `reunions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bulletins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bulletins` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `periode_id` bigint unsigned DEFAULT NULL,
  `conseil_classe_id` bigint unsigned DEFAULT NULL,
  `version` smallint unsigned NOT NULL DEFAULT '1',
  `donnees` json NOT NULL,
  `moyenne` decimal(5,2) DEFAULT NULL,
  `rang` smallint unsigned DEFAULT NULL,
  `ex_aequo` tinyint(1) NOT NULL DEFAULT '0',
  `non_classe` tinyint(1) NOT NULL DEFAULT '0',
  `empreinte_sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jeton_verification` char(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `motif_rectification` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `genere_par` bigint unsigned NOT NULL,
  `genere_le` datetime NOT NULL,
  `publie_le` datetime DEFAULT NULL,
  `periode_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`periode_id`,0)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bulletins_jeton_verification_unique` (`jeton_verification`),
  UNIQUE KEY `bulletins_inscription_id_periode_cle_version_unique` (`inscription_id`,`periode_cle`,`version`),
  KEY `bulletins_entite_id_foreign` (`entite_id`),
  KEY `bulletins_periode_id_foreign` (`periode_id`),
  KEY `bulletins_conseil_classe_id_foreign` (`conseil_classe_id`),
  KEY `bulletins_genere_par_foreign` (`genere_par`),
  CONSTRAINT `bulletins_conseil_classe_id_foreign` FOREIGN KEY (`conseil_classe_id`) REFERENCES `conseils_classe` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_genere_par_foreign` FOREIGN KEY (`genere_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_periode_id_foreign` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bulletins_paie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bulletins_paie` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `contrat_id` bigint unsigned NOT NULL,
  `mois` char(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `heures` decimal(6,2) DEFAULT NULL,
  `brut` bigint unsigned NOT NULL,
  `elements` json NOT NULL,
  `net` bigint unsigned NOT NULL,
  `version` tinyint unsigned NOT NULL DEFAULT '1',
  `remplace_id` bigint unsigned DEFAULT NULL,
  `motif_rectification` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `statut` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `depense_id` bigint unsigned DEFAULT NULL,
  `pdf_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `empreinte_sha256` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prepare_par` bigint unsigned NOT NULL,
  `valide_par` bigint unsigned DEFAULT NULL,
  `valide_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bulletins_paie_version_unique` (`entite_id`,`personnel_id`,`mois`,`version`),
  KEY `bulletins_paie_personnel_id_foreign` (`personnel_id`),
  KEY `bulletins_paie_contrat_id_foreign` (`contrat_id`),
  KEY `bulletins_paie_remplace_id_foreign` (`remplace_id`),
  KEY `bulletins_paie_depense_id_foreign` (`depense_id`),
  KEY `bulletins_paie_prepare_par_foreign` (`prepare_par`),
  KEY `bulletins_paie_valide_par_foreign` (`valide_par`),
  KEY `bulletins_paie_entite_id_mois_index` (`entite_id`,`mois`),
  CONSTRAINT `bulletins_paie_contrat_id_foreign` FOREIGN KEY (`contrat_id`) REFERENCES `contrats` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_paie_depense_id_foreign` FOREIGN KEY (`depense_id`) REFERENCES `depenses` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_paie_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_paie_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_paie_prepare_par_foreign` FOREIGN KEY (`prepare_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_paie_remplace_id_foreign` FOREIGN KEY (`remplace_id`) REFERENCES `bulletins_paie` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_paie_valide_par_foreign` FOREIGN KEY (`valide_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bulletins_paie_statut` CHECK ((`statut` in (_utf8mb4'brouillon',_utf8mb4'valide',_utf8mb4'paye',_utf8mb4'remplace')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cahier_textes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cahier_textes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `date_seance` date NOT NULL,
  `heure_debut` time NOT NULL,
  `minutes` smallint unsigned NOT NULL,
  `chapitre_id` bigint unsigned DEFAULT NULL,
  `activite` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `titre` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `objectifs` text COLLATE utf8mb4_unicode_ci,
  `support` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contenu` text COLLATE utf8mb4_unicode_ci,
  `travail` text COLLATE utf8mb4_unicode_ci,
  `travail_pour` date DEFAULT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `vise_par` bigint unsigned DEFAULT NULL,
  `vise_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cahier_textes_seance_unique` (`classe_id`,`matiere_id`,`date_seance`,`heure_debut`),
  KEY `cahier_textes_entite_id_foreign` (`entite_id`),
  KEY `cahier_textes_matiere_id_foreign` (`matiere_id`),
  KEY `cahier_textes_chapitre_id_foreign` (`chapitre_id`),
  KEY `cahier_textes_saisi_par_foreign` (`saisi_par`),
  KEY `cahier_textes_vise_par_foreign` (`vise_par`),
  KEY `cahier_textes_personnel_id_date_seance_index` (`personnel_id`,`date_seance`),
  KEY `cahier_textes_classe_id_travail_pour_index` (`classe_id`,`travail_pour`),
  CONSTRAINT `cahier_textes_chapitre_id_foreign` FOREIGN KEY (`chapitre_id`) REFERENCES `chapitres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cahier_textes_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cahier_textes_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cahier_textes_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cahier_textes_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cahier_textes_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cahier_textes_vise_par_foreign` FOREIGN KEY (`vise_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `calendrier_jours`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendrier_jours` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned DEFAULT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date NOT NULL,
  `mobile` tinyint(1) NOT NULL DEFAULT '0',
  `saisi_par` bigint unsigned NOT NULL,
  `retire_par` bigint unsigned DEFAULT NULL,
  `retire_le` datetime DEFAULT NULL,
  `motif_retrait` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `calendrier_jours_saisi_par_foreign` (`saisi_par`),
  KEY `calendrier_jours_retire_par_foreign` (`retire_par`),
  KEY `calendrier_jours_annee_scolaire_id_date_debut_index` (`annee_scolaire_id`,`date_debut`),
  KEY `calendrier_jours_entite_id_date_debut_index` (`entite_id`,`date_debut`),
  CONSTRAINT `calendrier_jours_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `calendrier_jours_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `calendrier_jours_retire_par_foreign` FOREIGN KEY (`retire_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `calendrier_jours_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `categories_depense`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories_depense` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `categories_depense_libelle_unique` (`libelle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `chapitres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chapitres` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `niveau_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `competence` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `theme` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ordre` smallint unsigned NOT NULL,
  `titre` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `seances_prevues` tinyint unsigned DEFAULT NULL,
  `cree_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `chapitres_entite_id_foreign` (`entite_id`),
  KEY `chapitres_niveau_id_foreign` (`niveau_id`),
  KEY `chapitres_matiere_id_foreign` (`matiere_id`),
  KEY `chapitres_cree_par_foreign` (`cree_par`),
  KEY `chapitres_annee_scolaire_id_niveau_id_matiere_id_ordre_index` (`annee_scolaire_id`,`niveau_id`,`matiere_id`,`ordre`),
  CONSTRAINT `chapitres_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `chapitres_cree_par_foreign` FOREIGN KEY (`cree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `chapitres_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `chapitres_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `chapitres_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `classes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `niveau_id` bigint unsigned NOT NULL,
  `serie_id` bigint unsigned DEFAULT NULL,
  `site_id` bigint unsigned DEFAULT NULL,
  `nom` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `capacite` smallint unsigned NOT NULL,
  `salle_id` bigint unsigned DEFAULT NULL,
  `rythme` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'journee',
  `professeur_principal_id` bigint unsigned DEFAULT NULL,
  `educateur_id` bigint unsigned DEFAULT NULL,
  `archivee` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `classes_entite_id_annee_scolaire_id_nom_unique` (`entite_id`,`annee_scolaire_id`,`nom`),
  KEY `classes_niveau_id_foreign` (`niveau_id`),
  KEY `classes_serie_id_foreign` (`serie_id`),
  KEY `classes_site_id_foreign` (`site_id`),
  KEY `classes_salle_id_foreign` (`salle_id`),
  KEY `classes_annee_scolaire_id_niveau_id_index` (`annee_scolaire_id`,`niveau_id`),
  KEY `classes_professeur_principal_id_foreign` (`professeur_principal_id`),
  KEY `classes_educateur_id_foreign` (`educateur_id`),
  CONSTRAINT `classes_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `classes_educateur_id_foreign` FOREIGN KEY (`educateur_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `classes_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `classes_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `classes_professeur_principal_id_foreign` FOREIGN KEY (`professeur_principal_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `classes_salle_id_foreign` FOREIGN KEY (`salle_id`) REFERENCES `salles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `classes_serie_id_foreign` FOREIGN KEY (`serie_id`) REFERENCES `series` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `classes_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `club_membres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `club_membres` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `club_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `depuis` date NOT NULL,
  `jusqu_au` date DEFAULT NULL,
  `obligation_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `club_membres_club_id_inscription_id_unique` (`club_id`,`inscription_id`),
  KEY `club_membres_inscription_id_foreign` (`inscription_id`),
  KEY `club_membres_obligation_id_foreign` (`obligation_id`),
  CONSTRAINT `club_membres_club_id_foreign` FOREIGN KEY (`club_id`) REFERENCES `clubs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `club_membres_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `club_membres_obligation_id_foreign` FOREIGN KEY (`obligation_id`) REFERENCES `obligations` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `clubs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `clubs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `nom` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `encadreur_id` bigint unsigned DEFAULT NULL,
  `type_frais_id` bigint unsigned DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `clubs_entite_id_nom_unique` (`entite_id`,`nom`),
  KEY `clubs_encadreur_id_foreign` (`encadreur_id`),
  KEY `clubs_type_frais_id_foreign` (`type_frais_id`),
  CONSTRAINT `clubs_encadreur_id_foreign` FOREIGN KEY (`encadreur_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `clubs_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `clubs_type_frais_id_foreign` FOREIGN KEY (`type_frais_id`) REFERENCES `types_frais` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `conges_personnel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `conges_personnel` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `contrat_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `du` date NOT NULL,
  `au` date NOT NULL,
  `jours` smallint unsigned NOT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `annule_le` datetime DEFAULT NULL,
  `annule_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `conges_personnel_entite_id_foreign` (`entite_id`),
  KEY `conges_personnel_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `conges_personnel_saisi_par_foreign` (`saisi_par`),
  KEY `conges_personnel_annule_par_foreign` (`annule_par`),
  KEY `conges_personnel_contrat_id_annee_scolaire_id_index` (`contrat_id`,`annee_scolaire_id`),
  CONSTRAINT `conges_personnel_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conges_personnel_annule_par_foreign` FOREIGN KEY (`annule_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conges_personnel_contrat_id_foreign` FOREIGN KEY (`contrat_id`) REFERENCES `contrats` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conges_personnel_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conges_personnel_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `conseils_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `conseils_classe` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `periode_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `avec_decisions_annuelles` tinyint(1) NOT NULL DEFAULT '0',
  `date_prevue` datetime DEFAULT NULL,
  `lieu` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ordre_du_jour` text COLLATE utf8mb4_unicode_ci,
  `convoque_le` datetime DEFAULT NULL,
  `programme_par` bigint unsigned DEFAULT NULL,
  `etape` tinyint unsigned NOT NULL DEFAULT '1',
  `seance_ouverte_le` datetime DEFAULT NULL,
  `seance_ouverte_par` bigint unsigned DEFAULT NULL,
  `seance_close_le` datetime DEFAULT NULL,
  `seance_close_par` bigint unsigned DEFAULT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `valide_le` datetime DEFAULT NULL,
  `valide_par` bigint unsigned DEFAULT NULL,
  `publie_le` datetime DEFAULT NULL,
  `motif_reouverture` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pv_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bulletins_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bulletins_empreinte` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `annuels_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `annuels_empreinte` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `generation_etat` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `generation_total` smallint unsigned NOT NULL DEFAULT '0',
  `generation_faits` smallint unsigned NOT NULL DEFAULT '0',
  `generation_compte` json DEFAULT NULL,
  `generation_erreur` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `generation_jeton` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `generation_par` bigint unsigned DEFAULT NULL,
  `generation_maj_le` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `bilan_general` text COLLATE utf8mb4_unicode_ci,
  `bilan_pedagogique` text COLLATE utf8mb4_unicode_ci,
  `bilan_educatif` text COLLATE utf8mb4_unicode_ci,
  `points_forts` text COLLATE utf8mb4_unicode_ci,
  `difficultes` text COLLATE utf8mb4_unicode_ci,
  `mesures_accompagnement` text COLLATE utf8mb4_unicode_ci,
  `recommandations` text COLLATE utf8mb4_unicode_ci,
  `observations_finales` text COLLATE utf8mb4_unicode_ci,
  `pv_soumis_le` datetime DEFAULT NULL,
  `pv_soumis_par` bigint unsigned DEFAULT NULL,
  `pv_retour` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pv_valide_le` datetime DEFAULT NULL,
  `pv_valide_par` bigint unsigned DEFAULT NULL,
  `pv_version` smallint unsigned NOT NULL DEFAULT '0',
  `pv_empreinte` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `archive_le` datetime DEFAULT NULL,
  `archive_par` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `conseils_classe_periode_id_classe_id_unique` (`periode_id`,`classe_id`),
  KEY `conseils_classe_entite_id_foreign` (`entite_id`),
  KEY `conseils_classe_classe_id_foreign` (`classe_id`),
  KEY `conseils_classe_valide_par_foreign` (`valide_par`),
  KEY `conseils_classe_programme_par_foreign` (`programme_par`),
  KEY `conseils_classe_seance_ouverte_par_foreign` (`seance_ouverte_par`),
  KEY `conseils_classe_seance_close_par_foreign` (`seance_close_par`),
  KEY `conseils_classe_pv_soumis_par_foreign` (`pv_soumis_par`),
  KEY `conseils_classe_pv_valide_par_foreign` (`pv_valide_par`),
  KEY `conseils_classe_archive_par_foreign` (`archive_par`),
  KEY `conseils_classe_generation_par_foreign` (`generation_par`),
  CONSTRAINT `conseils_classe_archive_par_foreign` FOREIGN KEY (`archive_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_generation_par_foreign` FOREIGN KEY (`generation_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_periode_id_foreign` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_programme_par_foreign` FOREIGN KEY (`programme_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_pv_soumis_par_foreign` FOREIGN KEY (`pv_soumis_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_pv_valide_par_foreign` FOREIGN KEY (`pv_valide_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_seance_close_par_foreign` FOREIGN KEY (`seance_close_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_seance_ouverte_par_foreign` FOREIGN KEY (`seance_ouverte_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_classe_valide_par_foreign` FOREIGN KEY (`valide_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `conseils_discipline`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `conseils_discipline` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `motif_disciplinaire_id` bigint unsigned NOT NULL,
  `faits` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_seance` datetime NOT NULL,
  `membres` json DEFAULT NULL,
  `decision` text COLLATE utf8mb4_unicode_ci,
  `sanction_id` bigint unsigned DEFAULT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `convoque_par` bigint unsigned NOT NULL,
  `parent_convoque_le` datetime DEFAULT NULL,
  `tenu_le` datetime DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `conseils_discipline_inscription_id_foreign` (`inscription_id`),
  KEY `conseils_discipline_motif_disciplinaire_id_foreign` (`motif_disciplinaire_id`),
  KEY `conseils_discipline_sanction_id_foreign` (`sanction_id`),
  KEY `conseils_discipline_convoque_par_foreign` (`convoque_par`),
  KEY `conseils_discipline_entite_id_statut_index` (`entite_id`,`statut`),
  CONSTRAINT `conseils_discipline_convoque_par_foreign` FOREIGN KEY (`convoque_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_discipline_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_discipline_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_discipline_motif_disciplinaire_id_foreign` FOREIGN KEY (`motif_disciplinaire_id`) REFERENCES `motifs_disciplinaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `conseils_discipline_sanction_id_foreign` FOREIGN KEY (`sanction_id`) REFERENCES `sanctions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contrats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `contrats` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date DEFAULT NULL,
  `salaire_base` bigint unsigned DEFAULT NULL,
  `taux_horaire` bigint unsigned DEFAULT NULL,
  `primes_fixes` json DEFAULT NULL,
  `parts_fiscales` decimal(3,1) NOT NULL DEFAULT '1.0',
  `numero_cnps` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `declare_cnps_le` date DEFAULT NULL,
  `piece_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `statut` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actif_unique` tinyint unsigned GENERATED ALWAYS AS (if((`statut` = _utf8mb4'actif'),1,NULL)) STORED,
  `cloture_le` date DEFAULT NULL,
  `motif_fin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cloture_par` bigint unsigned DEFAULT NULL,
  `alerte_envoyee_le` datetime DEFAULT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `grade_id` bigint unsigned DEFAULT NULL,
  `taux_horaire_lycee` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `contrats_un_actif` (`entite_id`,`personnel_id`,`actif_unique`),
  KEY `contrats_cloture_par_foreign` (`cloture_par`),
  KEY `contrats_saisi_par_foreign` (`saisi_par`),
  KEY `contrats_personnel_id_statut_index` (`personnel_id`,`statut`),
  KEY `contrats_entite_id_date_fin_index` (`entite_id`,`date_fin`),
  KEY `contrats_grade_id_foreign` (`grade_id`),
  CONSTRAINT `contrats_cloture_par_foreign` FOREIGN KEY (`cloture_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contrats_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contrats_grade_id_foreign` FOREIGN KEY (`grade_id`) REFERENCES `grades` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contrats_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contrats_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contrats_statut` CHECK ((`statut` in (_utf8mb4'actif',_utf8mb4'termine',_utf8mb4'resilie'))),
  CONSTRAINT `contrats_type` CHECK ((`type` in (_utf8mb4'permanent',_utf8mb4'temporaire',_utf8mb4'vacation')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contributions_conseil`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `contributions_conseil` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `conseil_classe_id` bigint unsigned NOT NULL,
  `membre_conseil_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned DEFAULT NULL,
  `rubrique` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `texte` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `auteur_id` bigint unsigned NOT NULL,
  `inscription_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`inscription_id`,0)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `contributions_conseil_unique` (`membre_conseil_id`,`inscription_cle`),
  KEY `contributions_conseil_entite_id_foreign` (`entite_id`),
  KEY `contributions_conseil_inscription_id_foreign` (`inscription_id`),
  KEY `contributions_conseil_auteur_id_foreign` (`auteur_id`),
  KEY `contributions_conseil_conseil_classe_id_inscription_id_index` (`conseil_classe_id`,`inscription_id`),
  CONSTRAINT `contributions_conseil_auteur_id_foreign` FOREIGN KEY (`auteur_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contributions_conseil_conseil_classe_id_foreign` FOREIGN KEY (`conseil_classe_id`) REFERENCES `conseils_classe` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contributions_conseil_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contributions_conseil_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contributions_conseil_membre_conseil_id_foreign` FOREIGN KEY (`membre_conseil_id`) REFERENCES `membres_conseil_classe` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cours_planifies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cours_planifies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `emploi_du_temps_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `salle_id` bigint unsigned DEFAULT NULL,
  `jour` tinyint unsigned NOT NULL,
  `creneau_id` bigint unsigned NOT NULL,
  `semaine` char(1) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `epingle` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cours_planifies_entite_id_foreign` (`entite_id`),
  KEY `cours_planifies_classe_id_foreign` (`classe_id`),
  KEY `cours_planifies_matiere_id_foreign` (`matiere_id`),
  KEY `cours_planifies_salle_id_foreign` (`salle_id`),
  KEY `cours_planifies_creneau_id_foreign` (`creneau_id`),
  KEY `cours_planifies_emploi_du_temps_id_jour_creneau_id_index` (`emploi_du_temps_id`,`jour`,`creneau_id`),
  KEY `cours_planifies_personnel_id_jour_creneau_id_index` (`personnel_id`,`jour`,`creneau_id`),
  CONSTRAINT `cours_planifies_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cours_planifies_creneau_id_foreign` FOREIGN KEY (`creneau_id`) REFERENCES `creneaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cours_planifies_emploi_du_temps_id_foreign` FOREIGN KEY (`emploi_du_temps_id`) REFERENCES `emplois_du_temps` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cours_planifies_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cours_planifies_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cours_planifies_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `cours_planifies_salle_id_foreign` FOREIGN KEY (`salle_id`) REFERENCES `salles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `creneaux`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `creneaux` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `libelle` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `heure_debut` time NOT NULL,
  `heure_fin` time NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `creneaux_entite_id_heure_debut_unique` (`entite_id`,`heure_debut`),
  CONSTRAINT `creneaux_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cycles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cycles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ordre` tinyint unsigned NOT NULL,
  `examen` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cycles_code_unique` (`code`),
  UNIQUE KEY `cycles_ordre_unique` (`ordre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `decisions_conseil`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `decisions_conseil` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `conseil_classe_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `note_conduite` decimal(5,2) DEFAULT NULL,
  `distinction` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sanction_travail` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sanction_conduite` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'aucune',
  `decision_annuelle` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `niveau_destination_id` bigint unsigned DEFAULT NULL,
  `serie_orientation_id` bigint unsigned DEFAULT NULL,
  `proposition` json DEFAULT NULL,
  `motif_ecart` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `examine_le` datetime DEFAULT NULL,
  `observation_conseil` text COLLATE utf8mb4_unicode_ci,
  `decide_par` bigint unsigned DEFAULT NULL,
  `decide_le` datetime DEFAULT NULL,
  `moyenne_retenue` decimal(4,2) DEFAULT NULL,
  `moyenne_calculee` decimal(4,2) DEFAULT NULL,
  `motif_moyenne` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `moyenne_retenue_par` bigint unsigned DEFAULT NULL,
  `moyenne_retenue_le` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `decisions_conseil_conseil_classe_id_inscription_id_unique` (`conseil_classe_id`,`inscription_id`),
  KEY `decisions_conseil_inscription_id_foreign` (`inscription_id`),
  KEY `decisions_conseil_niveau_destination_id_foreign` (`niveau_destination_id`),
  KEY `decisions_conseil_serie_orientation_id_foreign` (`serie_orientation_id`),
  KEY `decisions_conseil_decide_par_foreign` (`decide_par`),
  KEY `decisions_conseil_moyenne_retenue_par_foreign` (`moyenne_retenue_par`),
  CONSTRAINT `decisions_conseil_conseil_classe_id_foreign` FOREIGN KEY (`conseil_classe_id`) REFERENCES `conseils_classe` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `decisions_conseil_decide_par_foreign` FOREIGN KEY (`decide_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `decisions_conseil_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `decisions_conseil_moyenne_retenue_par_foreign` FOREIGN KEY (`moyenne_retenue_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `decisions_conseil_niveau_destination_id_foreign` FOREIGN KEY (`niveau_destination_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `decisions_conseil_serie_orientation_id_foreign` FOREIGN KEY (`serie_orientation_id`) REFERENCES `series` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `demandes_club`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `demandes_club` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `club_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `message` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'en_attente',
  `en_attente_unique` tinyint unsigned GENERATED ALWAYS AS (if((`statut` = _utf8mb4'en_attente'),1,NULL)) STORED,
  `demandee_par` bigint unsigned NOT NULL,
  `demandee_le` datetime NOT NULL,
  `traitee_par` bigint unsigned DEFAULT NULL,
  `traitee_le` datetime DEFAULT NULL,
  `motif_refus` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `demandes_club_en_attente_unique` (`club_id`,`inscription_id`,`en_attente_unique`),
  KEY `demandes_club_inscription_id_foreign` (`inscription_id`),
  KEY `demandes_club_demandee_par_foreign` (`demandee_par`),
  KEY `demandes_club_traitee_par_foreign` (`traitee_par`),
  KEY `demandes_club_entite_id_statut_index` (`entite_id`,`statut`),
  CONSTRAINT `demandes_club_club_id_foreign` FOREIGN KEY (`club_id`) REFERENCES `clubs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_club_demandee_par_foreign` FOREIGN KEY (`demandee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_club_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_club_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_club_traitee_par_foreign` FOREIGN KEY (`traitee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `demandes_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `demandes_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `precision` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `usage` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'recue',
  `en_cours_unique` tinyint unsigned GENERATED ALWAYS AS (if(((`statut` in (_utf8mb4'recue',_utf8mb4'en_preparation',_utf8mb4'prete')) and (`type` <> _utf8mb4'autre')),1,NULL)) STORED,
  `mode` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `montant` bigint unsigned NOT NULL DEFAULT '0',
  `prevue_le` datetime NOT NULL,
  `demandee_par` bigint unsigned NOT NULL,
  `demandee_le` datetime NOT NULL,
  `traitee_par` bigint unsigned DEFAULT NULL,
  `preparee_le` datetime DEFAULT NULL,
  `prete_le` datetime DEFAULT NULL,
  `remise_le` datetime DEFAULT NULL,
  `refusee_le` datetime DEFAULT NULL,
  `retiree_le` datetime DEFAULT NULL,
  `motif_refus` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `document_delivre_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `demandes_documents_en_cours_unique` (`inscription_id`,`type`,`en_cours_unique`),
  KEY `demandes_documents_demandee_par_foreign` (`demandee_par`),
  KEY `demandes_documents_traitee_par_foreign` (`traitee_par`),
  KEY `demandes_documents_document_delivre_id_foreign` (`document_delivre_id`),
  KEY `demandes_documents_entite_id_statut_demandee_le_index` (`entite_id`,`statut`,`demandee_le`),
  CONSTRAINT `demandes_documents_demandee_par_foreign` FOREIGN KEY (`demandee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_documents_document_delivre_id_foreign` FOREIGN KEY (`document_delivre_id`) REFERENCES `documents_delivres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_documents_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_documents_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_documents_traitee_par_foreign` FOREIGN KEY (`traitee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `demandes_justification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `demandes_justification` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `date_absence` date NOT NULL,
  `motif_absence_id` bigint unsigned NOT NULL,
  `commentaire` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `justificatif_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'en_attente',
  `en_attente_unique` tinyint unsigned GENERATED ALWAYS AS (if((`statut` = _utf8mb4'en_attente'),1,NULL)) STORED,
  `tuteur_id` bigint unsigned NOT NULL,
  `deposee_par` bigint unsigned NOT NULL,
  `deposee_le` datetime NOT NULL,
  `traitee_par` bigint unsigned DEFAULT NULL,
  `traitee_le` datetime DEFAULT NULL,
  `motif_refus` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `demandes_justification_en_attente_unique` (`inscription_id`,`date_absence`,`en_attente_unique`),
  KEY `demandes_justification_motif_absence_id_foreign` (`motif_absence_id`),
  KEY `demandes_justification_tuteur_id_foreign` (`tuteur_id`),
  KEY `demandes_justification_deposee_par_foreign` (`deposee_par`),
  KEY `demandes_justification_traitee_par_foreign` (`traitee_par`),
  KEY `demandes_justification_entite_id_statut_index` (`entite_id`,`statut`),
  KEY `demandes_justification_inscription_id_date_absence_index` (`inscription_id`,`date_absence`),
  CONSTRAINT `demandes_justification_deposee_par_foreign` FOREIGN KEY (`deposee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_justification_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_justification_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_justification_motif_absence_id_foreign` FOREIGN KEY (`motif_absence_id`) REFERENCES `motifs_absence` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_justification_traitee_par_foreign` FOREIGN KEY (`traitee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_justification_tuteur_id_foreign` FOREIGN KEY (`tuteur_id`) REFERENCES `tuteurs` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `demandes_validation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `demandes_validation` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sujet_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sujet_id` bigint unsigned NOT NULL,
  `resume` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `statut` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `demandee_par` bigint unsigned NOT NULL,
  `decidee_par` bigint unsigned DEFAULT NULL,
  `decidee_le` datetime DEFAULT NULL,
  `commentaire` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `demandes_validation_demandee_par_foreign` (`demandee_par`),
  KEY `demandes_validation_decidee_par_foreign` (`decidee_par`),
  KEY `demandes_validation_entite_id_statut_index` (`entite_id`,`statut`),
  KEY `demandes_validation_sujet_type_sujet_id_index` (`sujet_type`,`sujet_id`),
  CONSTRAINT `demandes_validation_decidee_par_foreign` FOREIGN KEY (`decidee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_validation_demandee_par_foreign` FOREIGN KEY (`demandee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `demandes_validation_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `depenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `depenses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `categorie_depense_id` bigint unsigned NOT NULL,
  `libelle` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `beneficiaire` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `montant` bigint unsigned NOT NULL,
  `mode_reglement` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `session_caisse_id` bigint unsigned DEFAULT NULL,
  `piece_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_depense` date NOT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `demande_validation_id` bigint unsigned DEFAULT NULL,
  `saisie_par` bigint unsigned NOT NULL,
  `validee_par` bigint unsigned DEFAULT NULL,
  `payee_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `depenses_categorie_depense_id_foreign` (`categorie_depense_id`),
  KEY `depenses_session_caisse_id_foreign` (`session_caisse_id`),
  KEY `depenses_demande_validation_id_foreign` (`demande_validation_id`),
  KEY `depenses_saisie_par_foreign` (`saisie_par`),
  KEY `depenses_validee_par_foreign` (`validee_par`),
  KEY `depenses_entite_id_statut_date_depense_index` (`entite_id`,`statut`,`date_depense`),
  CONSTRAINT `depenses_categorie_depense_id_foreign` FOREIGN KEY (`categorie_depense_id`) REFERENCES `categories_depense` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depenses_demande_validation_id_foreign` FOREIGN KEY (`demande_validation_id`) REFERENCES `demandes_validation` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depenses_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depenses_saisie_par_foreign` FOREIGN KEY (`saisie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depenses_session_caisse_id_foreign` FOREIGN KEY (`session_caisse_id`) REFERENCES `sessions_caisse` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depenses_validee_par_foreign` FOREIGN KEY (`validee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depenses_montant_positif` CHECK ((`montant` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `depots_pieces`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `depots_pieces` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `piece_requise_id` bigint unsigned NOT NULL,
  `fichier_chemin` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fichier_nom` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fichier_taille` int unsigned NOT NULL,
  `fichier_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'en_attente',
  `en_attente_unique` tinyint unsigned GENERATED ALWAYS AS (if((`statut` = _utf8mb4'en_attente'),1,NULL)) STORED,
  `deposee_par` bigint unsigned NOT NULL,
  `deposee_le` datetime NOT NULL,
  `traitee_par` bigint unsigned DEFAULT NULL,
  `traitee_le` datetime DEFAULT NULL,
  `motif_refus` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `depots_pieces_en_attente_unique` (`inscription_id`,`piece_requise_id`,`en_attente_unique`),
  KEY `depots_pieces_piece_requise_id_foreign` (`piece_requise_id`),
  KEY `depots_pieces_deposee_par_foreign` (`deposee_par`),
  KEY `depots_pieces_traitee_par_foreign` (`traitee_par`),
  KEY `depots_pieces_entite_id_statut_index` (`entite_id`,`statut`),
  CONSTRAINT `depots_pieces_deposee_par_foreign` FOREIGN KEY (`deposee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depots_pieces_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depots_pieces_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depots_pieces_piece_requise_id_foreign` FOREIGN KEY (`piece_requise_id`) REFERENCES `pieces_requises` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `depots_pieces_traitee_par_foreign` FOREIGN KEY (`traitee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `dispenses_matiere`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `dispenses_matiere` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `periode_id` bigint unsigned DEFAULT NULL,
  `motif` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `precision` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `piece_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `debut` date NOT NULL,
  `fin` date DEFAULT NULL,
  `accordee_par` bigint unsigned NOT NULL,
  `accordee_le` datetime NOT NULL,
  `levee_par` bigint unsigned DEFAULT NULL,
  `levee_le` datetime DEFAULT NULL,
  `motif_levee` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `dispenses_matiere_entite_id_foreign` (`entite_id`),
  KEY `dispenses_matiere_matiere_id_foreign` (`matiere_id`),
  KEY `dispenses_matiere_periode_id_foreign` (`periode_id`),
  KEY `dispenses_matiere_accordee_par_foreign` (`accordee_par`),
  KEY `dispenses_matiere_levee_par_foreign` (`levee_par`),
  KEY `dispenses_matiere_inscription_id_matiere_id_index` (`inscription_id`,`matiere_id`),
  CONSTRAINT `dispenses_matiere_accordee_par_foreign` FOREIGN KEY (`accordee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `dispenses_matiere_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `dispenses_matiere_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `dispenses_matiere_levee_par_foreign` FOREIGN KEY (`levee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `dispenses_matiere_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `dispenses_matiere_periode_id_foreign` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `documents_delivres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `documents_delivres` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `eleve_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned DEFAULT NULL,
  `type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `numero` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jeton_verification` char(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fichier_chemin` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `empreinte_sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `delivre_par` bigint unsigned NOT NULL,
  `delivre_le` datetime NOT NULL,
  `annule_le` datetime DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `documents_delivres_entite_id_type_numero_unique` (`entite_id`,`type`,`numero`),
  UNIQUE KEY `documents_delivres_jeton_verification_unique` (`jeton_verification`),
  KEY `documents_delivres_inscription_id_foreign` (`inscription_id`),
  KEY `documents_delivres_delivre_par_foreign` (`delivre_par`),
  KEY `documents_delivres_eleve_id_delivre_le_index` (`eleve_id`,`delivre_le`),
  CONSTRAINT `documents_delivres_delivre_par_foreign` FOREIGN KEY (`delivre_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `documents_delivres_eleve_id_foreign` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `documents_delivres_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `documents_delivres_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `echeances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `echeances` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `obligation_id` bigint unsigned NOT NULL,
  `ordre` tinyint unsigned NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_limite` date NOT NULL,
  `montant` bigint unsigned NOT NULL,
  `montant_regle` bigint unsigned NOT NULL DEFAULT '0',
  `montant_annule` bigint unsigned NOT NULL DEFAULT '0',
  `etat` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `echeances_obligation_id_index` (`obligation_id`),
  KEY `echeances_entite_id_etat_date_limite_index` (`entite_id`,`etat`,`date_limite`),
  CONSTRAINT `echeances_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `echeances_obligation_id_foreign` FOREIGN KEY (`obligation_id`) REFERENCES `obligations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `echeances_regle_max` CHECK (((`montant_regle` + `montant_annule`) <= `montant`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `echeanciers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `echeanciers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `obligation_id` bigint unsigned NOT NULL,
  `lignes` json NOT NULL,
  `montant_total` bigint unsigned NOT NULL,
  `motif` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `demande_validation_id` bigint unsigned DEFAULT NULL,
  `cree_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `echeanciers_entite_id_foreign` (`entite_id`),
  KEY `echeanciers_demande_validation_id_foreign` (`demande_validation_id`),
  KEY `echeanciers_cree_par_foreign` (`cree_par`),
  KEY `echeanciers_obligation_id_statut_index` (`obligation_id`,`statut`),
  CONSTRAINT `echeanciers_cree_par_foreign` FOREIGN KEY (`cree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `echeanciers_demande_validation_id_foreign` FOREIGN KEY (`demande_validation_id`) REFERENCES `demandes_validation` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `echeanciers_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `echeanciers_obligation_id_foreign` FOREIGN KEY (`obligation_id`) REFERENCES `obligations` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_choix`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_choix` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `question_id` bigint unsigned NOT NULL,
  `ordre` tinyint unsigned NOT NULL,
  `libelle` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `correct` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `elearning_choix_question_id_ordre_index` (`question_id`,`ordre`),
  CONSTRAINT `elearning_choix_question_id_foreign` FOREIGN KEY (`question_id`) REFERENCES `elearning_questions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_correction_critere`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_correction_critere` (
  `correction_id` bigint unsigned NOT NULL,
  `critere_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`correction_id`,`critere_id`),
  KEY `elearning_correction_critere_critere_id_foreign` (`critere_id`),
  CONSTRAINT `elearning_correction_critere_correction_id_foreign` FOREIGN KEY (`correction_id`) REFERENCES `elearning_corrections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `elearning_correction_critere_critere_id_foreign` FOREIGN KEY (`critere_id`) REFERENCES `elearning_criteres` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_corrections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_corrections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tentative_id` bigint unsigned NOT NULL,
  `question_id` bigint unsigned NOT NULL,
  `texte` text COLLATE utf8mb4_unicode_ci,
  `points` decimal(5,2) DEFAULT NULL,
  `commentaire` text COLLATE utf8mb4_unicode_ci,
  `corrige_par` bigint unsigned DEFAULT NULL,
  `corrige_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `elearning_corrections_tentative_id_question_id_unique` (`tentative_id`,`question_id`),
  KEY `elearning_corrections_question_id_foreign` (`question_id`),
  KEY `elearning_corrections_corrige_par_foreign` (`corrige_par`),
  CONSTRAINT `elearning_corrections_corrige_par_foreign` FOREIGN KEY (`corrige_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_corrections_question_id_foreign` FOREIGN KEY (`question_id`) REFERENCES `elearning_questions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_corrections_tentative_id_foreign` FOREIGN KEY (`tentative_id`) REFERENCES `elearning_tentatives` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_cours`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_cours` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `niveau_id` bigint unsigned NOT NULL,
  `chapitre_id` bigint unsigned DEFAULT NULL,
  `titre` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contenu` text COLLATE utf8mb4_unicode_ci,
  `fichier_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fichier_nom` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fichier_taille` bigint unsigned DEFAULT NULL,
  `fichier_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lien` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `publie_le` datetime DEFAULT NULL,
  `retire_le` datetime DEFAULT NULL,
  `retire_par` bigint unsigned DEFAULT NULL,
  `personnel_id` bigint unsigned DEFAULT NULL,
  `cree_par` bigint unsigned NOT NULL,
  `modifie_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `elearning_cours_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `elearning_cours_matiere_id_foreign` (`matiere_id`),
  KEY `elearning_cours_niveau_id_foreign` (`niveau_id`),
  KEY `elearning_cours_chapitre_id_foreign` (`chapitre_id`),
  KEY `elearning_cours_retire_par_foreign` (`retire_par`),
  KEY `elearning_cours_personnel_id_foreign` (`personnel_id`),
  KEY `elearning_cours_cree_par_foreign` (`cree_par`),
  KEY `elearning_cours_modifie_par_foreign` (`modifie_par`),
  KEY `elearning_cours_entite_id_annee_scolaire_id_matiere_id_index` (`entite_id`,`annee_scolaire_id`,`matiere_id`),
  CONSTRAINT `elearning_cours_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_cours_chapitre_id_foreign` FOREIGN KEY (`chapitre_id`) REFERENCES `chapitres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_cours_cree_par_foreign` FOREIGN KEY (`cree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_cours_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_cours_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_cours_modifie_par_foreign` FOREIGN KEY (`modifie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_cours_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_cours_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_cours_retire_par_foreign` FOREIGN KEY (`retire_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_cours_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_cours_classe` (
  `cours_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`cours_id`,`classe_id`),
  KEY `elearning_cours_classe_classe_id_foreign` (`classe_id`),
  CONSTRAINT `elearning_cours_classe_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `elearning_cours_classe_cours_id_foreign` FOREIGN KEY (`cours_id`) REFERENCES `elearning_cours` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_criteres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_criteres` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `question_id` bigint unsigned NOT NULL,
  `ordre` tinyint unsigned NOT NULL,
  `libelle` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `points` decimal(5,2) NOT NULL,
  `mots` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `elearning_criteres_question_id_ordre_index` (`question_id`,`ordre`),
  CONSTRAINT `elearning_criteres_question_id_foreign` FOREIGN KEY (`question_id`) REFERENCES `elearning_questions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_exercice_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_exercice_classe` (
  `exercice_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`exercice_id`,`classe_id`),
  KEY `elearning_exercice_classe_classe_id_foreign` (`classe_id`),
  CONSTRAINT `elearning_exercice_classe_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `elearning_exercice_classe_exercice_id_foreign` FOREIGN KEY (`exercice_id`) REFERENCES `elearning_exercices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_exercice_cours`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_exercice_cours` (
  `exercice_id` bigint unsigned NOT NULL,
  `cours_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`exercice_id`,`cours_id`),
  KEY `elearning_exercice_cours_cours_id_foreign` (`cours_id`),
  CONSTRAINT `elearning_exercice_cours_cours_id_foreign` FOREIGN KEY (`cours_id`) REFERENCES `elearning_cours` (`id`) ON DELETE CASCADE,
  CONSTRAINT `elearning_exercice_cours_exercice_id_foreign` FOREIGN KEY (`exercice_id`) REFERENCES `elearning_exercices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_exercices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_exercices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `niveau_id` bigint unsigned NOT NULL,
  `cours_id` bigint unsigned DEFAULT NULL,
  `chapitre_id` bigint unsigned DEFAULT NULL,
  `nature` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'exercice',
  `titre` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `consigne` text COLLATE utf8mb4_unicode_ci,
  `essais` tinyint unsigned NOT NULL DEFAULT '1',
  `ouvre_le` datetime DEFAULT NULL,
  `duree` smallint unsigned DEFAULT NULL,
  `date_limite` datetime DEFAULT NULL,
  `resultats_publies_le` datetime DEFAULT NULL,
  `resultats_publies_par` bigint unsigned DEFAULT NULL,
  `publie_le` datetime DEFAULT NULL,
  `retire_le` datetime DEFAULT NULL,
  `retire_par` bigint unsigned DEFAULT NULL,
  `personnel_id` bigint unsigned DEFAULT NULL,
  `cree_par` bigint unsigned NOT NULL,
  `modifie_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `elearning_exercices_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `elearning_exercices_matiere_id_foreign` (`matiere_id`),
  KEY `elearning_exercices_niveau_id_foreign` (`niveau_id`),
  KEY `elearning_exercices_cours_id_foreign` (`cours_id`),
  KEY `elearning_exercices_retire_par_foreign` (`retire_par`),
  KEY `elearning_exercices_personnel_id_foreign` (`personnel_id`),
  KEY `elearning_exercices_cree_par_foreign` (`cree_par`),
  KEY `elearning_exercices_modifie_par_foreign` (`modifie_par`),
  KEY `elearning_exercices_entite_id_annee_scolaire_id_matiere_id_index` (`entite_id`,`annee_scolaire_id`,`matiere_id`),
  KEY `elearning_exercices_resultats_publies_par_foreign` (`resultats_publies_par`),
  KEY `elearning_exercices_chapitre_id_foreign` (`chapitre_id`),
  CONSTRAINT `elearning_exercices_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_chapitre_id_foreign` FOREIGN KEY (`chapitre_id`) REFERENCES `chapitres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_cours_id_foreign` FOREIGN KEY (`cours_id`) REFERENCES `elearning_cours` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_cree_par_foreign` FOREIGN KEY (`cree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_modifie_par_foreign` FOREIGN KEY (`modifie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_resultats_publies_par_foreign` FOREIGN KEY (`resultats_publies_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_exercices_retire_par_foreign` FOREIGN KEY (`retire_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_fichiers_rendus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_fichiers_rendus` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `correction_id` bigint unsigned NOT NULL,
  `ordre` smallint unsigned NOT NULL,
  `fichier_chemin` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fichier_nom` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fichier_taille` int unsigned NOT NULL,
  `fichier_type` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `elearning_fichiers_rendus_correction_id_ordre_index` (`correction_id`,`ordre`),
  CONSTRAINT `elearning_fichiers_rendus_correction_id_foreign` FOREIGN KEY (`correction_id`) REFERENCES `elearning_corrections` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_questions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exercice_id` bigint unsigned NOT NULL,
  `ordre` smallint unsigned NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'choix',
  `points` decimal(5,2) NOT NULL DEFAULT '1.00',
  `tolerance` decimal(12,4) DEFAULT NULL,
  `petits_mots_ignores` tinyint(1) NOT NULL DEFAULT '0',
  `faute_acceptee` tinyint(1) NOT NULL DEFAULT '0',
  `mots_cles` tinyint(1) NOT NULL DEFAULT '0',
  `enonce` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `explication` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `image_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `image_nom` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `image_taille` int unsigned DEFAULT NULL,
  `image_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `elearning_questions_exercice_id_ordre_index` (`exercice_id`,`ordre`),
  CONSTRAINT `elearning_questions_exercice_id_foreign` FOREIGN KEY (`exercice_id`) REFERENCES `elearning_exercices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_reponses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_reponses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tentative_id` bigint unsigned NOT NULL,
  `question_id` bigint unsigned NOT NULL,
  `choix_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `elearning_reponses_tentative_id_choix_id_unique` (`tentative_id`,`choix_id`),
  KEY `elearning_reponses_question_id_foreign` (`question_id`),
  KEY `elearning_reponses_choix_id_foreign` (`choix_id`),
  CONSTRAINT `elearning_reponses_choix_id_foreign` FOREIGN KEY (`choix_id`) REFERENCES `elearning_choix` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_reponses_question_id_foreign` FOREIGN KEY (`question_id`) REFERENCES `elearning_questions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_reponses_tentative_id_foreign` FOREIGN KEY (`tentative_id`) REFERENCES `elearning_tentatives` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_supports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_supports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cours_id` bigint unsigned NOT NULL,
  `ordre` smallint unsigned NOT NULL,
  `titre` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fichier_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fichier_nom` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fichier_taille` int unsigned DEFAULT NULL,
  `fichier_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lien` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `elearning_supports_cours_id_ordre_index` (`cours_id`,`ordre`),
  CONSTRAINT `elearning_supports_cours_id_foreign` FOREIGN KEY (`cours_id`) REFERENCES `elearning_cours` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `elearning_tentatives`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `elearning_tentatives` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `exercice_id` bigint unsigned NOT NULL,
  `eleve_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `numero` tinyint unsigned NOT NULL,
  `bonnes` smallint unsigned NOT NULL,
  `total` smallint unsigned NOT NULL,
  `points` decimal(7,2) DEFAULT NULL,
  `points_total` decimal(7,2) NOT NULL DEFAULT '0.00',
  `note` decimal(4,2) DEFAULT NULL,
  `corrigee_le` datetime DEFAULT NULL,
  `fait_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `elearning_tentatives_exercice_id_eleve_id_numero_unique` (`exercice_id`,`eleve_id`,`numero`),
  KEY `elearning_tentatives_entite_id_foreign` (`entite_id`),
  KEY `elearning_tentatives_inscription_id_foreign` (`inscription_id`),
  KEY `elearning_tentatives_fait_par_foreign` (`fait_par`),
  KEY `elearning_tentatives_eleve_id_exercice_id_index` (`eleve_id`,`exercice_id`),
  CONSTRAINT `elearning_tentatives_eleve_id_foreign` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_tentatives_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_tentatives_exercice_id_foreign` FOREIGN KEY (`exercice_id`) REFERENCES `elearning_exercices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_tentatives_fait_par_foreign` FOREIGN KEY (`fait_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `elearning_tentatives_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `eleve_tuteur`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `eleve_tuteur` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` bigint unsigned NOT NULL,
  `tuteur_id` bigint unsigned NOT NULL,
  `lien` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact_prioritaire` tinyint(1) NOT NULL DEFAULT '0',
  `prioritaire_unique` tinyint unsigned DEFAULT NULL,
  `responsable_financier` tinyint(1) NOT NULL DEFAULT '0',
  `recoit_emails` tinyint(1) NOT NULL DEFAULT '1',
  `acces_portail` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `eleve_tuteur_eleve_id_tuteur_id_unique` (`eleve_id`,`tuteur_id`),
  UNIQUE KEY `eleve_tuteur_eleve_id_prioritaire_unique_unique` (`eleve_id`,`prioritaire_unique`),
  KEY `eleve_tuteur_tuteur_id_foreign` (`tuteur_id`),
  CONSTRAINT `eleve_tuteur_eleve_id_foreign` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `eleve_tuteur_tuteur_id_foreign` FOREIGN KEY (`tuteur_id`) REFERENCES `tuteurs` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `eleves`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `eleves` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `matricule` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `matricule_national` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nom` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `prenoms` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sexe` char(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_naissance` date NOT NULL,
  `lieu_naissance` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nationalite` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `photo_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quartier` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `droit_image` tinyint(1) NOT NULL DEFAULT '0',
  `sante` text COLLATE utf8mb4_unicode_ci,
  `contact_urgence` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `anonymise_le` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `eleves_matricule_unique` (`matricule`),
  UNIQUE KEY `eleves_matricule_national_unique` (`matricule_national`),
  KEY `eleves_nom_prenoms_index` (`nom`,`prenoms`),
  KEY `eleves_date_naissance_index` (`date_naissance`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `emplois_du_temps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `emplois_du_temps` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `valide_du` date NOT NULL,
  `valide_au` date DEFAULT NULL,
  `alternance` tinyint(1) NOT NULL DEFAULT '0',
  `lundi_semaine_a` date DEFAULT NULL,
  `publie_le` datetime DEFAULT NULL,
  `publie_par` bigint unsigned DEFAULT NULL,
  `cree_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `emplois_du_temps_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `emplois_du_temps_publie_par_foreign` (`publie_par`),
  KEY `emplois_du_temps_cree_par_foreign` (`cree_par`),
  KEY `emplois_du_temps_entite_id_annee_scolaire_id_index` (`entite_id`,`annee_scolaire_id`),
  CONSTRAINT `emplois_du_temps_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `emplois_du_temps_cree_par_foreign` FOREIGN KEY (`cree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `emplois_du_temps_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `emplois_du_temps_publie_par_foreign` FOREIGN KEY (`publie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `encaissements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `encaissements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `session_caisse_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `numero_recu` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mode_paiement_id` bigint unsigned NOT NULL,
  `reference_externe` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `banque` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_valeur` date DEFAULT NULL,
  `montant` bigint unsigned NOT NULL,
  `paye_par` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `encaisse_le` datetime NOT NULL,
  `caissier_id` bigint unsigned NOT NULL,
  `cle_idempotence` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `annule_le` datetime DEFAULT NULL,
  `annule_par` bigint unsigned DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `demande_validation_id` bigint unsigned DEFAULT NULL,
  `premiere_impression_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `encaissements_numero_recu_unique` (`entite_id`,`numero_recu`),
  UNIQUE KEY `encaissements_cle_idempotence_unique` (`cle_idempotence`),
  UNIQUE KEY `encaissements_reference_unique` (`mode_paiement_id`,`reference_externe`),
  KEY `encaissements_caissier_id_foreign` (`caissier_id`),
  KEY `encaissements_annule_par_foreign` (`annule_par`),
  KEY `encaissements_demande_validation_id_foreign` (`demande_validation_id`),
  KEY `encaissements_entite_id_encaisse_le_index` (`entite_id`,`encaisse_le`),
  KEY `encaissements_inscription_id_index` (`inscription_id`),
  KEY `encaissements_session_caisse_id_index` (`session_caisse_id`),
  CONSTRAINT `encaissements_annule_par_foreign` FOREIGN KEY (`annule_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `encaissements_caissier_id_foreign` FOREIGN KEY (`caissier_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `encaissements_demande_validation_id_foreign` FOREIGN KEY (`demande_validation_id`) REFERENCES `demandes_validation` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `encaissements_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `encaissements_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `encaissements_mode_paiement_id_foreign` FOREIGN KEY (`mode_paiement_id`) REFERENCES `modes_paiement` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `encaissements_session_caisse_id_foreign` FOREIGN KEY (`session_caisse_id`) REFERENCES `sessions_caisse` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `encaissements_montant_positif` CHECK ((`montant` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `entite_personnel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `entite_personnel` (
  `personnel_id` bigint unsigned NOT NULL,
  `entite_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`personnel_id`,`entite_id`),
  KEY `entite_personnel_entite_id_foreign` (`entite_id`),
  CONSTRAINT `entite_personnel_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE CASCADE,
  CONSTRAINT `entite_personnel_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `entite_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `entite_user` (
  `user_id` bigint unsigned NOT NULL,
  `entite_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`user_id`,`entite_id`),
  KEY `entite_user_entite_id_foreign` (`entite_id`),
  CONSTRAINT `entite_user_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE CASCADE,
  CONSTRAINT `entite_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `entites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `entites` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nom` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sigle` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `adresse` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ville` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `telephone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `numero_autorisation` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `drena` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `iepp` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code_mena` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entete_lignes` json DEFAULT NULL,
  `logo_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cachet_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signataire_nom` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signataire_titre` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `siege_unique` tinyint unsigned DEFAULT NULL,
  `responsable_id` bigint unsigned DEFAULT NULL,
  `desactivee_le` timestamp NULL DEFAULT NULL,
  `desactivee_par` bigint unsigned DEFAULT NULL,
  `motif_desactivation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `reglement_interieur` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `entites_code_unique` (`code`),
  UNIQUE KEY `entites_siege_unique_unique` (`siege_unique`),
  KEY `entites_responsable_id_foreign` (`responsable_id`),
  KEY `entites_desactivee_par_foreign` (`desactivee_par`),
  CONSTRAINT `entites_desactivee_par_foreign` FOREIGN KEY (`desactivee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `entites_responsable_id_foreign` FOREIGN KEY (`responsable_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `evaluations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `evaluations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `periode_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `type_evaluation_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `titre` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_evaluation` date NOT NULL,
  `bareme` decimal(5,2) NOT NULL DEFAULT '20.00',
  `coefficient` decimal(4,2) NOT NULL DEFAULT '1.00',
  `etat` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `terminee_le` datetime DEFAULT NULL,
  `composition_ref` char(26) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creee_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `exercice_en_ligne_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `evaluations_exercice_en_ligne_id_classe_id_unique` (`exercice_en_ligne_id`,`classe_id`),
  KEY `evaluations_entite_id_foreign` (`entite_id`),
  KEY `evaluations_periode_id_foreign` (`periode_id`),
  KEY `evaluations_matiere_id_foreign` (`matiere_id`),
  KEY `evaluations_type_evaluation_id_foreign` (`type_evaluation_id`),
  KEY `evaluations_personnel_id_foreign` (`personnel_id`),
  KEY `evaluations_creee_par_foreign` (`creee_par`),
  KEY `evaluations_classe_id_matiere_id_periode_id_index` (`classe_id`,`matiere_id`,`periode_id`),
  KEY `evaluations_composition_ref_index` (`composition_ref`),
  CONSTRAINT `evaluations_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `evaluations_creee_par_foreign` FOREIGN KEY (`creee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `evaluations_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `evaluations_exercice_en_ligne_id_foreign` FOREIGN KEY (`exercice_en_ligne_id`) REFERENCES `elearning_exercices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `evaluations_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `evaluations_periode_id_foreign` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `evaluations_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `evaluations_type_evaluation_id_foreign` FOREIGN KEY (`type_evaluation_id`) REFERENCES `types_evaluation` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `evaluations_bareme_positif` CHECK (((`bareme` > 0) and (`coefficient` > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `evenements_securite`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `evenements_securite` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `identifiant_saisi` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cree_le` datetime(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `evenements_securite_type_cree_le_index` (`type`,`cree_le`),
  KEY `evenements_securite_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fichiers_annonce`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fichiers_annonce` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annonce_id` bigint unsigned NOT NULL,
  `chemin` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nom` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `taille` int unsigned NOT NULL,
  `type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ordre` tinyint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fichiers_annonce_entite_id_foreign` (`entite_id`),
  KEY `fichiers_annonce_annonce_id_ordre_index` (`annonce_id`,`ordre`),
  CONSTRAINT `fichiers_annonce_annonce_id_foreign` FOREIGN KEY (`annonce_id`) REFERENCES `annonces` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fichiers_annonce_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `forum_chartes_acceptees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forum_chartes_acceptees` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `version` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `acceptee_le` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forum_chartes_acceptees_entite_id_user_id_unique` (`entite_id`,`user_id`),
  KEY `forum_chartes_acceptees_user_id_foreign` (`user_id`),
  CONSTRAINT `forum_chartes_acceptees_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_chartes_acceptees_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `forum_groupes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forum_groupes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cle` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `classe_id` bigint unsigned DEFAULT NULL,
  `club_id` bigint unsigned DEFAULT NULL,
  `niveau_id` bigint unsigned DEFAULT NULL,
  `serie_id` bigint unsigned DEFAULT NULL,
  `matiere_id` bigint unsigned DEFAULT NULL,
  `annee_scolaire_id` bigint unsigned DEFAULT NULL,
  `nom` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ecriture_moderateurs` tinyint(1) NOT NULL DEFAULT '0',
  `lecture_seule_jusqu_au` datetime DEFAULT NULL,
  `lecture_seule_motif` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dernier_message_id` bigint unsigned DEFAULT NULL,
  `dernier_message_le` datetime DEFAULT NULL,
  `revision` int unsigned NOT NULL DEFAULT '0',
  `cree_par` bigint unsigned DEFAULT NULL,
  `archive_le` datetime DEFAULT NULL,
  `archive_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forum_groupes_entite_id_cle_unique` (`entite_id`,`cle`),
  KEY `forum_groupes_classe_id_foreign` (`classe_id`),
  KEY `forum_groupes_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `forum_groupes_cree_par_foreign` (`cree_par`),
  KEY `forum_groupes_archive_par_foreign` (`archive_par`),
  KEY `forum_groupes_entite_id_type_index` (`entite_id`,`type`),
  KEY `forum_groupes_club_id_foreign` (`club_id`),
  KEY `forum_groupes_niveau_id_foreign` (`niveau_id`),
  KEY `forum_groupes_serie_id_foreign` (`serie_id`),
  KEY `forum_groupes_matiere_id_foreign` (`matiere_id`),
  CONSTRAINT `forum_groupes_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_groupes_archive_par_foreign` FOREIGN KEY (`archive_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_groupes_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_groupes_club_id_foreign` FOREIGN KEY (`club_id`) REFERENCES `clubs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_groupes_cree_par_foreign` FOREIGN KEY (`cree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_groupes_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_groupes_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_groupes_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_groupes_serie_id_foreign` FOREIGN KEY (`serie_id`) REFERENCES `series` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `forum_membres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forum_membres` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `groupe_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `moderateur` tinyint(1) NOT NULL DEFAULT '0',
  `ajoute_par` bigint unsigned DEFAULT NULL,
  `retire_le` datetime DEFAULT NULL,
  `retire_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forum_membres_groupe_id_user_id_unique` (`groupe_id`,`user_id`),
  KEY `forum_membres_user_id_foreign` (`user_id`),
  KEY `forum_membres_ajoute_par_foreign` (`ajoute_par`),
  KEY `forum_membres_retire_par_foreign` (`retire_par`),
  CONSTRAINT `forum_membres_ajoute_par_foreign` FOREIGN KEY (`ajoute_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_membres_groupe_id_foreign` FOREIGN KEY (`groupe_id`) REFERENCES `forum_groupes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_membres_retire_par_foreign` FOREIGN KEY (`retire_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_membres_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `forum_mentions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forum_mentions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `message_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forum_mentions_message_id_user_id_unique` (`message_id`,`user_id`),
  KEY `forum_mentions_user_id_message_id_index` (`user_id`,`message_id`),
  CONSTRAINT `forum_mentions_message_id_foreign` FOREIGN KEY (`message_id`) REFERENCES `forum_messages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_mentions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `forum_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forum_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `groupe_id` bigint unsigned NOT NULL,
  `auteur_id` bigint unsigned NOT NULL,
  `texte` text COLLATE utf8mb4_unicode_ci,
  `reponse_a_id` bigint unsigned DEFAULT NULL,
  `question_id` bigint unsigned DEFAULT NULL,
  `masque_le` datetime DEFAULT NULL,
  `masque_par` bigint unsigned DEFAULT NULL,
  `masque_motif` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `forum_messages_auteur_id_foreign` (`auteur_id`),
  KEY `forum_messages_reponse_a_id_foreign` (`reponse_a_id`),
  KEY `forum_messages_masque_par_foreign` (`masque_par`),
  KEY `forum_messages_groupe_id_id_index` (`groupe_id`,`id`),
  KEY `forum_messages_question_id_id_index` (`question_id`,`id`),
  CONSTRAINT `forum_messages_auteur_id_foreign` FOREIGN KEY (`auteur_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_messages_groupe_id_foreign` FOREIGN KEY (`groupe_id`) REFERENCES `forum_groupes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_messages_masque_par_foreign` FOREIGN KEY (`masque_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_messages_question_id_foreign` FOREIGN KEY (`question_id`) REFERENCES `forum_messages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_messages_reponse_a_id_foreign` FOREIGN KEY (`reponse_a_id`) REFERENCES `forum_messages` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `forum_participations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forum_participations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `groupe_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `dernier_lu_id` bigint unsigned NOT NULL DEFAULT '0',
  `muet_jusqu_au` datetime DEFAULT NULL,
  `muet_motif` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `muet_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forum_participations_groupe_id_user_id_unique` (`groupe_id`,`user_id`),
  KEY `forum_participations_user_id_foreign` (`user_id`),
  KEY `forum_participations_muet_par_foreign` (`muet_par`),
  CONSTRAINT `forum_participations_groupe_id_foreign` FOREIGN KEY (`groupe_id`) REFERENCES `forum_groupes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_participations_muet_par_foreign` FOREIGN KEY (`muet_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_participations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `forum_pieces`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forum_pieces` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `message_id` bigint unsigned NOT NULL,
  `ordre` smallint unsigned NOT NULL,
  `fichier_chemin` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fichier_nom` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fichier_taille` int unsigned NOT NULL,
  `fichier_type` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `forum_pieces_message_id_ordre_index` (`message_id`,`ordre`),
  CONSTRAINT `forum_pieces_message_id_foreign` FOREIGN KEY (`message_id`) REFERENCES `forum_messages` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `forum_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forum_questions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `message_id` bigint unsigned NOT NULL,
  `groupe_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned DEFAULT NULL,
  `cours_id` bigint unsigned DEFAULT NULL,
  `exercice_id` bigint unsigned DEFAULT NULL,
  `resolue_le` datetime DEFAULT NULL,
  `resolue_par` bigint unsigned DEFAULT NULL,
  `bonne_reponse_id` bigint unsigned DEFAULT NULL,
  `bonne_reponse_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forum_questions_message_id_unique` (`message_id`),
  KEY `forum_questions_matiere_id_foreign` (`matiere_id`),
  KEY `forum_questions_cours_id_foreign` (`cours_id`),
  KEY `forum_questions_exercice_id_foreign` (`exercice_id`),
  KEY `forum_questions_resolue_par_foreign` (`resolue_par`),
  KEY `forum_questions_bonne_reponse_id_foreign` (`bonne_reponse_id`),
  KEY `forum_questions_bonne_reponse_par_foreign` (`bonne_reponse_par`),
  KEY `forum_questions_groupe_id_resolue_le_index` (`groupe_id`,`resolue_le`),
  KEY `forum_questions_groupe_id_matiere_id_index` (`groupe_id`,`matiere_id`),
  CONSTRAINT `forum_questions_bonne_reponse_id_foreign` FOREIGN KEY (`bonne_reponse_id`) REFERENCES `forum_messages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_questions_bonne_reponse_par_foreign` FOREIGN KEY (`bonne_reponse_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_questions_cours_id_foreign` FOREIGN KEY (`cours_id`) REFERENCES `elearning_cours` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_questions_exercice_id_foreign` FOREIGN KEY (`exercice_id`) REFERENCES `elearning_exercices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_questions_groupe_id_foreign` FOREIGN KEY (`groupe_id`) REFERENCES `forum_groupes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_questions_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_questions_message_id_foreign` FOREIGN KEY (`message_id`) REFERENCES `forum_messages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_questions_resolue_par_foreign` FOREIGN KEY (`resolue_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `forum_signalements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forum_signalements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `message_id` bigint unsigned NOT NULL,
  `signale_par` bigint unsigned NOT NULL,
  `motif` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `precision` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `traite_le` datetime DEFAULT NULL,
  `traite_par` bigint unsigned DEFAULT NULL,
  `decision` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forum_signalements_message_id_signale_par_unique` (`message_id`,`signale_par`),
  KEY `forum_signalements_signale_par_foreign` (`signale_par`),
  KEY `forum_signalements_traite_par_foreign` (`traite_par`),
  CONSTRAINT `forum_signalements_message_id_foreign` FOREIGN KEY (`message_id`) REFERENCES `forum_messages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_signalements_signale_par_foreign` FOREIGN KEY (`signale_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `forum_signalements_traite_par_foreign` FOREIGN KEY (`traite_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `generations_edt`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `generations_edt` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `auteur_id` bigint unsigned NOT NULL,
  `type` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `motif` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `motif_detail` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `classes` json NOT NULL,
  `classes_ecartees` json DEFAULT NULL,
  `emploi_base_id` bigint unsigned DEFAULT NULL,
  `emploi_produit_id` bigint unsigned DEFAULT NULL,
  `valide_du` date NOT NULL,
  `reglages` json NOT NULL,
  `graine` int unsigned NOT NULL,
  `empreinte_base` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `empreinte_donnees` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `statut` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `en_cours_unique` tinyint unsigned DEFAULT NULL,
  `tranche` int unsigned NOT NULL DEFAULT '0',
  `jeton` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `jeton_le` datetime DEFAULT NULL,
  `arret_demande` tinyint(1) NOT NULL DEFAULT '0',
  `probleme` longtext COLLATE utf8mb4_unicode_ci,
  `etat` longtext COLLATE utf8mb4_unicode_ci,
  `progression` tinyint unsigned NOT NULL DEFAULT '0',
  `secondes_calcul` int unsigned NOT NULL DEFAULT '0',
  `rapport` json DEFAULT NULL,
  `erreur` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `demarree_le` datetime DEFAULT NULL,
  `derniere_avancee_le` datetime DEFAULT NULL,
  `terminee_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `generations_edt_entite_id_en_cours_unique_unique` (`entite_id`,`en_cours_unique`),
  KEY `generations_edt_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `generations_edt_auteur_id_foreign` (`auteur_id`),
  KEY `generations_edt_emploi_base_id_foreign` (`emploi_base_id`),
  KEY `generations_edt_emploi_produit_id_foreign` (`emploi_produit_id`),
  KEY `generations_edt_entite_id_annee_scolaire_id_created_at_index` (`entite_id`,`annee_scolaire_id`,`created_at`),
  CONSTRAINT `generations_edt_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `generations_edt_auteur_id_foreign` FOREIGN KEY (`auteur_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `generations_edt_emploi_base_id_foreign` FOREIGN KEY (`emploi_base_id`) REFERENCES `emplois_du_temps` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `generations_edt_emploi_produit_id_foreign` FOREIGN KEY (`emploi_produit_id`) REFERENCES `emplois_du_temps` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `generations_edt_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grades`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grades` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `salaire_base` bigint unsigned DEFAULT NULL,
  `taux_horaire` bigint unsigned DEFAULT NULL,
  `taux_horaire_lycee` bigint unsigned DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `grades_entite_id_libelle_unique` (`entite_id`,`libelle`),
  CONSTRAINT `grades_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grilles_tarifaires`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grilles_tarifaires` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `type_frais_id` bigint unsigned NOT NULL,
  `niveau_id` bigint unsigned DEFAULT NULL,
  `serie_id` bigint unsigned DEFAULT NULL,
  `statut_affectation` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `regime` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `montant` bigint unsigned NOT NULL,
  `niveau_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`niveau_id`,0)) STORED,
  `serie_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`serie_id`,0)) STORED,
  `statut_cle` varchar(20) COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (ifnull(`statut_affectation`,_utf8mb4'*')) STORED,
  `regime_cle` varchar(30) COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (ifnull(`regime`,_utf8mb4'*')) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `grilles_tarifaires_unicite` (`entite_id`,`annee_scolaire_id`,`type_frais_id`,`niveau_cle`,`serie_cle`,`statut_cle`,`regime_cle`),
  KEY `grilles_tarifaires_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `grilles_tarifaires_type_frais_id_foreign` (`type_frais_id`),
  KEY `grilles_tarifaires_niveau_id_foreign` (`niveau_id`),
  KEY `grilles_tarifaires_serie_id_foreign` (`serie_id`),
  CONSTRAINT `grilles_tarifaires_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `grilles_tarifaires_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `grilles_tarifaires_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `grilles_tarifaires_serie_id_foreign` FOREIGN KEY (`serie_id`) REFERENCES `series` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `grilles_tarifaires_type_frais_id_foreign` FOREIGN KEY (`type_frais_id`) REFERENCES `types_frais` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `historique_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `historique_notes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `note_id` bigint unsigned DEFAULT NULL,
  `evaluation_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `ancien_etat` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ancienne_valeur` decimal(5,2) DEFAULT NULL,
  `nouvel_etat` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nouvelle_valeur` decimal(5,2) DEFAULT NULL,
  `source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `motif` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `auteur_id` bigint unsigned NOT NULL,
  `cree_le` datetime(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `historique_notes_auteur_id_foreign` (`auteur_id`),
  KEY `historique_notes_evaluation_id_inscription_id_index` (`evaluation_id`,`inscription_id`),
  KEY `historique_notes_entite_id_cree_le_index` (`entite_id`,`cree_le`),
  CONSTRAINT `historique_notes_auteur_id_foreign` FOREIGN KEY (`auteur_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `historique_notes_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `horaires_conseil`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `horaires_conseil` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `conseil_classe_id` bigint unsigned NOT NULL,
  `fin_prevue` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `horaires_conseil_conseil_classe_id_unique` (`conseil_classe_id`),
  KEY `horaires_conseil_entite_id_foreign` (`entite_id`),
  CONSTRAINT `horaires_conseil_conseil_classe_id_foreign` FOREIGN KEY (`conseil_classe_id`) REFERENCES `conseils_classe` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `horaires_conseil_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `indisponibilites_personnel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `indisponibilites_personnel` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `personnel_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `jour` tinyint unsigned NOT NULL,
  `heure_debut` time NOT NULL,
  `heure_fin` time NOT NULL,
  `niveau` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `motif` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `saisie_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `indisponibilites_personnel_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `indisponibilites_personnel_saisie_par_foreign` (`saisie_par`),
  KEY `indisponibilites_personnel_personnel_id_annee_scolaire_id_index` (`personnel_id`,`annee_scolaire_id`),
  CONSTRAINT `indisponibilites_personnel_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `indisponibilites_personnel_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `indisponibilites_personnel_saisie_par_foreign` FOREIGN KEY (`saisie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inscription_option`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inscription_option` (
  `inscription_id` bigint unsigned NOT NULL,
  `option_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`inscription_id`,`option_id`),
  KEY `inscription_option_option_id_foreign` (`option_id`),
  CONSTRAINT `inscription_option_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inscription_option_option_id_foreign` FOREIGN KEY (`option_id`) REFERENCES `options` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inscriptions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `eleve_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `numero` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `statut_affectation` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `regime` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `redoublant` tinyint(1) NOT NULL DEFAULT '0',
  `date_inscription` date NOT NULL,
  `ref_decision_affectation` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `etat` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_depart` date DEFAULT NULL,
  `type_depart` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `motif_depart` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `etablissement_accueil` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dossier_complet` tinyint(1) NOT NULL DEFAULT '0',
  `creee_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inscriptions_eleve_id_annee_scolaire_id_unique` (`eleve_id`,`annee_scolaire_id`),
  UNIQUE KEY `inscriptions_entite_id_numero_unique` (`entite_id`,`numero`),
  KEY `inscriptions_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `inscriptions_classe_id_foreign` (`classe_id`),
  KEY `inscriptions_creee_par_foreign` (`creee_par`),
  KEY `inscriptions_entite_id_annee_scolaire_id_classe_id_etat_index` (`entite_id`,`annee_scolaire_id`,`classe_id`,`etat`),
  CONSTRAINT `inscriptions_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inscriptions_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inscriptions_creee_par_foreign` FOREIGN KEY (`creee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inscriptions_eleve_id_foreign` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inscriptions_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventaire_lignes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventaire_lignes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `inventaire_id` bigint unsigned NOT NULL,
  `article_id` bigint unsigned NOT NULL,
  `theorique` int NOT NULL,
  `compte` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inventaire_lignes_inventaire_id_article_id_unique` (`inventaire_id`,`article_id`),
  KEY `inventaire_lignes_article_id_foreign` (`article_id`),
  CONSTRAINT `inventaire_lignes_article_id_foreign` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventaire_lignes_inventaire_id_foreign` FOREIGN KEY (`inventaire_id`) REFERENCES `inventaires` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventaires`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventaires` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `magasin_id` bigint unsigned NOT NULL,
  `date_inventaire` date NOT NULL,
  `statut` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `demande_validation_id` bigint unsigned DEFAULT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inventaires_entite_id_foreign` (`entite_id`),
  KEY `inventaires_demande_validation_id_foreign` (`demande_validation_id`),
  KEY `inventaires_saisi_par_foreign` (`saisi_par`),
  KEY `inventaires_magasin_id_statut_index` (`magasin_id`,`statut`),
  CONSTRAINT `inventaires_demande_validation_id_foreign` FOREIGN KEY (`demande_validation_id`) REFERENCES `demandes_validation` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventaires_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventaires_magasin_id_foreign` FOREIGN KEY (`magasin_id`) REFERENCES `magasins` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventaires_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jetons_activation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jetons_activation` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `empreinte` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nature` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'activation',
  `expire_le` datetime NOT NULL,
  `utilise_le` datetime DEFAULT NULL,
  `annule_le` datetime DEFAULT NULL,
  `emis_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `jetons_activation_empreinte_unique` (`empreinte`),
  KEY `jetons_activation_emis_par_foreign` (`emis_par`),
  KEY `jetons_activation_user_id_utilise_le_index` (`user_id`,`utilise_le`),
  CONSTRAINT `jetons_activation_emis_par_foreign` FOREIGN KEY (`emis_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `jetons_activation_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jeux_coups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jeux_coups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `defi_id` bigint unsigned NOT NULL,
  `numero` smallint unsigned NOT NULL,
  `joueur` tinyint unsigned NOT NULL,
  `coup` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `joue_le` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `jeux_coups_defi_id_numero_unique` (`defi_id`,`numero`),
  CONSTRAINT `jeux_coups_defi_id_foreign` FOREIGN KEY (`defi_id`) REFERENCES `jeux_defis` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jeux_defis`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jeux_defis` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `jeu` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `adversaire_inscription_id` bigint unsigned NOT NULL,
  `statut` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `trait` tinyint unsigned NOT NULL DEFAULT '0',
  `nombre_coups` smallint unsigned NOT NULL DEFAULT '0',
  `resultat` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fin_par` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `propose_le` datetime NOT NULL,
  `accepte_le` datetime DEFAULT NULL,
  `dernier_coup_le` datetime DEFAULT NULL,
  `termine_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `ouvert_unique` tinyint unsigned GENERATED ALWAYS AS (if((`statut` in (_utf8mb4'propose',_utf8mb4'en_cours')),1,NULL)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `jeux_defis_ouvert_unique` (`jeu`,`inscription_id`,`adversaire_inscription_id`,`ouvert_unique`),
  KEY `jeux_defis_inscription_id_statut_index` (`inscription_id`,`statut`),
  KEY `jeux_defis_adversaire_inscription_id_statut_index` (`adversaire_inscription_id`,`statut`),
  KEY `jeux_defis_entite_id_statut_index` (`entite_id`,`statut`),
  CONSTRAINT `jeux_defis_adversaire_inscription_id_foreign` FOREIGN KEY (`adversaire_inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `jeux_defis_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `jeux_defis_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jeux_parties`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jeux_parties` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `jeu` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `variante` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `score` int unsigned NOT NULL,
  `resultat` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `duree_secondes` int unsigned NOT NULL,
  `jouee_le` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `jeux_parties_inscription_id_jeu_variante_index` (`inscription_id`,`jeu`,`variante`),
  KEY `jeux_parties_entite_id_jouee_le_index` (`entite_id`,`jouee_le`),
  CONSTRAINT `jeux_parties_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `jeux_parties_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` smallint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `journal_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `journal_audit` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `entite_id` bigint unsigned DEFAULT NULL,
  `sujet_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sujet_id` bigint unsigned NOT NULL,
  `action` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `avant` json DEFAULT NULL,
  `apres` json DEFAULT NULL,
  `motif` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cree_le` datetime(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `journal_audit_sujet_type_sujet_id_index` (`sujet_type`,`sujet_id`),
  KEY `journal_audit_user_id_cree_le_index` (`user_id`,`cree_le`),
  KEY `journal_audit_entite_id_cree_le_index` (`entite_id`,`cree_le`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lignes_budget_coges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lignes_budget_coges` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `budget_coges_id` bigint unsigned NOT NULL,
  `sens` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `categorie` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `montant` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lignes_budget_coges_budget_coges_id_sens_categorie_unique` (`budget_coges_id`,`sens`,`categorie`),
  KEY `lignes_budget_coges_entite_id_foreign` (`entite_id`),
  CONSTRAINT `lignes_budget_coges_budget_coges_id_foreign` FOREIGN KEY (`budget_coges_id`) REFERENCES `budgets_coges` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `lignes_budget_coges_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `magasins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `magasins` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `nom` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `magasins_entite_id_nom_unique` (`entite_id`,`nom`),
  CONSTRAINT `magasins_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `matiere_personnel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `matiere_personnel` (
  `personnel_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`personnel_id`,`matiere_id`),
  KEY `matiere_personnel_matiere_id_foreign` (`matiere_id`),
  CONSTRAINT `matiere_personnel_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE CASCADE,
  CONSTRAINT `matiere_personnel_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `matieres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `matieres` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle_court` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `groupe_bulletin` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ordre_bulletin` smallint unsigned NOT NULL,
  `nature` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normale',
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `matieres_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `membres_coges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membres_coges` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `nom` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `prenoms` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `telephone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fonction` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tuteur_id` bigint unsigned DEFAULT NULL,
  `personnel_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `debut_mandat` date NOT NULL,
  `fin_mandat` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `membres_coges_tuteur_id_foreign` (`tuteur_id`),
  KEY `membres_coges_personnel_id_foreign` (`personnel_id`),
  KEY `membres_coges_user_id_foreign` (`user_id`),
  KEY `membres_coges_entite_id_fonction_index` (`entite_id`,`fonction`),
  CONSTRAINT `membres_coges_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_coges_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_coges_tuteur_id_foreign` FOREIGN KEY (`tuteur_id`) REFERENCES `tuteurs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_coges_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `membres_conseil_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membres_conseil_classe` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `conseil_classe_id` bigint unsigned NOT NULL,
  `qualite` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `personnel_id` bigint unsigned DEFAULT NULL,
  `inscription_id` bigint unsigned DEFAULT NULL,
  `tuteur_id` bigint unsigned DEFAULT NULL,
  `matiere_id` bigint unsigned DEFAULT NULL,
  `convoque_le` datetime DEFAULT NULL,
  `present` tinyint(1) DEFAULT NULL,
  `motif_absence` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `emarge_le` datetime DEFAULT NULL,
  `ajoute_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `membres_conseil_classe_entite_id_foreign` (`entite_id`),
  KEY `membres_conseil_classe_inscription_id_foreign` (`inscription_id`),
  KEY `membres_conseil_classe_tuteur_id_foreign` (`tuteur_id`),
  KEY `membres_conseil_classe_matiere_id_foreign` (`matiere_id`),
  KEY `membres_conseil_classe_ajoute_par_foreign` (`ajoute_par`),
  KEY `membres_conseil_classe_conseil_classe_id_qualite_index` (`conseil_classe_id`,`qualite`),
  KEY `membres_conseil_classe_personnel_id_index` (`personnel_id`),
  CONSTRAINT `membres_conseil_classe_ajoute_par_foreign` FOREIGN KEY (`ajoute_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_conseil_classe_conseil_classe_id_foreign` FOREIGN KEY (`conseil_classe_id`) REFERENCES `conseils_classe` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_conseil_classe_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_conseil_classe_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_conseil_classe_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_conseil_classe_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_conseil_classe_tuteur_id_foreign` FOREIGN KEY (`tuteur_id`) REFERENCES `tuteurs` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `membres_conseil_discipline`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membres_conseil_discipline` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `conseil_discipline_id` bigint unsigned NOT NULL,
  `ordre` smallint unsigned NOT NULL,
  `nom` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `qualite` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `convoque` tinyint(1) NOT NULL,
  `present` tinyint(1) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `membres_conseil_discipline_conseil_discipline_id_ordre_unique` (`conseil_discipline_id`,`ordre`),
  KEY `membres_conseil_discipline_entite_id_foreign` (`entite_id`),
  CONSTRAINT `membres_conseil_discipline_conseil_discipline_id_foreign` FOREIGN KEY (`conseil_discipline_id`) REFERENCES `conseils_discipline` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `membres_conseil_discipline_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `messages_sortants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `messages_sortants` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned DEFAULT NULL,
  `canal` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `destinataire` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sujet` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contenu` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret` text COLLATE utf8mb4_unicode_ci,
  `piece_jointe` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `piece_jointe_nom` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nb_sms` tinyint unsigned DEFAULT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tentatives` tinyint unsigned NOT NULL DEFAULT '0',
  `derniere_erreur` text COLLATE utf8mb4_unicode_ci,
  `ref_fournisseur` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `origine_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `origine_id` bigint unsigned DEFAULT NULL,
  `prepare_par` bigint unsigned DEFAULT NULL,
  `envoye_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `messages_sortants_entite_id_foreign` (`entite_id`),
  KEY `messages_sortants_statut_index` (`statut`),
  KEY `messages_sortants_origine_type_origine_id_index` (`origine_type`,`origine_id`),
  KEY `messages_sortants_created_at_index` (`created_at`),
  KEY `messages_sortants_prepare_par_foreign` (`prepare_par`),
  KEY `messages_sortants_destinataire_index` (`destinataire`),
  CONSTRAINT `messages_sortants_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `messages_sortants_prepare_par_foreign` FOREIGN KEY (`prepare_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mesures_conseil`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mesures_conseil` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `categorie` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `visible_parents` tinyint(1) NOT NULL DEFAULT '1',
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `ordre` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mesures_conseil_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mesures_eleves_conseil`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mesures_eleves_conseil` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `conseil_classe_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `mesure_conseil_id` bigint unsigned NOT NULL,
  `motif` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `observation` text COLLATE utf8mb4_unicode_ci,
  `recommandation` text COLLATE utf8mb4_unicode_ci,
  `visible_parents` tinyint(1) NOT NULL DEFAULT '1',
  `saisi_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mesures_eleves_conseil_unique` (`conseil_classe_id`,`inscription_id`,`mesure_conseil_id`),
  KEY `mesures_eleves_conseil_entite_id_foreign` (`entite_id`),
  KEY `mesures_eleves_conseil_inscription_id_foreign` (`inscription_id`),
  KEY `mesures_eleves_conseil_mesure_conseil_id_foreign` (`mesure_conseil_id`),
  KEY `mesures_eleves_conseil_saisi_par_foreign` (`saisi_par`),
  CONSTRAINT `mesures_eleves_conseil_conseil_classe_id_foreign` FOREIGN KEY (`conseil_classe_id`) REFERENCES `conseils_classe` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mesures_eleves_conseil_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mesures_eleves_conseil_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mesures_eleves_conseil_mesure_conseil_id_foreign` FOREIGN KEY (`mesure_conseil_id`) REFERENCES `mesures_conseil` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mesures_eleves_conseil_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `model_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `model_has_permissions` (
  `permission_id` bigint unsigned NOT NULL,
  `model_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint unsigned NOT NULL,
  `entite_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`entite_id`,`permission_id`,`model_id`,`model_type`),
  KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`),
  KEY `model_has_permissions_permission_id_foreign` (`permission_id`),
  KEY `model_has_permissions_team_foreign_key_index` (`entite_id`),
  CONSTRAINT `model_has_permissions_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `model_has_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `model_has_roles` (
  `role_id` bigint unsigned NOT NULL,
  `model_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint unsigned NOT NULL,
  `entite_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`entite_id`,`role_id`,`model_id`,`model_type`),
  KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`),
  KEY `model_has_roles_role_id_foreign` (`role_id`),
  KEY `model_has_roles_team_foreign_key_index` (`entite_id`),
  CONSTRAINT `model_has_roles_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `modeles_message`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `modeles_message` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned DEFAULT NULL,
  `cle` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `canal` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contenu` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `entite_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`entite_id`,0)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `modeles_message_entite_cle_cle_canal_unique` (`entite_cle`,`cle`,`canal`),
  KEY `modeles_message_entite_id_foreign` (`entite_id`),
  CONSTRAINT `modeles_message_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `modes_paiement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `modes_paiement` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `est_especes` tinyint(1) NOT NULL,
  `reference_obligatoire` tinyint(1) NOT NULL,
  `banque_obligatoire` tinyint(1) NOT NULL DEFAULT '0',
  `ordre` tinyint unsigned NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `modes_paiement_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `motifs_absence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `motifs_absence` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `motifs_absence_libelle_unique` (`libelle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `motifs_disciplinaires`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `motifs_disciplinaires` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `motifs_disciplinaires_libelle_unique` (`libelle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mots_parents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mots_parents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `objet` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contenu` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `auteur_id` bigint unsigned NOT NULL,
  `message_sortant_id` bigint unsigned DEFAULT NULL,
  `lu_le` datetime DEFAULT NULL,
  `lu_par` bigint unsigned DEFAULT NULL,
  `signale_non_lu_le` datetime DEFAULT NULL,
  `cree_le` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `mots_parents_auteur_id_foreign` (`auteur_id`),
  KEY `mots_parents_message_sortant_id_foreign` (`message_sortant_id`),
  KEY `mots_parents_lu_par_foreign` (`lu_par`),
  KEY `mots_parents_inscription_id_cree_le_index` (`inscription_id`,`cree_le`),
  KEY `mots_parents_entite_id_signale_non_lu_le_index` (`entite_id`,`signale_non_lu_le`),
  CONSTRAINT `mots_parents_auteur_id_foreign` FOREIGN KEY (`auteur_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mots_parents_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mots_parents_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mots_parents_lu_par_foreign` FOREIGN KEY (`lu_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mots_parents_message_sortant_id_foreign` FOREIGN KEY (`message_sortant_id`) REFERENCES `messages_sortants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mouvements_caisse`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mouvements_caisse` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_caisse_id` bigint unsigned NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mode_paiement_id` bigint unsigned NOT NULL,
  `montant` bigint NOT NULL,
  `encaissement_id` bigint unsigned DEFAULT NULL,
  `depense_id` bigint unsigned DEFAULT NULL,
  `survenu_le` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `recette_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mouvements_caisse_mode_paiement_id_foreign` (`mode_paiement_id`),
  KEY `mouvements_caisse_encaissement_id_foreign` (`encaissement_id`),
  KEY `mouvements_caisse_depense_id_foreign` (`depense_id`),
  KEY `mouvements_caisse_session_caisse_id_mode_paiement_id_index` (`session_caisse_id`,`mode_paiement_id`),
  KEY `mouvements_caisse_recette_id_foreign` (`recette_id`),
  CONSTRAINT `mouvements_caisse_depense_id_foreign` FOREIGN KEY (`depense_id`) REFERENCES `depenses` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_caisse_encaissement_id_foreign` FOREIGN KEY (`encaissement_id`) REFERENCES `encaissements` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_caisse_mode_paiement_id_foreign` FOREIGN KEY (`mode_paiement_id`) REFERENCES `modes_paiement` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_caisse_recette_id_foreign` FOREIGN KEY (`recette_id`) REFERENCES `recettes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_caisse_session_caisse_id_foreign` FOREIGN KEY (`session_caisse_id`) REFERENCES `sessions_caisse` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mouvements_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mouvements_classe` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `inscription_id` bigint unsigned NOT NULL,
  `classe_origine_id` bigint unsigned NOT NULL,
  `classe_destination_id` bigint unsigned NOT NULL,
  `date_effet` date NOT NULL,
  `motif` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'classe',
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'effectue',
  `demande_validation_id` bigint unsigned DEFAULT NULL,
  `cree_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mouvements_classe_classe_origine_id_foreign` (`classe_origine_id`),
  KEY `mouvements_classe_classe_destination_id_foreign` (`classe_destination_id`),
  KEY `mouvements_classe_cree_par_foreign` (`cree_par`),
  KEY `mouvements_classe_inscription_id_date_effet_index` (`inscription_id`,`date_effet`),
  KEY `mouvements_classe_demande_validation_id_foreign` (`demande_validation_id`),
  CONSTRAINT `mouvements_classe_classe_destination_id_foreign` FOREIGN KEY (`classe_destination_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_classe_classe_origine_id_foreign` FOREIGN KEY (`classe_origine_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_classe_cree_par_foreign` FOREIGN KEY (`cree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_classe_demande_validation_id_foreign` FOREIGN KEY (`demande_validation_id`) REFERENCES `demandes_validation` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_classe_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mouvements_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mouvements_stock` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `magasin_id` bigint unsigned NOT NULL,
  `article_id` bigint unsigned NOT NULL,
  `quantite` int NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fournisseur` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prix_unitaire` bigint unsigned DEFAULT NULL,
  `piece_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `inscription_id` bigint unsigned DEFAULT NULL,
  `obligation_id` bigint unsigned DEFAULT NULL,
  `pret_ligne_id` bigint unsigned DEFAULT NULL,
  `inventaire_id` bigint unsigned DEFAULT NULL,
  `annule_mouvement_id` bigint unsigned DEFAULT NULL,
  `motif` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_mouvement` datetime NOT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mouvements_stock_entite_id_foreign` (`entite_id`),
  KEY `mouvements_stock_magasin_id_foreign` (`magasin_id`),
  KEY `mouvements_stock_inventaire_id_foreign` (`inventaire_id`),
  KEY `mouvements_stock_annule_mouvement_id_foreign` (`annule_mouvement_id`),
  KEY `mouvements_stock_saisi_par_foreign` (`saisi_par`),
  KEY `mouvements_stock_article_id_magasin_id_index` (`article_id`,`magasin_id`),
  KEY `mouvements_stock_inscription_id_index` (`inscription_id`),
  KEY `mouvements_stock_obligation_id_index` (`obligation_id`),
  KEY `mouvements_stock_pret_ligne_id_foreign` (`pret_ligne_id`),
  CONSTRAINT `mouvements_stock_annule_mouvement_id_foreign` FOREIGN KEY (`annule_mouvement_id`) REFERENCES `mouvements_stock` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_stock_article_id_foreign` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_stock_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_stock_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_stock_inventaire_id_foreign` FOREIGN KEY (`inventaire_id`) REFERENCES `inventaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_stock_magasin_id_foreign` FOREIGN KEY (`magasin_id`) REFERENCES `magasins` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_stock_obligation_id_foreign` FOREIGN KEY (`obligation_id`) REFERENCES `obligations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_stock_pret_ligne_id_foreign` FOREIGN KEY (`pret_ligne_id`) REFERENCES `pret_lignes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mouvements_stock_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `moyennes_bulletin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `moyennes_bulletin` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `bulletin_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `facultative` tinyint(1) NOT NULL DEFAULT '0',
  `etat` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `coefficient` decimal(4,2) DEFAULT NULL,
  `moyenne` decimal(5,2) DEFAULT NULL,
  `rang` smallint unsigned DEFAULT NULL,
  `ex_aequo` tinyint(1) NOT NULL DEFAULT '0',
  `enseignant` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `personnel_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `moyennes_bulletin_bulletin_id_matiere_id_unique` (`bulletin_id`,`matiere_id`),
  KEY `moyennes_bulletin_matiere_id_foreign` (`matiere_id`),
  KEY `moyennes_bulletin_personnel_id_foreign` (`personnel_id`),
  KEY `moyennes_bulletin_entite_id_matiere_id_index` (`entite_id`,`matiere_id`),
  CONSTRAINT `moyennes_bulletin_bulletin_id_foreign` FOREIGN KEY (`bulletin_id`) REFERENCES `bulletins` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `moyennes_bulletin_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `moyennes_bulletin_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `moyennes_bulletin_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `moyennes_reportees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `moyennes_reportees` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `inscription_id` bigint unsigned NOT NULL,
  `periode_id` bigint unsigned NOT NULL,
  `moyenne` decimal(5,2) NOT NULL,
  `etablissement` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `moyennes_reportees_inscription_id_periode_id_unique` (`inscription_id`,`periode_id`),
  KEY `moyennes_reportees_periode_id_foreign` (`periode_id`),
  KEY `moyennes_reportees_saisi_par_foreign` (`saisi_par`),
  CONSTRAINT `moyennes_reportees_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `moyennes_reportees_periode_id_foreign` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `moyennes_reportees_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `niveau_serie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `niveau_serie` (
  `niveau_id` bigint unsigned NOT NULL,
  `serie_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`niveau_id`,`serie_id`),
  KEY `niveau_serie_serie_id_foreign` (`serie_id`),
  CONSTRAINT `niveau_serie_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE CASCADE,
  CONSTRAINT `niveau_serie_serie_id_foreign` FOREIGN KEY (`serie_id`) REFERENCES `series` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `niveaux`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `niveaux` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cycle_id` bigint unsigned NOT NULL,
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ordre` tinyint unsigned NOT NULL,
  `est_niveau_examen` tinyint(1) NOT NULL DEFAULT '0',
  `avec_serie` tinyint(1) NOT NULL DEFAULT '0',
  `niveau_suivant_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `niveaux_code_unique` (`code`),
  UNIQUE KEY `niveaux_ordre_unique` (`ordre`),
  KEY `niveaux_cycle_id_foreign` (`cycle_id`),
  KEY `niveaux_niveau_suivant_id_foreign` (`niveau_suivant_id`),
  CONSTRAINT `niveaux_cycle_id_foreign` FOREIGN KEY (`cycle_id`) REFERENCES `cycles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `niveaux_niveau_suivant_id_foreign` FOREIGN KEY (`niveau_suivant_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `evaluation_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `valeur` decimal(5,2) DEFAULT NULL,
  `etat` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `saisie_par` bigint unsigned NOT NULL,
  `saisie_le` datetime NOT NULL,
  `modifiee_apres_fin` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notes_evaluation_id_inscription_id_unique` (`evaluation_id`,`inscription_id`),
  KEY `notes_saisie_par_foreign` (`saisie_par`),
  KEY `notes_inscription_id_index` (`inscription_id`),
  CONSTRAINT `notes_evaluation_id_foreign` FOREIGN KEY (`evaluation_id`) REFERENCES `evaluations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `notes_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `notes_saisie_par_foreign` FOREIGN KEY (`saisie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `notes_valeur_etat` CHECK (((`etat` = _utf8mb4'notee') = (`valeur` is not null))),
  CONSTRAINT `notes_valeur_positive` CHECK (((`valeur` is null) or (`valeur` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notifiable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notifiable_id` bigint unsigned NOT NULL,
  `data` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `obligations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `obligations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `type_frais_id` bigint unsigned NOT NULL,
  `libelle` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `montant_brut` bigint unsigned NOT NULL,
  `montant_remise` bigint unsigned NOT NULL DEFAULT '0',
  `origine` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `etat` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `annulee_le` datetime DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creee_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `obligations_entite_id_foreign` (`entite_id`),
  KEY `obligations_type_frais_id_foreign` (`type_frais_id`),
  KEY `obligations_creee_par_foreign` (`creee_par`),
  KEY `obligations_inscription_id_index` (`inscription_id`),
  CONSTRAINT `obligations_creee_par_foreign` FOREIGN KEY (`creee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `obligations_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `obligations_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `obligations_type_frais_id_foreign` FOREIGN KEY (`type_frais_id`) REFERENCES `types_frais` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `obligations_remise_max` CHECK ((`montant_remise` <= `montant_brut`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `observations_cahier`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `observations_cahier` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `periode_id` bigint unsigned NOT NULL,
  `nature` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `observateur` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fonction` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_observation` date NOT NULL,
  `texte` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `observations_cahier_entite_id_foreign` (`entite_id`),
  KEY `observations_cahier_matiere_id_foreign` (`matiere_id`),
  KEY `observations_cahier_periode_id_foreign` (`periode_id`),
  KEY `observations_cahier_saisi_par_foreign` (`saisi_par`),
  KEY `observations_cahier_personnel_id_matiere_id_periode_id_index` (`personnel_id`,`matiere_id`,`periode_id`),
  CONSTRAINT `observations_cahier_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `observations_cahier_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `observations_cahier_periode_id_foreign` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `observations_cahier_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `observations_cahier_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `operations_coges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `operations_coges` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `sens` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `categorie` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `montant` bigint unsigned NOT NULL,
  `numero` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `piece_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_operation` date NOT NULL,
  `origine_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `origine_id` bigint unsigned DEFAULT NULL,
  `statut` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `annule_le` datetime DEFAULT NULL,
  `annule_par` bigint unsigned DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `saisie_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `operations_coges_entite_id_numero_unique` (`entite_id`,`numero`),
  KEY `operations_coges_annule_par_foreign` (`annule_par`),
  KEY `operations_coges_saisie_par_foreign` (`saisie_par`),
  KEY `operations_coges_annee_scolaire_id_sens_index` (`annee_scolaire_id`,`sens`),
  CONSTRAINT `operations_coges_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `operations_coges_annule_par_foreign` FOREIGN KEY (`annule_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `operations_coges_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `operations_coges_saisie_par_foreign` FOREIGN KEY (`saisie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `options` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `groupe_exclusif` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `options_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `parametres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `parametres` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned DEFAULT NULL,
  `cle` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `valeur` json NOT NULL,
  `entite_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`entite_id`,0)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `parametres_entite_cle_cle_unique` (`entite_cle`,`cle`),
  KEY `parametres_entite_id_foreign` (`entite_id`),
  CONSTRAINT `parametres_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `parcours_anterieurs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `parcours_anterieurs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` bigint unsigned NOT NULL,
  `annee_libelle` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `etablissement` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `classe_libelle` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `serie_libelle` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `moyenne_annuelle` decimal(5,2) DEFAULT NULL,
  `rang` smallint unsigned DEFAULT NULL,
  `decision` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `examen` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `resultat_examen` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `parcours_anterieurs_eleve_id_annee_libelle_unique` (`eleve_id`,`annee_libelle`),
  KEY `parcours_anterieurs_saisi_par_foreign` (`saisi_par`),
  CONSTRAINT `parcours_anterieurs_eleve_id_foreign` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `parcours_anterieurs_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `passages_infirmerie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `passages_infirmerie` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `arrive_le` datetime NOT NULL,
  `motif` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `soins` text COLLATE utf8mb4_unicode_ci,
  `suite` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_prevenu_le` datetime DEFAULT NULL,
  `parent_prevenu_par` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `passages_infirmerie_saisi_par_foreign` (`saisi_par`),
  KEY `passages_infirmerie_entite_id_arrive_le_index` (`entite_id`,`arrive_le`),
  KEY `passages_infirmerie_inscription_id_index` (`inscription_id`),
  CONSTRAINT `passages_infirmerie_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `passages_infirmerie_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `passages_infirmerie_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `periodes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `periodes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ordre` tinyint unsigned NOT NULL,
  `libelle` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date NOT NULL,
  `poids` decimal(5,2) NOT NULL DEFAULT '1.00',
  `verrouillee_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `periodes_entite_id_annee_scolaire_id_ordre_unique` (`entite_id`,`annee_scolaire_id`,`ordre`),
  KEY `periodes_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  CONSTRAINT `periodes_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `periodes_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnels` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `matricule` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `civilite` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nom` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `prenoms` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sexe` char(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `telephone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fonction` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `statut_contrat` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_entree` date DEFAULT NULL,
  `charge_statutaire` decimal(4,1) DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personnels_matricule_unique` (`matricule`),
  KEY `personnels_nom_prenoms_index` (`nom`,`prenoms`),
  KEY `personnels_telephone_index` (`telephone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pieces_fournies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pieces_fournies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `inscription_id` bigint unsigned NOT NULL,
  `piece_requise_id` bigint unsigned NOT NULL,
  `recue_le` date NOT NULL,
  `fichier_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recue_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pieces_fournies_inscription_id_piece_requise_id_unique` (`inscription_id`,`piece_requise_id`),
  KEY `pieces_fournies_piece_requise_id_foreign` (`piece_requise_id`),
  KEY `pieces_fournies_recue_par_foreign` (`recue_par`),
  CONSTRAINT `pieces_fournies_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pieces_fournies_piece_requise_id_foreign` FOREIGN KEY (`piece_requise_id`) REFERENCES `pieces_requises` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pieces_fournies_recue_par_foreign` FOREIGN KEY (`recue_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pieces_personnel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pieces_personnel` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `personnel_id` bigint unsigned NOT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `intitule` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `delivree_le` date DEFAULT NULL,
  `expire_le` date DEFAULT NULL,
  `chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ajoutee_par` bigint unsigned NOT NULL,
  `retiree_le` datetime DEFAULT NULL,
  `retiree_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pieces_personnel_ajoutee_par_foreign` (`ajoutee_par`),
  KEY `pieces_personnel_retiree_par_foreign` (`retiree_par`),
  KEY `pieces_personnel_personnel_id_type_index` (`personnel_id`,`type`),
  CONSTRAINT `pieces_personnel_ajoutee_par_foreign` FOREIGN KEY (`ajoutee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pieces_personnel_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pieces_personnel_retiree_par_foreign` FOREIGN KEY (`retiree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pieces_requises`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pieces_requises` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `libelle` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cycle_id` bigint unsigned DEFAULT NULL,
  `niveau_id` bigint unsigned DEFAULT NULL,
  `type_inscription` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `statut_affectation` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pieces_requises_cycle_id_foreign` (`cycle_id`),
  KEY `pieces_requises_niveau_id_foreign` (`niveau_id`),
  CONSTRAINT `pieces_requises_cycle_id_foreign` FOREIGN KEY (`cycle_id`) REFERENCES `cycles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pieces_requises_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `plans_paiement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `plans_paiement` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `type_frais_id` bigint unsigned NOT NULL,
  `niveau_id` bigint unsigned DEFAULT NULL,
  `niveau_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`niveau_id`,0)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `plans_paiement_unicite` (`entite_id`,`annee_scolaire_id`,`type_frais_id`,`niveau_cle`),
  KEY `plans_paiement_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `plans_paiement_type_frais_id_foreign` (`type_frais_id`),
  KEY `plans_paiement_niveau_id_foreign` (`niveau_id`),
  CONSTRAINT `plans_paiement_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `plans_paiement_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `plans_paiement_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `plans_paiement_type_frais_id_foreign` FOREIGN KEY (`type_frais_id`) REFERENCES `types_frais` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `preinscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `preinscriptions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `niveau_id` bigint unsigned NOT NULL,
  `nom` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `prenoms` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sexe` char(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_naissance` date NOT NULL,
  `lieu_naissance` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `matricule_national` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `etablissement_origine` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `responsable_nom` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `responsable_prenoms` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `responsable_telephone` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `responsable_email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `responsable_lien` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'en_attente',
  `inscription_id` bigint unsigned DEFAULT NULL,
  `traitee_par` bigint unsigned DEFAULT NULL,
  `traitee_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `preinscriptions_niveau_id_foreign` (`niveau_id`),
  KEY `preinscriptions_inscription_id_foreign` (`inscription_id`),
  KEY `preinscriptions_traitee_par_foreign` (`traitee_par`),
  KEY `preinscriptions_entite_id_statut_index` (`entite_id`,`statut`),
  CONSTRAINT `preinscriptions_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `preinscriptions_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `preinscriptions_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `preinscriptions_traitee_par_foreign` FOREIGN KEY (`traitee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pret_lignes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pret_lignes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pret_id` bigint unsigned NOT NULL,
  `article_id` bigint unsigned NOT NULL,
  `quantite` int unsigned NOT NULL,
  `rendu_bon` int unsigned NOT NULL DEFAULT '0',
  `rendu_abime` int unsigned NOT NULL DEFAULT '0',
  `perdu` int unsigned NOT NULL DEFAULT '0',
  `rendu_le` datetime DEFAULT NULL,
  `recu_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pret_lignes_pret_id_article_id_unique` (`pret_id`,`article_id`),
  KEY `pret_lignes_article_id_foreign` (`article_id`),
  KEY `pret_lignes_recu_par_foreign` (`recu_par`),
  CONSTRAINT `pret_lignes_article_id_foreign` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pret_lignes_pret_id_foreign` FOREIGN KEY (`pret_id`) REFERENCES `prets` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pret_lignes_recu_par_foreign` FOREIGN KEY (`recu_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `prets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `prets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `magasin_id` bigint unsigned NOT NULL,
  `emprunteur_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `personnel_id` bigint unsigned DEFAULT NULL,
  `inscription_id` bigint unsigned DEFAULT NULL,
  `enseignant_responsable_id` bigint unsigned NOT NULL,
  `sorti_le` datetime NOT NULL,
  `retour_prevu_le` datetime NOT NULL,
  `statut` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cloture_le` datetime DEFAULT NULL,
  `observation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `prets_magasin_id_foreign` (`magasin_id`),
  KEY `prets_personnel_id_foreign` (`personnel_id`),
  KEY `prets_inscription_id_foreign` (`inscription_id`),
  KEY `prets_enseignant_responsable_id_foreign` (`enseignant_responsable_id`),
  KEY `prets_saisi_par_foreign` (`saisi_par`),
  KEY `prets_entite_id_statut_retour_prevu_le_index` (`entite_id`,`statut`,`retour_prevu_le`),
  CONSTRAINT `prets_enseignant_responsable_id_foreign` FOREIGN KEY (`enseignant_responsable_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `prets_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `prets_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `prets_magasin_id_foreign` FOREIGN KEY (`magasin_id`) REFERENCES `magasins` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `prets_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `prets_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `programmes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `programmes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `niveau_id` bigint unsigned NOT NULL,
  `serie_id` bigint unsigned DEFAULT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `option_id` bigint unsigned DEFAULT NULL,
  `coefficient` decimal(4,2) NOT NULL,
  `volume_horaire` decimal(4,1) DEFAULT NULL,
  `volume_source` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `volume_statut` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'a_valider',
  `volume_valide_le` datetime DEFAULT NULL,
  `volume_valide_par` bigint unsigned DEFAULT NULL,
  `decoupage` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `heures_max_jour` tinyint unsigned DEFAULT NULL,
  `type_salle` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `moment_prefere` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `est_facultative` tinyint(1) NOT NULL DEFAULT '0',
  `serie_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`serie_id`,0)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `programmes_unicite` (`entite_id`,`annee_scolaire_id`,`niveau_id`,`serie_cle`,`matiere_id`),
  KEY `programmes_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `programmes_niveau_id_foreign` (`niveau_id`),
  KEY `programmes_serie_id_foreign` (`serie_id`),
  KEY `programmes_matiere_id_foreign` (`matiere_id`),
  KEY `programmes_option_id_foreign` (`option_id`),
  KEY `programmes_volume_valide_par_foreign` (`volume_valide_par`),
  CONSTRAINT `programmes_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `programmes_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `programmes_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `programmes_niveau_id_foreign` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `programmes_option_id_foreign` FOREIGN KEY (`option_id`) REFERENCES `options` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `programmes_serie_id_foreign` FOREIGN KEY (`serie_id`) REFERENCES `series` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `programmes_volume_valide_par_foreign` FOREIGN KEY (`volume_valide_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rapports_cloture`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rapports_cloture` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `version` smallint unsigned NOT NULL,
  `controles` json NOT NULL,
  `donnees` json NOT NULL,
  `pdf_chemin` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `empreinte_sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `motif` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cloture_par` bigint unsigned NOT NULL,
  `cree_le` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `rapports_cloture_entite_id_annee_scolaire_id_version_unique` (`entite_id`,`annee_scolaire_id`,`version`),
  KEY `rapports_cloture_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `rapports_cloture_cloture_par_foreign` (`cloture_par`),
  CONSTRAINT `rapports_cloture_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `rapports_cloture_cloture_par_foreign` FOREIGN KEY (`cloture_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `rapports_cloture_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rattrapages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rattrapages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `absence_personnel_id` bigint unsigned DEFAULT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `date_seance` date NOT NULL,
  `heure_debut` time NOT NULL,
  `minutes` smallint unsigned NOT NULL,
  `planifie_par` bigint unsigned NOT NULL,
  `annule_le` datetime DEFAULT NULL,
  `annule_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `rattrapages_absence_personnel_id_foreign` (`absence_personnel_id`),
  KEY `rattrapages_classe_id_foreign` (`classe_id`),
  KEY `rattrapages_matiere_id_foreign` (`matiere_id`),
  KEY `rattrapages_planifie_par_foreign` (`planifie_par`),
  KEY `rattrapages_annule_par_foreign` (`annule_par`),
  KEY `rattrapages_personnel_id_date_seance_index` (`personnel_id`,`date_seance`),
  KEY `rattrapages_entite_id_date_seance_index` (`entite_id`,`date_seance`),
  CONSTRAINT `rattrapages_absence_personnel_id_foreign` FOREIGN KEY (`absence_personnel_id`) REFERENCES `absences_personnel` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `rattrapages_annule_par_foreign` FOREIGN KEY (`annule_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `rattrapages_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `rattrapages_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `rattrapages_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `rattrapages_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `rattrapages_planifie_par_foreign` FOREIGN KEY (`planifie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recettes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `recettes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `categorie` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `annee_scolaire_id` bigint unsigned DEFAULT NULL,
  `libelle` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payeur` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `montant` bigint unsigned NOT NULL,
  `mode_reglement` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_recette` date NOT NULL,
  `session_caisse_id` bigint unsigned DEFAULT NULL,
  `saisie_par` bigint unsigned NOT NULL,
  `annulee_le` datetime DEFAULT NULL,
  `annulee_par` bigint unsigned DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `recettes_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `recettes_session_caisse_id_foreign` (`session_caisse_id`),
  KEY `recettes_saisie_par_foreign` (`saisie_par`),
  KEY `recettes_annulee_par_foreign` (`annulee_par`),
  KEY `recettes_entite_id_date_recette_index` (`entite_id`,`date_recette`),
  CONSTRAINT `recettes_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `recettes_annulee_par_foreign` FOREIGN KEY (`annulee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `recettes_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `recettes_saisie_par_foreign` FOREIGN KEY (`saisie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `recettes_session_caisse_id_foreign` FOREIGN KEY (`session_caisse_id`) REFERENCES `sessions_caisse` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `relances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `relances` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `canal` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `montant_du` bigint unsigned NOT NULL,
  `message_sortant_id` bigint unsigned DEFAULT NULL,
  `creee_par` bigint unsigned NOT NULL,
  `cree_le` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `relances_inscription_id_foreign` (`inscription_id`),
  KEY `relances_message_sortant_id_foreign` (`message_sortant_id`),
  KEY `relances_creee_par_foreign` (`creee_par`),
  KEY `relances_entite_id_inscription_id_cree_le_index` (`entite_id`,`inscription_id`,`cree_le`),
  CONSTRAINT `relances_creee_par_foreign` FOREIGN KEY (`creee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `relances_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `relances_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `relances_message_sortant_id_foreign` FOREIGN KEY (`message_sortant_id`) REFERENCES `messages_sortants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `remises`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `remises` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `obligation_id` bigint unsigned NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mode` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `valeur` decimal(12,2) NOT NULL,
  `montant` bigint unsigned NOT NULL,
  `motif` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `demande_validation_id` bigint unsigned DEFAULT NULL,
  `creee_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `remises_demande_validation_id_foreign` (`demande_validation_id`),
  KEY `remises_creee_par_foreign` (`creee_par`),
  KEY `remises_obligation_id_index` (`obligation_id`),
  CONSTRAINT `remises_creee_par_foreign` FOREIGN KEY (`creee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `remises_demande_validation_id_foreign` FOREIGN KEY (`demande_validation_id`) REFERENCES `demandes_validation` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `remises_obligation_id_foreign` FOREIGN KEY (`obligation_id`) REFERENCES `obligations` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `resultats_examen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `resultats_examen` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `inscription_id` bigint unsigned NOT NULL,
  `examen` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `resultat` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mention` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `saisi_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `resultats_examen_inscription_id_examen_unique` (`inscription_id`,`examen`),
  KEY `resultats_examen_saisi_par_foreign` (`saisi_par`),
  CONSTRAINT `resultats_examen_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `resultats_examen_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reunion_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reunion_classe` (
  `reunion_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`reunion_id`,`classe_id`),
  KEY `reunion_classe_classe_id_foreign` (`classe_id`),
  CONSTRAINT `reunion_classe_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `reunion_classe_reunion_id_foreign` FOREIGN KEY (`reunion_id`) REFERENCES `reunions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reunion_participants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reunion_participants` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reunion_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `tuteur_id` bigint unsigned DEFAULT NULL,
  `personnel_id` bigint unsigned DEFAULT NULL,
  `membre_coges_id` bigint unsigned DEFAULT NULL,
  `nom` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `convoque_le` datetime DEFAULT NULL,
  `message_sortant_id` bigint unsigned DEFAULT NULL,
  `present` tinyint(1) DEFAULT NULL,
  `connecte_le` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reunion_participants_user_id_foreign` (`user_id`),
  KEY `reunion_participants_tuteur_id_foreign` (`tuteur_id`),
  KEY `reunion_participants_personnel_id_foreign` (`personnel_id`),
  KEY `reunion_participants_membre_coges_id_foreign` (`membre_coges_id`),
  KEY `reunion_participants_message_sortant_id_foreign` (`message_sortant_id`),
  KEY `reunion_participants_reunion_id_index` (`reunion_id`),
  CONSTRAINT `reunion_participants_membre_coges_id_foreign` FOREIGN KEY (`membre_coges_id`) REFERENCES `membres_coges` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `reunion_participants_message_sortant_id_foreign` FOREIGN KEY (`message_sortant_id`) REFERENCES `messages_sortants` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `reunion_participants_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `reunion_participants_reunion_id_foreign` FOREIGN KEY (`reunion_id`) REFERENCES `reunions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `reunion_participants_tuteur_id_foreign` FOREIGN KEY (`tuteur_id`) REFERENCES `tuteurs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `reunion_participants_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reunion_personnel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reunion_personnel` (
  `reunion_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`reunion_id`,`personnel_id`),
  KEY `reunion_personnel_personnel_id_foreign` (`personnel_id`),
  CONSTRAINT `reunion_personnel_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE CASCADE,
  CONSTRAINT `reunion_personnel_reunion_id_foreign` FOREIGN KEY (`reunion_id`) REFERENCES `reunions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reunions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reunions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `titre` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `debut_le` datetime NOT NULL,
  `lieu` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `en_ligne` tinyint(1) NOT NULL DEFAULT '0',
  `duree_minutes` smallint unsigned NOT NULL DEFAULT '60',
  `salle` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lien_externe` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ordre_du_jour` text COLLATE utf8mb4_unicode_ci,
  `cible` json DEFAULT NULL,
  `statut` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `convoquee_le` datetime DEFAULT NULL,
  `pv_contenu` text COLLATE utf8mb4_unicode_ci,
  `pv_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pv_version` tinyint unsigned NOT NULL DEFAULT '1',
  `pv_valide_le` datetime DEFAULT NULL,
  `pv_valide_par` bigint unsigned DEFAULT NULL,
  `pv_motif_correction` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creee_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reunions_salle_unique` (`salle`),
  KEY `reunions_pv_valide_par_foreign` (`pv_valide_par`),
  KEY `reunions_creee_par_foreign` (`creee_par`),
  KEY `reunions_entite_id_debut_le_index` (`entite_id`,`debut_le`),
  CONSTRAINT `reunions_creee_par_foreign` FOREIGN KEY (`creee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `reunions_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `reunions_pv_valide_par_foreign` FOREIGN KEY (`pv_valide_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `role_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_has_permissions` (
  `permission_id` bigint unsigned NOT NULL,
  `role_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`role_id`),
  KEY `role_has_permissions_role_id_foreign` (`role_id`),
  CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_entite_id_name_guard_name_unique` (`entite_id`,`name`,`guard_name`),
  KEY `roles_team_foreign_key_index` (`entite_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles_classe` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `role_eleve_id` bigint unsigned NOT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date DEFAULT NULL,
  `en_cours_unique` tinyint unsigned DEFAULT NULL,
  `designe_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_classe_classe_id_role_eleve_id_en_cours_unique_unique` (`classe_id`,`role_eleve_id`,`en_cours_unique`),
  KEY `roles_classe_entite_id_foreign` (`entite_id`),
  KEY `roles_classe_role_eleve_id_foreign` (`role_eleve_id`),
  KEY `roles_classe_designe_par_foreign` (`designe_par`),
  KEY `roles_classe_inscription_id_date_fin_index` (`inscription_id`,`date_fin`),
  CONSTRAINT `roles_classe_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `roles_classe_designe_par_foreign` FOREIGN KEY (`designe_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `roles_classe_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `roles_classe_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `roles_classe_role_eleve_id_foreign` FOREIGN KEY (`role_eleve_id`) REFERENCES `roles_eleve` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles_eleve`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles_eleve` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `libelle` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `un_par_classe` tinyint(1) NOT NULL DEFAULT '1',
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `ordre` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_eleve_libelle_unique` (`libelle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles_personnalises`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles_personnalises` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role_id` bigint unsigned NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cree_par` bigint unsigned NOT NULL,
  `modifie_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_personnalises_role_id_unique` (`role_id`),
  UNIQUE KEY `roles_personnalises_libelle_unique` (`libelle`),
  KEY `roles_personnalises_cree_par_foreign` (`cree_par`),
  KEY `roles_personnalises_modifie_par_foreign` (`modifie_par`),
  CONSTRAINT `roles_personnalises_cree_par_foreign` FOREIGN KEY (`cree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `roles_personnalises_modifie_par_foreign` FOREIGN KEY (`modifie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `roles_personnalises_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `salles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `salles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `site_id` bigint unsigned DEFAULT NULL,
  `nom` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `capacite` smallint unsigned DEFAULT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `classes_simultanees` tinyint unsigned NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `salles_entite_id_nom_unique` (`entite_id`,`nom`),
  KEY `salles_site_id_foreign` (`site_id`),
  CONSTRAINT `salles_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `salles_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sanctions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sanctions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `type_sanction_id` bigint unsigned NOT NULL,
  `motif_disciplinaire_id` bigint unsigned NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `date_faits` date NOT NULL,
  `date_debut` date DEFAULT NULL,
  `date_fin` date DEFAULT NULL,
  `statut` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `proposee_par` bigint unsigned DEFAULT NULL,
  `decidee_par` bigint unsigned DEFAULT NULL,
  `prononcee_le` datetime DEFAULT NULL,
  `demande_validation_id` bigint unsigned DEFAULT NULL,
  `parent_notifie_le` datetime DEFAULT NULL,
  `annulee_par` bigint unsigned DEFAULT NULL,
  `annulee_le` datetime DEFAULT NULL,
  `motif_annulation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sanctions_type_sanction_id_foreign` (`type_sanction_id`),
  KEY `sanctions_motif_disciplinaire_id_foreign` (`motif_disciplinaire_id`),
  KEY `sanctions_proposee_par_foreign` (`proposee_par`),
  KEY `sanctions_decidee_par_foreign` (`decidee_par`),
  KEY `sanctions_demande_validation_id_foreign` (`demande_validation_id`),
  KEY `sanctions_annulee_par_foreign` (`annulee_par`),
  KEY `sanctions_inscription_id_index` (`inscription_id`),
  KEY `sanctions_entite_id_statut_index` (`entite_id`,`statut`),
  CONSTRAINT `sanctions_annulee_par_foreign` FOREIGN KEY (`annulee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `sanctions_decidee_par_foreign` FOREIGN KEY (`decidee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `sanctions_demande_validation_id_foreign` FOREIGN KEY (`demande_validation_id`) REFERENCES `demandes_validation` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `sanctions_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `sanctions_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `sanctions_motif_disciplinaire_id_foreign` FOREIGN KEY (`motif_disciplinaire_id`) REFERENCES `motifs_disciplinaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `sanctions_proposee_par_foreign` FOREIGN KEY (`proposee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `sanctions_type_sanction_id_foreign` FOREIGN KEY (`type_sanction_id`) REFERENCES `types_sanction` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sauvegardes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sauvegardes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fichier` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `taille_octets` bigint unsigned DEFAULT NULL,
  `empreinte_sha256` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `chiffree` tinyint(1) NOT NULL DEFAULT '0',
  `copie_externe` tinyint(1) NOT NULL DEFAULT '0',
  `statut` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `demarree_le` datetime NOT NULL,
  `terminee_le` datetime DEFAULT NULL,
  `erreur` text COLLATE utf8mb4_unicode_ci,
  `declenchee_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sauvegardes_declenchee_par_foreign` (`declenchee_par`),
  KEY `sauvegardes_statut_demarree_le_index` (`statut`,`demarree_le`),
  CONSTRAINT `sauvegardes_declenchee_par_foreign` FOREIGN KEY (`declenchee_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `seances_confirmees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `seances_confirmees` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `personnel_id` bigint unsigned NOT NULL,
  `classe_id` bigint unsigned NOT NULL,
  `matiere_id` bigint unsigned NOT NULL,
  `date_seance` date NOT NULL,
  `heure_debut` time NOT NULL,
  `minutes` smallint unsigned NOT NULL,
  `confirme_par` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `seances_confirmees_seance_unique` (`classe_id`,`matiere_id`,`date_seance`,`heure_debut`),
  KEY `seances_confirmees_entite_id_foreign` (`entite_id`),
  KEY `seances_confirmees_matiere_id_foreign` (`matiere_id`),
  KEY `seances_confirmees_confirme_par_foreign` (`confirme_par`),
  KEY `seances_confirmees_personnel_id_date_seance_index` (`personnel_id`,`date_seance`),
  CONSTRAINT `seances_confirmees_classe_id_foreign` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `seances_confirmees_confirme_par_foreign` FOREIGN KEY (`confirme_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `seances_confirmees_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `seances_confirmees_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `seances_confirmees_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sequences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sequences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned DEFAULT NULL,
  `cle` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `portee` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `valeur` bigint unsigned NOT NULL DEFAULT '0',
  `entite_cle` bigint unsigned GENERATED ALWAYS AS (ifnull(`entite_id`,0)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sequences_entite_cle_cle_portee_unique` (`entite_cle`,`cle`,`portee`),
  KEY `sequences_entite_id_foreign` (`entite_id`),
  CONSTRAINT `sequences_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `series`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `series` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `series_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions_caisse`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions_caisse` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `caissier_id` bigint unsigned NOT NULL,
  `ouverte_le` datetime NOT NULL,
  `fond_initial` bigint unsigned NOT NULL,
  `cloturee_le` datetime DEFAULT NULL,
  `ouverte_unique` tinyint unsigned GENERATED ALWAYS AS (if((`cloturee_le` is null),1,NULL)) STORED,
  `especes_attendues` bigint unsigned DEFAULT NULL,
  `especes_comptees` bigint unsigned DEFAULT NULL,
  `ecart` bigint DEFAULT NULL,
  `commentaire_ecart` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `billetage` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sessions_caisse_ouverte_unique` (`caissier_id`,`ouverte_unique`),
  KEY `sessions_caisse_entite_id_ouverte_le_index` (`entite_id`,`ouverte_le`),
  CONSTRAINT `sessions_caisse_caissier_id_foreign` FOREIGN KEY (`caissier_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `sessions_caisse_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `signatures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `signatures` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `nom` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fonction` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `par_delegation` tinyint(1) NOT NULL DEFAULT '0',
  `image_chemin` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `cree_par` bigint unsigned NOT NULL,
  `modifie_par` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `signatures_cree_par_foreign` (`cree_par`),
  KEY `signatures_modifie_par_foreign` (`modifie_par`),
  KEY `signatures_entite_id_actif_index` (`entite_id`,`actif`),
  CONSTRAINT `signatures_cree_par_foreign` FOREIGN KEY (`cree_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `signatures_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `signatures_modifie_par_foreign` FOREIGN KEY (`modifie_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `signatures_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `signatures_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `document` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `signature_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `signatures_documents_entite_id_document_unique` (`entite_id`,`document`),
  KEY `signatures_documents_signature_id_foreign` (`signature_id`),
  CONSTRAINT `signatures_documents_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `signatures_documents_signature_id_foreign` FOREIGN KEY (`signature_id`) REFERENCES `signatures` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sites` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `adresse` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sites_nom_unique` (`nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tarifs_etat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tarifs_etat` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `annee_scolaire_id` bigint unsigned NOT NULL,
  `cycle_id` bigint unsigned NOT NULL,
  `montant` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tarifs_etat_entite_id_annee_scolaire_id_cycle_id_unique` (`entite_id`,`annee_scolaire_id`,`cycle_id`),
  KEY `tarifs_etat_annee_scolaire_id_foreign` (`annee_scolaire_id`),
  KEY `tarifs_etat_cycle_id_foreign` (`cycle_id`),
  CONSTRAINT `tarifs_etat_annee_scolaire_id_foreign` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tarifs_etat_cycle_id_foreign` FOREIGN KEY (`cycle_id`) REFERENCES `cycles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tarifs_etat_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trajets_campus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `trajets_campus` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_a_id` bigint unsigned NOT NULL,
  `entite_b_id` bigint unsigned NOT NULL,
  `minutes` smallint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `trajets_campus_entite_a_id_entite_b_id_unique` (`entite_a_id`,`entite_b_id`),
  KEY `trajets_campus_entite_b_id_foreign` (`entite_b_id`),
  CONSTRAINT `trajets_campus_entite_a_id_foreign` FOREIGN KEY (`entite_a_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `trajets_campus_entite_b_id_foreign` FOREIGN KEY (`entite_b_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tranches_plan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tranches_plan` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `plan_paiement_id` bigint unsigned NOT NULL,
  `ordre` tinyint unsigned NOT NULL,
  `libelle` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_limite` date NOT NULL,
  `pourcentage` decimal(5,2) DEFAULT NULL,
  `montant` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tranches_plan_plan_paiement_id_ordre_unique` (`plan_paiement_id`,`ordre`),
  CONSTRAINT `tranches_plan_plan_paiement_id_foreign` FOREIGN KEY (`plan_paiement_id`) REFERENCES `plans_paiement` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tranches_plan_valeur` CHECK (((`pourcentage` is null) <> (`montant` is null)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tuteurs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tuteurs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `civilite` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nom` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `prenoms` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `telephone` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `telephone_2` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `telephone_etat` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `telephone_confirme_le` timestamp NULL DEFAULT NULL,
  `telephone_confirme_par` bigint unsigned DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profession` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `adresse` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `anonymise_le` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `tuteurs_telephone_index` (`telephone`),
  KEY `tuteurs_telephone_confirme_par_foreign` (`telephone_confirme_par`),
  CONSTRAINT `tuteurs_telephone_confirme_par_foreign` FOREIGN KEY (`telephone_confirme_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `types_evaluation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `types_evaluation` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `poids_defaut` decimal(5,2) NOT NULL,
  `ordre` tinyint unsigned NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `types_evaluation_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `types_frais`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `types_frais` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nature` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `obligatoire` tinyint(1) NOT NULL,
  `periodicite` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ordre_imputation` smallint unsigned NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `types_frais_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `types_sanction`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `types_sanction` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `libelle` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `gravite` tinyint unsigned NOT NULL,
  `validation_direction` tinyint(1) NOT NULL DEFAULT '0',
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `types_sanction_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `prenoms` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nom_famille` varchar(190) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nom_famille_personnalise` tinyint(1) NOT NULL DEFAULT '0',
  `telephone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `photo_chemin` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `personnel_id` bigint unsigned DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `doit_changer_mdp` tinyint(1) NOT NULL DEFAULT '1',
  `echecs_connexion` smallint unsigned NOT NULL DEFAULT '0',
  `verrouille_jusqu_au` datetime DEFAULT NULL,
  `derniere_connexion_le` datetime DEFAULT NULL,
  `preferences` json DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deux_facteurs_secret` text COLLATE utf8mb4_unicode_ci,
  `deux_facteurs_codes` text COLLATE utf8mb4_unicode_ci,
  `deux_facteurs_active_le` datetime DEFAULT NULL,
  `tuteur_id` bigint unsigned DEFAULT NULL,
  `eleve_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_telephone_unique` (`telephone`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_personnel_id_unique` (`personnel_id`),
  UNIQUE KEY `users_tuteur_id_unique` (`tuteur_id`),
  UNIQUE KEY `users_eleve_id_unique` (`eleve_id`),
  CONSTRAINT `users_eleve_id_foreign` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `users_personnel_id_foreign` FOREIGN KEY (`personnel_id`) REFERENCES `personnels` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `users_tuteur_id_foreign` FOREIGN KEY (`tuteur_id`) REFERENCES `tuteurs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `users_identifiant_check` CHECK (((`telephone` is not null) or (`email` is not null) or (`eleve_id` is not null)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `visites_medicales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `visites_medicales` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entite_id` bigint unsigned NOT NULL,
  `inscription_id` bigint unsigned NOT NULL,
  `date_visite` date NOT NULL,
  `type` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `observations` text COLLATE utf8mb4_unicode_ci,
  `saisi_par` bigint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `visites_medicales_saisi_par_foreign` (`saisi_par`),
  KEY `visites_medicales_entite_id_date_visite_index` (`entite_id`,`date_visite`),
  KEY `visites_medicales_inscription_id_index` (`inscription_id`),
  CONSTRAINT `visites_medicales_entite_id_foreign` FOREIGN KEY (`entite_id`) REFERENCES `entites` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `visites_medicales_inscription_id_foreign` FOREIGN KEY (`inscription_id`) REFERENCES `inscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `visites_medicales_saisi_par_foreign` FOREIGN KEY (`saisi_par`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (1,'0001_01_01_000000_create_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (2,'0001_01_01_000001_create_cache_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (3,'0001_01_01_000002_create_jobs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (4,'2026_11_29_211433_create_permission_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (5,'2026_11_30_000001_create_entites_sites_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (6,'2026_11_30_000002_create_annees_periodes_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (7,'2026_11_30_000003_create_parametres_sequences_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (8,'2026_11_30_000004_create_entite_user_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (9,'2026_11_30_000005_create_journaux_sauvegardes_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (10,'2026_11_30_000006_create_messages_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (11,'2026_11_30_000007_create_referentiels_pedagogiques_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (12,'2026_11_30_000008_create_salles_et_classes_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (13,'2026_11_30_000009_create_programmes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (14,'2026_11_30_000010_create_personnel_et_affectations_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (15,'2026_11_30_000011_create_eleves_et_inscriptions_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (16,'2026_11_30_000012_create_mouvements_classe_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (17,'2026_11_30_000013_create_documents_delivres_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (18,'2026_11_30_063709_create_notifications_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (19,'2026_12_01_000014_create_finances_tarifs_et_obligations_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (20,'2026_12_01_000015_create_finances_operations_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (21,'2026_12_01_000016_add_two_factor_auth_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (22,'2026_12_01_000017_create_echeanciers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (23,'2026_12_02_000018_create_evaluations_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (24,'2026_12_03_000019_create_resultats_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (25,'2026_12_04_000020_create_resultats_annuels_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (26,'2026_12_05_000021_create_vie_scolaire_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (27,'2026_12_06_000022_create_discipline_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (28,'2026_12_07_000023_create_portail_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (29,'2026_12_08_000024_create_emplois_du_temps_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (30,'2026_12_09_000025_create_cahier_textes_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (31,'2026_12_10_000026_create_heures_enseignants_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (32,'2026_12_11_000027_create_membres_conseil_classe_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (33,'2026_12_11_000028_create_contributions_conseil_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (34,'2026_12_11_000029_create_seance_conseil_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (35,'2026_12_12_000030_add_validation_pv_conseils_classe',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (36,'2026_12_13_000031_passage_des_messages_a_l_email',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (37,'2026_12_14_000032_create_infirmerie_et_mots_parents_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (38,'2026_12_15_000033_create_calendrier_jours_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (39,'2026_12_16_000034_create_jetons_activation_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (40,'2026_12_16_000035_ajout_eleve_aux_comptes',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (41,'2026_12_16_000036_create_rapports_cloture_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (42,'2026_12_17_000037_create_parcours_anterieurs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (43,'2026_12_17_000038_create_roles_eleves_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (44,'2026_12_17_000039_create_bourses_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (45,'2026_12_18_000040_create_coges_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (46,'2026_12_18_000041_create_reunions_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (47,'2026_12_18_000042_create_clubs_activites_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (48,'2026_12_19_000043_create_stock_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (49,'2026_12_19_000044_create_prets_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (50,'2026_12_19_000045_create_contrats_paie_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (51,'2026_12_19_000046_ajout_primes_et_parts_aux_contrats',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (52,'2026_12_20_000047_ajout_anonymisation_eleves_tuteurs',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (53,'2026_12_21_000048_create_roles_personnalises_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (54,'2026_12_22_000049_ajout_siege_responsable_aux_entites',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (55,'2026_12_23_000050_ajout_nature_aux_jetons_activation',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (56,'2026_12_24_000051_create_demandes_justification_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (57,'2026_12_25_000052_unicite_demandes_justification_en_attente',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (58,'2026_12_26_000053_create_ajustements_roles_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (59,'2026_12_27_000054_ajout_photo_aux_comptes',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (60,'2026_12_28_000055_create_bibliotheque_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (61,'2026_12_29_000056_create_depots_pieces_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (62,'2026_12_30_000057_create_demandes_club_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (63,'2026_12_31_000058_create_fichiers_annonce_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (64,'2027_01_01_000059_preparation_emploi_du_temps_automatique',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (65,'2027_01_02_000060_create_generations_edt_et_appel_par_option',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (66,'2027_01_03_000061_create_historique_notes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (67,'2027_01_04_000062_add_entete_documents_to_entites',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (68,'2027_01_05_000063_create_dispenses_matiere_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (69,'2027_01_06_000064_add_generation_bulletins_to_conseils_classe',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (70,'2027_01_07_000065_add_prepare_par_to_messages_sortants',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (71,'2027_01_08_000066_numero_partage_responsables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (72,'2027_01_09_000067_appreciation_generale_300_caracteres',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (73,'2027_01_10_000068_cahier_textes_programme_ivoirien',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (74,'2027_01_11_000069_moyennes_bulletin',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (75,'2027_01_12_000070_normalisation_json',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (76,'2027_01_13_000071_secret_des_messages_sortants',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (77,'2027_01_14_000072_reunions_en_ligne',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (78,'2027_01_15_000073_signatures_des_documents',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (79,'2027_01_16_000074_elearning',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (80,'2027_01_17_000075_elearning_publie_par_l_administration',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (81,'2027_01_18_000076_elearning_supports_et_questions_ouvertes',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (82,'2027_01_19_000077_elearning_interrogations_et_devoirs',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (83,'2027_01_20_000078_forum',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (84,'2027_01_21_000079_forum_questions',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (85,'2027_01_22_000080_forum_parents_et_clubs',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (86,'2027_01_23_000081_ville_des_etablissements',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (87,'2027_01_24_000082_elearning_exercices_par_lecon',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (88,'2027_01_25_000083_elearning_devoirs_sur_plusieurs_cours',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (89,'2027_01_26_000084_elearning_cours_ranges_en_lecons',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (90,'2027_01_27_000085_elearning_reponses_courtes_souples',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (91,'2027_01_28_000086_elearning_grilles_de_correction',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (92,'2027_01_29_000087_demandes_de_documents',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (93,'2027_01_30_000088_forum_groupes_par_niveau_et_discipline',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (94,'2027_01_31_000089_bourses_de_l_etablissement',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (95,'2027_02_01_000090_jeux_educatifs',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (96,'2027_02_02_000091_defis_entre_eleves',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (97,'2027_02_03_000092_horaires_des_conseils',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (98,'2027_02_04_000093_moyenne_retenue_par_le_conseil',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (99,'2027_02_05_000094_grades_du_personnel',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (100,'2027_02_06_000095_recettes_et_part_de_l_etat',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (101,'2027_02_07_000096_dossier_et_conges_du_personnel',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (102,'2027_02_08_000097_preinscriptions',1);

-- Données écrites par les migrations : roles_eleve

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

LOCK TABLES `roles_eleve` WRITE;
/*!40000 ALTER TABLE `roles_eleve` DISABLE KEYS */;
INSERT INTO `roles_eleve` (`id`, `libelle`, `un_par_classe`, `actif`, `ordre`, `created_at`, `updated_at`) VALUES (1,'Chef de classe',1,1,1,'2026-12-30 11:36:14','2026-12-30 11:36:14');
INSERT INTO `roles_eleve` (`id`, `libelle`, `un_par_classe`, `actif`, `ordre`, `created_at`, `updated_at`) VALUES (2,'Sous-chef de classe',1,1,2,'2026-12-30 11:36:14','2026-12-30 11:36:14');
/*!40000 ALTER TABLE `roles_eleve` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

