<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\AnnuaireEleves;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Eleves\ListeEleves;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Liste des élèves (Phase 2, module 2) : filtres par niveau, classe, sexe et situation (inscrits,
 * transférés, exclus, abandons, anciens élèves), cloisonnement, exports Excel et PDF globaux.
 */
class AnnuaireElevesTest extends ElevesTestCase
{
    private Inscription $aya;

    private Inscription $marc;

    private Inscription $ali;

    private Inscription $fanta;

    private Inscription $ancien;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aya = $this->inscrire();
        $this->marc = $this->inscrire(['identite' => ['nom' => 'Brou', 'prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2009-02-02'],
            'responsables' => [['telephone' => '0707000002', 'nom' => 'Brou', 'prenoms' => 'Yves']]], $this->terminaleD);
        $this->ali = $this->inscrire(['identite' => ['nom' => 'Coulibaly', 'prenoms' => 'Ali', 'sexe' => 'M', 'date_naissance' => '2014-03-03'],
            'responsables' => [['telephone' => '0707000003', 'nom' => 'Coulibaly', 'prenoms' => 'Moussa']]], $this->sixieme2);
        $this->fanta = $this->inscrire(['identite' => ['nom' => 'Diomandé', 'prenoms' => 'Fanta', 'sexe' => 'F', 'date_naissance' => '2014-04-04'],
            'responsables' => [['telephone' => '0707000004', 'nom' => 'Diomandé', 'prenoms' => 'Awa']]], $this->sixieme2);

        // Un ancien élève : inscrit en 2025-2026 seulement.
        $precedente = $this->creerAnnee('2025-2026', false);
        $this->tarifsDeBase($precedente, $this->entite);
        $cinquieme = app(Classes::class)->creerGroupe($precedente, Niveau::query()->where('code', '5e')->firstOrFail(), null, 1, 60)->first();
        $this->ancien = $this->inscrire(['identite' => ['nom' => 'Ekra', 'prenoms' => 'Jean', 'sexe' => 'M', 'date_naissance' => '2012-05-05'],
            'responsables' => [['telephone' => '0707000005', 'nom' => 'Ekra', 'prenoms' => 'Paul']]], $cinquieme);

        // Un élève d'un autre établissement du groupe.
        $lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        $this->tarifsDeBase($this->annee, $lycee);
        $secretaireLycee = $this->creerUtilisateur($lycee, 'secretaire');
        app(EntiteCourante::class)->pour($lycee->id, function () use ($secretaireLycee) {
            $classe = app(Classes::class)->creerGroupe($this->annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, 1, 60)->first();
            app(Inscriptions::class)->inscrire(['classe_id' => $classe->id, 'type' => 'nouvelle', 'statut_affectation' => 'non_affecte', 'regime' => 'externe',
                'identite' => ['nom' => 'Zadi', 'prenoms' => 'Luc', 'sexe' => 'M', 'date_naissance' => '2014-06-06'],
                'responsables' => [['telephone' => '0707000009', 'nom' => 'Zadi', 'prenoms' => 'Marie', 'lien' => 'mere']]], $secretaireLycee);
        });
        app(EntiteCourante::class)->definir([$this->entite->id]);
    }

    /** @return list<string> */
    private function noms(array $filtres = []): array
    {
        return app(AnnuaireEleves::class)->requete($this->annee, $filtres)->get()->map(fn (Inscription $i) => $i->eleve->nom)->all();
    }

    public function test_les_filtres_niveau_classe_sexe_et_recherche(): void
    {
        $this->assertSame(['BROU', 'COULIBALY', 'DIOMANDÉ', 'KOUASSI'], $this->noms(), 'Ni l’ancien élève, ni l’élève du lycée.');
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        $this->assertSame(['COULIBALY', 'DIOMANDÉ', 'KOUASSI'], $this->noms(['niveau' => $sixieme->id]));
        $this->assertSame(['COULIBALY', 'DIOMANDÉ'], $this->noms(['classe' => $this->sixieme2->id]));
        $this->assertSame(['DIOMANDÉ', 'KOUASSI'], $this->noms(['sexe' => 'F']));
        $this->assertSame(['DIOMANDÉ'], $this->noms(['sexe' => 'F', 'classe' => $this->sixieme2->id]));
        $this->assertSame(['COULIBALY'], $this->noms(['recherche' => 'ali coulibaly']));
        $this->assertSame(['BROU'], $this->noms(['recherche' => $this->marc->eleve->matricule]));
        $this->assertSame([], $this->noms(['recherche' => 'Zadi']));
    }

    public function test_les_situations_transferes_exclus_et_anciens(): void
    {
        app(Mouvements::class)->enregistrerDepart($this->ali, TypeDepart::Transfert, CarbonImmutable::today(), 'Déménagement', 'Lycée moderne de Bouaké');
        app(Mouvements::class)->exclureDefinitivement($this->fanta, CarbonImmutable::today(), 'Conseil de discipline');

        $this->assertSame(['BROU', 'KOUASSI'], $this->noms());
        $this->assertSame(['COULIBALY', 'DIOMANDÉ'], $this->noms(['statut' => 'partis']));
        $this->assertSame(['COULIBALY'], $this->noms(['statut' => 'transfert']));
        $this->assertSame(['DIOMANDÉ'], $this->noms(['statut' => 'exclusion']));
        $this->assertSame([], $this->noms(['statut' => 'abandon']));
        $this->assertSame(['BROU', 'COULIBALY', 'DIOMANDÉ', 'KOUASSI'], $this->noms(['statut' => 'tous']));
        $this->assertSame(['EKRA'], $this->noms(['statut' => 'anciens']));

        $situations = app(AnnuaireEleves::class)->requete($this->annee, ['statut' => 'tous'])->get()
            ->mapWithKeys(fn (Inscription $i) => [$i->eleve->nom => AnnuaireEleves::situation($i, $this->annee)])->all();
        $this->assertSame('Inscrit', $situations['KOUASSI']);
        $this->assertStringStartsWith('Transféré le ', $situations['COULIBALY']);
        $this->assertStringStartsWith('Exclu le ', $situations['DIOMANDÉ']);
        $ancien = app(AnnuaireEleves::class)->requete($this->annee, ['statut' => 'anciens'])->firstOrFail();
        $this->assertSame('Ancien élève (2025-2026)', AnnuaireEleves::situation($ancien, $this->annee));

        // L'historique est conservé : rien n'est supprimé, l'inscription du départ reste lisible.
        $this->assertSame('Lycée moderne de Bouaké', $this->ali->fresh()->etablissement_accueil);
    }

    public function test_l_ecran_et_les_exports(): void
    {
        app(Mouvements::class)->enregistrerDepart($this->ali, TypeDepart::Transfert, CarbonImmutable::today(), 'Déménagement', 'Lycée moderne de Bouaké');
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(ListeEleves::class)
            ->assertSee('KOUASSI Aya')->assertDontSee('COULIBALY Ali')
            ->set('statut', 'transfert')->assertSee('COULIBALY Ali')->assertSee('Transféré le')
            ->set('statut', 'anciens')->assertSee('EKRA Jean')->assertSee('Ancien élève (2025-2026)')
            ->set('statut', 'inscrits')->set('sexe', 'M')->assertSee('BROU Marc')->assertDontSee('KOUASSI Aya');

        $reponse = $this->get(route('eleves.excel', ['annee' => $this->annee->id, 'statut' => 'tous']))->assertOk();
        $fichier = tempnam(sys_get_temp_dir(), 'eleves').'.xlsx';
        file_put_contents($fichier, $reponse->getContent());
        $lignes = IOFactory::load($fichier)->getActiveSheet()->toArray();
        @unlink($fichier);
        $this->assertSame(['BROU', 'COULIBALY', 'DIOMANDÉ', 'KOUASSI'], array_column(array_slice($lignes, 1), 1));
        $coulibaly = $lignes[2];
        $this->assertSame('6e 2', $coulibaly[8]);
        $this->assertStringStartsWith('Transféré le ', (string) $coulibaly[11]);
        $this->assertSame('Lycée moderne de Bouaké', $coulibaly[12]);
        $this->assertStringStartsWith('07', (string) $coulibaly[14], 'Téléphone du responsable avec son 0 initial.');

        $pdf = $this->get(route('eleves.pdf', ['annee' => $this->annee->id, 'niveau' => Niveau::query()->where('code', '6e')->value('id')]))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
    }

    public function test_l_export_exige_sa_permission(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable'), $this->entite);
        $this->get(route('eleves'))->assertOk();
        $this->get(route('eleves.excel'))->assertForbidden();
        $this->get(route('eleves.pdf'))->assertForbidden();
    }
}
