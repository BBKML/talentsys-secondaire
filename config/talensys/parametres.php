<?php

/*
| Paramètres modifiables depuis l'application (table `parametres`), avec leur
| valeur par défaut. Une valeur peut être fixée pour le groupe ou pour une entité ;
| celle de l'entité l'emporte.
*/

return [
    // S2-11, numéros recyclés : date limite de réinscription (« jj/mm ») après laquelle l'accès au
    // portail se ferme pour les familles sans enfant inscrit dans l'année active. Proposée ⚠ à valider.
    'portail.date_fermeture_non_reinscrits' => '31/10',
    // Les seuils de validation des remises (RG-FIN-04) ont disparu le 25/12/2026 (décision du client) :
    // une remise naît d'une bourse de l'établissement, dont la direction fixe le montant d'avance.
    // Toute dépense positive attend une validation tant qu'aucun seuil n'est fixé.
    'finances.seuil_depense_directeur' => 0,
    // Tout écart non nul exige un commentaire tant qu'aucun seuil n'est fixé.
    'finances.seuil_ecart_caisse' => 0,
    // Frais mensuels (cantine, transport…) : jour du mois où la mensualité est due.
    'finances.jour_limite_mensualite' => 10,
    // P-CPT-3 : e-mail de confirmation, avec le reçu en PDF, au responsable financier après chaque encaissement (désactivé par défaut).
    'finances.email_confirmation' => false,
    // EVA-04 : une note est saisie au quart de point près (0.25) ; 0.5 ou 1 selon l'établissement.
    'evaluations.pas_note' => '0.25',
    // §6 : moyenne d'une matière. Valeurs proposées ⚠, à confirmer sur les bulletins réels (D14).
    // « par_type » (méthode B) ou « directe » (méthode A).
    'evaluations.moyenne.methode' => 'par_type',
    // Absence non justifiée à une évaluation : « zero » (compte 0) ou « exclue » du calcul.
    'evaluations.moyenne.absence' => 'zero',
    // Décimales imprimées : 1 ou 2.
    'evaluations.moyenne.decimales' => 2,
    // D14, relevé sur un bulletin ivoirien réel (13/12/2026) : moyenne imprimée arrondie « defaut »
    // (tronquée : 10,938 → 10,93) ou au « plus_proche » (10,938 → 10,94) ;
    'evaluations.moyenne.arrondi' => 'defaut',
    // moyenne générale, points, bilans de groupe, moyenne annuelle et statistiques calculés sur les
    // moyennes de matière « imprimees » (comme le bulletin officiel) ou « exactes ».
    'evaluations.moyenne.generale' => 'imprimees',
    // §6, conseil de classe (L4-b), valeurs proposées ⚠ :
    // non classé si moins de ce pourcentage des coefficients est noté ;
    'evaluations.classement.seuil' => '50',
    // matière facultative : « bonus » (seuls les points au-dessus de 10 s'ajoutent) ou « normale » ;
    'evaluations.facultative' => 'bonus',
    // distinctions (moyenne minimale) et sanctions de travail (moyenne en dessous de laquelle elles sont proposées).
    'evaluations.distinctions' => ['tableau_honneur' => '12', 'encouragements' => '14', 'felicitations' => '16'],
    'evaluations.sanctions_travail' => ['avertissement' => '8.5', 'blame' => '7'],
    // Fin d'année (L4-c), valeurs proposées ⚠ : moyenne annuelle « periodes » (moyenne des moyennes
    // générales, pondérées par le poids des périodes) ou « matieres » (moyenne annuelle de chaque
    // matière, puis moyenne générale coefficientée) ; seuils d'admission et d'exclusion (vide :
    // exclusion jamais proposée) ; redoublements permis par cycle.
    'evaluations.annuelle.methode' => 'periodes',
    'evaluations.admission.seuil' => '10',
    'evaluations.exclusion.seuil' => '8.5',
    'evaluations.redoublements_max_cycle' => 1,
    // D8 : retenir l'impression et la publication du bulletin d'un élève qui a un solde échu (jamais
    // la consultation des notes) ; désactivé par défaut.
    'bulletins.retenue_impayes' => false,
    // Bulletin (EVA-10) : colonnes facultatives et texte libre en pied de page.
    // S2-12 : désactivé par défaut (docs/validation-censeur.md absent, à valider avec le censeur).
    'bulletins.rang_matiere' => false,
    'bulletins.professeurs' => true,
    'bulletins.pied' => '',
    // Vie scolaire (L5) : appel par demi-journée (éducateur) ou par séance (l'enseignant choisit
    // l'heure et la durée, faute d'emploi du temps, D16) ; horaires et durées comptées dans les
    // absences. « minutes_seance » : durée d'une heure de cours (un cours de 2 heures en compte deux).
    'vie_scolaire.mode_appel' => 'demi_journee',
    'vie_scolaire.debut_matin' => '07:30',
    'vie_scolaire.minutes_matin' => 240,
    'vie_scolaire.debut_apres_midi' => '14:30',
    'vie_scolaire.minutes_apres_midi' => 180,
    'vie_scolaire.minutes_seance' => 55,
    // Appel recopié après coup (liste d'appel papier) : l'enseignant le saisit ou le corrige jusqu'à
    // ce nombre de jours après la date (0 = le jour même seulement). Proposition par défaut, à valider.
    'vie_scolaire.jours_appel_retard' => 7,
    // RG-VIE-02 : au-delà de ce retard (minutes), le retard compte comme une absence.
    'vie_scolaire.retard_absence' => 30,
    // VIE-05 : e-mail d'absence aux parents « immediat » (à la validation de l'appel),
    // « recapitulatif » à l'heure fixée, ou « desactive » (par défaut).
    'vie_scolaire.avis_absence' => 'desactive',
    'vie_scolaire.heure_recapitulatif' => '10:00',
    // Jours de classe (1 = lundi … 6 = samedi) : « Appels non faits » ne les signale que ces jours-là.
    'vie_scolaire.jours' => [1, 2, 3, 4, 5],
    // VIE-08, P-SUR-5 : un élève est « à risque » dès qu'il atteint l'un de ces seuils sur
    // l'année : heures d'absence non justifiées, retards, sanctions prononcées.
    'vie_scolaire.risque_heures' => 10,
    'vie_scolaire.risque_retards' => 5,
    'vie_scolaire.risque_sanctions' => 2,
    // POR-05 : plafond facultatif de SMS facturés par mois et par établissement (0 = sans plafond).
    // Au-delà, les SMS restent en base avec l'état « plafond » et ne partent pas. Sert seulement
    // si la passerelle SMS est réactivée (talensys.general.sms.actif).
    'communication.plafond_sms_mensuel' => 0,
    // Canal des messages aux familles (absences, sanctions, convocations, code du portail, annonces,
    // confirmations de paiement) : « email » (D18). « sms » n'est pris en compte que si la passerelle
    // SMS est réactivée (talensys.general.sms.actif).
    'communication.canal_familles' => 'email',
    // Double authentification : demandée aux rôles listés ici, et à eux seulement (Paramètres › Sécurité,
    // décision du client du 15/12/2026, qui remplace l'activation libre du 01/12/2026). Aucun à l'installation.
    'securite.deux_facteurs.roles_obligatoires' => [],
    // §8 : un compte qui tient la caisse est déconnecté après ce nombre de minutes sans activité
    // (30 proposées, 0 = durée générale de la session, 2 h). La session de caisse reste ouverte.
    'securite.inactivite_caisse_minutes' => 30,
    // §8 : anonymisation des anciens élèves, N années après la fin de leur dernière année suivie
    // (0 = désactivée, valeur livrée ; 10 ans proposés, à confirmer par le conseil juridique).
    'donnees.anonymisation_annees' => 0,
    // ETB-01 : COGES des établissements publics, désactivé par défaut ; RG-ETB-02 : quote-part des
    // frais d'inscription encaissés, en pourcentage ou en montant par élève.
    'coges.actif' => false,
    'coges.quote_part' => ['mode' => 'pourcentage', 'valeur' => '0'],
    // GES-08 (L9-d) : taux et barèmes de la paie des permanents, en pourcentages (texte décimal) et
    // en francs CFA par mois. Valeurs ivoiriennes courantes PROPOSÉES ⚠ : à faire vérifier par un
    // expert-comptable (D22). Tant que « paie.taux_valides » est faux, bulletins et livre de paie le
    // signalent ; toute modification des taux le remet à faux.
    'paie.taux' => [
        // CNPS, retraite : parts salariale et patronale, salaire plafonné par mois.
        'cnps_retraite_salarie' => '6.3',
        'cnps_retraite_employeur' => '7.7',
        'cnps_retraite_plafond' => 3375000,
        // CNPS, à la charge de l'employeur : prestations familiales (maternité comprise) et accidents
        // du travail, sur le salaire plafonné.
        'cnps_prestations_familiales' => '5.75',
        'cnps_accident_travail' => '2',
        'cnps_plafond_pf_at' => 70000,
        // Impôt sur salaire : barème mensuel par tranches (plafond de la tranche, taux ; null = au-delà).
        'its_bareme' => [[75000, '0'], [240000, '16'], [800000, '21'], [2400000, '24'], [8000000, '28'], [null, '32']],
        // Réduction d'impôt pour charges de famille, par nombre de parts, en francs par mois.
        'its_ricf' => ['1' => 0, '1.5' => 5500, '2' => 11000, '2.5' => 16500, '3' => 22000, '3.5' => 27500, '4' => 33000, '4.5' => 38500, '5' => 44000],
        // Indemnité de transport non imposable jusqu'à ce montant par mois.
        'transport_exonere' => 30000,
        // Taxes à la charge de l'employeur, sur le brut imposable.
        'its_employeur' => '1.2',
        'taxe_apprentissage' => '0.4',
        'formation_continue' => '0.6',
    ],
    'paie.taux_valides' => false,
    // Écoles privées (30/12/2026) : prime d'ancienneté, désactivée par défaut, et jours de congé gagnés par mois.
    // Valeurs PROPOSÉES ⚠, à faire vérifier par un expert-comptable comme les taux ci-dessus.
    'paie.anciennete' => ['active' => false, 'apres' => 2, 'taux' => '2', 'par_an' => '1', 'max' => '25'],
    'paie.conges_par_mois' => '2.2',
    // Phase 2, module 6 : couleur principale du campus (#RRVVBB) ; vide = « Encre », la couleur d'origine.
    'apparence.couleur' => null,
    // Couleur propre à un espace (décision du client du 11/12/2026) ; vide = la couleur principale ci-dessus.
    'apparence.couleur.enseignant' => null,
    'apparence.couleur.portail' => null,
    'apparence.couleur.eleve' => null,
    // Page d'accueil publique, avant la connexion (décision du client du 08/12/2026) : textes et photo
    // de fond, communs au groupe. Photo vide = public/images/accueil-defaut.jpg (fournie par le client).
    'accueil.titre' => 'Chaque élève compte.',
    'accueil.accroche' => 'Suivons ensemble sa réussite.',
    'accueil.phrase' => 'Notes, absences, bulletins et emploi du temps : l’établissement et les familles, au même endroit.',
    'accueil.photo' => null,
    // Bibliothèque (décision du client du 06/12/2026) : règles de prêt du CDI, réglables par le
    // bibliothécaire. Valeurs proposées : 14 jours, 3 livres pour un élève, 5 pour le personnel.
    'bibliotheque.duree_pret_jours' => 14,
    'bibliotheque.emprunts_max_eleve' => 3,
    'bibliotheque.emprunts_max_personnel' => 5,
    // « Demander un document » au portail (lot 4 du 24/12/2026), par document : proposé aux familles,
    // remise (telechargement : PDF sur le portail ; retrait : au secrétariat), délai annoncé en heures
    // (24, 48, 72 ou 168) et frais à régler à la caisse (0 : gratuit). Réglable dans Documents › Demandes.
    'documents.demandes_en_ligne' => [
        'certificat_scolarite' => ['propose' => true, 'mode' => 'telechargement', 'delai' => 48, 'montant' => 0],
        'attestation_frequentation' => ['propose' => true, 'mode' => 'telechargement', 'delai' => 48, 'montant' => 0],
        'parcours_scolaire' => ['propose' => false, 'mode' => 'telechargement', 'delai' => 72, 'montant' => 0],
        'carte_scolaire' => ['propose' => false, 'mode' => 'retrait', 'delai' => 168, 'montant' => 0],
        'certificat_sortie' => ['propose' => true, 'mode' => 'retrait', 'delai' => 72, 'montant' => 0],
        'autre' => ['propose' => true, 'mode' => 'retrait', 'delai' => 72, 'montant' => 0],
    ],
    // S2-06 : colonnes de l'export des candidats au BEPC et au BAC, dans l'ordre (vide = toutes,
    // dans l'ordre proposé). Aucun modèle officiel fourni : à régler selon le fichier demandé.
    'examens.candidats.colonnes' => [],
    // Forum (demande du 18/12/2026) : heures où les élèves peuvent écrire (lire reste possible à
    // toute heure) ; le personnel écrit quand il veut. Proposition par défaut : de 6 h à 21 h.
    'forum.horaires_eleves' => ['debut' => '06:00', 'fin' => '21:00'],
    // Charte que chaque élève accepte avant d'écrire, modifiable dans Paramètres › Forum. Une charte
    // modifiée est à accepter de nouveau (sa version est l'empreinte du texte).
    'forum.charte' => "Le forum sert à s’entraider entre camarades : poser une question sur un exercice, expliquer une leçon, partager une information de la classe.\n\nJe reste poli et bienveillant : pas d’insulte, pas de moquerie, pas de menace.\nJe ne publie ni photo d’un camarade sans son accord, ni contenu choquant.\nJe ne donne pas les réponses d’une interrogation en cours.\nJe sais que mes messages sont lus par les enseignants et la vie scolaire, et qu’un message déplacé peut être masqué et sanctionné.\nSi un message me gêne, je le signale.",
    // Forum, lot 3 : un groupe par classe pour les parents (avec le professeur principal et l'éducateur),
    // fermé tant que l'établissement ne l'ouvre pas ; un groupe par club pour ses élèves et son
    // encadreur, ouvert dès que le forum et les clubs le sont.
    'forum.groupes_parents' => false,
    'forum.groupes_clubs' => true,
    // Forum, lot 5 (24/12/2026) : groupes automatiques par niveau, fermés tant que l'établissement ne
    // les ouvre pas. Élèves d'un niveau (par série au second cycle) et parents d'un niveau : le
    // personnel y publie d'abord (seuls les modérateurs écrivent) ; enseignants d'une discipline, et
    // d'une discipline dans un niveau.
    'forum.groupes_niveaux' => false,
    'forum.groupes_parents_niveaux' => false,
    'forum.groupes_disciplines' => false,
    'forum.groupes_disciplines_niveaux' => false,
    // Charte que chaque parent accepte avant d'écrire dans le groupe de la classe.
    'forum.charte_parents' => "Le groupe des parents sert aux informations de la classe : une réunion, une sortie, une fourniture, une question pratique au professeur principal.\n\nJe reste courtois : pas d’insulte, pas d’attaque contre un enseignant, un élève ou une famille.\nJe ne parle pas ici d’un enfant en particulier : ses notes, son comportement ou sa santé se règlent avec le professeur principal ou la vie scolaire.\nJe ne publie ni photo d’un enfant, ni publicité, ni message politique ou religieux, ni chaîne à faire suivre.\nJe sais que le groupe est lu par le professeur principal, l’éducateur et la vie scolaire, et qu’un message déplacé peut être masqué.\nSi un message me gêne, je le signale.",
    // Jeux éducatifs (demande du 25/12/2026) : jeux que l'établissement a retirés du portail (clés de
    // CatalogueJeux) ; vide = tous les jeux livrés sont proposés dès que le module est activé.
    'jeux.fermes' => [],
    // Lot 2 : heures où les élèves jouent ({debut, fin, week_end} en « HH:MM », week_end vrai = samedi et
    // dimanche toute la journée) ; null = à toute heure.
    'jeux.horaires' => null,
    // S2-10 : modules désactivés de l'établissement (Paramètres › Modules) ; vide = tout est actif.
    'modules.desactives' => [],
    // Modules « sur demande » (config/talensys/modules.php) activés dans l'établissement ; vide =
    // aucun (E-learning, demande du 18/12/2026 : le super administrateur choisit de l'ouvrir).
    'modules.actives' => [],
];
