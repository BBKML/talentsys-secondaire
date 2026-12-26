# Génération automatique des emplois du temps : mesures de performance

Critère CA-EDT-20, protocole du § 2.6 du cahier des charges.

## Comment mesurer

```
php vendor/bin/phpunit --group performance
```

- Les tests du groupe `performance` (`tests/Unit/EmploisDuTemps/PerformanceEmploiDuTempsTest.php`) sont exclus de la suite ordinaire (`phpunit.xml`).
- Les mesures s'affichent dans la sortie d'erreur, lignes `[performance]`.
- Les seuils sont vérifiés par des assertions : un dépassement fait échouer le test.

**Jeux d'essai** (`tests/Unit/EmploisDuTemps/JeuEssaiEdt.php`) :

- générés par le code avec une graine fixe, donc toujours identiques ;
- aucune donnée réelle ;
- 11 créneaux par jour, du lundi au vendredi, mercredi après-midi fermé ;
- classes de la 6e à la Tle, dont 4 en double vacation (2 le matin, 2 l'après-midi, salles partagées) ;
- environ 90 enseignants pour 48 classes, dont 15 vacataires avec indisponibilités et 3 partagés avec un autre campus (trajet compris) ;
- salles : 2 laboratoires, 1 salle informatique, 2 terrains (pour 3 et pour 2 classes à la fois), 2 salles polyvalentes ;
- LV2 en parallèle (espagnol / allemand) de la 4e à la Tle ;
- arts plastiques à 1,5 h en semaines A/B.

**Écart avec le § 7 du cahier des charges : un second terrain (pour 2 classes).** Avec un seul terrain pour 3 classes, les 48 blocs d'EPS de 2 h obligatoires ne tiennent pas dans la semaine : 14 paires de créneaux possibles × 3 classes = 42 blocs. Le jeu d'essai serait impossible par construction, quel que soit le moteur. Le diagnostic signale ce cas réel à l'établissement (salle spécialisée saturée).

**Exécution** : comme dans la file d'attente.

- Le calcul avance par tranches de 40 secondes (15 secondes quand l'écran ouvert les demande, depuis le 22/12/2026).
- L'état passe par JSON entre deux tranches.
- Le résultat est contrôlé par `Moteur\Controle`, qui doit rendre zéro écart.

## Seuils (§ 2.6)

| Mesure | Seuil |
|---|---|
| Temps de calcul, 48 classes | ≤ 3 minutes |
| Temps de calcul, 80 classes | ≤ 10 minutes |
| Modification exceptionnelle de 1 à 5 classes | ≤ 1 minute |
| Diagnostic | ≤ 5 secondes (test CA-EDT-11) |
| Mémoire | ≤ 512 Mo |

## Mesures

**8 décembre 2026**, version 1.0.0 et lots EDT-A à EDT-D. Poste de développement : Windows 11 Pro, Laragon, PHP 8.3.30 en ligne de commande.

| Jeu | Temps de calcul | Tranches | Attente estimée * | Mémoire max. | Unités | Séances placées | Non placées | Coût de confort |
|---|---|---|---|---|---|---|---|---|
| 48 classes | 17,1 s | 1 | ≈ 2 min | 34 Mo | 1 052 | 1 264 | 0 | 196,5 |
| 80 classes | 93,7 s | 3 | ≈ 4 min | 46 Mo | 1 762 | 2 099 | 17 | 348 |
| Modification de 5 classes (sur le jeu de 48) | 2,6 s | 1 | ≈ 2 min | — | — | — | 0 | 10 séances déplacées |

\* **Attente estimée** : le planificateur lance l'ouvrier une fois par minute, à raison d'une tranche par passage. L'estimation compte une minute avant le début, puis une minute par tranche. Sans planificateur, le calcul ne démarrait jamais.

**Depuis le 22/12/2026**, l'écran « Génération automatique » ouvert fait avancer le calcul lui-même : une tranche de 15 secondes, puis la suivante une seconde après. L'attente est alors à peu près le temps de calcul, environ 20 secondes pour 48 classes et un peu moins de 2 minutes pour 80 classes. Ces durées sont estimées d'après les mesures ci-dessus, pas mesurées. Le planificateur n'est plus nécessaire. S'il tourne, il continue le calcul quand l'écran est fermé.

**Indicateurs de confort, 48 classes** :

- aucun trou dans les demi-journées des classes ;
- aucune matière vue deux fois le même jour ;
- 14 trous d'enseignants ;
- 1 heure au-delà de la journée préférée ;
- aucun créneau « à éviter » utilisé ;
- 15 moments préférés non tenus (EPS en bords de journée, maths le matin).

**80 classes : 17 unités sans place.**

- Les salles spécialisées et les terrains sont saturés pour 80 classes avec les équipements du jeu d'essai.
- Chaque unité non placée est expliquée, avec ses raisons et des pistes, et le contrôle final reste sans écart.
- Le seuil porte sur le temps de calcul, et il est tenu.
