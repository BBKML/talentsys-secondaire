# TalentSys Secondaire — conventions du projet

> **Règle n° 1 : ne jamais lancer `migrate`, `db:seed` ou une commande qui écrit en base sur une base qui ne finit pas par `_test`.**
> La garde `App\Domaine\Socle\Support\GardeBase` refuse migrations, seeders et effacements hors base `*_test` ; seuls `talensys:installer`, `talensys:mettre-a-jour` (sans sauvegarde depuis le 17/12/2026 : celle de l'hébergement) et `talensys:demo` (base vide) migrent une base réelle. Vérifier une base sans la modifier : `php artisan talensys:verifier-base`.

Logiciel de gestion des collèges et lycées, vendu avec son code source et installé chez chaque établissement (pas de SaaS). Conception : `docs/` (audit, architecture, modèle de données) ; cahier des charges et maquettes dans Claude (liens dans `docs/README.md`).

## Pile
- Laravel 13, PHP 8.3 minimum (plateforme fixée à 8.3.0 dans `composer.json` : ne pas la relever sans décision).
- Livewire 4 intégré au bundle Vite (`resources/js/app.js`, `inject_assets` désactivé), Alpine fourni par Livewire, Tailwind 4 (`resources/css/app.css`, thème « Encre & Craie »).
- MySQL 8 / MariaDB 10.6, `utf8mb4_unicode_ci`. spatie/laravel-permission en mode équipes (`entite_id`).
- **Ne pas installer** Laravel Boost ni PHP 8.5 (consignes du squelette Laravel, non retenues).

## Organisation
- Domaine métier dans `app/Domaine/<Domaine>/{Modeles,Services,Enums,Concerns,...}`. Écrans dans `app/Livewire/<Domaine>`, contrôleurs minces dans `app/Http/Controllers` (PDF, exports, fichiers uniquement).
- Les écrans et contrôleurs n'écrivent jamais directement en base : ils appellent un service (vérifié par `tests/Architecture`).
- Une règle de gestion refusée lève `RegleMetierException` avec un message en français courant qui dit comment corriger.

## Cloisonnement par entité (critique)
- Toute table d'entité porte `entite_id` et son modèle utilise le trait `AppartientAUneEntite` (test d'architecture bloquant).
- `EntiteCourante` non définie = aucune donnée visible. Commandes et tâches : `EntiteCourante::pour($id, fn …)` ou `sansCloisonnement(fn …)`, explicitement.
- Les actions Livewire passent par `/livewire/update`, qui ne rejoue que les middlewares « persistants » : `compte`, `deuxfacteurs` et `entite` y sont déclarés (`AppServiceProvider`). Tout nouveau middleware qui prépare le contexte doit l'être aussi, et chaque écran sensible a un test par la vraie requête (`tests/Feature/Comptes/ActionsLivewireTest`) : `Livewire::test` ne rejoue pas les middlewares de la page.
- Données de niveau groupe (comptes, élèves, tuteurs, personnel, référentiels, années) : pas d'`entite_id`.
- Propriété Livewire qui porte un identifiant : `#[Locked]` dès que l'utilisateur ne la choisit pas dans la vue (`wire:model`, `$set`, `$wire.…`) ni par l'adresse (`#[Url]`) — testé (`ArchitectureTest`). Un identifiant choisi par l'utilisateur ou reçu en paramètre d'action est toujours revérifié : élève visible (`Eleve::visibles()`), personnel du campus (`deLEntiteCourante()`), page de l'auteur… Les élèves, tuteurs et membres du personnel n'ont pas d'`entite_id` : le cloisonnement ne les protège pas seul. Test d'une faille : requête `/livewire/update` forgée (`tests/Feature/Securite/FalsificationLivewireTest`), une seule par test.

## Base de données
- Clés étrangères en `RESTRICT` ; `CASCADE` uniquement sur les tables pivots listées dans `tests/Architecture/ArchitectureTest.php`.
- Pas de suppression logique : on archive ou on annule (date, auteur, motif).
- Montants en entiers (`BIGINT`), notes en `DECIMAL`. Calcul décimal exact : extension `bcmath` (`bcadd`, `bcmul`…) pour les notes, moyennes et rangs (`app/Domaine/Evaluations`) ; `brick/math` (`BigDecimal`) pour la paie, le Coges et le suivi des familles. Les deux sont déclarés dans `composer.json`. Jamais de `float` pour une note ou un montant.
- Unicité sur colonne facultative : colonne générée `IFNULL(col, 0)` ; « un seul actif » : colonne `*_unique` valant 1 ou NULL.
- Migrations livrées après la V1 : uniquement additives.
- Nom d'une nouvelle migration : continuer la suite existante, date **et** numéro (`2026_12_25_000052_…` après `2026_12_24_000051_…`), jamais la date du jour donnée par `make:migration`. Les fichiers portent des dates en avance sur le calendrier : une migration datée d'aujourd'hui s'exécuterait avant celles dont elle dépend sur une base neuve.
- Colonne JSON : MySQL réordonne les clés. Une empreinte de données JSON se calcule sur leur forme canonique (`Bulletins::empreinte`, clés triées), jamais sur `json_encode` brut.
- `journal_audit.action` tient en 20 caractères.
- Jamais `whereDate()`/`whereYear()`… (l'index ne sert plus) : colonne DATE, `where('col', $jour->toDateString())` ; DATETIME, plage `>= début du jour` et `< lendemain` (vérifié par `tests/Architecture`).
- Statistiques sur les bulletins : lire les nombres de `moyennes_bulletin` (une ligne par matière, valeurs imprimées), jamais le texte du JSON gelé.
- JSON réservé aux documents figés, réglages et traces : une liste qu'on interroge ou qui pointe vers d'autres lignes a sa table (liste fermée `ArchitectureTest::COLONNES_JSON`, avec la raison de chaque colonne).
- 40 colonnes au plus par table ; `conseils_classe` est gelée à 52 : toute nouveauté du conseil de classe va dans une table liée (testé).
- Table enfant sans `entite_id` (notes, participants, mouvements de caisse…) : un écran ou un contrôleur ne la lit qu'avec un filtre sur son parent cloisonné, et l'identifiant du parent gardé dans une propriété Livewire porte `#[Locked]` (testé).
- `sites`, `classes.site_id`, `salles.site_id` : réservés, toujours vides (aucun écran).

## Permissions (conventions héritées du Supérieur)
- Registre unique `config/talensys/permissions.php`, clés `domaine.action`, une clé par action réellement distincte ; l'import est couvert par `creer`, l'export a toujours sa propre clé.
- Toute clé est vérifiée (middleware `can:` sur la route, `authorize()` dans le composant, `@can` dans la vue) ; `tests/Feature/Comptes/DroitsEtMenusTest` échoue sur une clé morte ou inconnue.
- Rôles livrés : `config/talensys/roles.php` ; resynchroniser avec `php artisan talensys:roles`.
- `super_administrateur` reçoit d'office toutes les clés du registre et toutes les entités : ne jamais lui lister de permissions à la main ; il ne se donne qu'en ligne de commande (`talensys:super-administrateur`) ou par un autre super administrateur (`Comptes::verifierSuperAdministration`). Pour les notes, il agit comme l'enseignant de toute classe, sans motif (`Evaluations::noteCommeEnseignant`, décision du client) ; une évaluation appartient toujours à l'enseignant affecté.
- Menus : `config/talensys/menus.php`, 7 entrées au plus par rôle (testé).

## Interface (design system « Encre & Craie »)
- Composants `x-ui.*` (`resources/views/components/ui`) ; pas de style écrit dans les pages hors utilitaires Tailwind.
- Un seul bouton principal par écran ; fenêtre modale réservée aux confirmations (`x-ui.confirmation`) ; édition dans `x-ui.panneau-lateral`.
- Un `x-ui.panneau-lateral` se ferme (clic à côté, Échap) par `fermerPanneau()` du composant, ou par la méthode de son attribut `fermer` : elle doit exister (vérifié par `tests/Architecture`).
- Textes en français courant, vouvoiement, « (facultatif) » plutôt qu'astérisque, texte de 14 px minimum.
- Blade : ne pas mélanger `@php(...)` en ligne et des blocs `@php … @endphp` dans une même vue (mauvaise compilation, vérifié par `tests/Architecture`).
- Après toute modification de vue : `npm run build` (sinon des classes Tailwind manquent). Variable `NODE_ENV=production` sur ce poste : utiliser `npm ci --include=dev`.

## Tests et qualité
- Suite complète : `php artisan test --parallel --processes=6` (environ 17 min ; une base par processus, `talensys_secondaire_test_test_1`, `_2`…). Un fichier seul : `php artisan test tests/Feature/...`. Le `TestCase` et `GardeBase` refusent toute base dont le nom ne finit pas par `_test` ou `_test_<numéro>`.
- La base de test se crée d'un coup depuis `database/schema/mysql-tests-schema.sql` (structure et lignes écrites par les migrations, aucune donnée d'établissement). Après de nouvelles migrations, le régénérer : `php artisan talensys:schema-tests` avec `DB_DATABASE=talensys_secondaire_test` (sans cela, les nouvelles migrations s'exécutent quand même après le schéma, plus lentement).
- Chaque test tourne dans une transaction annulée à la fin (`RefreshDatabase`) ; les rôles et permissions sont installés une fois par processus (`Tests\DroitsDesTests`). Aucun test ne recrée la base (`SauvegardeRestaurationTest` a disparu avec les sauvegardes le 17/12/2026).
- `php vendor/bin/pint` et `php vendor/bin/phpstan analyse` (niveau 5) doivent passer.
- Caches de Laravel (`php artisan optimize`) : gardés en production seulement (`ReconstruitLesCaches`, appelé par `talensys:installer` et `talensys:mettre-a-jour`). Les tests les ignorent (`APP_CONFIG_CACHE`… dans `phpunit.xml`), mais une commande lancée avec `DB_DATABASE=…` lit la base du cache : sur le poste, `php artisan optimize:clear` d'abord. Un test qui appelle ces commandes remplace `optimize` et `optimize:clear` par des témoins (`MiseAJourTest`) : les vrais écriraient dans `bootstrap/cache`, que lit le serveur du poste.
- Fichiers dans un test : `$this->stockageIsole()` (FeatureTestCase), jamais `Storage::fake('local')` : sous Windows, le dossier factice commun se verrouille entre deux tests et l'écriture échoue sans erreur.
- Ne jamais appeler `set_time_limit()` sans condition : en ligne de commande la limite vaut 0 (illimitée) et l'abaisser tue la suite de tests. On n'allonge qu'une limite existante (`ConseilsClasse::valider`).
- Chaque critère d'acceptation du cahier des charges devient un test.
- Captures d'écran (390 et 1366 px) : `node scripts/captures-ecrans.mjs` contre un serveur `php -S` lancé depuis `public/` sur une base de démonstration `*_test` (procédure en tête du script) ; exemples de PDF : `php artisan test --group=captures`. Résultats dans `docs/captures/` (non versionné, index `docs/captures/INDEX.md`).

## À ne pas faire
- Modifier `../Talensys_Superieur` (référence en lecture seule).
- Committer `.env`, des dumps SQL ou des données réelles (seule exception : le schéma des tests `database/schema/mysql-tests-schema.sql`, structure sans donnée d'établissement, produit par `talensys:schema-tests`).
