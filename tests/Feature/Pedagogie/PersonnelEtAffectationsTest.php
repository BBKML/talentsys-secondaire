<?php

namespace Tests\Feature\Pedagogie;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/** STR-06, STR-07, RG-STR-05, CA-STR-03 : personnel, affectations, charges, remplacements, départs. */
class PersonnelEtAffectationsTest extends FeatureTestCase
{
    private Entite $entite;

    private AnneeScolaire $annee;

    private Personnels $personnels;

    private Affectations $affectations;

    /** Dates de l'année 2026-2027 (rentrée le 7 septembre 2026). */
    private CarbonImmutable $novembre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerReferentiels();
        $this->entite = $this->creerEntite();
        $this->annee = $this->creerAnnee();
        app(EntiteCourante::class)->definir([$this->entite->id]);
        $this->personnels = app(Personnels::class);
        $this->affectations = app(Affectations::class);
        $this->novembre = CarbonImmutable::create(2026, 11, 16);
    }

    private function matiere(string $code): Matiere
    {
        return Matiere::query()->where('code', $code)->firstOrFail();
    }

    /** @param  list<string>  $matieres */
    private function enseignant(string $nom, array $matieres = ['MATH'], ?string $charge = '18', ?string $telephone = null): Personnel
    {
        return $this->personnels->creer([
            'nom' => $nom, 'prenoms' => 'Awa', 'sexe' => 'F', 'telephone' => $telephone, 'fonction' => 'enseignant',
            'statut_contrat' => 'permanent', 'charge_statutaire' => $charge,
        ], Matiere::query()->whereIn('code', $matieres)->pluck('id')->all());
    }

    /** 6e 1 et 6e 2, mathématiques (4 h) et français (5 h) au programme. */
    private function sixiemes(): array
    {
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        $programmes = app(Programmes::class);
        foreach (['MATH' => ['3', '4'], 'FR' => ['4', '5']] as $code => [$coefficient, $heures]) {
            $programmes->definirCoefficient($this->annee, $this->matiere($code), $sixieme, null, $coefficient);
            $programmes->definirVolume($this->annee, $this->matiere($code), $sixieme, null, $heures);
        }

        return app(Classes::class)->creerGroupe($this->annee, $sixieme, null, 2, 60)->all();
    }

    public function test_creer_une_fiche_avec_matricule_automatique(): void
    {
        $personne = $this->enseignant('Kouassi', ['MATH', 'PC'], '18,5', '07 07 12 34 56');

        $this->assertSame('P00001', $personne->matricule);
        $this->assertSame(['KOUASSI', '+2250707123456', '18.5'], [$personne->nom, $personne->telephone, $personne->charge_statutaire]);
        $this->assertSame(['MATH', 'PC'], $personne->matieres()->orderBy('code')->pluck('code')->all());
        $this->assertSame([$this->entite->id], $personne->entites()->pluck('entites.id')->all());
        $this->assertSame('P00002', $this->enseignant('Diallo')->matricule);
    }

    public function test_un_meme_telephone_ne_cree_pas_de_doublon_et_se_rattache_dans_le_groupe(): void
    {
        $personne = $this->enseignant('Kouassi', telephone: '0707123456');

        try {
            $this->enseignant('Kouassy', telephone: '07 07 12 34 56');
            $this->fail('Doublon attendu.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('sa fiche existe', $erreur->getMessage());
        }

        // Au lycée du groupe : la fiche existe ailleurs, on la rattache.
        $lycee = $this->creerEntite();
        app(EntiteCourante::class)->pour($lycee->id, function () use ($personne) {
            try {
                $this->enseignant('Kouassi', telephone: '0707123456');
                $this->fail('Doublon attendu.');
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString('autre entité du groupe : rattachez sa fiche', $erreur->getMessage());
            }
            // Audit de sécurité S-02 : seulement la fiche du numéro saisi.
            try {
                $this->personnels->rattacher($personne, '0707000000');
                $this->fail('Rattachement d’une autre fiche attendu refusé.');
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString('dont vous avez saisi le numéro', $erreur->getMessage());
            }
            $this->personnels->rattacher($personne, '07 07 12 34 56');
            $this->assertSame(1, Personnel::query()->deLEntiteCourante()->count());
        });

        $this->assertSame(2, $personne->entites()->count());
    }

    public function test_creer_le_compte_en_un_clic(): void
    {
        $personne = $this->enseignant('Kouassi', telephone: '0707123456');

        [$compte, $motDePasse] = $this->personnels->creerCompte($personne, 'enseignant');

        $this->assertSame($personne->id, $compte->personnel_id);
        $this->assertSame(10, strlen($motDePasse));
        $this->assertTrue($compte->doit_changer_mdp);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->assertTrue($compte->refresh()->hasRole('enseignant'));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('a déjà un compte');
        $this->personnels->creerCompte($personne, 'enseignant');
    }

    public function test_sans_telephone_ni_email_pas_de_compte(): void
    {
        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Renseignez son téléphone ou son e-mail');
        $this->personnels->creerCompte($this->enseignant('Sans'), 'enseignant');
    }

    /** RG-STR-05 : une affectation est datée ; changer de titulaire en cours d'année garde l'historique. */
    public function test_changer_de_titulaire_en_cours_d_annee(): void
    {
        [$classe] = $this->sixiemes();
        $titulaire = $this->enseignant('Kouassi');
        $nouveau = $this->enseignant('Diallo');

        // Avant la rentrée : effet au premier jour de l'année.
        $premiere = $this->affectations->affecter($classe, $this->matiere('MATH'), $titulaire, CarbonImmutable::create(2026, 8, 20));
        $this->assertSame('2026-09-07', $premiere->date_debut->toDateString());

        $seconde = $this->affectations->affecter($classe, $this->matiere('MATH'), $nouveau, $this->novembre);

        $this->assertSame('2026-11-15', $premiere->refresh()->date_fin?->toDateString());
        $this->assertSame(['2026-11-16', null], [$seconde->date_debut->toDateString(), $seconde->date_fin]);
        $this->assertSame($nouveau->id, $this->affectations->titulaire($classe, $this->matiere('MATH'))?->personnel_id);
        $this->assertSame(2, Affectation::query()->count());
    }

    public function test_corriger_avant_la_rentree_ne_cree_pas_d_historique(): void
    {
        [$classe] = $this->sixiemes();
        $aout = CarbonImmutable::create(2026, 8, 20);
        $this->affectations->affecter($classe, $this->matiere('MATH'), $this->enseignant('Kouassi'), $aout);
        $this->affectations->affecter($classe, $this->matiere('MATH'), $this->enseignant('Diallo'), $aout);

        $this->assertSame(1, Affectation::query()->count());
        $this->affectations->retirer($classe, $this->matiere('MATH'), $aout);
        $this->assertSame(0, Affectation::query()->count());
    }

    public function test_les_affectations_sont_controlees(): void
    {
        [$classe] = $this->sixiemes();
        $lycee = $this->creerEntite();
        $duLycee = app(EntiteCourante::class)->pour($lycee->id, fn () => $this->enseignant('Lycee'));
        $parti = $this->enseignant('Parti');
        $parti->update(['actif' => false]);

        $cas = [
            "n'est pas au programme de 6e 1" => fn () => $this->affectations->affecter($classe, $this->matiere('SVT'), $this->enseignant('Bamba'), $this->novembre),
            'ne fait pas partie du personnel' => fn () => $this->affectations->affecter($classe, $this->matiere('MATH'), $duLycee, $this->novembre),
            'PARTI Awa ne fait pas partie' => fn () => $this->affectations->affecter($classe, $this->matiere('MATH'), $parti, $this->novembre),
            "n'a pas de titulaire" => fn () => $this->affectations->remplacer($classe, $this->matiere('MATH'), $this->enseignant('Kone'), $this->novembre, $this->novembre->addWeek()),
        ];

        foreach ($cas as $message => $action) {
            try {
                $action();
                $this->fail("Refus attendu : $message");
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString($message, $erreur->getMessage());
            }
        }
        $this->assertSame(0, Affectation::query()->count());
    }

    /** CA-STR-03 : charge = somme des volumes horaires ; un dépassement est signalé. */
    public function test_charge_des_enseignants_et_remplacement(): void
    {
        [$a, $b] = $this->sixiemes();
        $maths = $this->enseignant('Kouassi', ['MATH'], '6');
        $lettres = $this->enseignant('Diallo', ['FR'], '18');
        $remplacant = $this->enseignant('Kone', ['MATH'], null);
        foreach ([$a, $b] as $classe) {
            $this->affectations->affecter($classe, $this->matiere('MATH'), $maths, $this->novembre);
            $this->affectations->affecter($classe, $this->matiere('FR'), $lettres, $this->novembre);
        }

        $charges = $this->affectations->charges($this->annee, $this->novembre)->keyBy(fn ($l) => $l['personnel']->nom);
        $this->assertSame(['8.0', true], [$charges['KOUASSI']['heures'], $charges['KOUASSI']['depassement']]);
        $this->assertSame(['10.0', false], [$charges['DIALLO']['heures'], $charges['DIALLO']['depassement']]);

        // Remplacement de deux semaines : il compte pour le remplaçant pendant qu'il a lieu, le titulaire reste affecté.
        $this->affectations->remplacer($a, $this->matiere('MATH'), $remplacant, $this->novembre->addWeek(), $this->novembre->addWeeks(3));
        $this->assertFalse($this->affectations->charges($this->annee, $this->novembre)->contains(fn ($l) => $l['personnel']->is($remplacant)));
        $pendant = $this->affectations->charges($this->annee, $this->novembre->addWeeks(2))->keyBy(fn ($l) => $l['personnel']->nom);
        $this->assertSame(['4.0', '8.0'], [$pendant['KONE']['heures'], $pendant['KOUASSI']['heures']]);
        $this->assertSame($maths->id, $this->affectations->titulaire($a, $this->matiere('MATH'))?->personnel_id);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('une autre personne que le titulaire');
        $this->affectations->remplacer($a, $this->matiere('MATH'), $maths, $this->novembre, $this->novembre->addDay());
    }

    /** Cas limite : un enseignant quitte l'établissement en cours d'année. */
    public function test_depart_en_cours_d_annee(): void
    {
        [$a, $b] = $this->sixiemes();
        $partant = $this->enseignant('Kouassi', telephone: '0707123456');
        [$compte] = $this->personnels->creerCompte($partant, 'enseignant');
        $this->affectations->affecter($a, $this->matiere('MATH'), $partant, CarbonImmutable::create(2026, 9, 1));
        app(Classes::class)->modifier($a, ['nom' => '6e 1', 'capacite' => 60, 'salle_id' => null, 'professeur_principal_id' => $partant->id]);
        $admin = $this->creerUtilisateur($this->entite, 'administrateur');

        $this->personnels->enregistrerDepart($partant, CarbonImmutable::create(2026, 12, 18), $admin);

        $this->assertSame('2026-12-17', Affectation::query()->sole()->date_fin?->toDateString());
        $this->assertNull($a->refresh()->professeur_principal_id);
        $this->assertFalse($partant->refresh()->actif);
        $this->assertFalse(User::query()->findOrFail($compte->id)->actif);
        $this->assertSame(0, Personnel::query()->deLEntiteCourante()->where('actif', true)->count());
    }

    public function test_le_professeur_principal_doit_faire_partie_du_personnel(): void
    {
        [$classe] = $this->sixiemes();
        $lycee = $this->creerEntite();
        $duLycee = app(EntiteCourante::class)->pour($lycee->id, fn () => $this->enseignant('Lycee'));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Le professeur principal doit faire partie du personnel');
        app(Classes::class)->modifier($classe, ['nom' => '6e 1', 'capacite' => 60, 'salle_id' => null, 'professeur_principal_id' => $duLycee->id]);
    }

    public function test_une_classe_qui_a_des_affectations_s_archive_au_lieu_d_etre_supprimee(): void
    {
        [$classe] = $this->sixiemes();
        $this->affectations->affecter($classe, $this->matiere('MATH'), $this->enseignant('Kouassi'), $this->novembre);

        try {
            app(Classes::class)->supprimer($classe);
            $this->fail('Suppression refusée attendue.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('archivez-la plutôt', $erreur->getMessage());
        }
        $this->assertNotNull(Classe::query()->find($classe->id));
    }
}
