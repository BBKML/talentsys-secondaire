# Audit complet — TalentSys Secondaire

> Audit en lecture seule réalisé le 09/12/2026 sur le commit `d50ea2d` (branche de travail locale).
> Seul ce fichier a été créé ; aucun fichier du projet n'a été modifié, aucune migration ni aucun seeder n'a été lancé.
> Avancement : rapport terminé · Phase 0 ✅ · Phase 1 ✅ · Phase 2 ✅ · Phase 3 ✅ · Phase 4 ✅ · Phase 5 ✅
> **Sprint 1 réalisé le 09/12/2026** sur la branche `sprint-1-bloquants` (commits 0130379 à f81fe09) : voir la section « Sprint 1 — suivi » en fin de rapport.
> **Sprint 2 réalisé du 09 au 10/12/2026** sur la branche `sprint-2-conformite-ux` (commits db3ddc2 à 3f22040, S2-11 repris au Sprint 2.1) : voir les sections « Sprint 2 — suivi » et « Sprint 2.1 » en fin de rapport.
> **Sprint 3 réalisé le 10/12/2026** sur la branche `sprint-3-logique-ux-design` (commits 5f1ab18 à 58816e9) : voir la section « Sprint 3 — suivi » en fin de rapport.

## 1. Résumé exécutif
| Axe | Note | En une phrase |
|---|---|---|
| Métier (système ivoirien) | **8/10** | Couverture très large et moteur de calcul exact et paramétrable ; manquent la DRENA, les listes de candidats BEPC / BAC, la dispense EPS annuelle, et les réglages restent à valider sur des bulletins réels (D14). |
| Projet | **7,5/10** | Installation, mise à jour, sauvegardes, import Excel, guides par rôle et démo sont livrés ; plusieurs décisions sont encore « à valider » et l'exploitation sur site reste fragile (copie de sauvegarde, debug). |
| Code | **8,5/10** | Architecture domaine nette, cloisonnement par campus automatique, finances transactionnelles et idempotentes, **690 tests sur 690 réussis** ; un trou : l'historique des notes de l'enseignant. |
| UX | **7,5/10** | Vocabulaire juste, messages clairs, saisie des notes résistante aux coupures ; frictions sur téléphone (absent / dispensé, formulaires longs). |
| Design | **7,5/10** | Système de composants cohérent, contraste contrôlé, bulletins A4 propres ; finitions et en-tête officiel à reprendre. |

**Verdict : prêt avec réserves.** Un premier établissement pilote peut démarrer une fois le Sprint 1 fait et les réglages de calcul validés par écrit avec le censeur.

## 2. Les 10 problèmes les plus graves à corriger avant le déploiement
1. **Réglages de calcul non validés sur des bulletins réels** (D14) : une absence non justifiée vaut 0 par défaut, et une même série de notes donne 8,60 ou 14,33 selon ce réglage (`config/talensys/parametres.php:24-46`, cas 3.3).
2. ✅ **Corrigé au Sprint 1 (c719e2a).** Historique des notes : constat **rectifié**, voir INT-05 (le journal d'audit technique gardait déjà l'avant / après ; il manquait la source, l'écran et l'historique inviolable).
3. ✅ **Corrigé au Sprint 1 (91ee633).** **Sauvegardes en clair et sur le même disque** tant que le mot de passe et la copie externe ne sont pas réglés (`app/Domaine/Socle/Sauvegardes/Sauvegardes.php:44,102`).
4. ✅ **Corrigé au Sprint 2 (510a61b).** **En-tête officiel sans DRENA**, et modifiable seulement dans un fichier de configuration (`config/talensys/general.php:21-25`).
5. ✅ **Corrigé au Sprint 2 (0eb7f81).** **Listes de candidats BEPC / BAC absentes** (`app/Domaine/Evaluations/Services/Examens.php`).
6. ✅ **Corrigé au Sprint 2 (f1c2d83).** **Saisie mobile** : le clavier numérique ne permet pas de taper « a » (absent) ou « d » (dispensé) (`resources/views/livewire/evaluations/saisie.blade.php:65`).
7. ✅ **Corrigé au Sprint 1 (ef6d600).** **Aucune alerte si le mode debug reste actif** en production (`app/Domaine/Socle/Services/EtatSysteme.php`).
8. **Taux de paie « à valider »** par un expert-comptable avant tout bulletin réel (D22, `app/Domaine/Gestion/Paie/Calcul.php:11`).
9. ✅ **Corrigé au Sprint 2 (fd50a06).** **Dispense d'EPS seulement note par note**, pas à l'année (`app/Domaine/Evaluations/Enums/EtatNote.php:11`).
10. **Génération des bulletins dans la requête** à la validation du conseil, lente sur une grosse classe (`app/Domaine/Evaluations/Services/ConseilsClasse.php:128`, `set_time_limit(300)`).

## 3. Tests exécutés pendant l'audit
`php vendor/bin/phpunit` sur la base séparée `talensys_secondaire_test` : **690 tests, 690 réussis, 8 611 vérifications**, en 51 minutes environ (le groupe `performance` est exclu par `phpunit.xml`).

---

## Phase 0 — Cartographie

### Pile et versions (`php artisan about`, `composer.json`)
| Élément | Version / valeur |
|---|---|
| PHP | 8.3.30 (plateforme Composer bloquée à 8.3.0) |
| Laravel | 13.44.1 |
| Livewire | ^4.4 (Alpine fourni par Livewire) |
| Tailwind | 4 (thème « Encre & Craie ») |
| Rôles et permissions | spatie/laravel-permission ^8.5, mode équipes (`entite_id`) |
| PDF | barryvdh/laravel-dompdf ^3.1 |
| Excel | phpoffice/phpspreadsheet ^5.0 |
| Base | MySQL 8 / MariaDB, `utf8mb4_unicode_ci` |
| Fuseau / langue | Africa/Abidjan / fr |
| Mode debug (poste de dev) | **ENABLED** (`APP_ENV=local`) : normal en développement, à couper en production (voir Phase 3) |

### Volumétrie
- **61 238 lignes de PHP** dans `app/`, **136 tables** créées par 65 migrations, **112 modèles**, **134 services**, **117 fichiers de tests** (Feature, Unit, Architecture).
- Base de test séparée : `phpunit.xml` → `DB_DATABASE=talensys_secondaire_test` ; le `TestCase` refuse toute base dont le nom ne finit pas par `_test` (CLAUDE.md).

### Organisation (architecture « domaine »)
`app/Domaine/<Domaine>/{Modeles,Services,Enums,Calcul,Jobs,…}` + écrans Livewire `app/Livewire/<Domaine>` + contrôleurs minces (PDF, exports, fichiers) `app/Http/Controllers` (41 contrôleurs).

| Domaine | Contenu principal |
|---|---|
| Socle | entités (campus), années scolaires, périodes, paramètres, séquences, journal d'audit, sauvegardes, calendrier, clôture d'année, apparence |
| Comptes | connexion, 2FA, activation, mot de passe, rôles |
| Pedagogie | cycles, niveaux, séries, options, matières, programmes (coefficients), classes, salles, personnel, affectations |
| Eleves | élèves, tuteurs, inscriptions, réinscriptions, import Excel, mouvements, documents, bourses, pièces du dossier, rôles de classe |
| Evaluations | types d'évaluation, évaluations, notes, **moteur de moyennes / résultats / décisions** (`Calcul/`), conseils de classe, bulletins, examens BEPC/BAC, verrouillages |
| Finances | frais, grilles tarifaires, plans de paiement, obligations, échéances, remises, caisse (sessions), encaissements, reçus, impayés, relances, dépenses, rapports |
| VieScolaire | appels, absences, motifs, sanctions, conseils de discipline, infirmerie, carnet de correspondance, justifications |
| EmploisDuTemps | créneaux, versions d'EDT, cours planifiés, génération automatique (moteur + jobs) |
| CahierTextes | chapitres, cahier de textes, séances confirmées |
| Enseignants | heures, absences du personnel, rattrapages |
| Communication | messages sortants (SMS / e-mail), modèles, annonces, notifications |
| Portail | espace parents / élèves |
| VieEtablissement | COGES, réunions, clubs, activités |
| Gestion | stock, prêts, contrats, paie |
| Bibliotheque | ressources numériques, exemplaires, emprunts |

### Routes (`routes/web.php`, 413 lignes)
- **Publiques** (sans connexion) : vérification de documents par QR `routes/web.php:146-151` (débit limité), activation `:154`, logos `:158-159`, réinitialisation de mot de passe `:162`, photo d'accueil `:166`, connexion `:170-173`.
- **Authentifiées** `:176` → middleware `compte` → portail familles `:181-205` (21 routes) ; espace personnel `:212` avec `deuxfacteurs`, `entite`, `inactivite`.
- Chaque écran a un middleware `can:<permission>` sauf une liste explicite d'écrans qui contrôlent eux-mêmes (`/campus :248`, `/prets :259`, `/emplois-du-temps :278`, `/heures-enseignants :282`, `/portail/apercu :284`, `/eleves/{eleve}/photo :288`, `/conseils*` `:338-347`, `/discipline :366`) : vérifiés en Phase 3.
- Regroupement : paramètres (15), élèves / parents / inscriptions (≈20), notes / conseils / bulletins / résultats (≈25), vie scolaire / discipline (≈15), finances (≈20), gestion (paie, stock, COGES, réunions, clubs ≈25), utilisateurs / sauvegardes / journal (8), portail (21).

### Rôles livrés (`config/talensys/roles.php`) et permissions (`config/talensys/permissions.php`, 147 clés)
| Rôle | Nb de permissions | | Rôle | Nb |
|---|---|---|---|---|
| super_administrateur | 147 (toutes, d'office) | | surveillant (éducateur) | 18 |
| directeur | 63 | | professeur_principal | 14 |
| censeur | 43 | | enseignant | 12 |
| administrateur | 42 | | caissier | 11 |
| comptable | 30 | | infirmier, magasinier | 5 |
| secretaire | 28 | | tresorier_coges | 2 |
| parent, eleve | 0 (portail) | | bibliothecaire, gestionnaire_roles | 1 |

Les rôles sont modifiables par établissement (rôles personnalisés + « droits d'un rôle livré », `routes/web.php:397-401`). Pas de rôle « surveillant général » distinct (voir Phase 1).

### Établissement (multi-campus) et année scolaire
- **Multi-campus natif** : table `entites` (siège + campus) ; 64 des 112 modèles portent le trait `AppartientAUneEntite` (`app/Domaine/Socle/Concerns/AppartientAUneEntite.php:18-37`) : **global scope** de lecture `ParEntiteScope` et refus d'écriture hors de l'entité active (`:39-44`). Un test d'architecture bloque tout modèle d'entité sans ce trait (CLAUDE.md, `tests/Architecture`).
- Les données de niveau groupe (élèves, tuteurs, personnel, comptes, référentiels, années) n'ont pas d'`entite_id` (choix documenté : un élève peut changer de campus).
- **Année scolaire** : `AnneesScolaires::creer / activer / cloturer / rouvrir` (`app/Domaine/Socle/Services/AnneesScolaires.php:26,159,180,194`), périodes trimestre ou semestre (`TypePeriode`, `:60-105`), clôture contrôlée et rapport de clôture (`ClotureAnnee.php:57-175`). Le filtrage par année est **explicite** (colonne `annee_scolaire_id` sur classes, inscriptions, évaluations…), pas de global scope d'année.

---

## Phase 1 — Logique métier (système éducatif ivoirien)

### 1.1 Structure pédagogique
| Point | Statut | Preuve |
|---|---|---|
| Cycles 1er / 2nd avec examen BEPC / BAC | ✅ | `database/referentiels/cote-d-ivoire.php:14-15` |
| Niveaux 6e → Tle, niveau suivant chaîné | ✅ | `database/referentiels/cote-d-ivoire.php:20-26` |
| Séries A (2nde), C, A1, A2, D | ✅ | `cote-d-ivoire.php:31-35` |
| Séries techniques E, F, G | ✅ **corrigé au Sprint 3 (5668e9e)** : F1–F4, G1, G2 et B ajoutées au référentiel, désactivées par défaut (à activer selon l'établissement). Constat initial : ⚠️ livrées **désactivées** et non détaillées (pas de F1–F4, G1–G2, ni de série B) | `cote-d-ivoire.php:36-38` |
| Classes multiples par niveau (6e1, 6e2…) | ✅ | table `classes`, `app/Domaine/Pedagogie/Services/Classes.php` |
| Coefficients par **niveau ET série**, par année et par campus | ✅ | `database/migrations/2026_11_30_000009_create_programmes_table.php:18-29` (unicité niveau + série + matière) |
| Matière facultative | ✅ | `programmes.est_facultative` `:25` ; calcul « bonus » ou « normale » paramétrable `config/talensys/parametres.php:35` |
| EDHC, arts plastiques, éducation musicale | ✅ | `cote-d-ivoire.php:52,58,59` ; volumes `config/talensys/grille-officielle.php:76-80` |
| LV2 (espagnol / allemand) à partir de la 4e, exclusives | ✅ | options `cote-d-ivoire.php:42-43` (`groupe_exclusif`), volumes `grille-officielle.php:44-52` |
| EPS et **dispensés** | ✅ **corrigé au Sprint 2 (fd50a06)** : dispense par matière, à la période ou à l'année, avec motif et pièce. Constat initial : ⚠️ dispense **note par note** seulement (« d » à chaque évaluation) ; pas de dispense annuelle sur certificat médical qui retire l'élève de toutes les évaluations d'EPS | `app/Domaine/Evaluations/Enums/EtatNote.php:11`, `Notes.php:120` ; dispense annuelle NON TROUVÉE |
| Note de conduite | ✅ matière de nature « conduite », donnée par la vie scolaire / le conseil | `app/Domaine/Pedagogie/Enums/NatureMatiere.php:9`, `cote-d-ivoire.php:60` |
| Année active, clôture, réouverture motivée, archivage | ✅ | `app/Domaine/Socle/Services/AnneesScolaires.php:159,180,194`, `ClotureAnnee.php:57-175` |
| Passage d'année sans perte d'historique | ✅ inscription par année (`unique(eleve_id, annee_scolaire_id)`), reprise de structure | migration `…000011…` (inscriptions), `Pedagogie/Services/RepriseStructure.php`, `Eleves/Services/Reinscriptions.php:55` |

### 1.2 Élèves
| Point | Statut | Preuve |
|---|---|---|
| Matricule interne + **matricule national MENA** (unique, facultatif) | ✅ | `…000011_create_eleves_et_inscriptions_tables.php` : `matricule` unique, `matricule_national` nullable unique |
| État civil, photo, santé, contact d'urgence | ✅ | même table `eleves` |
| Plusieurs tuteurs, 2 téléphones, contact prioritaire, responsable financier, SMS | ✅ | tables `tuteurs`, `eleve_tuteur` |
| Téléphone du tuteur **unique** dans toute la base | ⚠️ deux parents qui partagent un même numéro (fréquent) ne peuvent pas être saisis comme deux tuteurs | `tuteurs.telephone ->unique()` (même migration) |
| Affecté / non affecté, référence de la décision d'affectation | ✅ | `app/Domaine/Eleves/Enums/StatutAffectation.php:8-9`, `inscriptions.ref_decision_affectation` |
| Nouveau / redoublant / transfert entrant | ✅ | `TypeInscription.php:7-9`, `inscriptions.redoublant` |
| Boursier entier / demi (État), bourse d'établissement | ✅ | `TypeBourse.php:8-11` |
| Transfert sortant, abandon, radiation, exclusion, réintégration | ✅ | `TypeDepart.php:7-11`, `Mouvements.php:163,196,214` |
| Changement de classe en cours d'année (notes conservées) | ✅ notes rattachées à l'inscription, pas à la classe | `Mouvements.php:40-71`, `Evaluations/Services/Resultats.php:134-135` |
| Changement de série validé par le directeur | ✅ | `Mouvements.php:76` |
| Doublons (homonymes) : blocage sauf confirmation | ✅ nom + prénoms + date de naissance | `app/Domaine/Eleves/Services/Eleves.php:33-60` |

### 1.3 Notes et évaluations
| Point | Statut | Preuve |
|---|---|---|
| Types IE, IO, DS, Composition, TP avec poids par défaut | ✅ | `cote-d-ivoire.php:88-92` |
| Pondération paramétrable, méthode A (directe) ou B (par type) | ✅ | `MoteurMoyennes.php:20-24`, `parametres.php:26` |
| Barème ≠ 20 et conversion sur 20 | ✅ | `evaluations.bareme` ; `MoteurMoyennes.php:62` |
| Pas de saisie (0,25 / 0,5 / 1) et contrôle du barème | ✅ | `Notes.php:112-136`, `parametres.php:23` |
| Trimestres **ou** semestres, avec dates | ✅ | `app/Domaine/Socle/Enums/TypePeriode.php:7-8`, `AnneesScolaires.php:60-105` |
| Calcul exact (bcmath, 24 décimales), **arrondi seulement à l'affichage**, notes en `DECIMAL(5,2)` | ✅ | `MoteurMoyennes.php:26,97-104`, migration `notes.valeur decimal(5,2)` |
| Absent **justifié** et dispensé exclus du calcul | ✅ | `MoteurMoyennes.php:64` |
| Absent **non justifié** = 0 | ⚠️ paramétrable (« zero » / « exclue ») mais **0 par défaut** : à faire confirmer par le client | `parametres.php:28`, `MoteurMoyennes.php:63` |
| Moyenne générale = Σ(moy × coef) / Σ coef des matières notées ; matière NC retirée | ✅ | `MoteurResultats.php:43-75` |
| Seuil « non classé » (% de coefficients notés) | ✅ paramétrable (50 %) | `parametres.php:33`, `MoteurResultats.php:66-70` |
| Moyenne annuelle : moyenne pondérée des périodes **ou** par matières | ✅ paramétrable ; poids de chaque période en base. **S1-01 (contre-expertise, corrigé au Sprint 1, 0130379)** : les poids par défaut étaient égaux ; ils valent désormais 1-2-2 pour les trimestres, formule écrite sur le PV | `parametres.php:43`, `ResultatsAnnuels.php:100-158` |
| Rang avec ex-aequo (« 2e ex », rang suivant sauté), calculé sur la valeur imprimée | ✅ | `MoteurMoyennes.php:116-138` |
| Moyenne de classe, plus forte, plus faible, nb ≥ 10 | ✅ | `MoteurMoyennes.php:146-169` |
| Appréciations par matière (banque) et générale | ✅ | `Evaluations/Services/Appreciations.php`, `banque_appreciations` |
| Tableau d'honneur / Encouragements / Félicitations, Avertissement / Blâme travail | ✅ seuils paramétrables (12 / 14 / 16 ; 8,5 / 7) | `parametres.php:37-38`, `MoteurResultats.php:99-125` |
| Avertissement / Blâme **conduite** | ✅ décision du conseil (`sanction_conduite`), un blâme de conduite supprime la distinction | `SeancesConseil.php:172`, `MoteurResultats.php:101` |
| **Verrouillage** par période et classe après conseil, déverrouillage motivé et journalisé | ✅ | `Evaluations/Services/Verrouillages.php:43-75`, contrôle à chaque saisie `Notes.php:40` |
| Historique des notes | ✅ **corrigé au Sprint 1 (c719e2a)**, constat rectifié (voir INT-05). Constat initial : ⚠️ **seules les corrections du censeur** (motif, avant / après) vont au journal ; une note **modifiée ou effacée par l'enseignant** lui-même, même après la fin de l'évaluation, n'écrase que `saisie_par / saisie_le` (simple indicateur `modifiee_apres_fin`) | `Notes.php:63-78,142-147` |
| Décisions de fin d'année (admis, redouble, autorisé à redoubler, réorienté, exclu) proposées puis motivées si différentes | ✅ seuils paramétrables | `MoteurDecisions.php:186-202`, `parametres.php:44-46`, `DecisionAnnuelle.php:8-12` |
| Orientation fin de 3e vers une série de 2nde | ✅ `serie_orientation_id` reprise à la réinscription | `ConseilsClasse.php:107,290`, `Reinscriptions.php:55` |
| Résultats BEPC / BAC saisis par élève | ✅ | `Evaluations/Services/Examens.php:31` |

### 1.4 Bulletins et documents
| Point | Statut | Preuve |
|---|---|---|
| En-tête République de Côte d'Ivoire / Union – Discipline – Travail / Ministère | ✅ | `config/talensys/general.php:21-25`, `pdf/evaluations/bulletins.blade.php:50-53` |
| **DRENA**, IEPP / code établissement MENA | ✅ **corrigé au Sprint 2 (510a61b)** : écran Paramètres › En-tête. Constat initial : ❌ NON TROUVÉ (ni colonne dans `entites`, ni ligne d'en-tête) ; l'en-tête n'est modifiable que dans un fichier de configuration, pas à l'écran | migration `entites` ; `general.php:21` |
| Logo, nom, adresse, téléphone, n° d'autorisation | ✅ | `bulletins.blade.php:55-63` |
| Matricule, statut affecté, régime, redoublant, effectif, rang, moyennes, appréciations, assiduité | ✅ | `bulletins.blade.php:70-90, 83-160` |
| Signature, cachet, **QR de vérification** publique | ✅ | `bulletins.blade.php:~218-236`, route `bulletins.verification` `routes/web.php:150` |
| Bulletin figé, versions et bulletin rectificatif | ✅ | `BulletinsController.php:28-34`, `bulletins.blade.php:66-68` |
| Bulletin annuel | ✅ | `bulletins.blade.php:64-65` |
| Génération en masse (une classe = un PDF) | ✅ synchrone (voir Phase 3 performance) | `BulletinsController.php:19-26`, `Bulletins.php:137` |
| Reçu, certificat de scolarité, attestation, certificat de sortie, fiche d'inscription, carte scolaire, parcours | ✅ | `resources/views/pdf/documents/*`, `pdf/finances/recu.blade.php` |
| Listes de classe (alphabétique, appel, notes vierge), PV de conseil, fiches de décision, tableau d'honneur, palmarès | ✅ | `pdf/listes/*`, `pdf/evaluations/*`, `routes/web.php:376-381` |
| **Listes de candidats BEPC / BAC** (export pour la DECO) | ✅ **corrigé au Sprint 2 (0eb7f81)** : format générique paramétrable, le format officiel DECO reste à fournir. Constat initial : ❌ NON TROUVÉ : seule la saisie des résultats existe | `Examens.php` (méthodes `classes`, `saisir`) |

### 1.5 Vie scolaire
| Point | Statut | Preuve |
|---|---|---|
| Appel par demi-journée ou par séance, absences et retards en **minutes**, heure d'arrivée | ✅ | tables `appels`, `absences` (`minutes`, `heure_arrivee`) ; `parametres.php` `vie_scolaire.mode_appel` |
| Justification (motif, pièce), justification en ligne par les parents | ✅ | `absences.motif_absence_id/justificatif_chemin`, `VieScolaire/Services/JustificationsEnLigne.php` |
| Alerte aux parents | ✅ | `VieScolaire/Jobs/PrevenirAbsents.php`, `absences.parent_notifie_le`, récapitulatif planifié `routes/console.php:31` |
| Sanctions graduées, validation du directeur pour l'exclusion, conseil de discipline, convocation, courrier | ✅ | `cote-d-ivoire.php:127-131`, `routes/web.php:368-373` |
| Emploi du temps (manuel + génération automatique), cahier de textes visé, affectations enseignant ↔ matière ↔ classe | ✅ | `EmploisDuTemps/*`, table `cahier_textes` (`vise_par`), `affectations_enseignement` |
| Rôle distinct « surveillant général » | ⚠️ un seul rôle `surveillant` ; adaptable par rôle personnalisé | `config/talensys/roles.php` |

### 1.6 Finances
| Point | Statut | Preuve |
|---|---|---|
| Frais par niveau, série, **statut d'affectation** et régime | ✅ | `grilles_tarifaires` (`statut_affectation`, `regime`, unicité) |
| Frais annexes : cantine, transport, tenue, assurance, examen, activités, fournitures | ✅ | `cote-d-ivoire.php:75-83` |
| **COGES** comme frais à encaisser auprès des familles | ✅ **corrigé au Sprint 1 (f81fe09)** : type de frais « COGES » (COG, facultatif) préchargé. Constat initial : ⚠️ module COGES distinct (budget, opérations, reçus) mais pas de type de frais COGES préchargé | `cote-d-ivoire.php:75-83` ; `VieEtablissement/Coges` |
| Plans de paiement, échéances, remises, bourses | ✅ | tables `plans_paiement`, `tranches_plan`, `echeances`, `remises` |
| Espèces, **Orange Money, MTN MoMo, Moov Money, Wave** (référence obligatoire et unique), virement, chèque | ✅ | `cote-d-ivoire.php:160-166`, `Encaissements.php:121,164` |
| Reçu numéroté unique, jamais supprimé, annulation motivée **avec validation** | ✅ | `encaissements` (`unique(entite_id, numero_recu)`, `annule_le/annule_par/motif`), `Encaissements.php:367-440` ; aucun `delete()` sur les encaissements |
| Idempotence (double clic, connexion qui coupe) | ✅ | `encaissements.cle_idempotence` unique, `Encaissements.php:139-142` |
| Impayés, relances, caisse journalière (sessions, écart commenté) | ✅ | `Finances/Services/Impayes.php`, `relances`, `SessionsCaisse.php`, `parametres.php:17` |
| Montants entiers (`BIGINT`), format « 150 000 F CFA » | ✅ (symbole « F CFA » configurable) | `app/Domaine/Socle/Support/Montant.php:11-16`, `general.php:28-31` |

### 1.7 Communication
| Point | Statut | Preuve |
|---|---|---|
| E-mail aux familles (file d'attente, relance automatique) | ✅ | `Communication/Jobs/EnvoyerMessage.php`, `routes/console.php:40` |
| SMS | ⚠️ présent mais **désactivé depuis la v1.1** (décision D18), passerelle HTTP générique | `general.php:44-60` |
| **WhatsApp** | ✅ **corrigé au Sprint 2 (428ac8e)** : lien wa.me pré-rempli, sans API payante. Constat initial : ❌ NON TROUVÉ | `Communication/Services/LienWhatsApp.php` |
| Espace parents / élèves (notes, bulletins, reçus, solde, absences, justification, annonces, bibliothèque) | ✅ | `routes/web.php:181-205`, `PortailController` |

**Bilan Phase 1** : la couverture métier est très large et le moteur de calcul est sérieux (exact, paramétrable, testé). Écarts : DRENA absent, en-tête non modifiable à l'écran, listes de candidats aux examens absentes, historique incomplet des notes de l'enseignant, dispense EPS annuelle absente, séries techniques à compléter, WhatsApp absent, absence non justifiée à 0 par défaut à confirmer.

---

## Phase 2 — Gestion de projet

### 2.1 Matrice de couverture fonctionnelle
| Besoin | Module / écran | Statut |
|---|---|---|
| Cycles, niveaux, séries, classes | Paramètres › Niveaux et séries, Classes | ✅ séries techniques : corrigé au Sprint 3 (5668e9e) |
| Coefficients par niveau et série | Classes › Programme | ✅ |
| Matières EDHC, LV2, EPS, conduite, facultatives | Paramètres › Matières, Programme | ✅ dispense annuelle : corrigé au Sprint 2 (fd50a06) |
| Année active, clôture, passage | Paramètres › Années, Clôture ; Inscriptions › Réinscriptions | ✅ |
| Fiche élève, tuteurs, statuts | Élèves › Fiche, Inscriptions › Nouvelle | ✅ |
| Doublons, transfert, départ | Fiche élève (mouvements), inscription | ✅ |
| Saisie des notes en grille, hors connexion | Notes › Saisie, modèle Excel | ✅ |
| Moyennes, rangs, distinctions, sanctions | Conseils de classe (moteur `Calcul/`) | ✅ paramétrable, ⚠️ à confirmer sur bulletins réels (D14) |
| Verrouillage et historique des notes | Conseil (verrouillage), Journal | ⚠️ historique des modifications de l'enseignant absent |
| Décisions de fin d'année, orientation | Conseil de fin d'année, Examens | ✅ |
| Bulletins période / annuel, en masse, QR | Conseils › Bulletins | ✅ ; DRENA ✅ corrigé au Sprint 2 (510a61b) |
| Documents (certificats, attestations, fiches, cartes) | Documents | ✅ |
| Listes de classe, PV, palmarès, tableau d'honneur | Classes, Résultats | ✅ |
| Listes de candidats BEPC / BAC | Élèves › Exports › Candidats | ✅ corrigé au Sprint 2 (0eb7f81) |
| Appel, absences en heures, justification, alertes | Appel, Vie scolaire, portail | ✅ |
| Sanctions, conseil de discipline, convocations | Discipline | ✅ |
| Emploi du temps (auto), cahier de textes | Emplois du temps, Cahier de textes | ✅ |
| Frais, grilles par statut, échéancier, remises, bourses | Frais, Bourses | ✅ |
| Caisse, Mobile Money, reçus, annulation validée | Caisse, Validations | ✅ |
| Impayés, relances, rapports financiers, dépenses | Impayés, Rapports, Dépenses | ✅ |
| E-mail, SMS, notifications | Paramètres › Communication, Annonces, Courriers | ✅ e-mail ; ⚠️ SMS désactivé ; WhatsApp ✅ corrigé au Sprint 2 (428ac8e) |
| Portail parents / élèves | Portail | ✅ |
| COGES, réunions, clubs, stock, prêts, paie, bibliothèque | Modules dédiés | ✅ (paie : taux « à valider » D22) |
| Multi-campus, tableau de bord groupe | Campus, Groupe | ✅ |

### 2.2 Travail inachevé
| Recherche | Résultat | Preuve |
|---|---|---|
| `TODO`, `FIXME`, `HACK` dans `app/`, `resources/views`, `routes`, `config` | **Aucun** | recherche sur tout le code |
| Liens morts `href="#"` | 2, **volontaires** (fermeture du menu du portail sans JavaScript) | `resources/views/layouts/portail.blade.php:161,166` |
| Routes sans contrôleur | Aucune : chaque route pointe un contrôleur ou un composant existant | `routes/web.php` (86 routes classiques + écrans Livewire), `route:list` sans erreur |
| Faux contenu (lorem, example.com) | ✅ **corrigé au Sprint 1 (f81fe09)**. Constat initial : aucun dans les écrans ; seul `DatabaseSeeder` est resté le **gabarit Laravel** (crée `test@example.com`) | `database/seeders/DatabaseSeeder.php:19-22` |
| Décisions « à valider » encore ouvertes | Taux de paie (D22), volumes horaires de la grille officielle, rôles de rattrapage d'appel, relance des e-mails (CA-SOC-02), réglages ⚠ du §6 (D14) | `app/Domaine/Gestion/Paie/Calcul.php:11`, `config/talensys/grille-officielle.php:11`, `config/talensys/roles.php:25`, `config/talensys/general.php:42`, `config/talensys/parametres.php:24` |

### 2.3 Prêt pour la production ?
| Élément | Statut | Preuve |
|---|---|---|
| Import Excel des élèves (+ archive de photos) | ✅ | `app/Livewire/Inscriptions/Import.php:50,107`, `Eleves/Services/ImportEleves.php` |
| Import des notes (Excel) | ✅ | `Evaluations/Services/ImportNotes.php` |
| Import de l'**historique** des années précédentes (notes, bulletins) | ⚠️ seulement les moyennes reportées d'un élève transféré | `ConseilsClasse.php:207` (`reporterMoyenne`) |
| Sauvegarde automatique (22 h, option toutes les 6 h), rotation, restauration contrôlée | ✅ | `routes/console.php:21-28`, `app/Console/Commands/Restaurer.php` |
| Sauvegarde **chiffrée** et copie hors du serveur | ✅ **corrigé au Sprint 1 (91ee633)** : mot de passe exigé à l'installation, archive en clair refusée en production, alertes. Constat initial : ⚠️ seulement si `TALENSYS_SAUVEGARDE_MOT_DE_PASSE` et `TALENSYS_SAUVEGARDE_COPIE` sont renseignés ; sinon archive en clair sur le même disque | `Socle/Sauvegardes/Sauvegardes.php:44,102`, `phpunit.xml` (variables) |
| Installation guidée (`talensys:installer`), mise à jour avec sauvegarde préalable (`talensys:mettre-a-jour`) | ✅ | `README.md` (Installation, Mise à jour), `app/Console/Commands/Installer.php:28-39` |
| `.env.example` sûr (`APP_ENV=production`, `APP_DEBUG=false`, sessions chiffrées) | ✅ | `.env.example` |
| Alerte si le mode debug reste actif en production | ✅ **corrigé au Sprint 1 (ef6d600)**. Constat initial : ❌ NON TROUVÉE (l'écran d'état du système ne le contrôle pas) | `Socle/Services/EtatSysteme.php` |
| Documentation d'installation et d'exploitation, guides par rôle (8) | ✅ | `docs/guides/installation.md`, `exploitation.md`, `docs/guides/roles/*.md`, aide intégrée `/aide` |
| Jeu de démonstration, refusé en production et sur une base utilisée | ✅ **corrigé au Sprint 3 (58816e9)** : mot de passe tiré au hasard à chaque génération, affiché une seule fois. Constat initial : mot de passe commun connu `Demo-2026!` | `Socle/Demonstration/JeuDemonstration.php:56,108-111` |
| Paramétrage initial (référentiels ivoiriens idempotents) | ✅ | `Pedagogie/Services/ChargeurReferentiels.php:31-57`, `talensys:referentiels` |
| Tests automatisés | ✅ 117 fichiers ; **690 / 690 réussis** pendant l'audit | `tests/` |

### 2.4 Risques principaux pour le premier client
1. **Calculs non confrontés aux bulletins réels** (D14) : méthode de moyenne, absence non justifiée = 0, moyenne annuelle, seuils. Une erreur visible sur les bulletins du 1er trimestre ruinerait la confiance.
2. **Conformité administrative** : DRENA absente de l'en-tête, pas de listes de candidats aux examens.
3. **Exploitation sur site** : sauvegardes en clair sur le même disque si personne ne règle la copie externe ; planificateur Windows à configurer à la main ; debug laissé actif sans alerte.
4. **Paie** : taux CNPS / ITS « à valider » par un expert-comptable (D22) avant tout bulletin de paie réel.
5. **Volume de fonctionnalités** très large pour un premier déploiement : risque de formation et de support ; il faut ouvrir les modules par étapes.

### 2.5 Checklist de mise en production
- [ ] `.env` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` en `https://`, `SESSION_SECURE_COOKIE=true` si HTTPS.
- [ ] HTTPS (obligatoire si accès depuis l'extérieur, D17).
- [ ] `TALENSYS_SAUVEGARDE_MOT_DE_PASSE` et `TALENSYS_SAUVEGARDE_COPIE` (disque externe ou NAS) renseignés, puis **restauration testée** une fois.
- [ ] Tâche planifiée `schedule:run` chaque minute, vérifiée le lendemain (sauvegarde de 22 h présente).
- [ ] PHP : `upload_max_filesize=100M`, `post_max_size=100M` ; Nginx `client_max_body_size 100m`.
- [ ] Serveur d'e-mails testé depuis Paramètres › Communication.
- [ ] Logo, cachet, signataire, n° d'autorisation de chaque campus ; en-tête officiel vérifié.
- [ ] Réglages des évaluations (§6) validés **par écrit** par le censeur, avec un bulletin réel recalculé à la main.
- [ ] Coefficients et volumes horaires validés par le censeur.
- [ ] Grilles tarifaires (affectés / non affectés) validées par le comptable.
- [ ] Comptes nominatifs créés, aucun compte de démonstration sur la base réelle.
- [x] `DatabaseSeeder` : ne crée plus de compte et refuse la production (Sprint 1, f81fe09).
- [ ] Service Windows de la file d'attente (NSSM) et Planificateur de tâches ; **vérifiés le lendemain** (S1-05, guide d'installation § 5 et § 7).
- [ ] **Onduleur** sur le serveur : une coupure de courant peut abîmer la base.

---

## Phase 3 — Revue de code senior

### 3.1 Sécurité
| ID | Gravité | Constat | Preuve | Impact | Correction proposée | Effort |
|---|---|---|---|---|---|---|
| SEC-01 | 🟢 Conforme | Cloisonnement par campus **automatique** (global scope + refus d'écriture hors entité), imposé par un test d'architecture | `Socle/Concerns/AppartientAUneEntite.php:18-44` | Un compte d'un campus ne lit pas les données d'un autre | — | — |
| SEC-02 | 🟢 Conforme | IDOR du portail : chaque accès d'un parent passe par `Portail::enfant` ou vérifie le lien tuteur ↔ élève, sinon 404 | `PortailController.php:63-96,149-160`, `MotsParents.php:97-107`, `ClubsEtActivites.php:273-281` | Un parent ne voit pas l'enfant d'un autre | — | — |
| SEC-03 | 🟢 Conforme | Écrans sans middleware `can:` (EDT, prêts, conseils, discipline, campus) : contrôle fait dans le contrôleur ou le composant | `EmploiDuTempsController.php:24-30`, `PortailController.php:231`, `routes/web.php:247-248` | — | — | — |
| SEC-04 | 🟢 Conforme | Pas de `$guarded = []` ; tous les modèles déclarent `$fillable` | recherche sur `app/` (0 occurrence de `guarded = []`) | Pas d'affectation de masse | — | — |
| SEC-05 | 🟢 Conforme | `{!! !!}` limités à du contenu maîtrisé : CSS de couleurs validées `#RRVVBB`, Markdown des guides avec `html_input => strip`, SVG du QR généré | `Socle/Services/Apparence.php:67-91`, `app/Livewire/Aide.php:52-53`, `resources/views/finances/recu.blade.php:102` | Pas de XSS stocké | — | — |
| SEC-06 | 🟢 Conforme | SQL brut uniquement avec des fragments constants ou des liaisons `?` | `Finances/Services/Impayes.php:177-191`, `Audit/Journal.php:61` | Pas d'injection SQL | — | — |
| SEC-07 | 🟢 Conforme | Uploads : type et taille contrôlés, images **réencodées** (GD), archive ZIP lue entrée par entrée sans extraction sur disque | `PortailController.php:102`, `Comptes/Services/Profils.php:42-46`, `Eleves/Services/ImportEleves.php:168-203` | Pas de fichier exécutable déposé | — | — |
| SEC-08 | 🟢 Conforme | Connexion : verrouillage du compte (5 essais / 15 min) + limite par poste (10 / min), 2FA, en-têtes de sécurité, HSTS en HTTPS | `config/talensys/general.php:36-40`, `Livewire/Comptes/Connexion.php:42-58`, `Http/Middleware/EnTetesSecurite.php:16-23` | — | — | — |
| SEC-09 | ✅ Corrigé au Sprint 3 (58816e9) : `script-src 'self'` + nonce par page, `'unsafe-eval'` pour Alpine, `object-src 'none'`, cadres limités aux vidéos intégrées ; aucune violation sur 14 écrans dans Chrome — 🟡 Mineur | Pas de `Content-Security-Policy` | `EnTetesSecurite.php` (absente) | Défense en profondeur contre le XSS absente | CSP compatible Livewire / Alpine (`script-src 'self'` + nonce) | M |
| SEC-10 | ✅ Corrigé au Sprint 1 (ef6d600) — 🟡 Mineur | Aucune alerte quand `APP_DEBUG=true` en production (le poste audité tourne en debug, ce qui est normal en développement) | `php artisan about` (Debug Mode ENABLED), `EtatSysteme.php` | Traces d'erreur et chemins visibles si l'installateur oublie | Contrôle dans l'état du système + bandeau rouge pour le super administrateur | S |
| SEC-11 | ✅ Corrigé au Sprint 1 (91ee633) — 🟠 Majeur | Sauvegardes **non chiffrées par défaut** et stockées sur le même disque si la copie n'est pas réglée | `Socle/Sauvegardes/Sauvegardes.php:44,102` | Fuite de données d'élèves mineurs (santé, téléphones) en cas de vol du PC ; perte totale si le disque meurt | Rendre le mot de passe obligatoire à l'installation, alerter tant que la copie externe n'est pas réglée | S |
| SEC-12 | 🔵 Suggestion | Mot de passe commun des comptes de démonstration connu | `JeuDemonstration.php:56` | Faible : la démo est refusée en production | Le générer au hasard et l'afficher | S |

### 3.2 Intégrité des données
| ID | Gravité | Constat | Preuve | Impact | Correction proposée | Effort |
|---|---|---|---|---|---|---|
| INT-01 | 🟢 Conforme | Encaissement : transaction, verrous `lockForUpdate` sur l'inscription, l'élève, la session et les échéances ; clé d'idempotence ; référence Mobile Money unique | `Finances/Services/Encaissements.php:128-171`, migration `encaissements` | Pas de double reçu, pas de doublon de transaction Mobile Money | — | — |
| INT-02 | 🟢 Conforme | Pas de suppression logique ni physique des pièces comptables : annulation datée, motivée, validée | `Encaissements.php:367-440` | Traçabilité financière | — | — |
| INT-03 | 🟢 Conforme | Clés étrangères `RESTRICT`, unicités (programme, inscription par année, numéro de reçu, note par élève et évaluation) | migrations citées en Phase 1 | Pas d'orphelin, pas de doublon | — | — |
| INT-04 | 🟢 Conforme | Bulletins de classe générés à la validation, figés, contrôlés par **empreinte SHA-256** avant chaque impression | `Evaluations/Services/Bulletins.php:137-158` | Un bulletin modifié sur le disque est refusé | — | — |
| INT-05 | ✅ Corrigé au Sprint 1 (c719e2a) — 🟠 Majeur | **Constat rectifié** : le modèle `Note` utilise le trait `Journalise` (`Evaluations/Modeles/Note.php:27`), donc le journal d'audit technique gardait déjà l'avant / après de chaque création, modification et suppression. Ce qui manquait : la source (écran, collage, import, hors connexion), un historique lisible sur la grille, et une garantie d'inviolabilité. Constat initial erroné : « modification ou effacement non journalisé » | `Evaluations/Services/Notes.php:63-78,142-147` | Risque de fraude ou de litige (« ma note a changé ») sans preuve | Journaliser toute modification d'une note existante (avant / après / auteur), au moins après la fin de l'évaluation | S |
| INT-06 | ⏸️ Arrêté au Sprint 2 (impact sur la connexion à expliquer, aucune modification) — 🟡 Mineur | Téléphone du tuteur unique dans toute la base | migration `tuteurs.telephone unique` | Un couple qui partage un numéro ne peut pas être saisi deux fois | Autoriser le doublon avec avertissement, ou rattacher les deux parents à un même contact | M |
| INT-07 | 🔵 Suggestion | Pas de global scope d'année : le filtrage par `annee_scolaire_id` est explicite partout | ex. `ClotureAnnee.php:82` | Risque d'oubli dans un futur écran | Garder, mais ajouter un test sur les écrans de listes | S |

### 3.3 Calculs : centralisation et cas chiffrés
La logique est **centralisée** dans trois classes pures, sans base de données : `app/Domaine/Evaluations/Calcul/MoteurMoyennes.php`, `MoteurResultats.php`, `MoteurDecisions.php`, avec leurs tests unitaires (`tests/Unit/MoteurMoyennesTest.php`, `MoteurResultatsTest.php`, `MoteurDecisionsTest.php`). Aucune duplication trouvée dans les contrôleurs ou les vues.

**Cas 1 — moyenne d'une matière, méthode B (par type), absent non justifié = 0 (réglage par défaut)**
Poids : IE = 1, DS = 2, Composition = 2. Notes : IE 12 et 16, DS « absent », Composition 14,5.
- Moyenne IE = (12 + 16) / 2 = 14 ; DS = 0 ; Composition = 14,5.
- Moyenne = (14×1 + 0×2 + 14,5×2) / 5 = 43 / 5 = **8,60**.
- Avec « absence exclue » : (14×1 + 14,5×2) / 3 = 43 / 3 = 14,333… → **14,33**.
- Code : `MoteurMoyennes.php:63` (0 ou exclu), `:81-94` (par type), `:98-104` (arrondi) → mêmes résultats. **L'écart 8,60 / 14,33 montre que ce réglage doit être validé par le client.**

**Cas 2 — moyenne générale avec dispensé et facultative**
Français 11 (coef 3), Maths 9,5 (coef 3), EPS dispensé toute la période → NC (coef 1), Arts plastiques 15 (coef 1, facultative en bonus).
- Points = 11×3 + 9,5×3 = 61,5 ; bonus = (15 − 10)×1 = 5 → 66,5.
- Coefficients notés = 6 → moyenne = 66,5 / 6 = 11,083… → **11,08**.
- Part des coefficients notés = 6 / 7 = 85,7 % ≥ 50 % → **classé**.
- Code : `MoteurResultats.php:49-74` → identique.

**Cas 3 — rang avec ex-aequo**
Moyennes imprimées 14,25 ; 12,50 ; 12,50 ; 11,00 ; NC → **1er, 2e ex, 2e ex, 4e, non classé**.
- Code : `MoteurMoyennes.php:116-138` (rang = 1 + nombre strictement supérieur, « ex » si égalité, NC ignoré) → identique.
- Calcul fait sur la valeur **imprimée** : deux élèves à 12,504 et 12,496 seront tous deux « 12,50 · 2e ex », ce qui est cohérent avec ce que lit le parent.

### 3.4 Performance
| ID | Gravité | Constat | Preuve | Correction | Effort |
|---|---|---|---|---|---|
| PERF-01 | 🟢 Conforme | Bulletins de classe pré-générés à la validation du conseil : l'impression ne recalcule rien | `Bulletins.php:137-158` | — | — |
| PERF-02 | 🟢 Conforme | Résultats : notes chargées en une requête par période (`whereIn`), pas de N+1 | `Evaluations/Services/Resultats.php:134-137` | — | — |
| PERF-03 | 🟢 Conforme | Listes paginées ; impayés calculés en SQL agrégé (`SUM`, `GROUP BY`) | `Finances/Services/Impayes.php:177-191`, `Livewire/Finances/Impayes.php:237` | — | — |
| PERF-04 | 🟢 Conforme | Index sur les colonnes de recherche (nom, date, entité + date…), files d'attente pour e-mails, absences, EDT, sauvegardes | migrations ; `Communication/Jobs`, `VieScolaire/Jobs`, `EmploisDuTemps/Jobs` | — | — |
| PERF-05 | ✅ Corrigé au Sprint 2 (049cca2) — 🟡 Mineur | Génération des bulletins à la validation du conseil faite **dans la requête** (pas en file) | `ConseilsClasse` (validation) / `Bulletins` | Classe de 90 élèves sur un PC modeste : attente de plusieurs dizaines de secondes | Passer la génération en tâche de fond avec une barre de progression, comme l'EDT | M |
| PERF-06 | 🔵 Suggestion | Impayés : toutes les lignes calculées puis paginées en mémoire | `Livewire/Finances/Impayes.php:237` | Sans effet jusqu'à quelques milliers d'élèves | Paginer en SQL si un groupe dépasse 5 000 élèves | M |

### 3.5 Qualité
- Architecture domaine nette : écrans → services → modèles, avec un **test d'architecture** qui interdit l'écriture en base depuis un écran (CLAUDE.md, `tests/Architecture`).
- Contrôleurs minces (PDF, fichiers), messages d'erreur métier en français (`RegleMetierException`).
- PHPStan niveau 5 et Pint exigés (CLAUDE.md).
- Dette relevée :
  - ✅ `DatabaseSeeder` laissé au gabarit Laravel : corrigé au Sprint 1 (f81fe09) ;
  - ✅ corrigé au Sprint 3 (58816e9) : calcul en `bcmath` alors que la convention CLAUDE.md cite `brick/math` ; CLAUDE.md décrit désormais les deux (bcmath pour les notes, brick/math pour la paie, le Coges et le suivi des familles), déclarés dans `composer.json` ;
  - quelques styles en ligne dans des écrans (`resources/views/livewire/accueil.blade.php:146`), contraires à la convention du projet ;
  - ✅ faute de typographie « l’annulation; il » (`Encaissements.php:374`) : corrigée au Sprint 1 (f81fe09).

---

## Phase 4 — Expérience utilisateur (utilisateurs non techniciens)

> Parcours simulés en lisant les routes, les composants et les vues : les nombres de clics sont des **estimations d'après le code**, à confirmer par un essai réel sur poste et sur téléphone Android.

### 4.1 Parcours par persona
| Persona / tâche | Chemin (code) | Écrans · clics estimés | Points forts | Frictions |
|---|---|---|---|---|
| **Secrétaire** — inscrire un nouvel élève avec ses parents | `/inscriptions/nouvelle` → `NouvelleInscription` (une seule page : Élève, Responsable(s), Scolarité, Année précédente facultative, Récapitulatif des frais) | 1 écran · ≈ 17 champs + « Inscrire » | Page unique, homonymes signalés, frais calculés avant validation, tuteur retrouvé par son téléphone | Formulaire long sur téléphone ; le téléphone unique empêche deux parents sur un même numéro (INT-06) |
| Secrétaire — réinscrire un ancien | `/inscriptions/reinscriptions` (décision du conseil + série d'orientation reprises) | 1 écran · 2–3 clics par élève | Classe de destination proposée selon la décision | — |
| Secrétaire — changer un élève de classe | Fiche élève → mouvement (`Mouvements::changerDeClasse`) | 2 écrans · ≈ 4 clics | Notes conservées, motif facultatif, message clair si le niveau diffère | Le changement de série passe par une validation du directeur (voulu) |
| **Caissier** — encaisser un versement Mobile Money et imprimer le reçu | `/caisse` : ouvrir la session (fond de caisse) → rechercher l'élève (nom, matricule ou **téléphone du parent**) → montant, mode, **référence** → reçu | 1 écran · ≈ 6 clics | Répartition automatique sur les échéances, référence obligatoire et unique, double clic sans effet (idempotence) | La session de caisse doit être ouverte chaque jour : bien l'expliquer en formation |
| Comptable — impayés d'une classe | `/impayes` filtre `classeId` et ancienneté | 1 écran · 2 clics | Relances groupées | — |
| **Enseignant sur smartphone** — composition de 60 élèves | `/notes` → évaluation → `SaisieNotes` | 2 écrans · 60 saisies + Entrée | Case par élève, **Entrée = élève suivant**, enregistrement en quittant la case, collage d'une colonne Excel, **file d'attente locale si le réseau coupe** (`resources/js/app.js:47-83`), modèle Excel hors connexion | Clavier `inputmode="decimal"` (`saisie.blade.php:65`) : sur beaucoup de claviers Android, les lettres « a » (absent) et « d » (dispensé) **ne sont pas accessibles** sans changer de clavier |
| **Éducateur** — absences du jour | `/appel` | 1 écran · 1 toucher par absent + « Valider » | « Tous présents par défaut : touchez un nom… » (`appel.blade.php:2`), retard au 2e toucher, parents prévenus en file d'attente | — |
| **Censeur** — bulletins d'une classe | `/conseils` → conseil → valider → `bulletins.classe` (PDF unique) | 3 écrans · ≈ 5 clics | Bulletins figés, rectificatif versionné, QR de vérification | Validation lente pour une grosse classe (PERF-05) |
| Directeur — tableau de bord | `/` (`Accueil`), `/groupe`, `/campus` | 1 écran | Indicateurs par rôle, demandes à valider, finances par campus | — |
| **Parent** — notes et solde | `/portail` → enfant → rubriques | 2 écrans · 2 clics | Pages légères sans JavaScript, reçus, bulletins, justification d'absence en ligne | — |

### 4.2 Critères transverses
| ID | Gravité | Constat | Preuve | Impact | Correction proposée | Effort |
|---|---|---|---|---|---|---|
| UX-01 | 🟢 Conforme | Vocabulaire de l'école ivoirienne, **aucun mot anglais** dans les écrans (Submit, Cancel, Save… : 0 occurrence) | recherche dans `resources/views` | — | — | — |
| UX-02 | 🟢 Conforme | Messages d'erreur humains qui disent comment corriger, « (facultatif) » au lieu d'astérisques | ex. `Encaissements.php:109-171`, `Notes.php:129-136` | — | — | — |
| UX-03 | 🟢 Conforme | Confirmations avant actions dangereuses : 110 `x-ui.confirmation` | recherche dans `resources/views/livewire` | — | — | — |
| UX-04 | 🟢 Conforme | États vides (142 `x-ui.etat-vide`) ; chargement géré par le bouton commun (`wire:loading`, bouton désactivé) | `resources/views/components/ui/bouton.blade.php:16-18` | — | — | — |
| UX-05 | 🟢 Conforme | Recherche d'élève **sans accents ni majuscules** (collation), mots dans n'importe quel ordre, par matricule, matricule national ou téléphone du parent | `Eleves/Services/RechercheEleves.php:11-35` | — | — | — |
| UX-06 | ✅ Corrigé au Sprint 3 (4806cf0) : « Vous cherchiez peut-être : » (clé phonétique, recherche Ctrl K, liste des élèves, caisse) ; 5 000 élèves en 0,1 s — 🟡 Mineur | Recherche **sans tolérance aux fautes** : « Kouame » trouve bien « Kouamé » (collation), mais « Kwame » ou « Kouhamé » ne le trouvent pas | `RechercheEleves.php:31` (`LIKE %mot%`) | Les homonymes mal orthographiés ne sont pas retrouvés | Ajouter une recherche phonétique (SOUNDEX ou métaphone adapté au français) en second passage | M |
| UX-07 | ✅ Corrigé au Sprint 2 (f1c2d83) — 🟠 Majeur | Saisie sur téléphone : le clavier numérique ne propose pas « a » / « d » | `resources/views/livewire/evaluations/saisie.blade.php:65` | L'enseignant ne peut pas marquer un absent sans changer de clavier | Deux boutons « Abs. » et « Disp. » sur la ligne de l'élève (mobile seulement) | S |
| UX-08 | ✅ Corrigé au Sprint 3 (81d2453) : cibles de 44 px sur téléphone, tableaux à défilement horizontal — 🟡 Mineur | Boutons de 40 px de haut (`h-10`) | `bouton.blade.php:3` | Cible un peu petite sur téléphone (44–48 px recommandés) | `h-11` sur mobile | S |
| UX-09 | 🟢 Conforme | Montants « 150 000 F CFA » (espace insécable fine) ; dates jj/mm/aaaa dans les écrans et PDF | `Socle/Support/Montant.php:11-16`, ex. `grille.blade.php` `format('d/m/Y')` | — | — | — |
| UX-10 | ✅ Corrigé au Sprint 1 (f81fe09) — 🟡 Mineur | Faute de typographie dans un message de caisse | `Encaissements.php:374` (« l’annulation; il ») | Image de finition | « l’annulation : il » | S |

---

## Phase 5 — Design

| ID | Gravité | Constat | Preuve | Correction | Effort |
|---|---|---|---|---|---|
| DES-01 | 🟢 Conforme | Système de composants unique `x-ui.*` (19 composants : bouton, champ, sélecteur, panneau, panneau latéral, confirmation, état vide, onglets…), une seule action principale par écran | `resources/views/components/ui/` | — | — |
| DES-02 | ✅ Corrigé au Sprint 1 (f81fe09) ; pastille du compteur corrigée au Sprint 3 (17a9dc7), test bloquant sur le texte < 14 px — 🟢 Conforme | Texte de 14 px minimum : seulement 4 exceptions (pastille de compteur 11 px, mois d'un calendrier en `text-xs`, deux lignes du portail) | `livewire/notifications/cloche.blade.php:6`, `portail/enfant.blade.php:448`, `layouts/portail.blade.php:60,176` | Porter le mois du calendrier à 14 px | S |
| DES-03 | 🟢 Conforme | Couleur de campus refusée si le contraste avec le blanc est < 4,5 (WCAG AA) | `Socle/Services/Apparence.php:90-91` | — | — |
| DES-04 | 🟢 Conforme | Charte bleue « Encre & Craie », personnalisable par campus | `resources/css/app.css`, `Apparence.php:67-75` | — | — |
| DES-05 | ✅ Corrigé au Sprint 3 (17a9dc7) : boutons icône seule limités à « Fermer » et aux menus (test bloquant) ; zoom du lecteur libellé — 🟡 Mineur | Icônes : la plupart ont un libellé visible ; 115 `aria-label` dont une partie sur des boutons icône seule (« Fermer », menus) | recherche `aria-label` | Vérifier qu'aucun bouton d'action métier n'est une icône seule | S |
| DES-06 | ✅ Corrigé au Sprint 3 (17a9dc7) : composant `x-ui.jauge` (`<progress>`), aucun `style=` dans les écrans (test bloquant) — 🟡 Mineur | Styles en ligne dans des écrans (barre de progression de l'accueil, rapports imprimables) | `livewire/accueil.blade.php:146`, `finances/rapport.blade.php:18,38`, `finances/releve.blade.php:22-25` | Utiliser `<progress>` ou des utilitaires, comme sur la page Campus | S |
| DES-07 | 🟢 Conforme | Impression : bulletins A4 avec marges fixées, saut de page par élève, police embarquée, QR, cachet et signature | `pdf/evaluations/bulletins.blade.php:6-40` | — | — |
| DES-08 | ✅ Corrigé au Sprint 2 (510a61b) — 🟠 Majeur | En-tête des documents non modifiable à l'écran et sans DRENA | `config/talensys/general.php:21-25` | Écran Paramètres › Établissement : 3 à 5 lignes d'en-tête + DRENA + code MENA | M |

### Écrans à reprendre, par priorité
1. **Saisie des notes sur téléphone** (UX-07) : écran le plus utilisé par le plus grand nombre de comptes.
2. **En-tête des documents officiels** (DES-08) : visible par chaque famille sur chaque bulletin.
3. ✅ (049cca2) **Validation du conseil de classe** (PERF-05) : attente sans retour visuel sur une grosse classe.
4. ✅ (d940220) **Nouvelle inscription sur téléphone** : formulaire long, à découper en étapes repliables sur petit écran.
5. ✅ (81d2453, 17a9dc7) **Finitions** : textes < 14 px, styles en ligne, boutons de 40 px.

---

## Quick wins (moins de 30 minutes, fort effet)
1. ✅ (f1c2d83) **Boutons « Abs. » / « Disp. »** sur chaque ligne de la saisie des notes, sur téléphone (UX-07).
2. ✅ (c719e2a) **Journaliser toute modification d'une note existante** (avant / après / auteur) dans `Notes::tracer` (INT-05).
3. ✅ (ef6d600) **Alerte « mode debug actif »** dans l'état du système et sur l'accueil du super administrateur (SEC-10).
4. ✅ (91ee633) **Alerte « sauvegardes non chiffrées / sans copie externe »** sur l'écran Sauvegardes (SEC-11, partie alerte).
5. ✅ (f81fe09) Remplacer `DatabaseSeeder` par un appel à `ChargeurReferentiels` ou le vider (2.2).
6. ✅ (f81fe09) Corriger « l’annulation; il » (UX-10) et porter les textes < 14 px à 14 px (DES-02).
7. ✅ (f81fe09) Ajouter le type de frais **COGES** au jeu de référentiels ivoiriens (1.6).

## Plan d'action en 3 sprints
| Sprint | Objectif | Contenu |
|---|---|---|
| **Sprint 1 — bloquants et sécurité** (≈ 1 semaine) — ✅ **réalisé le 09/12/2026** sauf la checklist sur site et la validation D14 | Pouvoir confier les données réelles | S1-01 moyenne annuelle 1-2-2 ; S1-05 surveillance des tâches de fond ; INT-05 historique des notes ; SEC-11 sauvegardes chiffrées obligatoires + alerte de copie externe ; SEC-10 alerte debug ; checklist 2.5 déroulée sur le serveur du client ; **validation écrite des réglages §6 (D14)** avec un bulletin réel recalculé à la main |
| **Sprint 2 — métier et UX critiques** (≈ 2 semaines) | Conformité ivoirienne et usage quotidien | DES-08 en-tête modifiable + DRENA + code MENA ; listes de candidats BEPC / BAC ; dispense EPS annuelle ; UX-07 saisie mobile ; PERF-05 génération des bulletins en tâche de fond ; séries techniques si un lycée technique est visé ; INT-06 téléphone partagé |
| **Sprint 3 — design et confort** (≈ 1 semaine) | Finition | UX-06 recherche phonétique ; UX-08 boutons 44 px ; DES-02, DES-05, DES-06 ; SEC-09 CSP ; inscription en étapes repliables sur téléphone ; WhatsApp (lien `wa.me` pré-rempli, sans API payante) si le client le demande |

## Questions métier à valider avec le client
1. **Absence non justifiée à une évaluation** : compte 0 (réglage actuel) ou retirée du calcul ? (Cas chiffré 3.3 : 8,60 contre 14,33.)
2. **Moyenne d'une matière** : méthode par type (B, actuelle) ou directe (A) ? Poids IE / DS / Composition (1 / 2 / 2) ?
3. **Moyenne annuelle** : moyenne des trimestres à poids égaux (actuel), 3e trimestre doublé, ou moyenne annuelle par matière ?
4. **Seuils** : Tableau d'honneur 12, Encouragements 14, Félicitations 16 ; Avertissement < 8,5, Blâme < 7 ; admission 10, exclusion < 8,5, un redoublement par cycle : conformes à votre règlement intérieur ?
5. **Seuil « non classé »** : 50 % des coefficients notés ?
6. **Matière facultative** : seuls les points au-dessus de 10 comptent (actuel) ?
7. **Arrondi** : 2 décimales au demi supérieur ?
8. **EPS** : un élève dispensé à l'année doit-il apparaître « Dispensé » sur le bulletin, sans coefficient ?
9. **En-tête** : quelles lignes exactes (DRENA, IEPP, code établissement, n° d'autorisation) ?
10. **Examens** : format des listes de candidats demandé par la DECO ou la DRENA ?
11. **Séries** : le client a-t-il des séries techniques (F1–F4, G1–G2) ou la série B ?
12. **Paie** : qui valide les taux CNPS / ITS (D22) avant le premier bulletin de paie ?
13. **WhatsApp** : souhaité ? (Le SMS est désactivé depuis la v1.1, D18.)
14. **Téléphone partagé** par les deux parents : cas fréquent chez vous ?

---

## Sprint 1 — suivi (09/12/2026, branche `sprint-1-bloquants`)

| Tâche | Commit | Statut |
|---|---|---|
| **S1-01** (ajout de la contre-expertise) Moyenne annuelle : poids 1-2-2 par défaut en trimestres, bouton « Appliquer 1-2-2 » journalisé et refusé après le conseil de fin d'année, formule sur le PV | 0130379 | ✅ corrigé au Sprint 1 ; semestres 1-1 **à valider** |
| **S1-02** Historique complet des notes (INT-05, constat rectifié) : table `historique_notes`, source, panneau « Modifiée », permission `notes.historique` | c719e2a | ✅ corrigé au Sprint 1 |
| **S1-03** Sauvegardes chiffrées obligatoires (SEC-11) : mot de passe exigé à l'installation, archive en clair refusée en production, alertes, seuil 36 h | 91ee633 | ✅ corrigé au Sprint 1 |
| **S1-04** Alerte « mode de diagnostic actif » (SEC-10) | ef6d600 | ✅ corrigé au Sprint 1 |
| **S1-05** (ajout de la contre-expertise) Tâches de fond sous Windows : battements de cœur du planificateur et de la file, alertes, guide NSSM et Planificateur de tâches, onduleur | a26c839 | ✅ corrigé au Sprint 1 |
| **S1-06** Petites corrections : seeder, COGES, ponctuation, textes à 14 px | f81fe09 | ✅ corrigé au Sprint 1 |

**S1-05 — constat ajouté.** E-mails, alertes aux parents, génération des emplois du temps et sauvegardes passent par le planificateur (`routes/console.php`) et la file d'attente. Sans `schedule:run` chaque minute, tout s'arrêtait sans aucun signal à l'écran (`EtatSysteme.php` ne contrôlait que le nombre de tâches). À noter : le planificateur lance déjà lui-même un ouvrier de file chaque minute (`queue:work --stop-when-empty`) ; le service NSSM rend le traitement immédiat et résistant aux redémarrages.

---

## Sprint 2 — suivi (09/12/2026, branche `sprint-2-conformite-ux`)

| Tâche | Commit | Statut |
|---|---|---|
| **S2-01** Consultation des notes en lecture seule pour le directeur et le censeur (`notes.consulter`) | db3ddc2 | ✅ corrigé au Sprint 2 |
| **S2-02** Serveur Windows : redémarrage détecté et signalé, commande `talensys:verifier-serveur`, guide d'installation §5 et checklist imprimable | f958e39 | ✅ corrigé au Sprint 2 ; checklist à dérouler sur site |
| **S2-03** Saisie sur téléphone (UX-07) : boutons « Abs. » / « Disp. » de 44 px, état écrit en toutes lettres, compteur fixe | f1c2d83 | ✅ corrigé au Sprint 2 |
| **S2-04** En-tête officiel (DES-08) : DRENA, IEPP, code MENA, 3 à 5 lignes modifiables à l'écran, aperçu et bulletin d'essai | 510a61b | ✅ corrigé au Sprint 2 ; lignes par défaut **à valider** |
| **S2-05** Dispense d'une matière à la période ou à l'année (EPS et autres), « Dispensé » sur le bulletin sans coefficient | fd50a06 | ✅ corrigé au Sprint 2 ; règle de couverture **à valider** ; `eleves.dispenser` donné au censeur et au directeur au Sprint 2.1 (5d64ec2) |
| **S2-06** Listes de candidats BEPC / BAC avec contrôle des anomalies, Excel et PDF | 0eb7f81 | ✅ corrigé au Sprint 2 ; format officiel DECO **absent** (format générique paramétrable) |
| **S2-07** Rapports au ministère : état des affectés du mois, statistiques effectifs et âges, Excel et PDF | 5b5f055 | ✅ corrigé au Sprint 2 ; formats officiels et ÉcoleMédia **absents** (format générique) |
| **S2-08** WhatsApp sans API payante : lien wa.me pré-rempli (fiche élève, impayés, absences du jour, reçu, convocation), modèles modifiables, clic noté « préparé » dans l'historique | 428ac8e | ✅ corrigé au Sprint 2 ; modèles par défaut **à valider** |
| **S2-09** Bulletins en tâche de fond (PERF-05) : file d'attente, progression « 23 sur 64 », échec et relance sans doublon, `set_time_limit` retiré | 049cca2 | ✅ corrigé au Sprint 2 |
| **S2-10** Modules activables par établissement : écran Paramètres › Modules, dépendances contrôlées, menus/routes/droits/tâches planifiées coupés, données conservées, démarrage pilote | 3f22040 | ✅ corrigé au Sprint 2 ; modules pilotes et dépendances **à valider** |
| **S2-11** Téléphone partagé par deux parents (INT-06) | 204d6c3 | ✅ corrigé au Sprint 2.1 : contact et compte séparés |
| **S2-12** Rang par matière sur le bulletin, désactivé par défaut (même règle que le rang général, dispensé sans rang) | 9436ea6 | ✅ corrigé au Sprint 2 ; désactivation par défaut **à valider** (docs/validation-censeur.md absent) |

**Déploiement du Sprint 2** : une seule commande, `php artisan talensys:mettre-a-jour` (sauvegarde, puis migrations 000062 à 000065, puis rôles et droits, dont `etablissement.entete`, `eleves.dispenser`, `rapports.ministere`, `notes.consulter` et `modules.gerer` ; vérifié par `MiseAJourTest`). Ne pas lancer `migrate` ni `talensys:roles` séparément.

## Sprint 2.1 — corrections avant fusion (10/12/2026, branche `sprint-2-conformite-ux`)

| Tâche | Commit | Statut |
|---|---|---|
| **1** Protection de la base : `GardeBase` refuse `migrate`, `db:seed` et les commandes qui effacent (`migrate:fresh`, `db:wipe`…) sur une base dont le nom ne finit pas par `_test`, sauf `talensys:installer`, `talensys:mettre-a-jour` et `talensys:demo` ; même règle dans le `TestCase` ; commande en lecture seule `talensys:verifier-base` ; règle n° 1 dans CLAUDE.md. Base principale vérifiée : cohérente, 3 migrations en attente (000063 à 000065), aucune inconnue | 5058916 | ✅ corrigé au Sprint 2.1 |
| **2** Documentation : la mise à jour passe par `php artisan talensys:mettre-a-jour` (sauvegarde, migrations, rôles) ; test : les droits du Sprint 2 sont installés par cette seule commande | 0f85b49 | ✅ corrigé au Sprint 2.1 |
| **3** Portail des familles : rubriques et adresses masquées selon les modules actifs de l'établissement de l'enfant (notes, frais, caisse, absences, discipline, cahier de textes, emploi du temps, clubs, réunions, bibliothèque ; portail désactivé : aucun enfant visible) | b5ec53a | ✅ corrigé au Sprint 2.1 |
| **4** Dépendances des modules : conservées caisse → frais (`Encaissements::encaisser` impute sur les échéances), paie → caisse (`Paie::payer` → `Depenses::enregistrer`, droit `depenses.creer`), heures des enseignants → emplois du temps (`HeuresEnseignants::seances`) ; retirées clubs → frais, stock → frais, cahier de textes → emplois du temps, paie → heures des enseignants ; démarrage pilote avec appel par demi-journée | b0c9e14 | ✅ corrigé au Sprint 2.1 |
| **5** `eleves.dispenser` donné au censeur et au directeur | 5d64ec2 | ✅ corrigé au Sprint 2.1 |
| **6** S2-11 corrigé : contact et compte séparés. Plusieurs fiches peuvent porter un même numéro (migration 000066) ; « même personne » proposé seulement si le nom est proche ; avertissement et journal quand un numéro déjà utilisé est saisi ; un compte portail et un message par numéro, nom du compte modifiable ; la clôture ne ferme plus le portail : fermeture le lendemain de la date limite (31/10 par défaut, 6 h) ou action manuelle, journalisées ; réinscription non bloquante (Confirmé / Modifié / À vérifier plus tard) | 204d6c3 | ✅ corrigé au Sprint 2.1 (réglages par défaut à valider) |
| **6b** Accueil du secrétariat : alerte 7 jours avant la date limite (singulier/pluriel, liste des familles), puis résumé après la fermeture | bc89ed4 | ✅ |
| **7** Rapport d'audit rangé dans `docs/audits/` | (ce commit) | ✅ |

## Sprint 3 — suivi (10/12/2026, branche `sprint-3-logique-ux-design`)

Les branches des Sprints 1, 2 et 3 ne sont pas encore fusionnées dans `main`.

| Tâche | Commit | Statut |
|---|---|---|
| **S3-01** Tests plus rapides : paratest (6 processus, une base `_test_<n>` chacun), schéma SQL des tests (`talensys:schema-tests`), droits installés une fois par processus | 5f1ab18 | ✅ corrigé au Sprint 3 : de 75–90 min à 14–18 min |
| **S3-02** Année témoin : moyennes, rangs et décisions d'une classe recalculés à la main | 418f55d | ✅ aucun écart entre le calcul à la main et le code (coefficients de test, à remplacer par ceux du client) |
| **S3-03** Contrôles de cohérence avant le conseil de classe (matière à coefficient sans note : validation bloquée) | 3560293 | ✅ corrigé au Sprint 3 |
| **S3-04** Séries techniques F1–F4, G1, G2 et B, désactivées par défaut | 5668e9e | ✅ corrigé au Sprint 3 |
| **S3-05** Accueil « Que voulez-vous faire ? » : tuiles par rôle (6 au plus) | e00c434 | ✅ corrigé au Sprint 3 |
| **S3-06** Recherche phonétique (UX-06) | 4806cf0 | ✅ corrigé au Sprint 3 |
| **S3-07** Nouvelle inscription en étapes sur téléphone | d940220 | ✅ corrigé au Sprint 3 ; fiche élève inchangée (déjà en onglets), **à valider** |
| **S3-08** Cibles de 44 px et tableaux défilants (UX-08) | 81d2453 | ✅ corrigé au Sprint 3 |
| **S3-09** Aide intégrée « Comment faire ? » sur six écrans | 41ac943 | ✅ corrigé au Sprint 3 |
| **S3-10** Design system documenté (`docs/design.md`), jauge, contrastes AA, tests bloquants (DES-02, DES-05, DES-06) | 17a9dc7 | ✅ corrigé au Sprint 3 |
| **S3-11** PDF : bulletin de 15 matières sur une page, reçu A5 sur une page, numéro de page sur le bulletin, exemples dans `docs/captures/pdf/` | 30b9e13 | ✅ corrigé au Sprint 3 ; appréciations libres très longues : débordement possible |
| **S3-12** Captures d'écran 390 et 1366 px (`node scripts/captures-ecrans.mjs`, index `docs/captures/INDEX.md`, dossier non versionné) | 3291772 | ✅ |
| **S3-13** CSP (SEC-09), mot de passe de démonstration aléatoire, test des listes de l'année active, CLAUDE.md aligné sur bcmath | 58816e9 | ✅ corrigé au Sprint 3 ; pagination SQL des impayés **non faite** (somme déjà en SQL, tri en PHP : à valider) |

**Suite complète en fin de sprint** : 851 tests, 851 réussis, 9 729 vérifications, en 17 min 52 s (`php artisan test --parallel --processes=6`). Pint, PHPStan niveau 5 et `npm run build` passent.

**Déploiement du Sprint 3** : aucune migration, aucune permission, aucune variable `.env` nouvelle ; `php artisan talensys:mettre-a-jour` suffit. `composer audit` signale des avis moyens sur `laravel/framework` (corrigés en 13.46) et `nesbot/carbon`, et faibles sur `guzzlehttp/guzzle` : mise à jour des dépendances à décider.

### Sprint 3 — corrections après validation (11/12/2026)

| Point | Commit | Statut |
|---|---|---|
| **1** Contrôles avant conseil : blocage seulement si aucun élève qui suit la matière (classe, ou groupe de l'option) n'a de note ; élève seul sans note : avertissement nominatif, NC dans la matière, règle du seuil de coefficients | d0c5136 | ✅ ; les 6 tests modifiés en S3-03 restent modifiés : le groupe Espagnol LV2 s'y réduit à une élève sans note, donc bloqué par cette même règle |
| **2** Appréciation générale : 300 caractères au plus, compteur pendant la saisie ; bulletin de 15 matières avec 300 caractères sur une page (migration 000067, colonne élargie) | 69b0db1 | ✅ |
| **3** Fiche élève à 390 px : onglets défilants non coupés ; deux débordements de page corrigés (actions de panneau, texte pour lecteur d'écran dans les tableaux) | 366ae37 | ✅ |
| **4** Sécurité : laravel/framework 13.46.0, nesbot/carbon 3.15.2, guzzlehttp/guzzle 8.7.0 ; `composer audit` sans avis | 4d45364 | ✅ ; suite complète : 859 tests réussis en 17 min 41 s |
| **5** Réinscription sans choix présélectionné pour la confirmation des numéros | 16cbfe3 (Sprint 2.1) | ✅ vérifié |

**Déploiement** : `php artisan talensys:mettre-a-jour` (migration 000067 : `appreciations.texte` passe de 255 à 300 caractères, sans perte).
