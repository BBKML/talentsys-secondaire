<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Enums\StatutPreinscription;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Enums\TypeInscription;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Preinscription;
use App\Domaine\Eleves\Services\DocumentsEleves;
use App\Domaine\Eleves\Services\Eleves;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Preinscriptions;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Obligations;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Portail\Services\AccesInscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Inscrire un élève (P-SEC-1, CA-ELV-01) : une seule page, l'élève, son
 * responsable, sa scolarité, puis « Inscrire ». Ce qui peut l'être est proposé.
 */
#[Title('Inscrire un élève')]
class NouvelleInscription extends Component
{
    use ChoisitUneAnnee;

    /** Photo choisie avant « Inscrire » (28/12/2026, facultative) : gardée de côté le temps de la saisie. */
    #[Locked]
    public ?string $photoCle = null;

    /** Aperçu réduit de cette photo (JPEG en base64). */
    #[Locked]
    public ?string $photoApercu = null;

    public bool $panneauPhoto = false;

    /** Élève déjà connu choisi (réinscription, homonyme reconnu, passage dans le groupe). */
    #[Locked]
    public ?int $eleveId = null;

    public string $nom = '';

    public string $prenoms = '';

    public string $sexe = '';

    public string $dateNaissance = '';

    public string $lieuNaissance = '';

    public string $nationalite = '';

    public string $matriculeNational = '';

    public string $quartier = '';

    /** Homonyme écarté : l'utilisateur confirme qu'il s'agit d'une autre personne (RG-ELV-02). */
    public bool $autrePersonne = false;

    /** @var list<array{telephone: string, nom: string, prenoms: string, email: string, lien: string, responsable_financier: bool, choix_numero: string, tuteur_existant: string, choix_manuel: bool}> */
    public array $responsables = [];

    public string $type = 'nouvelle';

    public ?int $niveauId = null;

    public ?int $serieId = null;

    public ?int $classeId = null;

    public string $statut = 'non_affecte';

    public string $regime = 'externe';

    public bool $redoublant = false;

    public string $refDecision = '';

    /** @var array<string, string> groupe d'options => identifiant choisi */
    public array $options = [];

    /** @var array<string, string> ELV-14 : dernière année avant l'arrivée (facultatif) */
    public array $anterieur = ['annee' => '', 'etablissement' => '', 'classe' => '', 'moyenne' => '', 'decision' => ''];

    /** Frais facultatifs choisis (type_id => coché) ; d'office ceux propres au régime. */
    public array $fraisFacultatifs = [];

    public bool $fraisModifies = false;

    #[Locked]
    public ?int $inscriptionCreee = null;

    /** Demande de préinscription reprise dans ce formulaire. */
    #[Locked]
    public ?int $preinscriptionId = null;

    /** @var list<string> */
    public array $avertissements = [];

    /** Fiche d'inscription délivrée depuis la confirmation (P-SEC-1, étape 5). */
    #[Locked]
    public ?int $ficheImprimee = null;

    /**
     * Codes provisoires du portail ouverts à l'inscription (25/12/2026) : « eleve » ou « tuteur:ID » =>
     * code. Gardés le temps de remettre la fiche, jamais en base ; oubliés à l'inscription suivante.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $codesPortail = [];

    /** @var list<string> accès au portail qui n'ont pas pu s'ouvrir, et pourquoi */
    #[Locked]
    public array $notesPortail = [];

    public function mount(): void
    {
        $this->authorize('inscriptions.creer');
        $this->nationalite = (string) config('talensys.general.nationalite');
        $this->responsables = [$this->responsableVide()];
        $demande = request()->integer('preinscription');
        if ($demande > 0 && $this->auteur()->can('preinscriptions.traiter')) {
            $this->reprendre(Preinscription::query()->where('statut', StatutPreinscription::EnAttente)->findOrFail($demande));
        }
    }

    /** « Inscrire » depuis Préinscriptions (30/12/2026) : le formulaire est rempli, tout reste modifiable. */
    private function reprendre(Preinscription $demande): void
    {
        $this->preinscriptionId = $demande->id;
        $this->nom = $demande->nom;
        $this->prenoms = $demande->prenoms;
        $this->sexe = $demande->sexe;
        $this->dateNaissance = $demande->date_naissance->toDateString();
        $this->lieuNaissance = (string) $demande->lieu_naissance;
        $this->matriculeNational = (string) $demande->matricule_national;
        $this->niveauId = $demande->niveau_id;
        $this->responsables = [[
            'telephone' => Telephone::formater($demande->responsable_telephone), 'nom' => $demande->responsable_nom, 'prenoms' => $demande->responsable_prenoms,
            'email' => (string) $demande->responsable_email, 'lien' => $demande->responsable_lien->value,
        ] + $this->responsableVide()];
        $this->updatedResponsables(null, '0.telephone');
    }

    public function choisirEleve(int $id): void
    {
        $eleve = $this->eleveAccessible($id);
        $this->eleveId = $eleve->id;
        $this->retirerPhoto();
        $this->autrePersonne = false;

        // Inscrit l'an dernier dans cet établissement : c'est une réinscription.
        $this->type = $eleve->inscriptions()->exists() ? 'reinscription' : 'nouvelle';
    }

    public function changerEleve(): void
    {
        $this->eleveId = null;
        $this->type = 'nouvelle';
        $this->retirerPhoto();
    }

    public function ouvrirPhoto(): void
    {
        $this->exigerDroitPhoto();
        $this->resetErrorBag('photo');
        $this->panneauPhoto = true;
    }

    public function fermerPanneau(): void
    {
        $this->panneauPhoto = false;
    }

    /** La photo attend l'inscription (l'élève n'existe pas encore) ; sans inscription, elle disparaît seule. */
    public function enregistrerPhoto(string $image, Eleves $eleves): void
    {
        $this->exigerDroitPhoto();
        try {
            if (! preg_match('#^data:image/(jpeg|png|webp);base64,(.+)$#', $image, $m)) {
                throw new RegleMetierException('Format de photo non reconnu : JPEG, PNG ou WebP.');
            }
            $photo = $eleves->photoRecadree((string) base64_decode($m[2], true));
            $apercu = $eleves->photoRecadree($photo, 160, 200);
        } catch (RegleMetierException $erreur) {
            $this->addError('photo', $erreur->getMessage());

            return;
        }
        $this->retirerPhoto();
        $this->photoCle = 'photo-inscription:'.Str::uuid();
        Cache::put($this->photoCle, base64_encode($photo), now()->addHours(12));
        $this->photoApercu = base64_encode($apercu);
        $this->panneauPhoto = false;
    }

    /** Élève déjà connu : sa photo se change comme sur sa fiche (eleves.modifier). */
    private function exigerDroitPhoto(): void
    {
        $this->authorize($this->eleveId ? 'eleves.modifier' : 'inscriptions.creer');
    }

    public function retirerPhoto(): void
    {
        if ($this->photoCle !== null) {
            Cache::forget($this->photoCle);
        }
        $this->reset('photoCle', 'photoApercu');
    }

    /** Après l'inscription : une photo refusée ou perdue n'empêche jamais d'inscrire, elle est signalée. */
    private function rangerPhoto(Eleve $eleve): void
    {
        if ($this->photoCle === null) {
            return;
        }
        $photo = Cache::get($this->photoCle);
        try {
            if (! is_string($photo)) {
                throw new RegleMetierException('la photo n’est plus disponible');
            }
            app(Eleves::class)->enregistrerPhoto($eleve, (string) base64_decode($photo, true));
        } catch (RegleMetierException) {
            $this->avertissements[] = 'La photo n’a pas pu être enregistrée : ajoutez-la sur la fiche de l’élève.';
        }
        $this->retirerPhoto();
    }

    public function ajouterResponsable(): void
    {
        if (count($this->responsables) < 2) {
            $this->responsables[] = $this->responsableVide();
        }
    }

    public function retirerResponsable(int $index): void
    {
        if ($index > 0) {
            unset($this->responsables[$index]);
            $this->responsables = array_values($this->responsables);
        }
    }

    public function updatedNiveauId(): void
    {
        $this->serieId = null;
        $this->classeId = null;
        $this->options = [];
    }

    public function updatedSerieId(): void
    {
        $this->classeId = null;
        $this->options = [];
    }

    public function updatedClasseId(): void
    {
        $this->options = [];
        $this->fraisModifies = false;
    }

    public function updatedStatut(): void
    {
        $this->fraisModifies = false;
    }

    public function updatedRegime(): void
    {
        $this->fraisModifies = false;
    }

    public function updatedFraisFacultatifs(): void
    {
        $this->fraisModifies = true;
    }

    public function inscrire(Inscriptions $inscriptions, AccesInscription $acces): void
    {
        $this->authorize('inscriptions.creer');
        $this->resetErrorBag();

        $donnees = [
            'classe_id' => $this->classeId,
            'type' => $this->type,
            'statut_affectation' => $this->statut,
            'regime' => $this->regime,
            'redoublant' => $this->redoublant,
            'ref_decision_affectation' => $this->refDecision,
            'options' => array_values(array_filter($this->options)),
            'parcours_anterieur' => $this->type === 'reinscription' ? [] : $this->anterieur,
            // FIN-04 : frais facultatifs cochés (les obligatoires s'ajoutent d'office).
            'frais_facultatifs' => array_map('intval', array_keys(array_filter($this->fraisFacultatifs))),
        ];

        if ($this->eleveId) {
            $donnees['eleve_id'] = $this->eleveAccessible($this->eleveId)->id;
        } else {
            $donnees['identite'] = [
                'nom' => $this->nom, 'prenoms' => $this->prenoms, 'sexe' => $this->sexe, 'date_naissance' => $this->dateNaissance,
                'lieu_naissance' => $this->lieuNaissance, 'nationalite' => $this->nationalite,
                'matricule_national' => $this->matriculeNational, 'quartier' => $this->quartier,
            ];
            $donnees['autre_personne_confirmee'] = $this->autrePersonne;
            $donnees['responsables'] = $this->responsables;
        }

        try {
            $resultat = $inscriptions->inscrire($donnees, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('inscription', $erreur->getMessage());

            return;
        }

        $this->inscriptionCreee = $resultat['inscription']->id;
        $this->avertissements = $resultat['avertissements'];
        $this->classerPreinscription($resultat['inscription']);
        $this->rangerPhoto($resultat['inscription']->eleve);
        // Dès l'inscription (25/12/2026) : portail de l'élève (code sur la fiche) et des parents (lien par e-mail).
        ['codes' => $this->codesPortail, 'notes' => $this->notesPortail] = $acces->ouvrir($resultat['inscription'], $this->auteur());
    }

    /** La demande traitée entre-temps par quelqu'un d'autre ne remet pas en cause l'inscription : c'est signalé. */
    private function classerPreinscription(Inscription $inscription): void
    {
        if ($this->preinscriptionId === null) {
            return;
        }
        try {
            app(Preinscriptions::class)->marquerInscrite(Preinscription::query()->findOrFail($this->preinscriptionId), $inscription, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->avertissements[] = 'Préinscription : '.$erreur->getMessage();
        }
        $this->preinscriptionId = null;
    }

    /**
     * Fiche d'inscription remise à la famille : délivrée au registre la première fois (sans les codes),
     * téléchargée avec les codes provisoires du portail. Un nouveau clic retélécharge la même fiche.
     */
    public function imprimerFiche(DocumentsEleves $documents)
    {
        $this->authorize('documents.delivrer');
        $inscription = Inscription::query()->findOrFail($this->inscriptionCreee);

        try {
            $fiche = $this->ficheImprimee ? DocumentDelivre::query()->where('inscription_id', $inscription->id)->findOrFail($this->ficheImprimee)
                : $documents->delivrer($inscription, TypeDocument::FicheInscription, $this->auteur());
            $this->ficheImprimee = $fiche->id;
            $pdf = $documents->ficheRemise($fiche, $this->codesPortail);
        } catch (RegleMetierException $erreur) {
            $this->addError('inscription', $erreur->getMessage());

            return null;
        }

        return response()->streamDownload(fn () => print ($pdf), 'fiche-inscription-'.str($fiche->numero)->slug().'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /** « Voir la fiche de l’élève » confirmé quand les codes du portail n'ont pas été imprimés. */
    public function voirFiche(): void
    {
        $inscription = Inscription::query()->findOrFail($this->inscriptionCreee);
        $this->redirectRoute('eleves.fiche', $inscription->eleve_id, navigate: true);
    }

    /** « Inscrire un autre élève » : même année, même niveau, formulaire vidé. */
    public function inscrireUnAutre(): void
    {
        $this->reset(['preinscriptionId', 'eleveId', 'nom', 'prenoms', 'sexe', 'dateNaissance', 'lieuNaissance', 'matriculeNational', 'quartier', 'autrePersonne', 'type', 'redoublant', 'refDecision', 'options', 'anterieur', 'inscriptionCreee', 'avertissements', 'classeId', 'ficheImprimee', 'codesPortail', 'notesPortail']);
        $this->retirerPhoto();
        $this->nationalite = (string) config('talensys.general.nationalite');
        $this->responsables = [$this->responsableVide()];
        $this->resetErrorBag();
    }

    /** @return array{telephone: string, nom: string, prenoms: string, email: string, lien: string, responsable_financier: bool, choix_numero: string, tuteur_existant: string, choix_manuel: bool} */
    private function responsableVide(): array
    {
        return ['telephone' => '', 'nom' => '', 'prenoms' => '', 'email' => '', 'lien' => '', 'responsable_financier' => false,
            'choix_numero' => '', 'tuteur_existant' => '', 'choix_manuel' => false];
    }

    /**
     * S2-11 : numéro déjà connu. « Même personne » est proposé si le nom saisi est proche d'une seule
     * fiche ; un nom nettement différent ne présélectionne rien. Un choix fait à la main n'est plus recalculé.
     */
    public function updatedResponsables(mixed $valeur, string $cle): void
    {
        [$rang, $champ] = array_pad(explode('.', $cle, 2), 2, '');
        $i = (int) $rang;
        if (! isset($this->responsables[$i])) {
            return;
        }
        if (in_array($champ, ['choix_numero', 'tuteur_existant'], true)) {
            $this->responsables[$i]['choix_manuel'] = true;

            return;
        }
        if (! in_array($champ, ['telephone', 'nom', 'prenoms'], true) || $this->responsables[$i]['choix_manuel']) {
            return;
        }
        $responsables = app(Responsables::class);
        $r = $this->responsables[$i];
        $defaut = $responsables->choixParDefaut($responsables->connus($r['telephone']), $r['nom'], $r['prenoms']);
        $this->responsables[$i]['choix_numero'] = (string) $defaut['choix'];
        $this->responsables[$i]['tuteur_existant'] = (string) $defaut['tuteur_id'];
    }

    /** Élève de l'entité, ou homonyme du groupe proposé à l'écran (passage collège → lycée). */
    private function eleveAccessible(int $id): Eleve
    {
        $visible = Eleve::query()->visibles()->find($id);
        if ($visible !== null) {
            return $visible;
        }

        $homonyme = app(Eleves::class)->doublons($this->nom, $this->prenoms, $this->dateNaissance)->firstWhere('id', $id);

        return $homonyme ?? abort(404);
    }

    private function auteur(): User
    {
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }

        return $auteur;
    }

    public function render(Inscriptions $inscriptions, Responsables $responsables, Eleves $eleves, RechercheEleves $recherche, Obligations $obligations, ComptesEleves $comptes)
    {
        $annee = $this->annee();
        $niveaux = Niveau::query()->with(['series' => fn ($q) => $q->where('actif', true)])->orderBy('ordre')->get();
        $niveau = $niveaux->firstWhere('id', $this->niveauId);
        $serie = $this->serieId ? Serie::query()->find($this->serieId) : null;

        $classes = $annee && $niveau && (! $niveau->avec_serie || $serie)
            ? $inscriptions->classesProposees($annee, $niveau, $serie)
            : collect();
        // La classe la moins chargée est proposée d'office (P-SEC-1).
        if ($classes->isNotEmpty() && ! $classes->contains('id', $this->classeId)) {
            $this->classeId = $classes->first()->id;
        }
        $classe = $classes->firstWhere('id', $this->classeId);

        $inscription = $this->inscriptionCreee
            ? Inscription::query()->with(['eleve', 'classe'])->find($this->inscriptionCreee)
            : null;

        // Frais de la classe pour ce statut et ce régime (FIN-04, RG-FIN-02).
        $statut = StatutAffectation::tryFrom($this->statut) ?? StatutAffectation::NonAffecte;
        $regime = Regime::tryFrom($this->regime) ?? Regime::Externe;
        $frais = $classe ? $obligations->fraisApplicables($classe, $statut, $regime) : [];
        if (! $this->fraisModifies) {
            $this->fraisFacultatifs = collect($frais)->reject(fn (array $f) => $f['obligatoire'])
                ->mapWithKeys(fn (array $f) => [$f['type']->id => $f['propose']])->all();
        }

        // Décision du 25/12/2026 : l'inscription est confirmée quand le frais d'inscription est payé ;
        // un élève déjà connu qui doit encore de l'argent des années passées est signalé, pas bloqué.
        $eleveDette = $inscription->eleve_id ?? $this->eleveId;

        return view('livewire.inscriptions.nouvelle', [
            'annee' => $annee,
            'resteFraisInscription' => $inscription ? ($comptes->restesFraisInscription([$inscription->id])[$inscription->id] ?? 0) : 0,
            'lignesPortail' => $inscription ? app(AccesInscription::class)->lignes($inscription) : [],
            'dette' => $annee && $eleveDette ? ($comptes->dettesAnterieures([$eleveDette], $inscription->anneeScolaire ?? $annee)[$eleveDette] ?? null) : null,
            'annees' => $this->anneesProposees()->reject->estCloturee(),
            'eleveChoisi' => $this->eleveId ? $this->eleveAccessible($this->eleveId)->load(['tuteurs', 'inscriptions.classe']) : null,
            // Élèves connus qui ressemblent à la saisie, pour éviter un doublon (P-SEC-1, étape 1).
            'ressemblants' => ! $this->eleveId && mb_strlen(trim($this->nom)) >= 3
                ? tap(Eleve::query()->visibles()->with('inscriptions.classe'), fn ($q) => $recherche->filtrer($q, trim($this->nom.' '.$this->prenoms)))->orderBy('nom')->limit(5)->get()
                : collect(),
            'homonymes' => ! $this->eleveId ? $eleves->doublons($this->nom, $this->prenoms, $this->dateNaissance) : collect(),
            'tuteursConnus' => collect($this->responsables)->map(fn (array $r) => $responsables->parTelephone($r['telephone'])),
            // S2-11 : fiches qui portent déjà ce numéro, avec leurs enfants.
            'numerosConnus' => collect($this->responsables)->map(fn (array $r) => $responsables->resume($responsables->connus($r['telephone']))),
            'nomsDifferents' => collect($this->responsables)->map(fn (array $r) => trim($r['nom'].$r['prenoms']) !== ''
                && $responsables->connus($r['telephone'])->every(fn ($t) => ! $responsables->estProche($t, $r['nom'], $r['prenoms']))),
            'liens' => LienParente::cases(),
            'types' => $this->eleveId ? TypeInscription::cases() : [TypeInscription::Nouvelle, TypeInscription::TransfertEntrant],
            'regimes' => Regime::cases(),
            'niveaux' => $niveaux,
            'niveau' => $niveau,
            'classes' => $classes,
            'classe' => $classe,
            'optionsProposees' => $classe ? $inscriptions->optionsProposees($classe) : collect(),
            'inscription' => $inscription,
            'piecesManquantes' => $inscription ? $inscriptions->pieces($inscription)->filter(fn ($l) => $l['fournie'] === null)->pluck('piece.libelle') : collect(),
            'entite' => app(EntiteCourante::class)->principale(),
            'frais' => $frais,
            'tarifManquant' => $classe ? $obligations->tarifManquant($classe, $statut, $regime) : null,
            'etapes' => $this->etapes($classe !== null),
        ]);
    }

    /**
     * S3-07 : état des étapes affiché sur téléphone (« complète » / « à compléter »).
     *
     * @return array<int, bool>
     */
    private function etapes(bool $classeChoisie): array
    {
        $rempli = fn (array $valeurs) => collect($valeurs)->every(fn ($valeur) => trim((string) $valeur) !== '');
        $responsable = $this->responsables[0] ?? [];
        $etapes = [
            1 => $this->eleveId !== null || $rempli([$this->nom, $this->prenoms, $this->sexe, $this->dateNaissance]),
            2 => $this->eleveId !== null || $rempli([$responsable['telephone'] ?? '', $responsable['nom'] ?? '', $responsable['prenoms'] ?? '', $responsable['lien'] ?? '']),
            3 => $classeChoisie && $rempli([$this->type, $this->statut, $this->regime]),
        ];

        return $etapes + [4 => ! in_array(false, $etapes, true)];
    }
}
