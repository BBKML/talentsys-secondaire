<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\MoyenneBulletin;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Modeles\Signature;
use App\Domaine\Socle\Services\EnteteDocuments;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Services\Signatures;
use App\Domaine\Socle\Support\Montant;
use App\Domaine\Socle\Support\Nombre;
use App\Domaine\VieScolaire\Services\Absences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Bulletins de période et bulletins annuels (EVA-10, RG-EVA-04) : à la validation du
 * conseil, chaque bulletin est figé (données imprimées, empreinte, jeton de vérification)
 * et le PDF de la classe est conservé. Une correction après réouverture crée la version
 * suivante, « Bulletin rectificatif » ; l'élève dont rien n'a changé garde la sienne.
 * D8 : si l'établissement l'active, le bulletin d'un élève qui a un solde échu n'est ni
 * imprimé ni publié (ses notes restent consultables).
 */
final class Bulletins
{
    public function __construct(
        private readonly Pdf $pdf,
        private readonly Parametres $parametres,
        private readonly Resultats $resultats,
        private readonly ComptesEleves $comptes,
        private readonly Signatures $signatures,
    ) {}

    /** @var array<int, Signature|null> signataire des bulletins par campus, lu une fois par génération */
    private array $signataires = [];

    /**
     * Fige les bulletins de période de la classe à partir des résultats du conseil.
     *
     * Chaque bulletin est figé dans sa propre transaction ; `$apresChaque` suit la progression
     * (S2-09, génération dans la file d'attente).
     *
     * @param  array<string, mixed>  $resultats  sortie de Resultats::classe()
     * @param  (callable(): void)|null  $apresChaque
     * @return array{nouveaux: int, rectificatifs: int, inchanges: int}
     */
    public function figer(ConseilClasse $conseil, array $resultats, User $auteur, ?callable $apresChaque = null): array
    {
        $conseil->loadMissing(['classe.professeurPrincipal', 'classe.anneeScolaire', 'periode']);
        $entite = Entite::query()->findOrFail($conseil->classe->entite_id);
        $compte = ['nouveaux' => 0, 'rectificatifs' => 0, 'inchanges' => 0];
        foreach ($resultats['eleves'] as $ligne) {
            $contenu = $this->contenu($resultats, $ligne, $conseil->classe, $conseil->periode, $entite);
            $matieres = $this->moyennesMatieres($resultats, $ligne);
            $compte[DB::transaction(fn () => $this->versionner($conseil, $ligne['inscription'], $conseil->periode_id, $contenu, $ligne, $auteur, $matieres))]++;
            if ($apresChaque !== null) {
                $apresChaque();
            }
        }

        [$chemin, $empreinte] = $this->conserver($this->rendre($this->enVigueur($conseil), $entite), $conseil->classe);
        $conseil->update(['bulletins_chemin' => $chemin, 'bulletins_empreinte' => $empreinte]);

        return $compte;
    }

    /**
     * Fige les bulletins annuels (conseil de fin d'année).
     *
     * @param  array<string, mixed>  $annuels  sortie de ResultatsAnnuels::classe()
     * @param  array<int, ?string>  $appreciations  appréciation du conseil par inscription
     * @param  (callable(): void)|null  $apresChaque
     * @return array{nouveaux: int, rectificatifs: int, inchanges: int}
     */
    public function figerAnnuels(ConseilClasse $conseil, array $annuels, array $appreciations, User $auteur, ?callable $apresChaque = null): array
    {
        $conseil->loadMissing(['classe.professeurPrincipal', 'classe.anneeScolaire']);
        $entite = Entite::query()->findOrFail($conseil->classe->entite_id);
        $compte = ['nouveaux' => 0, 'rectificatifs' => 0, 'inchanges' => 0];
        foreach ($annuels['eleves'] as $ligne) {
            $contenu = $this->contenuAnnuel($annuels, $ligne, $conseil->classe, $entite, $appreciations[$ligne['inscription']->id] ?? null);
            $compte[DB::transaction(fn () => $this->versionner($conseil, $ligne['inscription'], null, $contenu, $ligne, $auteur))]++;
            if ($apresChaque !== null) {
                $apresChaque();
            }
        }

        [$chemin, $empreinte] = $this->conserver($this->rendre($this->enVigueur($conseil, true), $entite), $conseil->classe);
        $conseil->update(['annuels_chemin' => $chemin, 'annuels_empreinte' => $empreinte]);

        return $compte;
    }

    /**
     * Bulletin d'un élève parti avant le conseil (RG-EVA-06), édité sur demande avec la
     * mention « Non classé ».
     */
    public function surDemande(Inscription $inscription, Periode $periode, User $auteur): Bulletin
    {
        $inscription->loadMissing(['eleve', 'classe.professeurPrincipal', 'classe.anneeScolaire']);
        if ($inscription->etat !== EtatInscription::Partie || $inscription->date_depart === null || $inscription->date_depart->lt($periode->date_debut)) {
            throw new RegleMetierException('Le bulletin sur demande concerne un élève parti pendant la période.');
        }
        $existant = Bulletin::query()->where('inscription_id', $inscription->id)->where('periode_id', $periode->id)->where('statut', StatutBulletin::Valide)->first();
        if ($existant !== null) {
            return $existant;
        }
        $classe = $inscription->classe;
        $entite = Entite::query()->findOrFail($classe->entite_id);
        $resultats = $this->resultats->classe($classe, $periode);
        $ligne = $this->resultats->horsClassement($classe, $periode, $inscription);
        $contenu = ['non_classe_motif' => 'élève parti le '.$inscription->date_depart->format('d/m/Y')] + $this->contenu($resultats, $ligne, $classe, $periode, $entite);

        $matieres = $this->moyennesMatieres($resultats, $ligne);

        return DB::transaction(function () use ($inscription, $periode, $contenu, $ligne, $auteur, $matieres) {
            $this->versionner(null, $inscription, $periode->id, $contenu, $ligne, $auteur, $matieres);

            return Bulletin::query()->where('inscription_id', $inscription->id)->where('periode_id', $periode->id)->where('statut', StatutBulletin::Valide)->firstOrFail();
        });
    }

    /**
     * Bulletins en vigueur d'un conseil (de période, ou annuels), par ordre alphabétique.
     *
     * @return Collection<int, Bulletin>
     */
    public function enVigueur(ConseilClasse $conseil, bool $annuels = false): Collection
    {
        return Bulletin::query()->with('inscription.eleve')->where('conseil_classe_id', $conseil->id)->where('statut', StatutBulletin::Valide)
            ->when($annuels, fn ($q) => $q->whereNull('periode_id'), fn ($q) => $q->whereNotNull('periode_id'))->get()
            ->sortBy(fn (Bulletin $b) => mb_strtoupper($b->inscription->eleve->nom.' '.$b->inscription->eleve->prenoms))->values()->toBase();
    }

    /**
     * PDF de la classe conservé à la validation, contrôlé par son empreinte. Si la retenue
     * pour impayé est active, il est refait sans les bulletins retenus.
     */
    public function pdfClasse(ConseilClasse $conseil, bool $annuels = false): string
    {
        $chemin = $annuels ? $conseil->annuels_chemin : $conseil->bulletins_chemin;
        if ($chemin === null) {
            throw new RegleMetierException($annuels ? 'Les bulletins annuels se génèrent à la validation du conseil de fin d’année.' : 'Les bulletins de cette classe ne sont pas encore générés : validez d’abord le conseil de classe.');
        }
        if ($this->retenueActive($conseil->entite_id)) {
            $retenus = $this->retenus($this->enVigueur($conseil, $annuels)->pluck('inscription'));
            $aImprimer = $this->enVigueur($conseil, $annuels)->reject(fn (Bulletin $b) => isset($retenus[$b->inscription_id]));
            if ($aImprimer->isEmpty()) {
                throw new RegleMetierException('Tous les bulletins de la classe sont retenus pour impayé.');
            }

            return $this->rendre($aImprimer->values(), Entite::query()->findOrFail($conseil->entite_id));
        }
        $contenu = (string) Storage::disk('local')->get($chemin);
        if (! hash_equals((string) ($annuels ? $conseil->annuels_empreinte : $conseil->bulletins_empreinte), hash('sha256', $contenu))) {
            throw new RegleMetierException('Le fichier des bulletins a été altéré : rouvrez puis validez de nouveau le conseil, et prévenez l’administrateur.');
        }

        return $contenu;
    }

    /** Un bulletin seul, rendu depuis ses données figées (sauf retenue pour impayé, D8). */
    public function pdf(Bulletin $bulletin): string
    {
        $bulletin->loadMissing('inscription.eleve');
        $retenu = $this->retenus(collect([$bulletin->inscription]));
        if ($retenu !== []) {
            throw new RegleMetierException('Bulletin retenu : '.$bulletin->inscription->eleve->prenoms.' a un solde échu de '.Montant::formater($retenu[$bulletin->inscription_id])
                .'. Il sera remis après règlement au guichet ; les notes restent consultables.');
        }

        return $this->rendre(collect([$bulletin]), Entite::query()->findOrFail($bulletin->entite_id));
    }

    public function retenueActive(?int $entiteId): bool
    {
        return (bool) $this->parametres->valeur('bulletins.retenue_impayes', $entiteId);
    }

    /**
     * Élèves dont le bulletin est retenu (D8) : solde échu non réglé, si la retenue est active.
     *
     * @param  iterable<Inscription>  $inscriptions
     * @return array<int, int> solde échu par inscription retenue
     */
    public function retenus(iterable $inscriptions): array
    {
        $retenus = [];
        foreach ($inscriptions as $inscription) {
            if (! $this->retenueActive($inscription->entite_id)) {
                return [];
            }
            $echu = (int) $this->comptes->situation($inscription)['echu'];
            if ($echu > 0) {
                $retenus[$inscription->id] = $echu;
            }
        }

        return $retenus;
    }

    /**
     * Crée la version suivante d'un bulletin si son contenu a changé.
     *
     * @param  array<string, mixed>  $contenu
     * @param  array{moyenne: ?string, rang: ?string, classe: bool, exacte: ?string}  $resultat
     * @param  list<array<string, mixed>>  $matieres  moyennes par matière en nombres (B-02), bulletin de période
     * @return 'nouveaux'|'rectificatifs'|'inchanges'
     */
    private function versionner(?ConseilClasse $conseil, Inscription $inscription, ?int $periodeId, array $contenu, array $resultat, User $auteur, array $matieres = []): string
    {
        $precedent = Bulletin::query()->where('inscription_id', $inscription->id)->where('periode_id', $periodeId)
            ->where('statut', StatutBulletin::Valide)->orderByDesc('version')->first();
        if ($precedent !== null && $this->signature($precedent->donnees['contenu'] ?? []) === $this->signature($contenu)) {
            return 'inchanges';
        }

        $maintenant = CarbonImmutable::now();
        $jeton = Str::random(32);
        $donnees = [
            'contenu' => $contenu,
            'version' => $precedent === null ? 1 : $precedent->version + 1,
            'rectificatif' => $precedent === null ? null : ($conseil->motif_reouverture ?? 'Correction après réouverture du conseil de classe'),
            'valide_le' => $maintenant->format('d/m/Y'),
            'jeton' => $jeton,
            // Moyenne exacte, sans arrondi : la moyenne annuelle part d'elle (§6.4).
            'moyenne_exacte' => $resultat['exacte'],
        ];
        $precedent?->update(['statut' => StatutBulletin::Remplace]);
        $bulletin = Bulletin::query()->create([
            'entite_id' => $inscription->entite_id, 'inscription_id' => $inscription->id, 'periode_id' => $periodeId,
            'conseil_classe_id' => $conseil?->id, 'version' => $donnees['version'], 'donnees' => $donnees,
            'moyenne' => $resultat['moyenne'], 'rang' => $resultat['rang'] === null ? null : (int) $resultat['rang'],
            'ex_aequo' => str_contains((string) $resultat['rang'], 'ex'), 'non_classe' => ! $resultat['classe'],
            'empreinte_sha256' => $this->empreinte($donnees), 'jeton_verification' => $jeton,
            'statut' => StatutBulletin::Valide, 'motif_rectification' => $donnees['rectificatif'],
            'genere_par' => $auteur->id, 'genere_le' => $maintenant,
        ]);
        if ($matieres !== []) {
            MoyenneBulletin::query()->insert(array_map(fn (array $m) => $m + ['entite_id' => $bulletin->entite_id, 'bulletin_id' => $bulletin->id], $matieres));
        }

        return $precedent === null ? 'nouveaux' : 'rectificatifs';
    }

    /** @return array{0: string, 1: string} chemin et empreinte du PDF conservé */
    private function conserver(string $pdf, Classe $classe): array
    {
        $chemin = 'bulletins/'.$classe->entite_id.'/'.$classe->anneeScolaire->libelle.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($chemin, $pdf);

        return [$chemin, hash('sha256', $pdf)];
    }

    /**
     * @param  Collection<int, Bulletin>  $bulletins
     */
    private function rendre(Collection $bulletins, Entite $entite): string
    {
        $image = fn (?string $chemin, string $type = 'image/png') => $chemin && Storage::disk('local')->exists($chemin)
            ? 'data:'.$type.';base64,'.base64_encode((string) Storage::disk('local')->get($chemin))
            : null;

        return $this->pdf->depuisVue('pdf.evaluations.bulletins', [
            'bulletins' => $bulletins->map(function (Bulletin $b) use ($image) {
                $adresse = route('bulletins.verification', $b->jeton_verification);

                return [
                    'donnees' => $b->donnees,
                    'adresse' => $adresse,
                    'qr' => 'data:image/svg+xml;base64,'.base64_encode((string) QrCode::format('svg')->size(200)->margin(0)->errorCorrection('M')->generate($adresse)),
                    // Photo officielle prise par l'établissement (seule admise sur les documents) : lue au
                    // rendu, comme le logo et le cachet, pour ne pas alourdir les données figées.
                    'photo' => $image($b->inscription->eleve->photo_chemin, 'image/jpeg'),
                    // Signature retenue à la génération (Paramètres › Signatures), tant qu'elle est active.
                    'signature' => $this->signatures->parId($b->donnees['contenu']['etablissement']['signature_id'] ?? null),
                ];
            })->all(),
            'logo' => $image($entite->logo_chemin),
            'cachet' => $image($entite->cachet_chemin),
            'titre' => 'Bulletins',
        ], 'portrait', 'a4', false);
    }

    /**
     * Ce que tout bulletin imprime en tête : établissement, classe, identité de l'élève.
     *
     * @return array<string, mixed>
     */
    private function identite(Classe $classe, Entite $entite, Inscription $inscription, int $effectif): array
    {
        $eleve = $inscription->eleve;
        if (! array_key_exists($entite->id, $this->signataires)) {
            $this->signataires[$entite->id] = $this->signatures->signataire(DocumentSigne::Bulletin, $entite->id);
        }
        $signataire = $this->signataires[$entite->id];

        return [
            'etablissement' => [
                'nom' => $entite->nom, 'adresse' => $entite->adresse,
                'telephone' => $entite->telephone ? Telephone::formater($entite->telephone) : null,
                'autorisation' => $entite->numero_autorisation,
                'code_mena' => $entite->code_mena, 'iepp' => $entite->iepp,
                // Signataire figé avec le bulletin : celui de Paramètres › Signatures s'il y en a un, sinon celui du campus.
                'signataire_titre' => $signataire->fonction ?? ($entite->signataire_titre ?? 'Le chef d’établissement'),
                'signataire_nom' => $signataire !== null ? $signataire->nom : $entite->signataire_nom,
                'signataire_delegation' => (bool) $signataire?->par_delegation,
                'signature_id' => $signataire?->id,
            ],
            'entete' => app(EnteteDocuments::class)->lignes($entite),
            'annee' => $classe->anneeScolaire->libelle,
            'classe' => $classe->nom,
            'effectif' => $effectif,
            'professeur_principal' => $classe->professeurPrincipal?->nomComplet(),
            'eleve' => [
                'nom' => $eleve->nom.' '.$eleve->prenoms,
                'matricule' => $eleve->matricule,
                'matricule_national' => $eleve->matricule_national,
                'sexe' => $eleve->sexe === 'F' ? 'Féminin' : 'Masculin',
                'naissance' => $eleve->date_naissance->format('d/m/Y').($eleve->lieu_naissance ? ' à '.$eleve->lieu_naissance : ''),
                'redoublant' => $inscription->redoublant,
                'statut' => $inscription->statut_affectation->libelle(),
                'regime' => $inscription->regime->libelle(),
            ],
            'pied' => trim((string) $this->parametres->valeur('bulletins.pied', $classe->entite_id)),
            // Mentions du modèle ivoirien ajoutées après coup : absentes des bulletins plus anciens,
            // elles ne comptent pas dans la signature (un bulletin ne devient pas rectificatif pour elles).
            'complements' => ['nationalite' => $eleve->nationalite, 'email' => $entite->email],
        ];
    }

    /**
     * Bulletin de période : tout ce qu'il imprime, en texte prêt à afficher.
     *
     * @param  array<string, mixed>  $resultats
     * @param  array<string, mixed>  $ligne
     * @return array<string, mixed>
     */
    private function contenu(array $resultats, array $ligne, Classe $classe, Periode $periode, Entite $entite): array
    {
        $virgule = fn (?string $v) => $v === null ? null : str_replace('.', ',', $v);
        $sanction = fn (Sanction $s, string $pour) => $s === Sanction::Aucune ? null : $s->libelle($pour);
        $identite = $this->identite($classe, $entite, $ligne['inscription'], count($resultats['eleves']));
        $identite['complements'] += [
            'rappel' => $this->rappel($ligne['inscription'], $periode),
            // Case « Refusé » : le barème proposait une distinction, le conseil a décidé « aucune ».
            'distinction_refusee' => ($ligne['distinction_decidee'] ?? false) && $ligne['distinction'] === Distinction::Aucune
                && ($ligne['distinction_proposee'] ?? Distinction::Aucune) !== Distinction::Aucune,
        ];

        return $identite + [
            'type' => 'periode',
            'periode' => $periode->libelle,
            'groupes' => $this->groupes($resultats, $ligne, $classe->entite_id),
            'total' => ['coefficients' => Nombre::decimal(bcadd($ligne['coefficients'], '0', 2)), 'points' => $virgule($ligne['points'])],
            'moyenne' => $virgule($ligne['moyenne']),
            'rang' => $ligne['rang'],
            'non_classe' => ! $ligne['classe'],
            'classes' => count($resultats['moyennes_affichees']),
            'statistiques' => [
                'moyenne' => $virgule($resultats['statistiques']['moyenne']),
                'plus_forte' => $virgule($resultats['statistiques']['plus_forte']),
                'plus_faible' => $virgule($resultats['statistiques']['plus_faible']),
            ],
            'distinction' => $ligne['distinction'] === Distinction::Aucune ? null : $ligne['distinction']->libelle(),
            'sanction_travail' => $sanction($ligne['sanction_travail'], 'de travail'),
            'sanction_conduite' => $sanction($ligne['sanction_conduite'], 'de conduite'),
            'appreciation' => $ligne['appreciation'],
            'assiduite' => $this->assiduite($ligne['assiduite'] ?? null),
            // Présent seulement si le conseil a changé la moyenne : les autres bulletins gardent leur signature.
            ...(($ligne['motif_moyenne'] ?? null) === null ? [] : ['moyenne_du_conseil' => true]),
            'colonnes' => [
                'rang' => (bool) $this->parametres->valeur('bulletins.rang_matiere', $classe->entite_id),
                'professeurs' => (bool) $this->parametres->valeur('bulletins.professeurs', $classe->entite_id),
            ],
        ];
    }

    /**
     * Audit B-02 : les moyennes par matière du bulletin, en nombres, telles qu'imprimées (mêmes
     * valeurs que les lignes du JSON, sans mise en forme) ; « NC » et « Dispensé » en état.
     *
     * @param  array<string, mixed>  $resultats
     * @param  array<string, mixed>  $ligne
     * @return list<array<string, mixed>>
     */
    private function moyennesMatieres(array $resultats, array $ligne): array
    {
        $lignes = [];
        foreach ($resultats['matieres'] as $colonne) {
            $saMatiere = $ligne['matieres'][$colonne['matiere']->id] ?? null;
            $dispense = $saMatiere === null && in_array($colonne['matiere']->id, $ligne['dispenses'] ?? [], true);
            if ($saMatiere === null && ! $dispense) {
                continue;
            }
            $rang = (string) ($saMatiere['rang'] ?? '');
            $lignes[] = [
                'matiere_id' => $colonne['matiere']->id,
                'facultative' => $colonne['facultative'],
                'etat' => match (true) {
                    $dispense => MoyenneBulletin::DISPENSE,
                    $saMatiere['moyenne'] === null => MoyenneBulletin::NC,
                    default => MoyenneBulletin::NOTEE,
                },
                'coefficient' => $dispense ? null : $colonne['coefficient'],
                'moyenne' => $dispense ? null : $saMatiere['moyenne'],
                'rang' => preg_match('/^\d+/', $rang, $chiffres) === 1 ? (int) $chiffres[0] : null,
                'ex_aequo' => str_contains($rang, 'ex'),
                'enseignant' => $colonne['enseignant'],
                'personnel_id' => $colonne['personnel_id'] ?? null,
            ];
        }

        return $lignes;
    }

    /**
     * Lignes du bulletin par groupe de matières, avec sous-totaux.
     *
     * @param  array<string, mixed>  $resultats
     * @param  array<string, mixed>  $ligne
     * @return list<array<string, mixed>>
     */
    public function groupes(array $resultats, array $ligne, int $entiteId): array
    {
        $moteur = $this->resultats->moteur($entiteId)->moyennes();
        $virgule = fn (?string $v) => $v === null ? null : str_replace('.', ',', $v);
        $groupes = [];
        foreach ($resultats['matieres'] as $colonne) {
            $saMatiere = $ligne['matieres'][$colonne['matiere']->id] ?? null;
            $cle = $colonne['groupe']->value;
            if ($saMatiere === null && in_array($colonne['matiere']->id, $ligne['dispenses'] ?? [], true)) {
                // S2-05 : dispensé, ni note ni coefficient ni rang.
                $groupes[$cle] ??= ['libelle' => $colonne['groupe']->libelle(), 'lignes' => [], 'points' => '0', 'coefficients' => '0'];
                $groupes[$cle]['lignes'][] = [
                    'matiere' => $colonne['matiere']->libelle, 'coefficient' => '—', 'moyenne' => 'Dispensé', 'points' => null, 'rang' => null,
                    'enseignant' => $colonne['enseignant'], 'appreciation' => null, 'moyenne_classe' => $virgule($colonne['statistiques']['moyenne']),
                ];

                continue;
            }
            if ($saMatiere === null) {
                continue;
            }
            $groupes[$cle] ??= ['libelle' => $colonne['groupe']->libelle(), 'lignes' => [], 'points' => '0', 'coefficients' => '0'];
            $groupes[$cle]['lignes'][] = [
                'matiere' => $colonne['matiere']->libelle.($colonne['facultative'] ? ' (facultative)' : ''),
                'coefficient' => Nombre::decimal($colonne['coefficient']),
                'moyenne' => $virgule($saMatiere['moyenne']) ?? 'NC',
                'points' => $virgule($saMatiere['points']),
                'rang' => $saMatiere['rang'],
                'enseignant' => $colonne['enseignant'],
                'appreciation' => $saMatiere['appreciation'],
                'moyenne_classe' => $virgule($colonne['statistiques']['moyenne']),
            ];
            if ($saMatiere['exacte'] !== null && ! $colonne['facultative']) {
                // Bilan du groupe sur les moyennes retenues, comme la moyenne générale.
                $groupes[$cle]['points'] = bcadd($groupes[$cle]['points'], bcmul($moteur->retenue($saMatiere['exacte']), $colonne['coefficient'], 24), 24);
                $groupes[$cle]['coefficients'] = bcadd($groupes[$cle]['coefficients'], $colonne['coefficient'], 24);
            }
        }

        return array_values(array_map(function (array $groupe) use ($moteur, $virgule) {
            $aDesNotes = bccomp($groupe['coefficients'], '0', 24) > 0;

            return [
                'libelle' => $groupe['libelle'],
                'lignes' => $groupe['lignes'],
                'coefficients' => Nombre::decimal(bcadd($groupe['coefficients'], '0', 2)),
                'points' => $aDesNotes ? $virgule($moteur->arrondir($groupe['points'])) : null,
                'moyenne' => $aDesNotes ? $virgule($moteur->arrondir(bcdiv($groupe['points'], $groupe['coefficients'], 24))) : null,
            ];
        }, $groupes));
    }

    /**
     * Bulletin annuel : moyenne de chaque période, moyenne et rang annuels, examen, décision.
     *
     * @param  array<string, mixed>  $annuels
     * @param  array<string, mixed>  $ligne
     * @return array<string, mixed>
     */
    private function contenuAnnuel(array $annuels, array $ligne, Classe $classe, Entite $entite, ?string $appreciation): array
    {
        $virgule = fn (?string $v) => $v === null ? null : str_replace('.', ',', $v);
        $decision = $ligne['decision'];
        $serie = $ligne['serie_orientation_id'] ? Serie::query()->find($ligne['serie_orientation_id']) : null;
        $texteDecision = match (true) {
            $decision === null && $annuels['examen'] !== null && $ligne['examen'] === null => 'Décision après le résultat du '.$annuels['examen'],
            $decision === null => null,
            $decision === DecisionAnnuelle::Admis && $ligne['niveau_destination'] !== null => 'Admis(e) en '.$ligne['niveau_destination']->libelle.($serie ? ' '.$serie->code : ''),
            $decision === DecisionAnnuelle::Admis => 'Admis(e) : fin de cycle',
            default => $decision->libelle(),
        };

        return $this->identite($classe, $entite, $ligne['inscription'], count($annuels['eleves'])) + [
            'type' => 'annuel',
            'periode' => 'Bulletin annuel',
            'periodes' => array_values($annuels['periodes']->map(fn (Periode $p) => [
                'libelle' => $p->libelle,
                'moyenne' => $virgule($ligne['periodes'][$p->id]['moyenne'] ?? null),
                'rang' => $ligne['periodes'][$p->id]['rang'] ?? null,
                'reportee' => $ligne['periodes'][$p->id]['reportee'] ?? null,
            ])->all()),
            'moyenne' => $virgule($ligne['moyenne']),
            'rang' => $ligne['rang'],
            'non_classe' => ! $ligne['classe'],
            'classes' => count(array_filter($annuels['eleves'], fn (array $l) => $l['classe'])),
            'statistiques' => [
                'moyenne' => $virgule($annuels['statistiques']['moyenne']),
                'plus_forte' => $virgule($annuels['statistiques']['plus_forte']),
                'plus_faible' => $virgule($annuels['statistiques']['plus_faible']),
            ],
            'examen' => $annuels['examen'] === null ? null : [
                'nom' => $annuels['examen'],
                'resultat' => $ligne['examen']?->libelle() ?? 'Résultat non encore connu',
                'mention' => $ligne['mention'],
            ],
            'decision' => $texteDecision,
            'decision_courte' => $decision?->court(),
            'appreciation' => $appreciation,
            'assiduite' => $this->assiduite($ligne['assiduite'] ?? null),
        ];
    }

    /**
     * VIE-09, CA-VIE-03 : heures d'absence justifiées et non justifiées, exclusion, retards, sanctions.
     *
     * @param  array{justifiees: int, non_justifiees: int, exclusion: int, retards: int, sanctions?: int}|null  $cumul
     * @return array{justifiees: string, non_justifiees: string, exclusion: ?string, retards: int, sanctions: int}
     */
    private function assiduite(?array $cumul): array
    {
        $cumul ??= ['justifiees' => 0, 'non_justifiees' => 0, 'exclusion' => 0, 'retards' => 0];

        return [
            'justifiees' => Absences::heures($cumul['justifiees']),
            'non_justifiees' => Absences::heures($cumul['non_justifiees']),
            'exclusion' => $cumul['exclusion'] > 0 ? Absences::heures($cumul['exclusion']) : null,
            'retards' => $cumul['retards'],
            'sanctions' => $cumul['sanctions'] ?? 0,
        ];
    }

    /**
     * Cadre « Rappel » : moyenne et rang des périodes précédentes de l'année, tels que leurs
     * bulletins en vigueur les impriment.
     *
     * @return list<array{libelle: string, moyenne: ?string, rang: ?string, classes: ?int}>
     */
    private function rappel(Inscription $inscription, Periode $periode): array
    {
        return Bulletin::query()->with('periode')->where('inscription_id', $inscription->id)->where('statut', StatutBulletin::Valide)
            ->whereHas('periode', fn ($q) => $q->where('annee_scolaire_id', $periode->annee_scolaire_id)->where('ordre', '<', $periode->ordre))
            ->get()->sortBy(fn (Bulletin $b) => $b->periode->ordre)
            ->map(fn (Bulletin $b) => [
                'libelle' => $b->periode->libelle,
                'moyenne' => $b->donnees['contenu']['moyenne'] ?? null,
                'rang' => ($b->donnees['contenu']['non_classe'] ?? false) ? null : ($b->donnees['contenu']['rang'] ?? null),
                'classes' => $b->donnees['contenu']['classes'] ?? null,
            ])->values()->all();
    }

    /**
     * Ce qui fait qu'un bulletin a changé : les résultats de l'élève, pas les statistiques
     * de la classe. Corriger la note d'un élève ne refait donc que les bulletins des
     * élèves dont les résultats (ou le rang) changent.
     *
     * @param  array<mixed>  $contenu
     */
    private function signature(array $contenu): string
    {
        unset($contenu['statistiques'], $contenu['complements']);
        foreach ($contenu['groupes'] ?? [] as $g => $groupe) {
            foreach ($groupe['lignes'] ?? [] as $l => $ligne) {
                unset($contenu['groupes'][$g]['lignes'][$l]['moyenne_classe']);
            }
        }

        return $this->empreinte($contenu);
    }

    /**
     * Empreinte SHA-256 des données figées, sur leur forme canonique (clés triées) : MySQL
     * réordonne les clés d'une colonne JSON, l'empreinte doit rester la même une fois relue.
     *
     * @param  array<mixed>  $donnees
     */
    public function empreinte(array $donnees): string
    {
        $canonique = function (mixed $valeur) use (&$canonique): mixed {
            if (! is_array($valeur)) {
                return $valeur;
            }
            if (! array_is_list($valeur)) {
                ksort($valeur);
            }

            return array_map($canonique, $valeur);
        };

        return hash('sha256', (string) json_encode($canonique($donnees), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
