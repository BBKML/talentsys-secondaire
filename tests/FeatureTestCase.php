<?php

namespace Tests;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\CodeTemporel;
use App\Domaine\Comptes\Services\DoubleAuthentification;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Pedagogie\Services\ChargeurReferentiels;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

abstract class FeatureTestCase extends TestCase
{
    /** S3-01 : rôles et permissions installés une fois par processus, après la création de la base. */
    protected string $seeder = DroitsDesTests::class;

    use RefreshDatabase {
        migrateFreshUsing as protected optionsMigrateFreshLaravel;
    }

    /** S3-01 : base créée d'un coup depuis le schéma SQL des tests (voir SchemaDesTests). */
    protected function migrateFreshUsing()
    {
        return SchemaDesTests::options($this->optionsMigrateFreshLaravel());
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Ce qui partirait après l'affichage de la page (EnvoiAutomatique) part tout de suite, comme
        // la file d'attente synchrone d'avant le 17/12/2026 ; withDefer() rend le comportement réel.
        $this->withoutDefer();
        // D18 (v1.1) : les messages aux familles partent par e-mail ; la passerelle SMS est désactivée.
        $this->canalFamilles('email');
    }

    /**
     * Compte connecté avec toutes ses colonnes, comme en vrai (la session le relit en entier) : celui
     * de la fabrique n'a que celles qu'elle remplit, et Laravel le connecte comme un compte déjà en base,
     * si bien que lire sa photo dans le menu lèverait une erreur. Le contrôle de la double authentification
     * le rechargeait à chaque page jusqu'au 15/12/2026 ; il ne le fait plus quand le code n'est pas demandé.
     */
    public function be(UserContract $user, $guard = null)
    {
        if ($user instanceof User && $user->exists && ! array_key_exists('photo_chemin', $user->getAttributes())) {
            $user->refresh();
        }

        return parent::be($user, $guard);
    }

    /** Défaut du canal des messages aux familles (les clés des paramètres contiennent des points). */
    protected function canalFamilles(string $canal): void
    {
        config(['talensys.parametres' => ['communication.canal_familles' => $canal] + config('talensys.parametres')]);
    }

    protected function creerEntite(array $valeurs = []): Entite
    {
        return Entite::query()->create($valeurs + [
            'code' => 'E'.Str::upper(Str::random(5)),
            'nom' => 'Lycée '.Str::random(6),
            'type' => TypeEntite::LyceeGeneral,
            'actif' => true,
        ]);
    }

    /** @param  array<string, mixed>  $valeurs */
    protected function creerUtilisateur(Entite $entite, array|string $roles = [], array $valeurs = []): User
    {
        $utilisateur = User::factory()->create($valeurs);
        $utilisateur->entites()->attach($entite->id);

        $registre = app(PermissionRegistrar::class);
        $registre->setPermissionsTeamId($entite->id);
        $utilisateur->assignRole((array) $roles);
        $registre->setPermissionsTeamId(null);

        return $utilisateur->unsetRelation('roles');
    }

    /**
     * Disque « local » propre au test, effacé à la fin. Remplace Storage::fake('local') :
     * sous Windows, le dossier factice commun à tous les tests est parfois encore verrouillé
     * (antivirus) quand le test suivant l'efface, et l'écriture échoue sans erreur.
     */
    protected function stockageIsole(): string
    {
        $racine = storage_path('framework/testing/isole-'.Str::lower(Str::random(12)));
        File::ensureDirectoryExists($racine);
        Storage::set('local', Storage::build(['driver' => 'local', 'root' => $racine, 'throw' => true]));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($racine));

        return $racine;
    }

    /** Compte connecté, avec son entité active comme si le middleware l'avait définie. */
    protected function connecter(User $utilisateur, Entite $entite): static
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($entite->id);
        $doubleAuthentification = app(DoubleAuthentification::class);
        if ($doubleAuthentification->estObligatoire($utilisateur) && ! $doubleAuthentification->estActive($utilisateur)) {
            $secret = $doubleAuthentification->commencer($utilisateur);
            $doubleAuthentification->activer($utilisateur, app(CodeTemporel::class)->code($secret, time()));
        }

        $this->actingAs($utilisateur)->withSession([
            'entite_id' => $entite->id,
            DoubleAuthentification::CLE_SESSION => $utilisateur->id,
        ]);
        app(EntiteCourante::class)->definir([$entite->id]);

        return $this;
    }

    protected function nombreLignes(string $table): int
    {
        return DB::table($table)->count();
    }

    /** Référentiels ivoiriens (niveaux, séries, options, matières), comme après l'installation. */
    protected function chargerReferentiels(): void
    {
        app(ChargeurReferentiels::class)->charger();
    }

    /**
     * Tarifs « tous niveaux » des frais obligatoires (inscription, scolarité) :
     * sans eux, RG-FIN-02 bloque toute inscription.
     */
    protected function tarifsDeBase(AnneeScolaire $annee, Entite $entite, int $inscription = 25000, int $scolarite = 150000): void
    {
        app(EntiteCourante::class)->pour($entite->id, function () use ($annee, $inscription, $scolarite) {
            $tarifs = app(Tarifs::class);
            $tarifs->enregistrer($annee, TypeFrais::query()->where('code', 'INS')->firstOrFail(), [['montant' => $inscription]]);
            $tarifs->enregistrer($annee, TypeFrais::query()->where('code', 'SCO')->firstOrFail(), [['montant' => $scolarite]]);
        });
    }

    /**
     * Frais d'inscription marqué payé, sans passer par la caisse : l'inscription est confirmée
     * (décision du 25/12/2026). Pour les tests qui ne portent pas sur l'encaissement.
     */
    protected function payerFraisInscription(Inscription $inscription): void
    {
        app(EntiteCourante::class)->pour($inscription->entite_id, fn () => Echeance::query()
            ->whereHas('obligation', fn ($obligation) => $obligation->where('inscription_id', $inscription->id)
                ->whereHas('typeFrais', fn ($type) => $type->where('nature', NatureFrais::Inscription)))
            ->get()
            ->each(fn (Echeance $echeance) => $echeance->update(['montant_regle' => $echeance->montant - $echeance->montant_annule, 'etat' => EtatEcheance::Soldee])));
    }

    /** Année scolaire créée, et activée si demandé, par le service (périodes comprises). */
    protected function creerAnnee(string $libelle = '2026-2027', bool $activer = true): AnneeScolaire
    {
        $debut = (int) substr($libelle, 0, 4);
        $annees = app(AnneesScolaires::class);
        $annee = $annees->creer($libelle, CarbonImmutable::create($debut, 9, 7), CarbonImmutable::create($debut + 1, 7, 16), TypePeriode::Trimestre);

        if ($activer) {
            $annees->activer($annee);
        }

        return $annee->refresh();
    }
}
