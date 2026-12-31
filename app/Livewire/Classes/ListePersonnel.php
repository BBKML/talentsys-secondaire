<?php

namespace App\Livewire\Classes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\Invitations;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Pedagogie\Enums\FonctionPersonnel;
use App\Domaine\Pedagogie\Enums\StatutContrat;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\AnnuairePersonnel;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Concerns\Pagine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Personnel de l'établissement (STR-06) : enseignants, administration, éducateurs. Recherche,
 * filtres, fiche détaillée, exports ; fiche modifiable, matières, compte en un clic, départ.
 */
#[Title('Personnel')]
class ListePersonnel extends Component
{
    use Pagine;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(as: 'fonction', except: '')]
    public string $filtreFonction = '';

    #[Url(as: 'matiere', except: null)]
    public ?int $filtreMatiere = null;

    #[Url(as: 'contrat', except: '')]
    public string $filtreContrat = '';

    #[Url(as: 'statut', except: 'actifs')]
    public string $filtreStatut = 'actifs';

    #[Url(as: 'compte', except: '')]
    public string $filtreCompte = '';

    #[Url(as: 'dossier', except: '')]
    public string $filtreDossier = '';

    /** Fiche consultée (lecture seule), dans l'adresse. */
    #[Url(as: 'fiche', except: null)]
    public ?int $consulteId = null;

    public bool $panneau = false;

    #[Locked]
    public ?int $editeId = null;

    public string $matricule = '';

    public string $civilite = '';

    public string $nom = '';

    public string $prenoms = '';

    public string $sexe = '';

    public string $telephone = '';

    public string $email = '';

    public string $fonction = 'enseignant';

    public string $statutContrat = 'permanent';

    public string $dateEntree = '';

    public string $chargeStatutaire = '';

    /** @var array<int|string, bool> matiere_id => cochée */
    public array $matieres = [];

    public string $roleCompte = '';

    public string $dateDepart = '';

    /** Fiche d'une autre entité du groupe avec le même téléphone : proposée au rattachement. */
    #[Locked]
    public ?int $doublonId = null;

    public ?string $motDePasseAffiche = null;

    public ?string $titulaireMotDePasse = null;

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'filtreFonction', 'filtreMatiere', 'filtreContrat', 'filtreStatut', 'filtreCompte', 'filtreDossier'], true)) {
            $this->resetPage();
        }
    }

    /** Fiche détaillée, pour tous ceux qui voient le personnel. */
    public function consulter(int $id): void
    {
        $this->authorize('personnel.voir');
        $this->fermerPanneau();
        $this->consulteId = Personnel::query()->deLEntiteCourante()->findOrFail($id)->id;
    }

    public function fermerFiche(): void
    {
        $this->consulteId = null;
    }

    public function creer(): void
    {
        $this->authorize('personnel.creer');
        $this->ouvrir(null);
    }

    public function editer(int $id): void
    {
        $this->authorize('personnel.modifier');
        $this->consulteId = null;
        $personnel = Personnel::query()->deLEntiteCourante()->with('matieres')->findOrFail($id);

        $this->ouvrir($personnel->id);
        $this->matricule = $personnel->matricule;
        $this->civilite = (string) $personnel->civilite;
        $this->nom = $personnel->nom;
        $this->prenoms = $personnel->prenoms;
        $this->sexe = $personnel->sexe;
        $this->telephone = Telephone::formater($personnel->telephone);
        $this->email = (string) $personnel->email;
        $this->fonction = $personnel->fonction->value;
        $this->statutContrat = $personnel->statut_contrat->value;
        $this->dateEntree = (string) $personnel->date_entree?->toDateString();
        $this->chargeStatutaire = str_replace('.', ',', (string) $personnel->charge_statutaire);
        $this->matieres = $personnel->matieres->pluck('id')->mapWithKeys(fn ($id) => [$id => true])->all();
        $this->roleCompte = (string) $personnel->fonction->roleParDefaut();
    }

    public function enregistrer(Personnels $personnels): void
    {
        $this->authorize($this->editeId ? 'personnel.modifier' : 'personnel.creer');
        $this->doublonId = null;

        $donnees = [
            'matricule' => $this->matricule, 'civilite' => $this->civilite, 'nom' => $this->nom, 'prenoms' => $this->prenoms,
            'sexe' => $this->sexe, 'telephone' => $this->telephone, 'email' => $this->email, 'fonction' => $this->fonction,
            'statut_contrat' => $this->statutContrat, 'date_entree' => $this->dateEntree, 'charge_statutaire' => $this->chargeStatutaire,
        ];
        $matieres = array_map('intval', array_keys(array_filter($this->matieres)));

        try {
            $this->editeId
                ? $personnels->modifier($this->personnelEdite(), $donnees, $matieres)
                : $personnels->creer($donnees, $matieres);
        } catch (RegleMetierException $erreur) {
            $this->addError('personnel', $erreur->getMessage());
            $this->doublonId = $this->editeId ? null : $this->doublonDuGroupe();

            return;
        }

        $this->dispatch('notifier', message: $this->editeId ? 'Fiche modifiée.' : 'Fiche créée.');
        $this->fermerPanneau();
    }

    public function rattacher(Personnels $personnels): void
    {
        $this->authorize('personnel.creer');
        $personnel = Personnel::query()->findOrFail($this->doublonId);
        try {
            $personnels->rattacher($personnel, $this->telephone);
        } catch (RegleMetierException $erreur) {
            $this->addError('personnel', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: "{$personnel->nomComplet()} fait désormais aussi partie du personnel de cet établissement.");
        $this->fermerPanneau();
    }

    public function creerCompte(Personnels $personnels): void
    {
        $this->authorize('utilisateurs.creer');

        try {
            $auteur = Auth::user();
            if (! $auteur instanceof User || ! array_key_exists($this->roleCompte, app(Comptes::class)->rolesAttribuablesPar($auteur))) {
                throw new RegleMetierException('Choisissez le rôle du compte.');
            }
            [$compte, $motDePasse] = $personnels->creerCompte($this->personnelEdite(), $this->roleCompte, $auteur);
        } catch (RegleMetierException $erreur) {
            $this->addError('compte', $erreur->getMessage());

            return;
        }

        // Phase 2, module 7 : avec une adresse e-mail, le titulaire reçoit une invitation.
        $suite = app(Invitations::class)->apresCreation($compte, $motDePasse, $auteur);
        if ($suite['invite']) {
            $this->dispatch('notifier', message: 'Compte créé. Une invitation est partie à '.$compte->email.' : le titulaire choisira lui-même son mot de passe.');
        } else {
            $this->motDePasseAffiche = $suite['motDePasse'];
            $this->titulaireMotDePasse = $compte->nomComplet();
            if ($suite['raison']) {
                $this->dispatch('notifier', ton: 'erreur', message: $suite['raison']);
            }
        }
        $this->fermerPanneau();
    }

    public function enregistrerDepart(Personnels $personnels): void
    {
        $this->authorize('personnel.modifier');

        try {
            $date = $this->dateDepart !== '' ? CarbonImmutable::parse($this->dateDepart) : CarbonImmutable::today();
            $personnels->enregistrerDepart($this->personnelEdite(), $date, Auth::user());
        } catch (RegleMetierException $erreur) {
            $this->addError('personnel', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Départ enregistré : ses enseignements sont à réattribuer dans l’onglet Affectations.');
        $this->fermerPanneau();
    }

    public function reactiver(Personnels $personnels): void
    {
        $this->authorize('personnel.modifier');
        $personnels->reactiver($this->personnelEdite());
        $this->dispatch('notifier', message: 'Fiche réactivée.');
        $this->fermerPanneau();
    }

    public function masquerMotDePasse(): void
    {
        $this->reset(['motDePasseAffiche', 'titulaireMotDePasse']);
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->editeId = null;
        $this->doublonId = null;
    }

    private function ouvrir(?int $id): void
    {
        $this->resetErrorBag();
        $this->reset(['matricule', 'civilite', 'nom', 'prenoms', 'sexe', 'telephone', 'email', 'fonction', 'statutContrat', 'dateEntree', 'chargeStatutaire', 'matieres', 'roleCompte', 'doublonId']);
        $this->dateDepart = CarbonImmutable::today()->toDateString();
        $this->editeId = $id;
        $this->panneau = true;
    }

    private function personnelEdite(): Personnel
    {
        return Personnel::query()->deLEntiteCourante()->findOrFail($this->editeId);
    }

    private function doublonDuGroupe(): ?int
    {
        $telephone = Telephone::normaliser($this->telephone);
        if ($telephone === null) {
            return null;
        }

        $ici = app(EntiteCourante::class)->ids();

        return Personnel::query()->where('telephone', $telephone)
            ->whereDoesntHave('entites', fn ($q) => $q->whereIn('entites.id', $ici))
            ->value('id');
    }

    /** @return array<string, mixed> */
    private function filtres(): array
    {
        return [
            'recherche' => $this->recherche, 'fonction' => $this->filtreFonction, 'matiere' => $this->filtreMatiere,
            'contrat' => $this->filtreContrat, 'statut' => $this->filtreStatut, 'compte' => $this->filtreCompte, 'dossier' => $this->filtreDossier,
        ];
    }

    public function render(Affectations $affectations, AnnuairePersonnel $annuaire)
    {
        $annee = AnneeScolaire::active();
        $personnel = $annuaire->requete($this->filtres())->paginate(25);
        $consulte = $this->consulteId ? Personnel::query()->deLEntiteCourante()->with(['matieres', 'compte', 'entites:id,nom,siege_unique'])->find($this->consulteId) : null;

        return view('livewire.classes.personnel', [
            'personnel' => $personnel,
            'consulte' => $consulte,
            // Grade du contrat en cours : réservé à ceux qui voient les contrats (RG-GES-06).
            'gradeConsulte' => $consulte && Auth::user()?->can('contrats.voir')
                ? Contrat::query()->with('grade')->where('personnel_id', $consulte->id)->where('statut', Contrat::ACTIF)->first()?->grade : null,
            'enseignements' => $consulte ? $annuaire->enseignements($consulte) : collect(),
            'etatsCompte' => $personnel->getCollection()->mapWithKeys(fn (Personnel $p) => [$p->id => AnnuairePersonnel::etatCompte($p->compte)]),
            'filtresFonction' => AnnuairePersonnel::fonctions(),
            'exportParametres' => array_filter([
                'q' => $this->recherche, 'fonction' => $this->filtreFonction, 'matiere' => $this->filtreMatiere,
                'contrat' => $this->filtreContrat, 'statut' => $this->filtreStatut === 'actifs' ? null : $this->filtreStatut, 'compte' => $this->filtreCompte, 'dossier' => $this->filtreDossier,
            ]),
            'charges' => $annee ? $affectations->charges($annee)->keyBy(fn (array $ligne) => $ligne['personnel']->id) : collect(),
            'annee' => $annee,
            'fonctions' => FonctionPersonnel::cases(),
            'statuts' => StatutContrat::cases(),
            'toutesMatieres' => Matiere::query()->actives()->where('nature', 'normale')->ordreBulletin()->get(),
            'roles' => app(Comptes::class)->rolesAttribuablesPar(Auth::user() instanceof User ? Auth::user() : null),
            'fiche' => $this->editeId ? Personnel::query()->deLEntiteCourante()->with('compte')->find($this->editeId) : null,
            'doublon' => $this->doublonId ? Personnel::query()->find($this->doublonId) : null,
        ]);
    }
}
