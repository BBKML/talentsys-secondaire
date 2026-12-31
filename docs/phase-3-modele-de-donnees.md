# TalentSys Secondaire — Phase 3
## Modèle de données

*29/11/2026, mis à jour le 04/12/2026 pour le cahier des charges v1.1 · Base `talensys_secondaire` · Source des migrations des lots L0 à L9*

**Version 1.1 (04/12/2026).** Les messages aux parents passent par e-mail (D18) ; 27 tables s'ajoutent pour le calendrier et la clôture (L0), le parcours, les rôles de classe et les bourses (L2), l'infirmerie et le carnet de correspondance (L5), la vie de l'établissement (L8, §8 bis) et la gestion (L9, §8 ter). Les colonnes déjà créées dans le code pour les lots L0 à L4 ne sont modifiées que par des migrations de renommage signalées ci-dessous. La version précédente est dans `archives/`.

99 tables métier depuis la v1.1 (72 en v1.0), 106 avec les ajouts d'après la v1.0 (§8 quater), plus 5 tables de droits (spatie) et les tables techniques de Laravel. Le Supérieur en compte 230. La différence vient de trois choix : une seule table de comptes, aucun héritage LMD, et des référentiels partagés au niveau du groupe.

Chaque bloc de schéma est écrit en **DBML** : il se colle tel quel sur dbdiagram.io pour obtenir le diagramme complet.

---

## 1. Conventions

| Sujet | Règle |
|---|---|
| Noms | Tables en français, au pluriel, en `snake_case` (`inscriptions`). Tables pivots au singulier, par ordre alphabétique (`eleve_tuteur`). Modèles au singulier (`Inscription`) |
| Clés | `id` BIGINT non signé auto-incrémenté. Clés étrangères `<table_singulier>_id` |
| Horodatage | `created_at` et `updated_at` sur toutes les tables (non répétés ci-dessous), sauf les journaux, qui n'ont que `cree_le` |
| Clés étrangères | **`RESTRICT` par défaut.** `CASCADE` uniquement sur les tables pivots et sur la configuration enfant d'une configuration (exceptions listées au §10). Aucune `CASCADE` sur une donnée métier |
| Suppression | Aucune suppression logique (*soft delete*). On archive (`actif`, `archivee`) ou on annule (`etat`, `statut`, avec date et auteur) |
| États | Chaînes `VARCHAR(30)` associées à des *enums* PHP, jamais à des types `ENUM` MySQL. Les valeurs sont listées au §9 |
| Montants | `BIGINT` non signé, dans l'unité minimale de la devise (franc CFA, sans décimale). Seule exception : `mouvements_caisse.montant`, signé |
| Notes et coefficients | `DECIMAL` : notes `(5,2)`, coefficients `(4,2)`, moyennes exactes `(10,6)` |
| Téléphones | Format international `+2250707123456`, en `VARCHAR(20)` |
| Textes | `utf8mb4_unicode_ci` : recherches insensibles aux accents et à la casse (test T4) |
| Unicité sur colonne facultative | Colonne générée `<col>_cle = IFNULL(<col>, 0)`, incluse dans l'index unique (test T2). MySQL interdit `CASCADE` et `SET NULL` sur la colonne de base d'une colonne générée stockée, ce qui est compatible avec notre règle `RESTRICT`. Ce point sera vérifié par les tests de migration |
| « Un seul à la fois » | Colonne `<x>_unique TINYINT NULL`, qui vaut 1 pour l'élément actif et reste vide sinon, avec un index unique (test T1) |
| Cloisonnement | `entite_id` sur toute table d'entité exposée par une route ou listée seule (voir l'architecture, §4) |

---

## 2. Socle

```dbml
Table entites {
  id bigint [pk, increment]
  code varchar(20) [not null, unique]
  nom varchar(150) [not null]
  sigle varchar(30)
  type varchar(30) [not null, note: 'college | lycee_general | lycee_technique | groupe_scolaire']
  adresse varchar(255)
  telephone varchar(20)
  email varchar(150)
  numero_autorisation varchar(80)
  reglement_interieur text [note: 'facultatif, imprimé dans le carnet de correspondance']
  logo_chemin varchar(255)
  cachet_chemin varchar(255)
  signataire_nom varchar(120)
  signataire_titre varchar(80)
  actif boolean [not null, default: true]
}

Table sites {
  id bigint [pk, increment]
  nom varchar(120) [not null, unique]
  adresse varchar(255)
  actif boolean [not null, default: true]
}

Table parametres {
  id bigint [pk, increment]
  entite_id bigint [ref: > entites.id, note: 'vide = paramètre du groupe']
  cle varchar(100) [not null]
  valeur json [not null]
  entite_cle bigint [not null, note: 'générée : IFNULL(entite_id, 0)']
  indexes { (entite_cle, cle) [unique] }
}

Table annees_scolaires {
  id bigint [pk, increment]
  libelle varchar(9) [not null, unique, note: '2026-2027']
  date_debut date [not null]
  date_fin date [not null]
  etat varchar(30) [not null, note: 'preparation | active | cloturee']
  active_unique tinyint [unique, note: '1 si active, vide sinon : une seule année active (T1)']
  cloturee_le datetime
  cloturee_par bigint [ref: > users.id]
}

Table periodes {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  type varchar(30) [not null, note: 'trimestre | semestre']
  ordre tinyint [not null]
  libelle varchar(40) [not null]
  date_debut date [not null]
  date_fin date [not null]
  poids decimal(5,2) [not null, default: 1]
  verrouillee_le datetime
  indexes { (entite_id, annee_scolaire_id, ordre) [unique] }
}

Table sequences {
  id bigint [pk, increment]
  entite_id bigint [ref: > entites.id]
  cle varchar(50) [not null, note: 'matricule | recu | inscription | certificat | bulletin ...']
  portee varchar(20) [not null, note: 'libellé de l année ou "globale"']
  valeur bigint [not null, default: 0]
  entite_cle bigint [not null, note: 'générée : IFNULL(entite_id, 0)']
  indexes { (entite_cle, cle, portee) [unique] }
}

Table demandes_validation {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  type varchar(40) [not null, note: 'remise | annulation_encaissement | depense | exclusion | bulletin_rectificatif']
  sujet_type varchar(100) [not null]
  sujet_id bigint [not null]
  resume varchar(255) [not null]
  statut varchar(30) [not null, note: 'en_attente | validee | refusee | annulee']
  demandee_par bigint [not null, ref: > users.id]
  decidee_par bigint [ref: > users.id, note: 'différent de demandee_par (contrôlé par le service, RG-ROL-05)']
  decidee_le datetime
  commentaire varchar(255)
  indexes { (entite_id, statut) }
}

Table journal_audit {
  id bigint [pk, increment]
  user_id bigint [note: 'sans clé étrangère : journal en ajout seul']
  entite_id bigint
  sujet_type varchar(100) [not null]
  sujet_id bigint [not null]
  action varchar(20) [not null, note: 'creation | modification | annulation | connexion ...']
  avant json
  apres json
  ip varchar(45)
  agent varchar(255)
  cree_le datetime [not null]
  indexes { (sujet_type, sujet_id)  (user_id, cree_le)  (entite_id, cree_le) }
}

Table evenements_securite {
  id bigint [pk, increment]
  user_id bigint
  type varchar(40) [not null, note: 'echec_connexion | verrouillage | changement_mdp | reinitialisation ...']
  identifiant_saisi varchar(150)
  ip varchar(45)
  agent varchar(255)
  cree_le datetime [not null]
}

Table sauvegardes {
  id bigint [pk, increment]
  fichier varchar(255) [not null]
  taille_octets bigint
  empreinte_sha256 char(64)
  chiffree boolean [not null, default: false]
  copie_externe boolean [not null, default: false]
  statut varchar(30) [not null, note: 'en_cours | reussie | echouee | incomplete']
  demarree_le datetime [not null]
  terminee_le datetime
  erreur text
  declenchee_par bigint [ref: > users.id, note: 'vide = tâche planifiée']
}
```

Calendrier et clôture de l'année (L0, v1.1) :

```dbml
Table calendrier_jours {
  id bigint [pk, increment]
  entite_id bigint [ref: > entites.id, note: 'vide = tout le groupe']
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  type varchar(20) [not null, note: 'conge | ferie']
  libelle varchar(80) [not null, note: 'Congés de Noël, Tabaski…']
  date_debut date [not null]
  date_fin date [not null, note: 'égale à date_debut pour un jour férié']
  mobile boolean [not null, default: false, note: 'fête religieuse déclarée chaque année (SOC-15)']
  saisi_par bigint [not null, ref: > users.id]
  indexes { (annee_scolaire_id, date_debut)  (entite_id, date_debut) }
}

Table rapports_cloture {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  controles json [not null, note: 'contrôles bloquants et avertissements au moment de la clôture (RG-SOC-06)']
  donnees json [not null, note: 'effectifs, résultats, décisions, recouvrement, arriérés créés']
  pdf_chemin varchar(255) [not null]
  empreinte_sha256 char(64) [not null]
  motif varchar(255)
  cloture_par bigint [not null, ref: > users.id]
  cree_le datetime [not null]
  indexes { (entite_id, annee_scolaire_id) [unique] }
}
```

## 3. Comptes et accès

```dbml
Table users {
  id bigint [pk, increment]
  nom varchar(80) [not null]
  prenoms varchar(120) [not null]
  telephone varchar(20) [unique]
  email varchar(150) [unique, note: 'au moins l un des deux : CHECK (telephone IS NOT NULL OR email IS NOT NULL)']
  password varchar(255) [not null]
  actif boolean [not null, default: true]
  doit_changer_mdp boolean [not null, default: true]
  personnel_id bigint [unique, ref: > personnels.id]
  tuteur_id bigint [unique, ref: > tuteurs.id]
  eleve_id bigint [unique, ref: > eleves.id]
  echecs_connexion smallint [not null, default: 0]
  verrouille_jusqu_au datetime
  derniere_connexion_le datetime
  deux_facteurs_secret text [note: 'chiffré']
  deux_facteurs_codes text [note: 'chiffré']
  deux_facteurs_active_le datetime
  preferences json
  remember_token varchar(100)
}

Table entite_user {
  user_id bigint [pk, ref: > users.id]
  entite_id bigint [pk, ref: > entites.id]
}

Table codes_activation {
  id bigint [pk, increment]
  user_id bigint [not null, ref: > users.id]
  code_hash varchar(255) [not null]
  canal varchar(10) [not null, note: 'email (lien d activation, D18) | sms (désactivé)']
  expire_le datetime [not null]
  utilise_le datetime
  tentatives tinyint [not null, default: 0]
}
```

Les tables `roles`, `permissions`, `model_has_roles`, `model_has_permissions` et `role_has_permissions` sont celles de spatie, en mode « équipes » (`team_foreign_key = entite_id`). Les rôles livrés sont globaux et leur attribution se fait par entité.

## 4. Structure pédagogique

```dbml
Table cycles {
  id bigint [pk, increment]
  code varchar(10) [not null, unique]
  libelle varchar(60) [not null]
  ordre tinyint [not null, unique]
  examen varchar(20) [note: 'BEPC | BAC']
}

Table niveaux {
  id bigint [pk, increment]
  cycle_id bigint [not null, ref: > cycles.id]
  code varchar(10) [not null, unique, note: '6e ... Tle']
  libelle varchar(40) [not null]
  ordre tinyint [not null, unique]
  est_niveau_examen boolean [not null, default: false]
  avec_serie boolean [not null, default: false]
  niveau_suivant_id bigint [ref: > niveaux.id]
}

Table series {
  id bigint [pk, increment]
  code varchar(10) [not null, unique]
  libelle varchar(80) [not null]
  type varchar(20) [not null, note: 'generale | technique']
  actif boolean [not null, default: true]
}

Table niveau_serie {
  niveau_id bigint [pk, ref: > niveaux.id]
  serie_id bigint [pk, ref: > series.id]
}

Table options {
  id bigint [pk, increment]
  code varchar(20) [not null, unique]
  libelle varchar(80) [not null]
  groupe_exclusif varchar(30) [note: 'LV2 : un seul choix par élève']
}

Table matieres {
  id bigint [pk, increment]
  code varchar(20) [not null, unique]
  libelle varchar(80) [not null]
  libelle_court varchar(30) [not null]
  groupe_bulletin varchar(20) [not null, note: 'lettres | sciences | autres']
  ordre_bulletin smallint [not null]
  nature varchar(20) [not null, default: 'normale', note: 'normale | conduite']
  actif boolean [not null, default: true]
}

Table programmes {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  niveau_id bigint [not null, ref: > niveaux.id]
  serie_id bigint [ref: > series.id]
  matiere_id bigint [not null, ref: > matieres.id]
  option_id bigint [ref: > options.id]
  coefficient decimal(4,2) [not null]
  volume_horaire decimal(4,1)
  est_facultative boolean [not null, default: false]
  serie_cle bigint [not null, note: 'générée : IFNULL(serie_id, 0)']
  indexes { (entite_id, annee_scolaire_id, niveau_id, serie_cle, matiere_id) [unique, note: 'RG-STR-01, test T2'] }
}

Table salles {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  site_id bigint [ref: > sites.id]
  nom varchar(40) [not null]
  capacite smallint
  type varchar(30)
  indexes { (entite_id, nom) [unique] }
}

Table classes {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  niveau_id bigint [not null, ref: > niveaux.id]
  serie_id bigint [ref: > series.id]
  site_id bigint [ref: > sites.id]
  nom varchar(30) [not null, note: 'Tle D2']
  capacite smallint [not null]
  salle_id bigint [ref: > salles.id]
  professeur_principal_id bigint [ref: > personnels.id]
  educateur_id bigint [ref: > personnels.id]
  archivee boolean [not null, default: false]
  indexes { (entite_id, annee_scolaire_id, nom) [unique]  (annee_scolaire_id, niveau_id) }
}

Table personnels {
  id bigint [pk, increment]
  matricule varchar(20) [not null, unique]
  civilite varchar(10)
  nom varchar(80) [not null]
  prenoms varchar(120) [not null]
  sexe char(1) [not null]
  telephone varchar(20)
  email varchar(150)
  fonction varchar(30) [not null, note: 'enseignant | educateur | administratif | direction | autre']
  statut_contrat varchar(20) [not null, note: 'permanent | vacataire ; résumé du contrat en cours (contrats, L9)']
  date_entree date
  charge_statutaire decimal(4,1) [note: 'heures par semaine']
  actif boolean [not null, default: true]
}

Table entite_personnel {
  personnel_id bigint [pk, ref: > personnels.id]
  entite_id bigint [pk, ref: > entites.id]
}

Table matiere_personnel {
  personnel_id bigint [pk, ref: > personnels.id]
  matiere_id bigint [pk, ref: > matieres.id]
}

Table affectations_enseignement {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  classe_id bigint [not null, ref: > classes.id]
  matiere_id bigint [not null, ref: > matieres.id]
  personnel_id bigint [not null, ref: > personnels.id]
  volume_horaire decimal(4,1)
  date_debut date [not null]
  date_fin date
  est_remplacement boolean [not null, default: false]
  indexes { (personnel_id, annee_scolaire_id)  (classe_id, matiere_id) }
}

Table creneaux {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  libelle varchar(20) [not null]
  heure_debut time [not null]
  heure_fin time [not null]
  demi_journee varchar(12) [not null, note: 'matin | apres_midi']
  ordre tinyint [not null]
  indexes { (entite_id, ordre) [unique] }
}
```

La classe porte le niveau et la série. Une inscription ne les recopie pas : elle pointe vers la classe, ce qui évite toute divergence.

## 5. Élèves et inscriptions

```dbml
Table eleves {
  id bigint [pk, increment]
  matricule varchar(20) [not null, unique, note: 'séquence, jamais modifié (RG-ELV-03)']
  matricule_national varchar(30) [unique]
  nom varchar(80) [not null]
  prenoms varchar(120) [not null]
  sexe char(1) [not null, note: 'F | M']
  date_naissance date [not null]
  lieu_naissance varchar(80)
  nationalite varchar(60) [not null]
  photo_chemin varchar(255)
  quartier varchar(80)
  droit_image boolean [not null, default: false]
  sante text [note: 'chiffré, visible direction et vie scolaire (RG-ELV-07)']
  contact_urgence varchar(150)
  indexes { (nom, prenoms)  (date_naissance) }
}

Table tuteurs {
  id bigint [pk, increment]
  civilite varchar(10)
  nom varchar(80) [not null]
  prenoms varchar(120) [not null]
  telephone varchar(20) [not null, unique, note: 'clé de détection des doublons']
  telephone_2 varchar(20)
  email varchar(150)
  profession varchar(80)
  adresse varchar(255)
}

Table eleve_tuteur {
  id bigint [pk, increment]
  eleve_id bigint [not null, ref: > eleves.id]
  tuteur_id bigint [not null, ref: > tuteurs.id]
  lien varchar(20) [not null, note: 'pere | mere | tuteur | eleve_majeur | autre']
  contact_prioritaire boolean [not null, default: false]
  prioritaire_unique tinyint [note: '1 si contact prioritaire : un seul par élève (T1)']
  responsable_financier boolean [not null, default: false]
  recoit_emails boolean [not null, default: true, note: 'v1.1 : renomme recoit_sms (migration de renommage, D18)']
  acces_portail boolean [not null, default: false]
  indexes { (eleve_id, tuteur_id) [unique]  (eleve_id, prioritaire_unique) [unique] }
}

Table inscriptions {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  eleve_id bigint [not null, ref: > eleves.id]
  classe_id bigint [not null, ref: > classes.id]
  numero varchar(20) [not null]
  type varchar(30) [not null, note: 'nouvelle | reinscription | transfert_entrant']
  statut_affectation varchar(20) [not null, note: 'affecte | non_affecte']
  regime varchar(30) [not null, note: 'externe | demi_pensionnaire | interne']
  redoublant boolean [not null, default: false]
  date_inscription date [not null]
  ref_decision_affectation varchar(60)
  etat varchar(20) [not null, note: 'active | partie']
  date_depart date
  type_depart varchar(20) [note: 'transfert | abandon | radiation | exclusion']
  motif_depart varchar(255)
  etablissement_accueil varchar(150)
  dossier_complet boolean [not null, default: false]
  creee_par bigint [not null, ref: > users.id]
  indexes {
    (eleve_id, annee_scolaire_id) [unique, note: 'une inscription par an, tout le groupe (RG-ELV-01)']
    (entite_id, numero) [unique]
    (entite_id, annee_scolaire_id, classe_id, etat)
  }
}

Table inscription_option {
  inscription_id bigint [pk, ref: > inscriptions.id]
  option_id bigint [pk, ref: > options.id]
}

Table mouvements_classe {
  id bigint [pk, increment]
  inscription_id bigint [not null, ref: > inscriptions.id]
  classe_origine_id bigint [not null, ref: > classes.id]
  classe_destination_id bigint [not null, ref: > classes.id]
  date_effet date [not null]
  motif varchar(255)
  type varchar(10) [not null, default: 'classe', note: 'v1.1 : classe | serie (ELV-13)']
  statut varchar(20) [not null, default: 'effectue', note: 'v1.1 : demande | effectue | refuse ; un changement de série attend la validation']
  demande_validation_id bigint [ref: > demandes_validation.id, note: 'v1.1, changement de série']
  cree_par bigint [not null, ref: > users.id]
}

Table pieces_requises {
  id bigint [pk, increment]
  libelle varchar(120) [not null]
  cycle_id bigint [ref: > cycles.id]
  niveau_id bigint [ref: > niveaux.id]
  type_inscription varchar(30)
  actif boolean [not null, default: true]
}

Table pieces_fournies {
  id bigint [pk, increment]
  inscription_id bigint [not null, ref: > inscriptions.id]
  piece_requise_id bigint [not null, ref: > pieces_requises.id]
  recue_le date [not null]
  fichier_chemin varchar(255)
  recue_par bigint [not null, ref: > users.id]
  indexes { (inscription_id, piece_requise_id) [unique] }
}

Table documents_delivres {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  eleve_id bigint [not null, ref: > eleves.id]
  inscription_id bigint [ref: > inscriptions.id]
  type varchar(40) [not null, note: 'certificat_scolarite | attestation_frequentation | certificat_sortie | carte_scolaire | fiche_inscription | carnet_correspondance (v1.1) | parcours_scolaire (v1.1)']
  numero varchar(30) [not null]
  jeton_verification char(32) [not null, unique, note: 'aléatoire, utilisé par le QR (ELV-11)']
  fichier_chemin varchar(255) [not null]
  empreinte_sha256 char(64) [not null]
  delivre_par bigint [not null, ref: > users.id]
  delivre_le datetime [not null]
  annule_le datetime
  indexes { (entite_id, type, numero) [unique] }
}

Table demandes_documents {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  type varchar(40) [not null, note: 'type de documents_delivres, ou autre (lot 4, 000087)']
  precision varchar(160) [note: 'le document voulu, pour autre']
  usage varchar(160) [note: 'à quoi il servira : allocations familiales, bourse, concours…']
  statut varchar(20) [not null, note: 'recue | en_preparation | prete | remise | refusee | retiree']
  en_cours_unique tinyint [note: 'générée : 1 si en cours et type <> autre, sinon NULL']
  mode varchar(20) [not null, note: 'telechargement | retrait, fixé à la demande']
  montant bigint [not null, note: 'frais annoncés, à régler à la caisse ; 0 = gratuit']
  prevue_le datetime [not null, note: 'demande + délai de l’établissement']
  demandee_par bigint [not null, ref: > users.id, note: 'parent ou élève']
  demandee_le datetime [not null]
  traitee_par bigint [ref: > users.id]
  preparee_le datetime
  prete_le datetime
  remise_le datetime
  refusee_le datetime
  retiree_le datetime
  motif_refus varchar(255)
  document_delivre_id bigint [ref: > documents_delivres.id]
  indexes { (inscription_id, type, en_cours_unique) [unique] }
}
```

« Demander un document » (lot 4 du 24/12/2026) : les réglages de l'établissement (document proposé, remise, délai, frais) sont un paramètre, `documents.demandes_en_ligne` dans `parametres`.

Parcours, rôles de classe et bourses (L2, v1.1). Les années passées dans l'établissement ne sont pas stockées à part : le parcours les lit sur les bulletins annuels validés (§11).

```dbml
Table parcours_anterieurs {
  id bigint [pk, increment]
  eleve_id bigint [not null, ref: > eleves.id]
  annee_libelle varchar(9) [not null, note: '2024-2025']
  etablissement varchar(150) [not null]
  classe_libelle varchar(30) [not null]
  serie_libelle varchar(20)
  moyenne_annuelle decimal(5,2)
  rang smallint
  decision varchar(30)
  examen varchar(10) [note: 'BEPC | BAC']
  resultat_examen varchar(20)
  saisi_par bigint [not null, ref: > users.id]
  indexes { (eleve_id, annee_libelle) [unique] }
}

Table roles_eleve {
  id bigint [pk, increment]
  libelle varchar(60) [not null, unique, note: 'Chef de classe, Sous-chef de classe…']
  un_par_classe boolean [not null, default: true]
  actif boolean [not null, default: true]
}

Table roles_classe {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  classe_id bigint [not null, ref: > classes.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  role_eleve_id bigint [not null, ref: > roles_eleve.id]
  date_debut date [not null]
  date_fin date
  en_cours_unique tinyint [note: '1 tant que le mandat court, si le rôle est un par classe (RG-ELV-10, T1)']
  indexes { (classe_id, role_eleve_id, en_cours_unique) [unique] }
}

Table bourses {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  type varchar(20) [not null, note: 'etat_entiere | etat_demi | etablissement | autre']
  organisme varchar(150)
  montant "bigint unsigned" [not null]
  dossier_complet boolean [not null, default: false]
  versement_attendu_le date
  montant_recu "bigint unsigned"
  recu_le date
  remise_id bigint [ref: > remises.id, note: 'bourse d établissement seulement (RG-ELV-11)']
  saisie_par bigint [not null, ref: > users.id]
  indexes { (annee_scolaire_id, type)  (inscription_id) }
}
```

## 6. Finances

```dbml
Table types_frais {
  id bigint [pk, increment]
  code varchar(20) [not null, unique]
  libelle varchar(80) [not null]
  nature varchar(20) [not null, note: 'inscription | scolarite | cantine | transport | tenue | assurance | examen | activite | autre']
  obligatoire boolean [not null]
  periodicite varchar(20) [not null, note: 'unique | tranches | mensuelle']
  ordre_imputation smallint [not null, note: 'RG-FIN-05']
  actif boolean [not null, default: true]
}

Table grilles_tarifaires {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  type_frais_id bigint [not null, ref: > types_frais.id]
  niveau_id bigint [ref: > niveaux.id]
  serie_id bigint [ref: > series.id]
  statut_affectation varchar(20)
  regime varchar(30)
  montant "bigint unsigned" [not null]
  niveau_cle bigint [not null, note: 'générée : IFNULL(niveau_id, 0)']
  serie_cle bigint [not null, note: 'générée : IFNULL(serie_id, 0)']
  statut_cle varchar(20) [not null, note: 'générée : IFNULL(statut_affectation, \'*\')']
  regime_cle varchar(30) [not null, note: 'générée : IFNULL(regime, \'*\')']
  indexes { (entite_id, annee_scolaire_id, type_frais_id, niveau_cle, serie_cle, statut_cle, regime_cle) [unique, note: 'la ligne la plus précise s applique (RG-FIN-02)'] }
}

Table plans_paiement {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  type_frais_id bigint [not null, ref: > types_frais.id]
  niveau_id bigint [ref: > niveaux.id]
  niveau_cle bigint [not null, note: 'générée : IFNULL(niveau_id, 0)']
  indexes { (entite_id, annee_scolaire_id, type_frais_id, niveau_cle) [unique] }
}

Table tranches_plan {
  id bigint [pk, increment]
  plan_paiement_id bigint [not null, ref: > plans_paiement.id, note: 'CASCADE : configuration enfant']
  ordre tinyint [not null]
  libelle varchar(60) [not null]
  date_limite date [not null, note: 'ou date d inscription si elle est plus tardive']
  pourcentage decimal(5,2)
  montant "bigint unsigned" [note: 'CHECK : soit pourcentage, soit montant']
  indexes { (plan_paiement_id, ordre) [unique] }
}

Table obligations {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  type_frais_id bigint [not null, ref: > types_frais.id]
  libelle varchar(120) [not null]
  montant_brut "bigint unsigned" [not null]
  montant_remise "bigint unsigned" [not null, default: 0, note: 'CHECK montant_remise <= montant_brut']
  origine varchar(20) [not null, note: 'grille | manuel']
  etat varchar(20) [not null, note: 'active | annulee']
  annulee_le datetime
  motif_annulation varchar(255)
  creee_par bigint [not null, ref: > users.id]
  indexes { (inscription_id) }
}

Table echeances {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  obligation_id bigint [not null, ref: > obligations.id]
  ordre tinyint [not null]
  libelle varchar(80) [not null]
  date_limite date [not null]
  montant "bigint unsigned" [not null]
  montant_regle "bigint unsigned" [not null, default: 0, note: 'cache tenu par le service ; CHECK <= montant ; contrôle hebdomadaire']
  etat varchar(20) [not null, note: 'a_payer | soldee | annulee']
  indexes { (obligation_id)  (entite_id, etat, date_limite) [note: 'liste des impayés'] }
}

Table remises {
  id bigint [pk, increment]
  obligation_id bigint [not null, ref: > obligations.id]
  type varchar(20) [not null, note: 'bourse | fratrie | personnel | exceptionnelle']
  mode varchar(20) [not null, note: 'pourcentage | montant']
  valeur decimal(12,2) [not null]
  montant "bigint unsigned" [not null]
  motif varchar(255) [not null]
  statut varchar(20) [not null, note: 'demandee | validee | refusee']
  demande_validation_id bigint [ref: > demandes_validation.id]
  creee_par bigint [not null, ref: > users.id]
}

Table modes_paiement {
  id bigint [pk, increment]
  code varchar(20) [not null, unique]
  libelle varchar(40) [not null]
  est_especes boolean [not null]
  reference_obligatoire boolean [not null]
  ordre tinyint [not null]
  actif boolean [not null, default: true]
}

Table sessions_caisse {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  caissier_id bigint [not null, ref: > users.id]
  ouverte_le datetime [not null]
  fond_initial "bigint unsigned" [not null]
  ouverte_unique tinyint [note: '1 tant qu elle est ouverte : une seule session ouverte par caissier']
  cloturee_le datetime
  especes_attendues "bigint unsigned"
  especes_comptees "bigint unsigned"
  ecart bigint [note: 'signé']
  commentaire_ecart varchar(255)
  billetage json
  indexes { (caissier_id, ouverte_unique) [unique] }
}

Table encaissements {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  session_caisse_id bigint [not null, ref: > sessions_caisse.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  numero_recu varchar(20) [not null]
  mode_paiement_id bigint [not null, ref: > modes_paiement.id]
  reference_externe varchar(60)
  montant "bigint unsigned" [not null, note: 'CHECK > 0']
  paye_par varchar(150)
  encaisse_le datetime [not null]
  caissier_id bigint [not null, ref: > users.id]
  cle_idempotence char(36) [not null, unique, note: 'CA-FIN-02']
  statut varchar(20) [not null, note: 'valide | annule']
  annule_le datetime
  annule_par bigint [ref: > users.id]
  motif_annulation varchar(255)
  demande_validation_id bigint [ref: > demandes_validation.id]
  indexes {
    (entite_id, numero_recu) [unique]
    (mode_paiement_id, reference_externe) [unique, note: 'CA-FIN-07, test T3']
    (inscription_id)
    (session_caisse_id)
  }
}

Table allocations {
  id bigint [pk, increment]
  encaissement_id bigint [not null, ref: > encaissements.id]
  echeance_id bigint [not null, ref: > echeances.id]
  montant "bigint unsigned" [not null]
  indexes { (encaissement_id, echeance_id) [unique]  (echeance_id) }
}

Table mouvements_caisse {
  id bigint [pk, increment]
  session_caisse_id bigint [not null, ref: > sessions_caisse.id]
  type varchar(20) [not null, note: 'fond | encaissement | annulation | depense | ajustement']
  mode_paiement_id bigint [not null, ref: > modes_paiement.id]
  montant bigint [not null, note: 'signé : entrée positive, sortie négative']
  encaissement_id bigint [ref: > encaissements.id]
  depense_id bigint [ref: > depenses.id]
  survenu_le datetime [not null]
  indexes { (session_caisse_id, mode_paiement_id) }
}

Table categories_depense {
  id bigint [pk, increment]
  libelle varchar(80) [not null, unique]
  actif boolean [not null, default: true]
}

Table depenses {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  categorie_depense_id bigint [not null, ref: > categories_depense.id]
  libelle varchar(150) [not null]
  beneficiaire varchar(150) [not null]
  montant "bigint unsigned" [not null]
  mode_reglement varchar(20) [not null, note: 'caisse | banque']
  session_caisse_id bigint [ref: > sessions_caisse.id]
  piece_chemin varchar(255)
  date_depense date [not null]
  statut varchar(20) [not null, note: 'en_attente | validee | refusee | payee']
  demande_validation_id bigint [ref: > demandes_validation.id]
  saisie_par bigint [not null, ref: > users.id]
}

Table relances {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  canal varchar(10) [not null, note: 'email | lettre (sms conservé, désactivé : D18)']
  montant_du "bigint unsigned" [not null]
  message_sortant_id bigint [ref: > messages_sortants.id]
  creee_par bigint [not null, ref: > users.id]
  cree_le datetime [not null]
}
```

Les arriérés (RG-FIN-15) ne demandent pas de table : ce sont les échéances non soldées des inscriptions des années précédentes. Leur encaissement référence l'ancienne inscription et la session de caisse du jour.

## 7. Évaluations et résultats

```dbml
Table types_evaluation {
  id bigint [pk, increment]
  code varchar(20) [not null, unique]
  libelle varchar(60) [not null]
  poids_defaut decimal(5,2) [not null]
  ordre tinyint [not null]
}

Table regles_calcul {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  cycle_id bigint [ref: > cycles.id, note: 'vide = toutes les classes de l entité']
  methode_moyenne_matiere varchar(20) [not null, note: 'directe | par_type']
  poids_types json [not null]
  absence_non_justifiee varchar(10) [not null, note: 'zero | exclue']
  decimales tinyint [not null, default: 2]
  seuil_classement_pct decimal(5,2) [not null, default: 50]
  mode_matiere_facultative varchar(30) [not null]
  mode_conduite varchar(20) [not null, note: 'saisie | calculee | aucune']
  parametres_conduite json
  seuils_distinctions json [not null]
  seuils_sanctions_travail json [not null]
  ponderation_periodes json [not null]
  seuil_admission decimal(5,2) [not null, default: 10]
  max_redoublements_cycle tinyint [not null, default: 1]
  seuil_exclusion decimal(5,2)
  cycle_cle bigint [not null, note: 'générée : IFNULL(cycle_id, 0)']
  indexes { (entite_id, annee_scolaire_id, cycle_cle) [unique, note: 'règles versionnées par année'] }
}

Table evaluations {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  periode_id bigint [not null, ref: > periodes.id]
  classe_id bigint [not null, ref: > classes.id]
  matiere_id bigint [not null, ref: > matieres.id]
  type_evaluation_id bigint [not null, ref: > types_evaluation.id]
  personnel_id bigint [not null, ref: > personnels.id]
  titre varchar(120)
  date_evaluation date [not null]
  bareme decimal(5,2) [not null, default: 20]
  coefficient decimal(4,2) [not null, default: 1]
  etat varchar(20) [not null, note: 'en_saisie | terminee']
  terminee_le datetime
  composition_ref char(26) [note: 'même valeur pour une composition commune à un niveau']
  indexes { (classe_id, matiere_id, periode_id) }
}

Table notes {
  id bigint [pk, increment]
  evaluation_id bigint [not null, ref: > evaluations.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  valeur decimal(5,2) [note: 'CHECK : renseignée si et seulement si etat = notee ; <= barème contrôlé par le service']
  etat varchar(20) [not null, note: 'notee | absent | absent_justifie | dispense']
  saisie_par bigint [not null, ref: > users.id]
  saisie_le datetime [not null]
  modifiee_apres_fin boolean [not null, default: false]
  indexes { (evaluation_id, inscription_id) [unique, note: 'RG-EVA-01']  (inscription_id) }
}

Table resultats {
  id bigint [pk, increment]
  periode_id bigint [ref: > periodes.id, note: 'vide = résultat annuel']
  inscription_id bigint [not null, ref: > inscriptions.id]
  matiere_id bigint [ref: > matieres.id, note: 'vide = moyenne générale']
  moyenne_exacte decimal(10,6)
  moyenne decimal(5,2) [note: 'valeur affichée']
  rang smallint
  ex_aequo boolean [not null, default: false]
  non_classe boolean [not null, default: false]
  calcule_le datetime [not null]
  periode_cle bigint [not null, note: 'générée : IFNULL(periode_id, 0)']
  matiere_cle bigint [not null, note: 'générée : IFNULL(matiere_id, 0)']
  indexes { (periode_cle, inscription_id, matiere_cle) [unique, note: 'cache provisoire, recalculable à tout moment'] }
}

Table appreciations {
  id bigint [pk, increment]
  periode_id bigint [not null, ref: > periodes.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  matiere_id bigint [ref: > matieres.id, note: 'vide = appréciation du conseil']
  texte varchar(255) [not null]
  auteur_id bigint [not null, ref: > users.id]
  matiere_cle bigint [not null, note: 'générée : IFNULL(matiere_id, 0)']
  indexes { (periode_id, inscription_id, matiere_cle) [unique] }
}

Table banque_appreciations {
  id bigint [pk, increment]
  texte varchar(255) [not null]
  portee varchar(20) [not null, note: 'matiere | conseil']
  moyenne_min decimal(5,2)
  moyenne_max decimal(5,2)
  actif boolean [not null, default: true]
}

Table conseils_classe {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  periode_id bigint [not null, ref: > periodes.id]
  classe_id bigint [not null, ref: > classes.id]
  avec_decisions_annuelles boolean [not null, default: false]
  date_prevue datetime
  statut varchar(20) [not null, note: 'preparation | valide | publie']
  valide_le datetime
  valide_par bigint [ref: > users.id]
  publie_le datetime
  pv_chemin varchar(255)
  indexes { (periode_id, classe_id) [unique, note: 'la validation verrouille la période pour la classe'] }
}

Table decisions_conseil {
  id bigint [pk, increment]
  conseil_classe_id bigint [not null, ref: > conseils_classe.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  distinction varchar(30) [not null, default: 'aucune']
  sanction_travail varchar(20) [not null, default: 'aucune']
  sanction_conduite varchar(20) [not null, default: 'aucune']
  decision_annuelle varchar(30) [note: 'admis | redouble | exclu | reoriente | autorise_redoubler']
  niveau_destination_id bigint [ref: > niveaux.id]
  serie_orientation_id bigint [ref: > series.id]
  proposition json [not null, note: 'ce que le moteur a proposé']
  motif_ecart varchar(255) [note: 'obligatoire si la décision diffère de la proposition']
  indexes { (conseil_classe_id, inscription_id) [unique] }
}

Table bulletins {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  periode_id bigint [ref: > periodes.id, note: 'vide = bulletin annuel']
  version smallint [not null, default: 1]
  donnees json [not null, note: 'copie figée de tout ce qui est imprimé']
  moyenne decimal(5,2)
  rang smallint
  fichier_chemin varchar(255) [not null]
  empreinte_sha256 char(64) [not null]
  jeton_verification char(32) [not null, unique]
  statut varchar(20) [not null, note: 'valide | remplace']
  motif_rectification varchar(255)
  genere_par bigint [not null, ref: > users.id]
  genere_le datetime [not null]
  publie_le datetime
  periode_cle bigint [not null, note: 'générée : IFNULL(periode_id, 0)']
  indexes { (inscription_id, periode_cle, version) [unique, note: 'RG-EVA-04'] }
}

Table resultats_examen {
  id bigint [pk, increment]
  inscription_id bigint [not null, ref: > inscriptions.id]
  examen varchar(10) [not null, note: 'BEPC | BAC']
  resultat varchar(20) [not null, note: 'admis | ajourne | absent']
  mention varchar(30)
  saisi_par bigint [not null, ref: > users.id]
  indexes { (inscription_id, examen) [unique] }
}
```

## 8. Vie scolaire et communication

```dbml
Table appels {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  classe_id bigint [not null, ref: > classes.id]
  date_appel date [not null]
  creneau_id bigint [ref: > creneaux.id, note: 'vide en mode demi-journée']
  demi_journee varchar(12)
  matiere_id bigint [ref: > matieres.id]
  personnel_id bigint [ref: > personnels.id]
  fait_par bigint [not null, ref: > users.id]
  valide_le datetime [note: 'aucun effet tant que vide (RG-VIE-01)']
  creneau_cle varchar(20) [not null, note: 'générée : COALESCE(CAST(creneau_id AS CHAR), demi_journee)']
  indexes { (classe_id, date_appel, creneau_cle) [unique] }
}

Table absences {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  appel_id bigint [ref: > appels.id]
  date_absence date [not null]
  creneau_id bigint [ref: > creneaux.id]
  type varchar(10) [not null, note: 'absence | retard']
  minutes smallint [not null, note: 'durée de l absence ou du retard']
  statut varchar(20) [not null, note: 'non_justifiee | justifiee | exclusion']
  motif_absence_id bigint [ref: > motifs_absence.id]
  justificatif_chemin varchar(255)
  traitee_par bigint [ref: > users.id]
  traitee_le datetime
  parent_notifie_le datetime [note: 'un e-mail par enfant et par jour (RG-VIE-03)']
  indexes { (appel_id, inscription_id) [unique]  (inscription_id, date_absence)  (entite_id, date_absence, statut) }
}

Table motifs_absence {
  id bigint [pk, increment]
  libelle varchar(80) [not null, unique]
  actif boolean [not null, default: true]
}

Table types_sanction {
  id bigint [pk, increment]
  code varchar(20) [not null, unique]
  libelle varchar(80) [not null]
  gravite tinyint [not null]
  validation_direction boolean [not null, default: false]
  actif boolean [not null, default: true]
}

Table motifs_disciplinaires {
  id bigint [pk, increment]
  libelle varchar(80) [not null, unique]
  actif boolean [not null, default: true]
}

Table sanctions {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  type_sanction_id bigint [not null, ref: > types_sanction.id]
  motif_disciplinaire_id bigint [not null, ref: > motifs_disciplinaires.id]
  description text
  date_faits date [not null]
  date_debut date
  date_fin date
  statut varchar(20) [not null, note: 'en_attente | prononcee | annulee']
  decidee_par bigint [not null, ref: > users.id]
  demande_validation_id bigint [ref: > demandes_validation.id]
  parent_notifie_le datetime
  indexes { (inscription_id) }
}

Table conseils_discipline {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  date_seance datetime [not null]
  membres json [not null]
  decision text
  sanction_id bigint [ref: > sanctions.id]
  pv_chemin varchar(255)
  statut varchar(20) [not null, note: 'convoque | tenu | annule']
}

Table messages_sortants {
  id bigint [pk, increment]
  entite_id bigint [ref: > entites.id]
  canal varchar(10) [not null, note: 'email | sms (désactivé par défaut, D18)']
  destinataire varchar(150) [not null]
  sujet varchar(150)
  contenu text [not null]
  nb_sms tinyint [note: 'renseigné seulement si la passerelle SMS est réactivée']
  piece_jointe_chemin varchar(255) [note: 'v1.1 : reçu ou bulletin en PDF']
  statut varchar(20) [not null, note: 'en_attente | envoye | echec | abandonne']
  tentatives tinyint [not null, default: 0]
  derniere_erreur text
  ref_fournisseur varchar(100)
  origine_type varchar(100)
  origine_id bigint
  envoye_le datetime
  indexes { (statut)  (origine_type, origine_id) }
}

Table modeles_message {
  id bigint [pk, increment]
  entite_id bigint [ref: > entites.id]
  cle varchar(60) [not null, note: 'absence_jour | relance_impaye | recu | bulletin_disponible ...']
  canal varchar(10) [not null]
  contenu text [not null]
  actif boolean [not null, default: true]
  entite_cle bigint [not null, note: 'générée : IFNULL(entite_id, 0)']
  indexes { (entite_cle, cle, canal) [unique] }
}

Table annonces {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  titre varchar(150) [not null]
  contenu text [not null]
  cible json [not null, note: 'tout | niveaux | classes']
  par_email boolean [not null, default: false, note: 'v1.1 : renomme par_sms']
  publiee_le datetime
  creee_par bigint [not null, ref: > users.id]
}
```

Infirmerie et carnet de correspondance (L5, v1.1). Les informations de santé suivent RG-ELV-07 : colonnes chiffrées, jamais sur les portails.

```dbml
Table passages_infirmerie {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  arrive_le datetime [not null]
  motif text [not null, note: 'chiffré']
  soins text [note: 'chiffré']
  suite varchar(20) [not null, note: 'retour_classe | renvoi_maison | evacuation']
  parent_prevenu_le datetime
  parent_prevenu_par varchar(10) [note: 'telephone | email']
  saisi_par bigint [not null, ref: > users.id]
  indexes { (entite_id, arrive_le)  (inscription_id) }
}

Table visites_medicales {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  date_visite date [not null]
  type text [not null, note: 'chiffré : visite de rentrée, vaccination, dépistage…']
  observations text [note: 'chiffré']
  saisi_par bigint [not null, ref: > users.id]
}

Table mots_parents {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  objet varchar(150) [not null]
  contenu text [not null]
  auteur_id bigint [not null, ref: > users.id]
  message_sortant_id bigint [ref: > messages_sortants.id]
  lu_le datetime [note: 'accusé de lecture sur le portail ou par le lien de l e-mail']
  lu_par bigint [ref: > users.id]
  signale_non_lu_le datetime [note: 'après 3 jours (RG-VIE-07)']
  cree_le datetime [not null]
  indexes { (inscription_id, cree_le) }
}
```

Le renvoi à la maison crée les absences du reste de la journée, justifiées avec le motif « Maladie » (CA-VIE-05) : `absences.motif_absence_id` suffit, sans colonne de plus.

Tables du lot L6, livrées en V1.1 (D16) et décrites au moment de ce lot : `emplois_du_temps`, `cours_planifies`, `cahier_textes`, `progressions`, `chapitres`, `absences_personnel`.

---

## 8 bis. Vie de l'établissement (L8, v1.1)

Le COGES a ses propres opérations et sa propre séquence de reçus (`sequences.cle = 'recu_coges'`) : ses fonds ne passent jamais par `encaissements` ni `mouvements_caisse` (RG-ETB-01).

```dbml
Table membres_coges {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  nom varchar(80) [not null]
  prenoms varchar(120) [not null]
  telephone varchar(20)
  email varchar(150)
  fonction varchar(20) [not null, note: 'president | tresorier | secretaire | membre']
  tuteur_id bigint [ref: > tuteurs.id]
  personnel_id bigint [ref: > personnels.id]
  user_id bigint [ref: > users.id, note: 'compte du trésorier']
  debut_mandat date [not null]
  fin_mandat date
}

Table budgets_coges {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  lignes json [not null, note: 'recettes et dépenses prévues par catégorie']
  adopte_le date
  reunion_id bigint [ref: > reunions.id, note: 'assemblée générale qui l a adopté']
  indexes { (entite_id, annee_scolaire_id) [unique] }
}

Table operations_coges {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  annee_scolaire_id bigint [not null, ref: > annees_scolaires.id]
  sens varchar(10) [not null, note: 'recette | depense']
  categorie varchar(30) [not null, note: 'subvention_etat | collectivite | quote_part_inscription | activite_revenus | don | entretien | cantine | sante | manuels | tenues | autre']
  libelle varchar(150) [not null]
  montant "bigint unsigned" [not null]
  numero varchar(30) [not null, note: 'séquence recu_coges']
  piece_chemin varchar(255)
  date_operation date [not null]
  origine_type varchar(100) [note: 'encaissement d inscription pour la quote-part (RG-ETB-02)']
  origine_id bigint
  statut varchar(10) [not null, note: 'valide | annule']
  annule_par bigint [ref: > users.id]
  motif_annulation varchar(255)
  saisie_par bigint [not null, ref: > users.id]
  indexes { (entite_id, numero) [unique]  (annee_scolaire_id, sens) }
}

Table reunions {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  type varchar(30) [not null, note: 'parents | conseil_enseignement | personnel | ag_coges | autre']
  titre varchar(150) [not null]
  debut_le datetime [not null]
  lieu varchar(120)
  ordre_du_jour text
  cible json [note: 'classes, niveaux ou personnel convoqués']
  statut varchar(10) [not null, note: 'prevue | tenue | annulee']
  pv_contenu text
  pv_chemin varchar(255)
  pv_version tinyint [not null, default: 1]
  pv_valide_le datetime [note: 'figé ensuite (RG-ETB-03)']
  creee_par bigint [not null, ref: > users.id]
}

Table reunion_participants {
  id bigint [pk, increment]
  reunion_id bigint [not null, ref: > reunions.id]
  user_id bigint [ref: > users.id]
  tuteur_id bigint [ref: > tuteurs.id]
  personnel_id bigint [ref: > personnels.id]
  membre_coges_id bigint [ref: > membres_coges.id]
  convoque_le datetime
  message_sortant_id bigint [ref: > messages_sortants.id, note: 'vide si convocation papier (CA-ETB-02)']
  present boolean
}

Table clubs {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  nom varchar(100) [not null]
  description text
  encadreur_id bigint [ref: > personnels.id]
  type_frais_id bigint [ref: > types_frais.id, note: 'cotisation facultative']
  actif boolean [not null, default: true]
  indexes { (entite_id, nom) [unique] }
}

Table club_membres {
  id bigint [pk, increment]
  club_id bigint [not null, ref: > clubs.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  depuis date [not null]
  jusqu_au date
  indexes { (club_id, inscription_id) [unique] }
}

Table activites {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  titre varchar(150) [not null]
  type varchar(30) [not null, note: 'sortie | competition | journee_culturelle | fete | autre']
  date_debut datetime [not null]
  date_fin datetime
  lieu varchar(150)
  club_id bigint [ref: > clubs.id]
  cible json [note: 'classes ou clubs concernés']
  autorisation_requise boolean [not null, default: true]
  type_frais_id bigint [ref: > types_frais.id]
  budget "bigint unsigned"
  bilan text
  statut varchar(10) [not null, note: 'prevue | tenue | annulee']
  creee_par bigint [not null, ref: > users.id]
}

Table activite_participants {
  id bigint [pk, increment]
  activite_id bigint [not null, ref: > activites.id]
  inscription_id bigint [not null, ref: > inscriptions.id]
  autorisee_le datetime [note: 'obligatoire avant le départ si autorisation_requise (RG-ETB-04)']
  autorisee_par bigint [ref: > tuteurs.id]
  present boolean
  indexes { (activite_id, inscription_id) [unique] }
}
```

---

## 8 ter. Gestion : stock, prêts, contrats, paie (L9, v1.1)

Le stock n'est jamais stocké : il se calcule à partir de `mouvements_stock` (§11). Chaque sortie ou prêt verrouille la ligne de l'article (`SELECT … FOR UPDATE`) et contrôle le disponible dans la même transaction (RG-GES-01).

```dbml
Table magasins {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  nom varchar(80) [not null, note: 'Magasin général, Salle d EPS, Cantine…']
  actif boolean [not null, default: true]
  indexes { (entite_id, nom) [unique] }
}

Table articles {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  categorie varchar(20) [not null, note: 'tenue | tenue_sport | cantine | eps | fournitures | autre']
  libelle varchar(120) [not null]
  variante varchar(40) [note: 'taille, couleur…']
  unite varchar(20) [not null, default: 'pièce']
  vendable boolean [not null, default: false]
  pretable boolean [not null, default: false]
  type_frais_id bigint [ref: > types_frais.id, note: 'tenue payée à la caisse (GES-03)']
  seuil_alerte int
  actif boolean [not null, default: true]
  indexes { (entite_id, libelle, variante) [unique] }
}

Table mouvements_stock {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  magasin_id bigint [not null, ref: > magasins.id]
  article_id bigint [not null, ref: > articles.id]
  quantite int [not null, note: 'signée : positive en entrée, négative en sortie']
  type varchar(20) [not null, note: 'achat | don | retour | remise_eleve | consommation | perte | ajustement | pret | retour_pret | annulation']
  fournisseur varchar(150)
  prix_unitaire "bigint unsigned"
  piece_chemin varchar(255)
  inscription_id bigint [ref: > inscriptions.id, note: 'remise d une tenue à un élève']
  obligation_id bigint [ref: > obligations.id, note: 'tenue payée correspondante']
  pret_ligne_id bigint [ref: > pret_lignes.id]
  inventaire_id bigint [ref: > inventaires.id]
  annule_mouvement_id bigint [ref: > mouvements_stock.id, note: 'correction par mouvement inverse (RG-GES-04)']
  motif varchar(255)
  date_mouvement datetime [not null]
  saisi_par bigint [not null, ref: > users.id]
  indexes { (article_id, magasin_id)  (inscription_id) }
}

Table prets {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  magasin_id bigint [not null, ref: > magasins.id]
  emprunteur_type varchar(10) [not null, note: 'personnel | eleve']
  personnel_id bigint [ref: > personnels.id, note: 'emprunteur s il est enseignant']
  inscription_id bigint [ref: > inscriptions.id, note: 'emprunteur s il est élève']
  enseignant_responsable_id bigint [not null, ref: > personnels.id, note: 'toujours renseigné (RG-GES-02)']
  sorti_le datetime [not null]
  retour_prevu_le datetime [not null]
  statut varchar(10) [not null, note: 'en_cours | cloture']
  cloture_le datetime
  saisi_par bigint [not null, ref: > users.id]
  indexes { (entite_id, statut, retour_prevu_le) }
}

Table pret_lignes {
  id bigint [pk, increment]
  pret_id bigint [not null, ref: > prets.id]
  article_id bigint [not null, ref: > articles.id]
  quantite int [not null]
  rendu_bon int [not null, default: 0]
  rendu_abime int [not null, default: 0]
  perdu int [not null, default: 0]
  rendu_le datetime [note: 'date et heure du dépôt']
  recu_par bigint [ref: > users.id]
}

Table inventaires {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  magasin_id bigint [not null, ref: > magasins.id]
  date_inventaire date [not null]
  statut varchar(10) [not null, note: 'en_cours | valide | refuse']
  demande_validation_id bigint [ref: > demandes_validation.id, note: 'ajustements validés par le directeur']
  saisi_par bigint [not null, ref: > users.id]
}

Table inventaire_lignes {
  id bigint [pk, increment]
  inventaire_id bigint [not null, ref: > inventaires.id]
  article_id bigint [not null, ref: > articles.id]
  theorique int [not null]
  compte int [not null]
  indexes { (inventaire_id, article_id) [unique] }
}

Table contrats {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  personnel_id bigint [not null, ref: > personnels.id]
  type varchar(20) [not null, note: 'permanent | temporaire | vacation']
  date_debut date [not null]
  date_fin date
  salaire_base "bigint unsigned"
  taux_horaire "bigint unsigned"
  taux_horaire_lycee "bigint unsigned" [note: 'taux du second cycle, vide = le même (30/12/2026)']
  grade_id bigint [ref: > grades.id]
  numero_cnps varchar(30)
  declare_cnps_le date
  piece_chemin varchar(255)
  statut varchar(10) [not null, note: 'actif | termine | resilie']
  indexes { (personnel_id, statut)  (entite_id, date_fin) }
}

// Grades du personnel (30/12/2026) : tarifs proposés au contrat, qui garde ses propres montants.
Table grades {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  libelle varchar(80) [not null]
  salaire_base "bigint unsigned"
  taux_horaire "bigint unsigned"
  taux_horaire_lycee "bigint unsigned"
  actif boolean [not null, default: true]
  indexes { (entite_id, libelle) [unique] }
}

Table bulletins_paie {
  id bigint [pk, increment]
  entite_id bigint [not null, ref: > entites.id]
  personnel_id bigint [not null, ref: > personnels.id]
  contrat_id bigint [not null, ref: > contrats.id]
  mois char(7) [not null, note: '2026-11']
  heures decimal(6,2) [note: 'vacataires : heures effectuées du mois (ENS-04)']
  brut "bigint unsigned" [not null]
  elements json [not null, note: 'primes, retenues, cotisations CNPS, impôt : détail figé à la validation']
  net "bigint unsigned" [not null]
  version tinyint [not null, default: 1]
  remplace_id bigint [ref: > bulletins_paie.id, note: 'bulletin rectificatif (RG-GES-05)']
  statut varchar(10) [not null, note: 'brouillon | valide | paye | remplace']
  depense_id bigint [ref: > depenses.id, note: 'paiement enregistré en dépense']
  pdf_chemin varchar(255)
  empreinte_sha256 char(64)
  valide_par bigint [ref: > users.id]
  valide_le datetime
  indexes { (personnel_id, mois, version) [unique]  (entite_id, mois) }
}
```

Les taux de la paie (cotisations CNPS, impôt sur salaire, barèmes) sont dans `parametres`, par année, en attendant leur validation par un expert-comptable (D22).

---

## 8 quater. Après la v1.0 : Phase 2, portail, profil, bibliothèque (future 1.1.0)

Migrations additives 000048 à 000055. Colonnes ajoutées à des tables existantes : `entites.siege_unique`,
`responsable_id`, `desactivee_le`, `desactivee_par`, `motif_desactivation` (multi-campus) ;
`jetons_activation.nature` (activation, invitation ; « mot de passe oublié » plus émis ni accepté depuis le 17/12/2026) ; `messages_sortants.secret` (migration 000071 : mot de passe temporaire des nouveaux accès, chiffré, effacé après l'envoi) ; `users.photo_chemin`
(photo de profil, disque privé).

```dbml
Table roles_personnalises {
  id bigint [pk]
  role_id bigint [ref: - roles.id, unique]
  libelle varchar(80) [unique]
  description varchar(255)
  cree_par bigint [ref: > users.id]
  modifie_par bigint [ref: > users.id]
}

// Écart d'un rôle livré à ses droits d'origine (config/talensys/roles.php), décision du 06/12/2026.
Table ajustements_roles {
  id bigint [pk]
  role varchar(125)
  permission varchar(125)
  sens varchar(10) [note: 'ajout | retrait']
  modifie_par bigint [ref: > users.id]
  indexes { (role, permission) [unique] }
}

Table demandes_justification {
  id bigint [pk]
  entite_id bigint [ref: > entites.id]
  inscription_id bigint [ref: > inscriptions.id]
  date_absence date
  motif_absence_id bigint [ref: > motifs_absence.id]
  commentaire varchar(500)
  justificatif_chemin varchar(255)
  statut varchar(20) [note: 'en_attente | acceptee | refusee']
  en_attente_unique tinyint [note: 'générée : 1 si en attente, sinon NULL']
  tuteur_id bigint [ref: > tuteurs.id]
  deposee_par bigint [ref: > users.id]
  deposee_le datetime
  traitee_par bigint [ref: > users.id]
  traitee_le datetime
  motif_refus varchar(255)
  indexes { (inscription_id, date_absence, en_attente_unique) [unique] }
}

Table bibliotheque_ressources {
  id bigint [pk]
  entite_id bigint [ref: > entites.id]
  nature varchar(10) [note: 'numerique | papier']
  titre varchar(200)
  auteurs varchar(150)
  editeur varchar(100)
  annee_parution smallint
  isbn varchar(20)
  cote varchar(30)
  categorie varchar(20)
  matiere_id bigint [ref: > matieres.id]
  niveau_id bigint [ref: > niveaux.id]
  description text
  fichier_chemin varchar(255)
  fichier_nom varchar(150)
  fichier_taille int
  fichier_type varchar(100)
  lien varchar(500)
  visibilite varchar(10) [note: 'tous | personnel | classes']
  publie_par bigint [ref: > users.id]
  archivee_le datetime
  archivee_par bigint [ref: > users.id]
  motif_archivage varchar(255)
}

Table bibliotheque_ressource_classe {
  ressource_id bigint [ref: > bibliotheque_ressources.id, note: 'CASCADE']
  classe_id bigint [ref: > classes.id, note: 'CASCADE']
  indexes { (ressource_id, classe_id) [pk] }
}

Table bibliotheque_exemplaires {
  id bigint [pk]
  entite_id bigint [ref: > entites.id]
  ressource_id bigint [ref: > bibliotheque_ressources.id]
  code varchar(30) [note: 'numéro d’inventaire, L0012-1']
  etat varchar(10) [note: 'bon | abime']
  retire_le datetime
  retire_par bigint [ref: > users.id]
  motif_retrait varchar(255)
  indexes { (entite_id, code) [unique] }
}

Table bibliotheque_emprunts {
  id bigint [pk]
  entite_id bigint [ref: > entites.id]
  exemplaire_id bigint [ref: > bibliotheque_exemplaires.id]
  emprunteur_type varchar(10) [note: 'eleve | personnel']
  inscription_id bigint [ref: > inscriptions.id]
  personnel_id bigint [ref: > personnels.id]
  emprunte_le datetime
  retour_prevu_le date
  prolongations tinyint
  rendu_le datetime
  issue varchar(10) [note: 'rendu | perdu']
  etat_retour varchar(10)
  prete_par bigint [ref: > users.id]
  recu_par bigint [ref: > users.id]
  observation varchar(255)
  en_cours_unique tinyint [note: 'générée : 1 tant que le livre n’est pas rendu']
  indexes { (exemplaire_id, en_cours_unique) [unique] }
}
```

### E-learning : cours en ligne et exercices (migrations 000074 à 000077, 17–18/12/2026)

Module « elearning » (dépend du portail). Un cours ou un exercice vaut pour une matière, un niveau et
des classes de l'enseignant, ou de n'importe quelle classe pour qui a le droit `elearning.gerer`
(administration) : son compte peut n'avoir aucune fiche du personnel, `personnel_id` est alors vide
et l'auteur affiché est le compte `cree_par` (migration 000075) ; il est retiré (`retire_le`), jamais effacé. Questions, réponses
proposées et réponses cochées n'ont pas d'`entite_id` : elles se lisent par leur exercice ou leur
essai. Après le premier essai, les questions et les réponses proposées ne changent plus (seule
l'explication se corrige) : les réponses cochées pointent vers elles.

Migration 000076 (18/12/2026) : un cours réunit jusqu'à dix **supports** (fichiers et liens, dans
l'ordre choisi) ; les colonnes `fichier_*` et `lien` du cours, recopiées dans `elearning_supports`,
restent vides. Une question a un **type** (`choix`, `courte`, `nombre`, `redaction`), un **barème** en
points et une image facultative. Pour une réponse courte ou un nombre, les réponses acceptées sont
des lignes `elearning_choix` toutes justes (comparées sans majuscules, accents ni ponctuation finale ;
un nombre à l'écart `tolerance` près). Chaque essai a une ligne `elearning_corrections` par question :
texte écrit, points obtenus, commentaire de l'enseignant. Un essai avec une rédaction attend la
correction : `points`, `note` et `corrigee_le` restent vides jusque-là. Supports et corrections n'ont
pas d'`entite_id` : ils se lisent par leur cours ou leur essai.

Migration 000077 (18/12/2026) : une épreuve a une **nature** (`exercice` d'entraînement, `interrogation`
en temps limité, `devoir` à rendre). Une interrogation a son heure d'ouverture `ouvre_le` et sa `duree`
en minutes ; sa fin est la `date_limite`. Interrogation et devoir n'ont qu'une copie ; leurs notes restent
cachées aux élèves jusqu'à `resultats_publies_le`. Une question de type `copie` reçoit les photos ou le
PDF du travail de l'élève (`elearning_fichiers_rendus`, table enfant lue par la réponse, donc par
l'essai) ; la pièce jointe d'une question peut être un PDF (le sujet). Le report au cahier de notes crée
une évaluation par classe qui garde l'épreuve d'origine (`evaluations.exercice_en_ligne_id`, unique avec
la classe) : effacer cette évaluation défait simplement le lien.

```dbml
Table elearning_cours {
  id bigint [pk]
  entite_id bigint [ref: > entites.id]
  annee_scolaire_id bigint [ref: > annees_scolaires.id]
  matiere_id bigint [ref: > matieres.id]
  niveau_id bigint [ref: > niveaux.id]
  chapitre_id bigint [ref: > chapitres.id, note: 'leçon de la progression, facultative']
  titre varchar(150)
  contenu text [note: 'texte de la leçon, 20 000 caractères au plus']
  fichier_chemin varchar(255) [note: 'vide depuis 000076 : voir elearning_supports']
  fichier_nom varchar(160)
  fichier_taille bigint
  fichier_type varchar(60)
  lien varchar(500) [note: 'vide depuis 000076']
  publie_le datetime
  retire_le datetime
  retire_par bigint [ref: > users.id]
  personnel_id bigint [ref: > personnels.id, note: 'auteur ; vide si publié par l administration sans fiche']
  cree_par bigint [ref: > users.id]
  modifie_par bigint [ref: > users.id]
}

Table elearning_supports {
  id bigint [pk]
  cours_id bigint [ref: > elearning_cours.id]
  ordre smallint
  titre varchar(150) [note: 'facultatif ; sinon le nom du fichier ou le site du lien']
  fichier_chemin varchar(255) [note: 'PDF, JPG, PNG, TXT, MP3 ou MP4']
  fichier_nom varchar(160)
  fichier_taille int
  fichier_type varchar(60)
  lien varchar(500) [note: 'un fichier ou un lien par support']
  indexes { (cours_id, ordre) }
}

Table elearning_cours_classe {
  cours_id bigint [ref: > elearning_cours.id, note: 'CASCADE']
  classe_id bigint [ref: > classes.id, note: 'CASCADE']
  indexes { (cours_id, classe_id) [pk] }
}

Table elearning_exercices {
  id bigint [pk]
  entite_id bigint [ref: > entites.id]
  annee_scolaire_id bigint [ref: > annees_scolaires.id]
  matiere_id bigint [ref: > matieres.id]
  niveau_id bigint [ref: > niveaux.id]
  chapitre_id bigint [ref: > chapitres.id, note: 'leçon de la progression, facultatif (000082) ; vide pour un devoir']
  cours_id bigint [ref: > elearning_cours.id, note: 'cours qu il accompagne, dans sa leçon, facultatif ; vide pour un devoir']
  nature varchar(20) [note: 'exercice, interrogation ou devoir']
  titre varchar(150)
  consigne text
  essais tinyint [note: '1 à 3, la meilleure note compte ; 1 pour une interrogation ou un devoir']
  ouvre_le datetime [note: 'interrogation : début']
  duree smallint [note: 'interrogation : minutes, 5 à 240']
  date_limite datetime [note: 'fin de l interrogation, ou date limite']
  resultats_publies_le datetime [note: 'notes montrées aux élèves (interrogation, devoir)']
  resultats_publies_par bigint [ref: > users.id]
  publie_le datetime
  retire_le datetime
  retire_par bigint [ref: > users.id]
  personnel_id bigint [ref: > personnels.id, note: 'facultatif, comme pour les cours']
  cree_par bigint [ref: > users.id]
  modifie_par bigint [ref: > users.id]
}

Table elearning_exercice_classe {
  exercice_id bigint [ref: > elearning_exercices.id, note: 'CASCADE']
  classe_id bigint [ref: > classes.id, note: 'CASCADE']
  indexes { (exercice_id, classe_id) [pk] }
}

// Migration 000083 (23/12/2026) : un devoir porte sur un ou plusieurs cours (30 au plus) de sa matière
// et de son niveau, d'une ou de plusieurs leçons.
Table elearning_exercice_cours {
  exercice_id bigint [ref: > elearning_exercices.id, note: 'CASCADE']
  cours_id bigint [ref: > elearning_cours.id, note: 'CASCADE']
  indexes { (exercice_id, cours_id) [pk] }
}

Table elearning_questions {
  id bigint [pk]
  exercice_id bigint [ref: > elearning_exercices.id]
  ordre smallint
  type varchar(20) [note: 'choix, courte, nombre ou redaction']
  points decimal(5,2) [note: 'barème, 1 par défaut, 100 au plus']
  tolerance decimal(12,4) [note: 'écart accepté pour un nombre']
  petits_mots_ignores boolean [note: 'réponse courte : le, la, un, de… et traits d’union ignorés (000085)']
  faute_acceptee boolean [note: 'réponse courte : une faute de frappe par mot de 7 lettres ou plus (000085)']
  mots_cles boolean [note: 'réponse courte : juste si elle contient tous les choix justes, des mots-clés (000085)']
  enonce text
  explication text [note: 'corrigé ou éléments attendus pour une rédaction']
  image_chemin varchar(255) [note: 'JPG ou PNG, 2 Mo au plus']
  image_nom varchar(160)
  image_taille int
  image_type varchar(60)
}

Table elearning_criteres {
  id bigint [pk]
  question_id bigint [ref: > elearning_questions.id, note: 'rédaction ou copie à rendre (000086)']
  ordre tinyint
  libelle varchar(160) [note: 'Idée principale, Exemple, Expression…']
  points decimal(5,2) [note: 'la somme des critères fait le barème de la question']
  mots varchar(300) [note: 'mots ou débuts de mots à repérer, séparés par des virgules ; facultatif']
}

Table elearning_correction_critere {
  correction_id bigint [ref: > elearning_corrections.id, note: 'pivot, cascade (000086)']
  critere_id bigint [ref: > elearning_criteres.id]
  indexes { (correction_id, critere_id) [pk] }
}

Table elearning_choix {
  id bigint [pk]
  question_id bigint [ref: > elearning_questions.id]
  ordre tinyint
  libelle varchar(255)
  correct boolean
}

Table elearning_tentatives {
  id bigint [pk]
  entite_id bigint [ref: > entites.id]
  exercice_id bigint [ref: > elearning_exercices.id]
  eleve_id bigint [ref: > eleves.id]
  inscription_id bigint [ref: > inscriptions.id]
  numero tinyint
  bonnes smallint
  total smallint
  points decimal(7,2) [note: 'vide tant qu une rédaction attend la correction']
  points_total decimal(7,2) [note: 'barème de l exercice']
  note decimal(4,2) [note: 'points × 20 / points_total, tronquée ; vide en attente de correction ; ne compte dans aucune moyenne']
  corrigee_le datetime
  fait_par bigint [ref: > users.id, note: 'l’élève ou son parent']
  indexes { (exercice_id, eleve_id, numero) [unique] }
}

Table elearning_reponses {
  id bigint [pk]
  tentative_id bigint [ref: > elearning_tentatives.id]
  question_id bigint [ref: > elearning_questions.id]
  choix_id bigint [ref: > elearning_choix.id]
  indexes { (tentative_id, choix_id) [unique] }
}

Table elearning_fichiers_rendus {
  id bigint [pk]
  correction_id bigint [ref: > elearning_corrections.id]
  ordre smallint
  fichier_chemin varchar(255) [note: 'photo JPG ou PNG, ou PDF, 10 Mo au plus ; 5 par réponse']
  fichier_nom varchar(160)
  fichier_taille int
  fichier_type varchar(60)
  indexes { (correction_id, ordre) }
}

Table elearning_corrections {
  id bigint [pk]
  tentative_id bigint [ref: > elearning_tentatives.id]
  question_id bigint [ref: > elearning_questions.id]
  texte text [note: 'réponse écrite de l élève (réponse courte, nombre, rédaction)']
  points decimal(5,2) [note: 'vide tant qu une rédaction n est pas corrigée']
  commentaire text
  corrige_par bigint [ref: > users.id]
  corrige_le datetime
  indexes { (tentative_id, question_id) [unique] }
}
```

### Forum : groupes de discussion surveillés (migration 000078, 18/12/2026)

Module « forum », « sur demande » (ouvert par le super administrateur, droit réservé `forum.activer`).
Un groupe appartient à un établissement. Les groupes **automatiques** (`cle` : « classe-12 »,
« enseignants », « personnel », unique par établissement) se créent d'eux-mêmes ; leurs membres se
déduisent des inscriptions, des affectations, du professeur principal, de l'éducateur et des rôles au
moment de la lecture (rien à recopier quand un élève change de classe). Les membres des groupes
**libres** sont dans `forum_membres` (retirés avec une date). Un message n'est jamais effacé : la
modération le masque (date, auteur, motif). `revision` augmente à chaque changement visible : la page
ouverte la compare toutes les quelques secondes (une seule petite requête). Membres, participations,
messages, pièces et signalements n'ont pas d'`entite_id` : ils se lisent par leur groupe.

```dbml
Table forum_groupes {
  id bigint [pk]
  entite_id bigint [ref: > entites.id]
  type varchar(20) [note: 'classe | parents | club | niveau | parents_niveau | discipline | enseignants | personnel | libre']
  cle varchar(40) [note: 'groupe automatique ; vide pour un groupe libre']
  classe_id bigint [ref: > classes.id]
  club_id bigint [ref: > clubs.id, note: 'v. 000080 : groupe d un club pour l année']
  niveau_id bigint [ref: > niveaux.id, note: 'v. 000088 : groupe d un niveau (élèves, parents) ou d une discipline dans un niveau']
  serie_id bigint [ref: > series.id, note: 'v. 000088 : série du groupe des élèves d un niveau, au second cycle']
  matiere_id bigint [ref: > matieres.id, note: 'v. 000088 : groupe des enseignants d une discipline']
  annee_scolaire_id bigint [ref: > annees_scolaires.id]
  nom varchar(120)
  description varchar(500)
  ecriture_moderateurs boolean [note: 'seuls les modérateurs écrivent']
  lecture_seule_jusqu_au datetime
  lecture_seule_motif varchar(300)
  dernier_message_id bigint [note: 'recopié : aperçu de la liste sans lire les messages']
  dernier_message_le datetime
  revision int [note: '+1 à chaque changement visible']
  cree_par bigint [ref: > users.id]
  archive_le datetime
  archive_par bigint [ref: > users.id]
  indexes { (entite_id, cle) [unique] }
}

Table forum_membres {
  id bigint [pk]
  groupe_id bigint [ref: > forum_groupes.id]
  user_id bigint [ref: > users.id]
  moderateur boolean
  ajoute_par bigint [ref: > users.id]
  retire_le datetime
  retire_par bigint [ref: > users.id]
  indexes { (groupe_id, user_id) [unique] }
}

Table forum_participations {
  id bigint [pk]
  groupe_id bigint [ref: > forum_groupes.id]
  user_id bigint [ref: > users.id]
  dernier_lu_id bigint [note: 'messages non lus : ceux d un identifiant plus grand']
  muet_jusqu_au datetime [note: 'membre en lecture seule jusqu à cette date']
  muet_motif varchar(300)
  muet_par bigint [ref: > users.id]
  indexes { (groupe_id, user_id) [unique] }
}

Table forum_messages {
  id bigint [pk]
  groupe_id bigint [ref: > forum_groupes.id]
  auteur_id bigint [ref: > users.id]
  texte text [note: '2 000 caractères au plus ; vide si seulement des pièces']
  reponse_a_id bigint [ref: > forum_messages.id]
  question_id bigint [ref: > forum_messages.id, note: 'v. 000079 : fil de la question (réponse à la question ou à l une de ses réponses)']
  masque_le datetime
  masque_par bigint [ref: > users.id]
  masque_motif varchar(300)
  indexes { (groupe_id, id), (question_id, id) }
}

Table forum_pieces {
  id bigint [pk]
  message_id bigint [ref: > forum_messages.id]
  ordre smallint
  fichier_chemin varchar(255) [note: 'photo JPG ou PNG, ou PDF, 10 Mo au plus ; 4 par message']
  fichier_nom varchar(160)
  fichier_taille int
  fichier_type varchar(60)
}

Table forum_signalements {
  id bigint [pk]
  message_id bigint [ref: > forum_messages.id]
  signale_par bigint [ref: > users.id]
  motif varchar(20) [note: 'moquerie | choquant | triche | autre']
  precision varchar(300)
  traite_le datetime
  traite_par bigint [ref: > users.id]
  decision varchar(20) [note: 'masque | maintenu']
  indexes { (message_id, signale_par) [unique] }
}

Table forum_chartes_acceptees {
  id bigint [pk]
  entite_id bigint [ref: > entites.id]
  user_id bigint [ref: > users.id]
  version varchar(40) [note: 'empreinte du texte accepté']
  acceptee_le datetime
  indexes { (entite_id, user_id) [unique] }
}
```

**Questions et mentions (migration 000079, 18/12/2026).** Une question est un message accompagné d'une
ligne `forum_questions` : sa matière (une matière de la classe, ou aucune), le cours ou l'exercice
d'entraînement en ligne dont elle part (sa matière est alors reprise), « résolue » (par son auteur ou un
modérateur) et la bonne réponse choisie par un modérateur (effacée si cette réponse est masquée). Une
réponse à la question, ou à l'une de ses réponses, porte `question_id` : elle reste aussi dans la
conversation. Les membres cités par « @Prénom Nom » (reconnus par le serveur, dix au plus par message)
vont dans `forum_mentions`. Tables enfants, lues par leur groupe ou leur message.

**Groupes des parents et des clubs (migration 000080, 19/12/2026).** Deux types de groupes automatiques
de plus, sans nouvelle table, ouverts dans Paramètres › Forum (`forum.groupes_parents`, fermé au départ ;
`forum.groupes_clubs`, ouvert au départ, avec le module Clubs) : « parents » (`cle` « parents-12 », un
par classe de l'année : les comptes des responsables qui ont l'accès au portail d'un élève inscrit, le
professeur principal et l'éducateur) et « club » (`cle` « club-3-5 », un par club et par année, colonne
`forum_groupes.club_id` : les élèves membres en cours et l'encadreur). Les parents acceptent leur propre
charte (`forum.charte_parents`, même table `forum_chartes_acceptees`) et écrivent à toute heure.

```dbml
Table forum_questions {
  id bigint [pk]
  message_id bigint [ref: - forum_messages.id, unique]
  groupe_id bigint [ref: > forum_groupes.id]
  matiere_id bigint [ref: > matieres.id]
  cours_id bigint [ref: > elearning_cours.id]
  exercice_id bigint [ref: > elearning_exercices.id, note: 'exercice d entraînement seulement']
  resolue_le datetime
  resolue_par bigint [ref: > users.id]
  bonne_reponse_id bigint [ref: > forum_messages.id]
  bonne_reponse_par bigint [ref: > users.id]
  indexes { (groupe_id, resolue_le), (groupe_id, matiere_id) }
}

Table forum_mentions {
  id bigint [pk]
  message_id bigint [ref: > forum_messages.id]
  user_id bigint [ref: > users.id]
  indexes { (message_id, user_id) [unique], (user_id, message_id) }
}
```

## 9. Valeurs des états

| Enum PHP | Valeurs |
|---|---|
| `EtatAnnee` | preparation, active, cloturee |
| `EtatInscription` | active, partie |
| `TypeDepart` | transfert, abandon, radiation, exclusion |
| `StatutAffectation` | affecte, non_affecte |
| `Regime` | externe, demi_pensionnaire, interne |
| `EtatEcheance` | a_payer, soldee, annulee |
| `StatutEncaissement` | valide, annule |
| `EtatNote` | notee, absent, absent_justifie, dispense |
| `StatutConseil` | preparation, valide, publie |
| `Distinction` | aucune, th, th_encouragements, th_felicitations |
| `DecisionAnnuelle` | admis, redouble, exclu, reoriente, autorise_redoubler |
| `StatutAbsence` | non_justifiee, justifiee, exclusion |
| `StatutDemande` | en_attente, validee, refusee, annulee |
| `TypeJourCalendrier` (v1.1) | conge, ferie |
| `TypeMouvementClasse` (v1.1) | classe, serie |
| `TypeBourse` (v1.1) | etat_entiere, etat_demi, etablissement, autre |
| `SuitePassage` (v1.1) | retour_classe, renvoi_maison, evacuation |
| `StatutReunion`, `StatutActivite` (v1.1) | prevue, tenue, annulee |
| `TypeMouvementStock` (v1.1) | achat, don, retour, remise_eleve, consommation, perte, ajustement, pret, retour_pret, annulation |
| `StatutPret` (v1.1) | en_cours, cloture |
| `TypeContrat` (v1.1) | permanent, temporaire, vacation |
| `StatutBulletinPaie` (v1.1) | brouillon, valide, paye, remplace |

## 10. Clés étrangères en `CASCADE` (liste fermée)

`entite_user`, `entite_personnel`, `matiere_personnel`, `niveau_serie`, `inscription_option`, `bibliotheque_ressource_classe`, `elearning_cours_classe`, `elearning_exercice_classe` (tables pivots) et `tranches_plan` vers `plans_paiement` (configuration enfant). **Toutes les autres clés étrangères sont en `RESTRICT`.** Un test de migration lit `information_schema` et échoue si une autre `CASCADE` apparaît.

## 11. Ce qui est calculé, jamais stocké

| Donnée | Calcul |
|---|---|
| Solde d'un élève | Somme de (`echeances.montant` − `montant_regle`) sur les échéances non annulées |
| Échu à ce jour | Même somme, limitée à `date_limite` ≤ aujourd'hui |
| Effectif d'une classe | Inscriptions `active` de la classe |
| Heures d'absence d'une période | Somme de `absences.minutes`, par statut |
| Espèces attendues en caisse | Somme des `mouvements_caisse` en espèces de la session |
| Dossier complet | Pièces requises du niveau, moins les pièces fournies (copié dans `inscriptions.dossier_complet` pour les listes) |
| Stock disponible d'un article (v1.1) | Somme des `mouvements_stock.quantite` de l'article dans le magasin |
| Prêts en retard (v1.1) | `prets` en cours dont `retour_prevu_le` est passé |
| Parcours dans l'établissement (v1.1) | Bulletins annuels validés et décisions du conseil, plus `parcours_anterieurs` |
| Jour travaillé (v1.1) | Jour de la période qui n'est couvert par aucune ligne de `calendrier_jours` |
| Solde du COGES (v1.1) | Recettes moins dépenses valides de `operations_coges` |

## 12. Relations principales

```mermaid
erDiagram
  eleves ||--o{ inscriptions : "une par année"
  eleves ||--o{ eleve_tuteur : ""
  tuteurs ||--o{ eleve_tuteur : ""
  classes ||--o{ inscriptions : ""
  inscriptions ||--o{ obligations : ""
  obligations ||--o{ echeances : ""
  inscriptions ||--o{ encaissements : ""
  encaissements ||--o{ allocations : ""
  echeances ||--o{ allocations : ""
  sessions_caisse ||--o{ encaissements : ""
  sessions_caisse ||--o{ mouvements_caisse : ""
  classes ||--o{ evaluations : ""
  evaluations ||--o{ notes : ""
  inscriptions ||--o{ notes : ""
  conseils_classe ||--o{ decisions_conseil : ""
  inscriptions ||--o{ bulletins : "versions"
  inscriptions ||--o{ absences : ""
  appels ||--o{ absences : ""
  inscriptions ||--o{ sanctions : ""
  inscriptions ||--o{ passages_infirmerie : ""
  inscriptions ||--o{ mots_parents : ""
  inscriptions ||--o{ bourses : ""
  classes ||--o{ roles_classe : ""
  articles ||--o{ mouvements_stock : ""
  prets ||--o{ pret_lignes : ""
  pret_lignes ||--o{ mouvements_stock : ""
  personnels ||--o{ contrats : ""
  contrats ||--o{ bulletins_paie : ""
  reunions ||--o{ reunion_participants : ""
  clubs ||--o{ club_membres : ""
  activites ||--o{ activite_participants : ""
```

## 13. Couverture des exigences

| Exigences | Tables |
|---|---|
| SOC-15, SOC-16 (v1.1) | calendrier_jours, rapports_cloture, annees_scolaires |
| SOC-01 à SOC-14 | entites, sites, parametres, annees_scolaires, periodes, users, entite_user, codes_activation, journal_audit, evenements_securite, sauvegardes, sequences, messages_sortants, modeles_message ; licence dans un fichier signé |
| STR-01 à STR-08 | cycles, niveaux, series, niveau_serie, options, matieres, programmes, classes, personnels, entite_personnel, matiere_personnel, affectations_enseignement, salles |
| ELV-01 à ELV-12 | eleves, tuteurs, eleve_tuteur, inscriptions, inscription_option, mouvements_classe, pieces_requises, pieces_fournies, documents_delivres, demandes_documents |
| ELV-13 à ELV-16 (v1.1) | mouvements_classe (`type = serie`), parcours_anterieurs, roles_eleve, roles_classe, bourses, remises |
| FIN-01 à FIN-14 | types_frais, grilles_tarifaires, plans_paiement, tranches_plan, obligations, echeances, remises, modes_paiement, sessions_caisse, encaissements, allocations, mouvements_caisse, categories_depense, depenses, relances, demandes_validation |
| EVA-01 à EVA-14 | types_evaluation, regles_calcul, evaluations, notes, resultats, appreciations, banque_appreciations, conseils_classe, decisions_conseil, bulletins, resultats_examen |
| VIE-01 à VIE-10 | creneaux, appels, absences, motifs_absence, types_sanction, motifs_disciplinaires, sanctions, conseils_discipline |
| VIE-11, VIE-12 (v1.1) | passages_infirmerie, visites_medicales, mots_parents, documents_delivres (`carnet_correspondance`) |
| POR-01 à POR-05 | users (`tuteur_id`, `eleve_id`), eleve_tuteur (`acces_portail`, `responsable_financier`), codes_activation, annonces, messages_sortants |
| ENS-01 à ENS-05 | lot L6, décrit au moment de ce lot |
| ETB-01 à ETB-04 (L8) | membres_coges, budgets_coges, operations_coges, reunions, reunion_participants, clubs, club_membres, activites, activite_participants |
| GES-01 à GES-08 (L9) | magasins, articles, mouvements_stock, prets, pret_lignes, inventaires, inventaire_lignes, contrats, bulletins_paie, depenses, parametres |

Chaque exigence des lots L0 à L5 et L7 à L9 a au moins une table. Aucune table n'existe sans exigence.

## Compléments du 30/12/2026 : écoles privées

Migrations additives 000095 à 000097. Rien n'y est supprimé : une erreur s'annule, une pièce se retire.

- `recettes` (par établissement) : recettes hors frais des élèves (catégorie, payeur, montant, mode de règlement), annulées avec un motif. `mouvements_caisse.recette_id` les relie au journal de caisse.
- `tarifs_etat` (par établissement) : montant dû par l'État pour un élève affecté, base du rapport « Dû par l'État ».
- `pieces_personnel` (sans `entite_id` : la fiche du personnel est commune au groupe) : diplôme, autorisation d'enseigner et autres pièces, avec fin de validité et document facultatif. On n'y accède qu'à partir d'une personne de l'établissement courant.
- `conges_personnel` (par établissement) : congés pris sur un contrat, par année scolaire. Les jours gagnés sont calculés (`paie.conges_par_mois`), jamais enregistrés.
- `preinscriptions` (par établissement) : demandes envoyées par les familles depuis la page publique. Une demande ne crée ni élève ni compte ; le secrétariat inscrit, et `inscription_id` garde le lien.

Paramètres : `paie.anciennete` (prime désactivée par défaut) et `paie.conges_par_mois`. Leurs valeurs sont proposées et restent à vérifier par un expert-comptable. Module « sur demande » : `preinscription`.
