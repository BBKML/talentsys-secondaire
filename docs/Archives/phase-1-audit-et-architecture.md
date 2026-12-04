# TalentSys Secondaire — Phase 1
## Audit de TalentSys Supérieur et proposition d'architecture

*Date : 29/11/2026 · Périmètre : `Talensys_Superieur/` · Statut : à valider avant la Phase 2*

**Méthode.** Analyse statique complète du code (architecture, migrations, modèles, services, contrôleurs, routes, vues), requêtes **en lecture seule** sur la base locale `talensys_superieur`, tentative d'exécution des tests unitaires. **Aucun fichier de TalentSys Supérieur n'a été modifié.**

---

## 1. Synthèse

TalentSys Supérieur est un ERP Laravel riche et réellement opérationnel, dont plusieurs mécanismes (paiements, audit, sécurité des comptes, clôture d'année) sont mûrs et méritent d'être repris. En revanche, il n'est **pas une bonne base de code à copier** pour le secondaire :

1. **Le cœur pédagogique est indissociable du LMD/BTS.** UE, ECUE, crédits, sessions de rattrapage, repêchage et délibérations sont présents dans plus de 120 fichiers. Le service de calcul des notes fait 5 156 lignes.
2. **L'interface ne peut pas servir de socle** à l'exigence UX de TalentSys Secondaire. On compte 101 entrées de menu, 6 229 attributs `style=""` en ligne et des fenêtres modales dans 157 vues. Tailwind est compilé dans le navigateur à chaque page, et il n'existe que 3 composants Blade partagés.
3. **Le modèle de données a été corrigé a posteriori** : 466 migrations, 332 clés étrangères encore en `CASCADE` dans la base, des notes stockées en `DOUBLE`.
4. **Le contrôle d'abonnement distant bloque toute l'application** s'il échoue (politique dite « fail-closed »). Ce mécanisme ne convient pas à un logiciel vendu avec son code source et installé chez le client.

**Recommandation :** créer TalentSys Secondaire comme un **projet neuf**, avec sa propre base de données et son propre modèle métier. On y **porte de façon sélective** une dizaine de mécanismes éprouvés du Supérieur, qui sont listés au §5.1.

---

## 2. Fiche technique de l'existant

| Élément | Constat |
|---|---|
| Framework | Laravel 11.55, PHP déclaré `^8.3` |
| Base de données | MySQL 8.4 — 230 tables, 466 migrations |
| Code applicatif | 91 contrôleurs, 220 modèles, 83 services, 14 middlewares, ~190 Form Requests |
| Vues | 425 fichiers Blade (~89 000 lignes) |
| Routes | 1 065 routes web, 392 clés de permission distinctes sur les routes, 467 permissions en base |
| Front | Tailwind exécuté dans le navigateur (`public/js/tailwind.cdn.js`), Alpine.js, Remix Icons. La chaîne Vite + Tailwind 4 est configurée mais inutilisée (`resources/js/app.js` est vide). |
| PDF / Excel | barryvdh/laravel-dompdf (~50 modèles PDF), PhpSpreadsheet (22 services d'export) |
| Authentification | 3 gardes (`web`, `etudiant`, `enseignant`) et 3 tables de comptes distinctes. Aucun compte parent. |
| Tâches planifiées | Rappels d'échéances de paiement et d'évaluations, synchronisation des heures, rappels d'abonnement |
| Tests | 67 fichiers, ~223 tests (essentiellement Feature, sur une vraie base MySQL avec `RefreshDatabase`) |
| Intégrations | billing_app (abonnement), Zoom, Jitsi JaaS |

---

## 3. Forces à conserver

- **Encaissement fiable** (`FinanceService::storePaiement`) : transaction, contrôle de dépassement du solde, ventilation FIFO sur les tranches, facture et écriture comptable automatiques dans la même transaction. Un paiement n'est jamais supprimé : il est annulé avec un motif.
- **Journal d'audit générique** (`Models/Concerns/LogsActivity`) : il enregistre l'avant/après de chaque modification et l'auteur, quel que soit son type de compte.
- **Sécurité des comptes** : verrouillage après plusieurs échecs, limite de tentatives par e-mail et IP, changement de mot de passe imposé, politique de mot de passe propre à chaque établissement, en-têtes HTTP de sécurité, refus de démarrer si `APP_DEBUG=true` en production, table `security_event`.
- **Cycle de vie de l'année scolaire** (`AnneeScolaireService`) : création, activation, clôture et réouverture, duplication des classes, frais, périodes, modalités et matières.
- **Conventions de permissions documentées** (`CLAUDE.md`, `Support/OngletsMenu`) : une source unique pour le menu et les permissions, une permission par action réelle, l'import couvert par « créer », l'export toujours séparé.
- **Vérification d'authenticité des documents par QR code** (`EtudiantQrService`, page publique `verification-etudiant`).
- **Utilitaires** : `NombreEnLettres` (montant en lettres sur les reçus), `FormulesExcel`, détection des doublons à l'import (`VerifieDoublonEtudiant`).
- **Discipline de documentation** : les décisions sont commentées dans le code. Cette habitude est à conserver.

---

## 4. Problèmes détectés

| # | Sévérité | Constat (preuve) | Conséquence pour Secondaire |
|---|---|---|---|
| P1 | **Haute** | Le cloisonnement par établissement est **manuel** : 1 782 clauses `where('etablissement_id', …)`, sans portée globale. Un test `ComptaHoraireIdorTest` existe, ce qui indique qu'une faille d'accès par identifiant (IDOR) a déjà été corrigée. | Appliquer une **portée globale automatique** (*global scope*) et des Policies : un oubli ne doit jamais exposer les données d'un autre établissement. |
| P2 | **Haute** | Fichiers personnels déposés dans **`public/uploads`** (dossiers PDF, CV, **signatures**, lettres d'admission). Ils sont accessibles par URL sans authentification ; seul le nom de fichier en UUID les protège. | Tous les fichiers dans `storage/app/private`, servis par une route qui vérifie les droits. |
| P3 | **Haute** | **332 clés étrangères en `CASCADE`** dans la base réelle. Exemples : supprimer un mode de paiement supprime l'historique des paiements correspondants ; supprimer une matière supprime ses notes. Seules `statut` et `annee_scolaire` ont été corrigées a posteriori. | `RESTRICT` par défaut sur toute donnée métier. Archivage plutôt que suppression. |
| P4 | Moyenne | Notes et moyennes en **`DOUBLE`** (`notes.note`, `moyenne_etudiants.moyenne`). | Avec des nombres flottants, les arrondis et la détection des ex-æquo deviennent peu fiables. Il faut `DECIMAL` et un calcul en décimal exact. |
| P5 | Moyenne | Le **matricule** est généré par comptage (code année + 3 chiffres). Il est plafonné à 999 par an et entre en collision dès qu'un élève est supprimé. | Table de séquences verrouillée (`lockForUpdate`). |
| P6 | Moyenne | Lors d'un encaissement, le solde restant est lu **sans verrou** sur l'échéancier. Deux validations simultanées, par exemple un double clic, peuvent dépasser le solde. | Verrouiller l'échéancier avant le calcul et rendre la requête idempotente. |
| P7 | Moyenne | 31 envois d'e-mails **synchrones**, aucun mis en file d'attente. | Un serveur SMTP lent ou absent bloque l'inscription ou le paiement en cours. Toutes les notifications doivent passer par la file d'attente. |
| P8 | Moyenne | **Contrôle d'abonnement distant en mode « fail-closed »** sur chaque requête web (cache de 10 min). | Si billing_app est injoignable, l'école est bloquée. Ce mécanisme est incompatible avec une installation autonome. |
| P9 | Moyenne | **Installation non reproductible** : les lignes de référence `statut` ne sont pas créées par les migrations, et l'id `1` est écrit en dur dans le code. Les tests les insèrent à la main. | Une installation neuve doit fonctionner avec une seule commande. Utiliser des *enums* PHP plutôt qu'une table `statut`. |
| P10 | Moyenne | `composer.lock` exige **PHP ≥ 8.4.1** (Symfony 8.1), alors que `composer.json` déclare `^8.3`. Laragon fournit PHP 8.3.30. **Le projet ne démarre pas sur ce poste.** | Fixer la plateforme PHP dans `composer.json` (`config.platform.php`). |
| P11 | Moyenne | Front : Tailwind compilé **dans le navigateur** en production, une feuille `tailwind.min.css` de 2,9 Mo, 262 blocs `<style>`, 168 vues qui redéfinissent leurs propres classes. | Premier affichage lent, pas de design system, maintenance coûteuse. |
| P12 | Moyenne | Fichiers géants : `EvaluationService` (5 156 lignes), `EnseignantElearningController` (3 646 lignes), vues jusqu'à 2 398 lignes. | Découper le code par domaine. Le calcul doit être pur et testable unitairement. |
| P13 | Basse | Complexité des droits : rôle métier, rôle système, service et périmètre département, avec 392 permissions. | Trop complexe pour un collège. Prévoir environ 60 permissions et des rôles prêts à l'emploi. |
| P14 | Info | Dumps SQL volumineux dans `database/` (`lmcerapdb.sql` de 113 Mo, `talentsyserpdb(6).sql`). Ils semblent contenir des données réelles et **n'ont pas été ouverts**. | Ne jamais livrer de dump dans le code source vendu. |

---

## 5. Classification des éléments

### 5.1 Réutilisables : à porter presque tels quels
À recopier dans le nouveau projet puis à relire. TalentSys Supérieur n'est pas modifié.

| Élément (Supérieur) | Usage dans Secondaire |
|---|---|
| `Models/Concerns/LogsActivity` | Journal d'audit, enrichi de l'adresse IP et du navigateur |
| `Auth/Concerns/LocksAccountAfterFailedAttempts`, limite de tentatives par e-mail et IP, `EnsurePasswordChanged` | Sécurité des connexions |
| `Middleware/SecurityHeaders`, garde-fou `APP_DEBUG` | Durcissement HTTP |
| `Support/NombreEnLettres` | Montant en lettres sur les reçus |
| `Services/Concerns/FormulesExcel` | Exports Excel |
| Directive `@perm` et middleware `perm:` (principe) | Contrôle d'accès dans les vues et sur les routes |
| Principe d'`OngletsMenu` (source unique pour le menu et les permissions) | Navigation par rôle |

### 5.2 Adaptables : reprendre le concept, réécrire le code

| Domaine | Ce qui est repris | Ce qui change |
|---|---|---|
| Année scolaire | Activation, clôture, réouverture, duplication | Périodes en trimestres ou semestres configurables, assistant de rentrée guidé |
| Inscriptions | Inscription, réinscription, numéro, garde contre les doublons | Statut affecté ou non affecté, régime, redoublant, séries et options |
| Élèves / parents | Fiche, import CSV, détection des doublons | Un élève peut avoir N tuteurs (au lieu de 2 colonnes fixes) : responsable financier, contact prioritaire, accès au portail |
| Finances | Échéanciers, tranches, ventilation FIFO, annulation, renégociation, timbre, impayés, relances | Montants en entiers, grilles tarifaires par niveau, série, statut et régime, **sessions de caisse**, dépenses simples |
| Présences | Appel par séance, justificatifs, quotas | Appel par heure de cours, retards en minutes, workflow de l'éducateur |
| Discipline | Motifs, conseil de discipline, PV | Barème secondaire : avertissement, blâme, exclusion temporaire ou définitive |
| Emploi du temps | `EmploiTempsService` | Grille hebdomadaire par classe, détection des conflits enseignant, salle et classe |
| Cahier de textes | Modèle `CahierTexte` | Une entrée par séance, travail à faire, visa du censeur |
| Enseignants | Dossier, affectations, heures effectuées, fiches de rémunération | Permanents et vacataires, charge horaire prévue / réalisée |
| Documents | Demandes de documents, QR de vérification | Certificat de scolarité, attestation, carte scolaire, listes, PV de conseil |
| Notifications | `NotificationService`, parent en copie | **Le parent devient le destinataire principal.** Canaux : e-mail, SMS, notification interne, via la file d'attente |
| Recherche globale | `SearchController` | Recherche instantanée d'un élève par nom, matricule ou téléphone d'un parent |
| Tableau de bord | `DashboardService` (effectifs, recouvrement, absentéisme) | Indicateurs propres à chaque rôle, sans graphiques décoratifs |

### 5.3 Exclusivement BTS / LMD : à ne pas transposer
UE, ECUE et ECUE de tronc commun, crédits et `credit_etudiants`, semestres LMD, délibérations par crédits, dettes académiques, sessions de rattrapage, repêchage, moyennes éliminatoires, PV semestre / annuel / fin de cycle LMD, soutenances et jurys, stages et projets tutorés, changement de filière, départements, cycles L/M/D, grades universitaires, préinscription avec jury, tests écrits et oraux, hébergement, location de salles, statut « muet », e-learning, streaming, Zoom et Jitsi, abonnement billing_app et API de provisionnement.

*Modules optionnels possibles plus tard (hors MVP) :* comptabilité en partie double et export Sage, achats et stocks, GED, signatures électroniques, clubs.

### 5.4 Inexistants : à développer
- Structure **niveaux × séries × options** et classes (ex. « Tle D2 »).
- **Programme annuel** : coefficient et volume horaire par matière, niveau et série.
- Évaluations typées (interrogation, devoir, composition) avec barème (/10, /20, /40) et pondérations configurables.
- **Moteur de moyennes secondaire** : moyenne par matière, moyenne générale coefficientée, rangs avec ex-æquo, moyenne de classe, plus forte et plus faible moyenne.
- **Bulletins** trimestriels, semestriels et annuels, avec appréciations, distinctions (tableau d'honneur, encouragements, félicitations) et sanctions (avertissement, blâme).
- **Conseil de classe** (préparation, séance, décisions, verrouillage, publication) et **décisions de fin d'année** (passage, redoublement, exclusion, orientation), puis **rentrée automatisée** à partir de ces décisions.
- Statut **affecté / non affecté** (élèves orientés par l'État), **matricule national**, régime (externe, demi-pensionnaire, interne).
- **Portail parents** (un parent, plusieurs enfants) et portail élèves.
- **Sessions de caisse** : ouverture, clôture, écart entre montant théorique et montant déclaré.
- Passerelle **SMS** (abstraction avec pilotes interchangeables).
- **Installation guidée**, **sauvegarde et restauration**, licence hors ligne (voir la décision D1).

---

## 6. Spécificités du secondaire à modéliser

*Le modèle part du fonctionnement ivoirien, mais tout est **paramétrable** : aucune règle nationale n'est écrite en dur dans le code. Les formules marquées ⚠ doivent être confirmées sur un bulletin réel d'un établissement pilote.*

- **Cycles et niveaux** : 1er cycle (6e, 5e, 4e, 3e, examen BEPC) et 2nd cycle (2nde, 1ère, Tle, examen BAC). Le référentiel est préchargé et modifiable.
- **Séries** : générales (A1, A2, C, D…) et techniques (E, F, G…). Elles s'appliquent à partir d'un niveau donné.
- **Options** : LV2 (allemand, espagnol), arts, etc. Elles conditionnent les matières suivies par l'élève.
- **Périodes** : 3 trimestres par défaut, 2 semestres en option, chacune avec dates, poids et verrouillage.
- **Moyenne par matière et par période** : pondérée par type d'évaluation. Règle pour les absences configurable (0 ou exclusion). ⚠
- **Moyenne générale** = Σ(moyenne matière × coefficient) / Σ coefficients des matières notées.
- **Moyenne annuelle** : pondération des périodes configurable (moyenne simple par défaut). ⚠
- **Rang** calculé sur la moyenne arrondie telle qu'elle est imprimée, au format « 1er, 2e ex, 2e ex, 4e ». Ainsi le bulletin et le classement ne divergent jamais.
- **Distinctions et sanctions** : seuils configurables. Règles de blocage configurables, par exemple pas de tableau d'honneur en cas de blâme pour la conduite. ⚠
- **Acteurs propres au secondaire** : Proviseur ou Directeur des études, **Censeur** (pédagogie), **Surveillant général et Éducateurs** (vie scolaire), **Économe ou Intendant** (finances), **Professeur principal**.
- **Frais** : inscription, scolarité en tranches, cantine, transport, tenue, assurance, examens. Le tarif varie selon le niveau, la série, le statut affecté/non affecté et le régime.
- **Modes de paiement** : espèces, Mobile Money (Orange, MTN, Moov, Wave), virement, chèque. La référence de transaction est obligatoire pour le Mobile Money.
- **Identifiant de connexion** : **téléphone ou e-mail**, car beaucoup de parents n'ont pas d'adresse e-mail.

---

## 7. Proposition d'architecture

### 7.1 Principes
1. **Projet et base indépendants** : base `talensys_secondaire` (elle existe déjà et est vide), aucune table partagée avec le Supérieur.
2. **Monolithe modulaire** : un dossier par domaine métier. Les contrôleurs restent minces ; la logique est dans des services ou actions testables.
3. **Calculs purs** : le moteur de notes et le moteur financier ne lisent pas la base. Ils reçoivent des données et renvoient un résultat, ce qui permet des tests unitaires exhaustifs.
4. **Sécurité par défaut** : portée globale par établissement, Policies sur chaque modèle, fichiers privés, clés étrangères en `RESTRICT`, transactions et verrous sur toutes les opérations sensibles.
5. **Fonctionnement hors ligne en réseau local** : aucune ressource chargée depuis un CDN. Les e-mails et SMS partent dès que la connexion revient, grâce à la file d'attente.

### 7.2 Stack recommandée

| Couche | Choix | Justification |
|---|---|---|
| Back-end | Laravel (dernière version stable compatible PHP 8.3), plateforme PHP fixée dans `composer.json` | Continuité avec l'équipe, et évite le problème P10 |
| Base | MySQL 8 / MariaDB 10.6+, InnoDB, utf8mb4 | Disponible chez tous les hébergeurs et sur Windows |
| Interface | **Blade + Livewire 3 + Alpine.js + Tailwind 4 compilé par Vite** | Écrans réactifs (saisie de notes, encaissement) sans framework JavaScript séparé. Les développeurs PHP des écoles clientes peuvent le maintenir. |
| Composants | Bibliothèque Blade interne : bouton, champ, tableau, état vide, panneau latéral, notification, en-tête de page… | Supprime les styles en ligne et garantit la cohérence visuelle |
| Droits | `spatie/laravel-permission` + une configuration unique qui relie le menu aux permissions | Standard, documenté, maintenable par l'acheteur |
| Calcul décimal | `brick/math` (BigDecimal) | Moyennes et arrondis exacts |
| PDF / Excel | dompdf / PhpSpreadsheet | Déjà maîtrisés, sans dépendance système |
| File d'attente | Pilote `database` | Aucun Redis à installer chez le client |
| Tests | PHPUnit sur une base MySQL dédiée `*_test` **avec un garde-fou** qui refuse de s'exécuter sur une autre base | Évite qu'un `RefreshDatabase` mal configuré efface une base réelle |

### 7.3 Organisation du code
```
app/
  Domain/
    Etablissement/   années, périodes, sites, paramètres, séquences
    Pedagogie/       niveaux, séries, options, classes, matières, programme, affectations
    Eleves/          élèves, tuteurs, inscriptions, mouvements, documents
    Evaluations/     évaluations, notes, MoteurMoyennes, bulletins, conseils, décisions
    Finances/        frais, grilles, échéances, encaissements, caisse, dépenses
    VieScolaire/     appels, absences, retards, justificatifs, sanctions
    Personnel/       personnels, emplois du temps, cahier de textes, heures
    Communication/   notifications, canaux e-mail / SMS / notification interne
  Http/ (contrôleurs minces)   Livewire/ (un composant par écran)   Policies/
resources/views/components/ui/   ← design system
```

### 7.4 Modèle de données — grandes lignes (détaillé en Phase 3)

| Domaine | Tables principales | Règles clés |
|---|---|---|
| Socle | `etablissements`, `sites`, `annees_scolaires`, `periodes`, `parametres`, `sequences`, `activity_log` | Un établissement « courant » appliqué par portée globale ; une année clôturée passe en lecture seule |
| Pédagogie | `cycles`, `niveaux`, `series`, `options`, `classes`, `matieres`, `programmes` (coefficient par matière, niveau, série et année), `affectations_enseignement` | Coefficient unique par (année, niveau, série, matière) |
| Élèves | `eleves`, `tuteurs`, `eleve_tuteur`, `inscriptions`, `mouvements_classe`, `documents_eleve` | Inscription unique par (élève, année) ; sortie (transfert, abandon, radiation) = changement d'état daté, jamais une suppression |
| Évaluations | `types_evaluation`, `evaluations`, `notes`, `resultats_periode`, `bulletins`, `conseils_classe`, `decisions_annuelles` | Notes en `DECIMAL(5,2)` avec barème et état (noté, absent, dispensé) ; une note unique par (évaluation, élève) ; bulletin figé et versionné une fois validé |
| Finances | `types_frais`, `grilles_tarifaires`, `obligations`, `echeances`, `encaissements`, `allocations`, `sessions_caisse`, `depenses` | Montants en **entiers** (unité monétaire minimale, sans centimes pour le FCFA) ; numéro de reçu tiré d'une séquence ; annulation par contre-passation |
| Vie scolaire | `appels`, `absences` (absence ou retard), `justificatifs`, `sanctions` | Absence liée à une heure de cours ; cumul calculé, jamais saisi à la main |
| Personnel | `personnels`, `emplois_du_temps`, `cahier_textes`, `heures_effectuees` | Détection des conflits d'emploi du temps |
| Comptes | `users` (**table unique**), rôles et permissions, `user_eleve` / `user_tuteur` / `user_personnel` | Une même personne peut être enseignant **et** parent d'élève avec un seul compte |

### 7.5 Moteur de moyennes
- **Entrée** : notes (valeur, barème, type, poids), programme (coefficients), règles de l'établissement.
- **Sortie** : moyennes par matière, moyenne générale, rangs, statistiques de classe, distinctions et sanctions proposées.
- **Garanties** : arithmétique décimale exacte, arrondi paramétrable (2 décimales au demi supérieur par défaut), rang calculé sur la valeur affichée.
- **Tests** : jeux de cas « dorés » reconstitués à partir de **bulletins réels**, plus les cas limites (élève absent toute la période, matière non notée, ex-æquo, élève arrivé en cours d'année).

### 7.6 Rôles par défaut
Chaque rôle ne voit **que** son menu, soit 4 à 7 entrées au maximum.

| Rôle | Périmètre |
|---|---|
| Directeur / Proviseur | Tableau de bord, consultation de tout, validation des conseils et des dépenses, rapports |
| Administrateur | Paramétrage, utilisateurs, sauvegardes |
| Censeur / Directeur des études | Classes, programme, emplois du temps, cahier de textes, notes, conseils de classe |
| Secrétaire | Élèves, inscriptions, documents, listes |
| Comptable / Économe / Caissier | Encaissements, caisse, échéanciers, impayés, dépenses |
| Surveillant général / Éducateur | Appels, absences, retards, justificatifs, sanctions |
| Enseignant (+ professeur principal) | Ses classes, ses notes, son cahier de textes, son emploi du temps, ses appels ; le professeur principal ajoute les appréciations du conseil |
| Parent | Uniquement ses enfants : notes publiées, bulletins, absences, paiements, messages |
| Élève | Ses notes publiées, ses bulletins, son emploi du temps, ses devoirs |

### 7.7 Installation, sauvegarde, mises à jour
- `php artisan talensys:install` : création de l'établissement, de l'administrateur et de la première année, avec **référentiels ivoiriens préchargés et modifiables**.
- `php artisan talensys:backup` (tâche planifiée) : export `mysqldump` et archive des fichiers privés, rotation, copie optionnelle vers un disque externe. `talensys:restore` est documentée et testée.
- Déploiement documenté pour **Windows (Laragon / IIS)** et **Linux (Nginx)**, y compris la planification des tâches sous Windows.
- Mises à jour : migrations uniquement additives, numéro de version et journal des changements.

---

## 8. Priorisation et dépendances

Objectif du MVP : **10 parcours parfaitement aboutis** plutôt que 40 modules incomplets.

| Lot | Contenu | Dépend de |
|---|---|---|
| **L0 Socle** | Installation, comptes et rôles, établissement, année et périodes, paramètres, audit, design system, recherche globale | — |
| **L1 Structure** | Niveaux, séries, options, classes, matières, programme et coefficients, personnel et affectations | L0 |
| **L2 Élèves** | Fiche élève complète, tuteurs, inscription et réinscription, changements de classe, sorties, listes, certificat de scolarité | L1 |
| **L3 Finances** | Grilles tarifaires, échéances, encaissement et reçu, impayés, caisse journalière, dépenses, rapports | L2 |
| **L4 Évaluations** | Évaluations, saisie des notes, moyennes et rangs, bulletins, conseil de classe, décisions annuelles, **rentrée** | L1, L2 (+ L5 pour les absences sur le bulletin) |
| **L5 Vie scolaire** | Appels, absences, retards, justificatifs, sanctions, alertes aux parents | L2 |
| **L6 Enseignants+** | Emplois du temps, cahier de textes, progression, heures des vacataires | L1 |
| **L7 Portails** | Portail parents et élèves (consultation), SMS | L2 à L5 |
| L8 Options | Comptabilité complète, stocks, GED, e-learning | — |

**Les 10 parcours du MVP :** ① paramétrage guidé de l'année ② inscription d'un élève en moins de 2 minutes ③ fiche élève complète et recherche instantanée ④ encaissement et reçu imprimé en 3 clics ⑤ suivi et relance des impayés ⑥ saisie rapide des notes au clavier ⑦ bulletins calculés et imprimés par classe ⑧ conseil de classe et décisions de fin d'année ⑨ absences et retards avec information des parents ⑩ tableau de bord du directeur.

---

## 9. Décisions à valider

| # | Décision | Recommandation |
|---|---|---|
| **D1** | Contrôle de licence pour une installation chez le client | **Supprimer le contrôle d'abonnement distant bloquant.** Option : fichier de licence signé, vérifié hors ligne, qui affiche le nom de l'établissement licencié sur les documents. Jamais de blocage dû au réseau. |
| **D2** | Périmètre d'une installation | **Un établissement par défaut, prêt pour plusieurs** (groupe scolaire réunissant collège et lycée) grâce à la portée globale ; le sélecteur d'établissement est masqué s'il n'y en a qu'un. |
| **D3** | Technologie de l'interface | **Livewire 3 + Alpine + Tailwind compilé.** Alternative : Inertia + Vue, plus lourd à maintenir pour les acheteurs. |
| **D4** | Règles officielles de calcul | Fournir **un ou deux bulletins réels** (collège et lycée) d'un établissement partenaire pour figer les formules marquées ⚠. |
| D5 | Nom du dossier | Le dossier s'appelle `Talenys_Secondaire` (il manque un « t »). Le renommer en `Talensys_Secondaire` avant d'initialiser le projet ? |

---

## 10. Tests effectués pendant l'audit

| Vérification | Résultat |
|---|---|
| Analyse statique (structure, migrations, services, routes, vues) | Effectuée — chiffres ci-dessus |
| Requêtes en lecture seule sur `talensys_superieur` (règles des clés étrangères, types de colonnes, volumes) | 230 tables ; clés étrangères : 332 CASCADE, 97 NO ACTION, 79 SET NULL, 1 RESTRICT ; notes en `double` |
| Tests unitaires (`--testsuite Unit`, sans écriture de cache) | **Échec avant exécution** : PHP 8.3.30 installé, PHP ≥ 8.4.1 exigé par `composer.lock` (P10) |
| Tests Feature | **Volontairement non lancés** : ils exécutent `migrate:fresh` (`RefreshDatabase`) et l'environnement PHP est incompatible |
| Parcours dans le navigateur | Non réalisés : le projet ne démarre pas sur ce poste (P10) et il n'a pas de `.env` |

**Limite :** le caractère « réellement opérationnel » des fonctionnalités du Supérieur est déduit du code, des tests existants et des données présentes en base (4 établissements, 160 étudiants, 1 409 notes, 113 paiements). Il n'a pas été vérifié par exécution.

---

## 11. Prochaine étape : Phase 2

Après validation des décisions D1 à D5 : rédiger le **cahier des charges fonctionnel** de TalentSys Secondaire. Il comprendra les parcours détaillés par rôle, les règles de gestion de chaque lot du MVP, les cas limites et les critères d'acceptation testables de chaque fonctionnalité.
