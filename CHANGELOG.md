# Journal des modifications

Toutes les modifications notables de TalentSys Secondaire. Format inspiré de
[Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) ; numérotation [semver](https://semver.org/lang/fr/) :
version majeure pour un changement qui demande une action de l'établissement, mineure pour une
fonction ajoutée, corrective pour une correction. La version installée s'affiche à la fin de
`php artisan talensys:mettre-a-jour` et sur la page d'accueil de l'administrateur.

## [1.0.0] — 2026-12-05

Première version commerciale, conforme au cahier des charges fonctionnel v1.1 (04/12/2026).

### Fonctions
- **Socle (L0)** : installation en une commande, établissements d'un groupe, années scolaires et
  périodes, calendrier des congés, clôture de l'année avec rapport, comptes et rôles, double
  authentification, journal d'audit, sauvegardes et restauration, licence.
- **Structure pédagogique (L1)** : classes, programmes et coefficients, personnel et affectations.
- **Élèves et inscriptions (L2)** : inscriptions et réinscriptions, responsables, documents
  officiels, changement de série, parcours antérieur, responsables de classe, bourses.
- **Finances (L3)** : frais et échéances, caisse et reçus, remises et échéanciers, impayés et
  relances, dépenses, rapports.
- **Évaluations (L4)** : notes, moyennes et rangs, conseils de classe, bulletins, décisions de fin
  d'année, examens.
- **Vie scolaire (L5)** : appel, retards, justifications, discipline, infirmerie, carnet de correspondance.
- **Enseignants (L6)** : emplois du temps, cahier de textes, heures et absences des enseignants.
- **Portails et e-mails (L7)** : portail des parents et des élèves, messages aux familles par
  e-mail, courriers à imprimer pour les familles sans adresse.
- **Vie de l'établissement (L8)** : COGES, réunions, clubs et activités.
- **Gestion (L9)** : stock et inventaires, prêts de matériel, contrats, vacations et paie.

### Exploitation et conformité
- Jeu de démonstration `talensys:demo` (groupe fictif, trois années).
- Guides d'installation, d'exploitation et par rôle (`docs/guides`), consultables dans
  l'application par le lien « Aide ».
- Fonctionnement sans internet ; les e-mails bloqués par une coupure repartent d'eux-mêmes.
- Caisse fermée après 30 minutes d'inactivité ; sauvegarde quotidienne ou toutes les 6 heures.
- Export des données personnelles d'un élève ; anonymisation des anciens élèves (désactivée par défaut).
- « Annuler » pendant 10 secondes après la validation d'un appel, une justification, un retard ou
  la fin d'une saisie de notes.

### À valider par chaque établissement
- Taux de la paie (CNPS, impôt) : proposés, à confirmer par un expert-comptable (D22).
- Paramètres de calcul des bulletins : à recetter sur des bulletins réels (D14).
- Délais proposés : inactivité de la caisse (30 min), relance des e-mails (72 h), anonymisation (10 ans).
