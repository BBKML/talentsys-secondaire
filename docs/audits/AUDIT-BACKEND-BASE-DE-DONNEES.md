# Audit backend et base de données — TalentSys Secondaire

> Audit en lecture seule du 13/12/2026, sur la base `talensys_secondaire_test` migrée jusqu'à
> 000068 (140 tables, 116 modèles). Méthode : `information_schema`, plans d'exécution (`EXPLAIN`),
> lecture du code (services, modèles, journal, cache, fichiers, sauvegardes).
> **Lots A et B réalisés le 13/12/2026** : voir « Suivi » en fin de document.

## Verdict

Chaque information a sa table et presque tout est enregistré. Le schéma garantit lui-même son
intégrité : toutes les tables en InnoDB `utf8mb4_unicode_ci` avec clé primaire ; aucun `FLOAT` ou
`DOUBLE` ; montants en `BIGINT`, notes, coefficients et poids en `DECIMAL` ; 13 contraintes
`CHECK` ; clés étrangères `RESTRICT` (CASCADE sur 9 tables pivots seulement, testé) ; 21 colonnes
générées pour l'unicité sur colonne facultative et « un seul actif » ; numérotation unique en base
et verrouillée (`lockForUpdate`) ; journal d'audit automatique (trait `Journalise`) sur 93 modèles ;
santé, infirmerie et double authentification chiffrées ; messages sortants tracés ; documents
gelés avec empreinte SHA-256 ; sauvegarde quotidienne de la base et des fichiers.

Hors base, par choix : l'aperçu d'un import (cache, une heure), le campus choisi (session), les
fichiers (disque privé, inclus dans la sauvegarde), la clé `APP_KEY` (fichier `.env`).

## Constats

| N° | Priorité | Constat | Statut |
|---|---|---|---|
| B-01 | Haute | Les colonnes chiffrées dépendent d'`APP_KEY`, absente des archives, ni documentée ni vérifiée à la restauration : sur un serveur réinstallé, santé, infirmerie et double authentification deviennent illisibles (écrans en erreur). | Corrigé (lot A) |
| B-02 | Moyenne | Les moyennes par matière n'existent qu'en texte formaté (« 12,50 ») dans `bulletins.donnees` ; les statistiques les relisent par `str_replace(',', '.')` et ne se requêtent pas en SQL. Conséquence vérifiée : l'écran « Résultats » d'une période plante dès qu'un bulletin porte « Dispensé ». | Corrigé (lot B) |
| B-03 | Moyenne | 27 `whereDate()` (`DATE(col) = ?`) : l'index ne sert plus au-delà du campus ; absences, appels, encaissements et cahier de textes parcourent tout l'historique. | Corrigé (lot B) |
| B-04 | Moyenne | Aucun export n'était journalisé (listes d'élèves, de parents, paie…). | Corrigé (lot A) |
| B-05 | Moyenne | Écritures en masse qui contournaient le journal : annulation d'un appel (absences effacées sans trace), annulation d'une justification, retrait d'une moyenne reportée. Les autres relevées sont techniques (compteurs, files, sessions) ou déjà tracées (auteur et date sur la ligne, `noter()` juste après). | Corrigé (lot A) |
| B-06 | Décision | L'anonymisation des anciens élèves laisse l'identité dans le JSON des bulletins, l'historique du journal, `messages_sortants`, `encaissements.paye_par` et les PDF (loi n° 2013-450). Garder comme archives légales et le documenter, ou étendre l'anonymisation. | À décider |
| B-07 | Basse | JSON à normaliser : `conseils_discipline.membres` (les autres conseils ont leur table de membres), `activites.cible` et `reunions.cible` (identifiants sans clé étrangère), `budgets_coges.lignes`. Les 13 autres colonnes JSON sont légitimes (documents gelés, réglages, journal). | Lot C |
| B-08 | Basse | Table `sites` sans modèle, écran ni `entite_id` ; `classes.site_id` et `salles.site_id` toujours vides. | Lot C |
| B-09 | Basse | `conseils_classe` compte 52 colonnes (séance, génération, bilans du PV, circuit du PV) : n'en plus ajouter, mettre toute nouveauté dans une table liée. | Lot C |
| B-10 | Basse | Tables enfants sans `entite_id` (notes, décisions, mouvements de caisse…) : tous les accès partent d'un parent cloisonné (aucune fuite trouvée), mais rien ne l'impose. Un test d'architecture fermerait la porte. | Lot C |
| B-11 | Basse | `historique_notes` sans clé étrangère sur l'évaluation et l'inscription, comme le journal : à documenter. | Lot C |

## Suivi

### Lot A — 13/12/2026

- **B-01** : le manifeste de chaque archive porte `cle_chiffrement`, empreinte HMAC-SHA-256 de la
  clé (la clé ne s'en déduit pas). `Sauvegardes::restaurer` compare avec `APP_KEY` et
  `APP_PREVIOUS_KEYS` **avant d'écrire** : clé différente = refus, avec la marche à suivre. Avec
  `--malgre-cle` (clé perdue), la restauration se fait et les valeurs illisibles sont neutralisées
  (mention « illisible » chiffrée avec la clé actuelle ; double authentification désactivée).
  Archive ancienne sans empreinte : contrôle des valeurs après coup. Liste des colonnes chiffrées
  (`Sauvegardes::COLONNES_CHIFFREES`) tenue à jour par `ArchitectureTest`. Rappel et empreinte
  sur l'écran « Sauvegardes » ; guides d'installation et d'exploitation.
- **B-04** : `JournalAudit::noterExport` (objet « export », sans numéro) ; middleware
  `journal-export` sur les 16 routes d'export (libellés dans `JournaliserExport::LIBELLES`,
  couverture vérifiée par `JournalExportsTest`) ; candidats aux examens et rapports au ministère
  notés depuis leur écran. Un export refusé n'est pas noté.
- **B-05** : `annulation_appel` (absences retirées et remises), `annulation_justif` (chaque
  absence remise) ; retrait d'une moyenne reportée modèle par modèle (suppression au journal).

### Lot B — 13/12/2026

- **B-03** : les 27 filtres réécrits (DATE : `where('col', jour)` ; DATETIME `encaisse_le`,
  `arrive_le` : plage du jour). `ArchitectureTest::test_aucun_filtre_de_date_qui_contourne_l_index`
  interdit `whereDate()`/`whereYear()`/`whereMonth()`/`whereDay()`/`whereTime()` dans `app/`.
- **B-02** : table `moyennes_bulletin` (migration 000069) : bulletin, matière, facultative, état
  (`notee`, `nc`, `dispense`), coefficient et moyenne imprimée en `DECIMAL`, rang et ex aequo,
  enseignant imprimé et sa fiche. Écrite par `Bulletins::versionner` avec chaque bulletin de
  période ; la migration reprend les bulletins existants depuis leur JSON (matière retrouvée dans
  le programme de la classe ; test : la reprise redonne exactement les lignes de la génération).
  `StatistiquesResultats::parMatiere` et `parEnseignant` lisent cette table ; « Dispensé » et
  « NC » sont écartés par leur état.
