<?php

namespace App\Domaine\Jeux\Support;

/**
 * Listes du jeu « Paires » (demande du 25/12/2026), livrées avec le logiciel : chaque partie tire 8 paires
 * au hasard dans la liste du thème choisi. Chaque côté d'une paire n'apparaît qu'une fois dans sa liste
 * (testé), sinon deux cartes pourraient aller ensemble sans être la paire attendue.
 *
 * Capitales : les pays dont la capitale prête à discussion sont laissés de côté (Afrique du Sud, trois
 * capitales ; Burundi, capitale déplacée en 2019), de même que Djibouti (même nom que sa capitale).
 */
final class BanquesPaires
{
    /** @var array<string, array{cotes: array{0: string, 1: string}, paires: list<array{0: string, 1: string}>}> */
    public const THEMES = [
        'capitales' => [
            'cotes' => ['Pays', 'Capitale'],
            'paires' => [
                ['Algérie', 'Alger'], ['Angola', 'Luanda'], ['Bénin', 'Porto-Novo'], ['Botswana', 'Gaborone'],
                ['Burkina Faso', 'Ouagadougou'], ['Cameroun', 'Yaoundé'], ['Cap-Vert', 'Praia'], ['Centrafrique', 'Bangui'],
                ['Comores', 'Moroni'], ['Congo', 'Brazzaville'], ['RD Congo', 'Kinshasa'], ['Côte d’Ivoire', 'Yamoussoukro'],
                ['Égypte', 'Le Caire'], ['Érythrée', 'Asmara'], ['Eswatini', 'Mbabane'], ['Éthiopie', 'Addis-Abeba'],
                ['Gabon', 'Libreville'], ['Gambie', 'Banjul'], ['Ghana', 'Accra'], ['Guinée', 'Conakry'],
                ['Guinée-Bissau', 'Bissau'], ['Guinée équatoriale', 'Malabo'], ['Kenya', 'Nairobi'], ['Lesotho', 'Maseru'],
                ['Liberia', 'Monrovia'], ['Libye', 'Tripoli'], ['Madagascar', 'Antananarivo'], ['Malawi', 'Lilongwe'],
                ['Mali', 'Bamako'], ['Maroc', 'Rabat'], ['Maurice', 'Port-Louis'], ['Mauritanie', 'Nouakchott'],
                ['Mozambique', 'Maputo'], ['Namibie', 'Windhoek'], ['Niger', 'Niamey'], ['Nigeria', 'Abuja'],
                ['Ouganda', 'Kampala'], ['Rwanda', 'Kigali'], ['São Tomé-et-Principe', 'São Tomé'], ['Sénégal', 'Dakar'],
                ['Seychelles', 'Victoria'], ['Sierra Leone', 'Freetown'], ['Somalie', 'Mogadiscio'], ['Soudan', 'Khartoum'],
                ['Soudan du Sud', 'Djouba'], ['Tanzanie', 'Dodoma'], ['Tchad', 'N’Djamena'], ['Togo', 'Lomé'],
                ['Tunisie', 'Tunis'], ['Zambie', 'Lusaka'], ['Zimbabwe', 'Harare'],
            ],
        ],
        'elements' => [
            'cotes' => ['Symbole', 'Élément'],
            'paires' => [
                ['H', 'Hydrogène'], ['He', 'Hélium'], ['Li', 'Lithium'], ['Be', 'Béryllium'], ['B', 'Bore'], ['C', 'Carbone'],
                ['N', 'Azote'], ['O', 'Oxygène'], ['F', 'Fluor'], ['Ne', 'Néon'], ['Na', 'Sodium'], ['Mg', 'Magnésium'],
                ['Al', 'Aluminium'], ['Si', 'Silicium'], ['P', 'Phosphore'], ['S', 'Soufre'], ['Cl', 'Chlore'], ['Ar', 'Argon'],
                ['K', 'Potassium'], ['Ca', 'Calcium'], ['Cr', 'Chrome'], ['Mn', 'Manganèse'], ['Fe', 'Fer'], ['Co', 'Cobalt'],
                ['Ni', 'Nickel'], ['Cu', 'Cuivre'], ['Zn', 'Zinc'], ['Br', 'Brome'], ['Ag', 'Argent'], ['Sn', 'Étain'],
                ['I', 'Iode'], ['Pt', 'Platine'], ['Au', 'Or'], ['Hg', 'Mercure'], ['Pb', 'Plomb'], ['U', 'Uranium'],
            ],
        ],
        'anglais' => [
            'cotes' => ['Anglais', 'Français'],
            'paires' => [
                ['book', 'livre'], ['pen', 'stylo'], ['school', 'école'], ['teacher', 'professeur'], ['pupil', 'élève'],
                ['classroom', 'salle de classe'], ['homework', 'devoirs'], ['father', 'père'], ['mother', 'mère'],
                ['brother', 'frère'], ['sister', 'sœur'], ['uncle', 'oncle'], ['aunt', 'tante'], ['grandmother', 'grand-mère'],
                ['head', 'tête'], ['hand', 'main'], ['foot', 'pied'], ['eye', 'œil'], ['mouth', 'bouche'],
                ['red', 'rouge'], ['blue', 'bleu'], ['green', 'vert'], ['yellow', 'jaune'], ['black', 'noir'], ['white', 'blanc'],
                ['bread', 'pain'], ['water', 'eau'], ['rice', 'riz'], ['fish', 'poisson'], ['meat', 'viande'],
                ['house', 'maison'], ['door', 'porte'], ['window', 'fenêtre'], ['chair', 'chaise'], ['car', 'voiture'],
                ['market', 'marché'], ['town', 'ville'], ['sun', 'soleil'], ['rain', 'pluie'], ['moon', 'lune'],
                ['tree', 'arbre'], ['sea', 'mer'], ['Monday', 'lundi'], ['Wednesday', 'mercredi'], ['Friday', 'vendredi'],
                ['Sunday', 'dimanche'], ['morning', 'matin'], ['night', 'nuit'], ['week', 'semaine'], ['tomorrow', 'demain'],
                ['yesterday', 'hier'], ['friend', 'ami'], ['doctor', 'médecin'], ['to eat', 'manger'], ['to drink', 'boire'],
                ['to read', 'lire'], ['to write', 'écrire'], ['to sleep', 'dormir'], ['big', 'grand'], ['small', 'petit'],
                ['hot', 'chaud'], ['cold', 'froid'],
            ],
        ],
        'auteurs' => [
            'cotes' => ['Auteur', 'Œuvre'],
            'paires' => [
                ['Bernard Dadié', 'Climbié'], ['Ahmadou Kourouma', 'Les Soleils des indépendances'], ['Aké Loba', 'Kocoumbo, l’étudiant noir'],
                ['Jean-Marie Adiaffi', 'La Carte d’identité'], ['Véronique Tadjo', 'Reine Pokou'], ['Camara Laye', 'L’Enfant noir'],
                ['Ferdinand Oyono', 'Une vie de boy'], ['Mongo Beti', 'Le Pauvre Christ de Bomba'], ['Cheikh Hamidou Kane', 'L’Aventure ambiguë'],
                ['Mariama Bâ', 'Une si longue lettre'], ['Seydou Badian', 'Sous l’orage'], ['Amadou Hampâté Bâ', 'L’Étrange Destin de Wangrin'],
                ['Ousmane Sembène', 'Les Bouts de bois de Dieu'], ['Birago Diop', 'Les Contes d’Amadou Koumba'], ['Fatou Diome', 'Le Ventre de l’Atlantique'],
                ['Léopold Sédar Senghor', 'Chants d’ombre'], ['Aimé Césaire', 'Cahier d’un retour au pays natal'], ['Chinua Achebe', 'Le monde s’effondre'],
                ['Molière', 'L’Avare'], ['Pierre Corneille', 'Le Cid'], ['Jean Racine', 'Andromaque'], ['Jean de La Fontaine', 'Fables'],
                ['Voltaire', 'Candide'], ['Victor Hugo', 'Les Misérables'], ['Honoré de Balzac', 'Le Père Goriot'], ['Gustave Flaubert', 'Madame Bovary'],
                ['Émile Zola', 'Germinal'], ['Guy de Maupassant', 'Bel-Ami'], ['Albert Camus', 'L’Étranger'], ['Antoine de Saint-Exupéry', 'Le Petit Prince'],
            ],
        ],
    ];
}
