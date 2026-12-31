<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\AnnuaireParents;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Eleves\ListeParents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\PermissionRegistrar;

/**
 * Liste des parents (Phase 2, module 1) : une fiche par parent avec tous ses enfants, cloisonnée
 * par établissement, filtres, état du compte, modification des coordonnées, exports Excel et PDF.
 */
class ListeParentsTest extends ElevesTestCase
{
    private Entite $lycee;

    /** Famille Kouassi : deux enfants au collège, un au lycée du groupe. */
    private Tuteur $kouassi;

    private Inscription $aya;

    private Inscription $marc;

    private Inscription $traore;

    private Inscription $auLycee;

    protected function setUp(): void
    {
        parent::setUp();

        $parent = ['telephone' => '07 07 12 34 56', 'nom' => 'Kouassi', 'prenoms' => 'Jean', 'lien' => 'pere', 'email' => 'jean.kouassi@exemple.ci'];
        $this->aya = $this->inscrire(['responsables' => [$parent]]);
        $this->marc = $this->inscrire(['identite' => ['prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2010-02-03'], 'responsables' => [$parent]], $this->terminaleD);
        $this->traore = $this->inscrire(['identite' => ['nom' => 'Traoré', 'prenoms' => 'Ali', 'sexe' => 'M'],
            'responsables' => [['telephone' => '05 05 00 00 01', 'nom' => 'Traoré', 'prenoms' => 'Fatou', 'lien' => 'mere']]], $this->sixieme2);
        $this->kouassi = Tuteur::query()->where('telephone', '+2250707123456')->firstOrFail();

        // Un lycée du même groupe : un troisième enfant Kouassi, et une famille connue de lui seul.
        $this->lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        $secretaireLycee = $this->creerUtilisateur($this->lycee, 'secretaire');
        $this->tarifsDeBase($this->annee, $this->lycee);
        $this->auLycee = app(EntiteCourante::class)->pour($this->lycee->id, function () use ($secretaireLycee, $parent) {
            $seconde = app(Classes::class)->creerGroupe($this->annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, 1, 60)->first();
            $base = ['classe_id' => $seconde->id, 'type' => 'nouvelle', 'statut_affectation' => 'non_affecte', 'regime' => 'externe'];
            app(Inscriptions::class)->inscrire($base + [
                'identite' => ['nom' => 'Kouassi', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2013-01-01'],
                'responsables' => [$parent],
            ], $secretaireLycee);

            return app(Inscriptions::class)->inscrire($base + [
                'identite' => ['nom' => 'Yao', 'prenoms' => 'Koffi', 'sexe' => 'M', 'date_naissance' => '2013-03-03'],
                'responsables' => [['telephone' => '01 01 00 00 09', 'nom' => 'Yao', 'prenoms' => 'Ama', 'lien' => 'mere']],
            ], $secretaireLycee)['inscription'];
        });
        app(EntiteCourante::class)->definir([$this->entite->id]);
    }

    /** @return list<string> noms des parents trouvés depuis le collège */
    private function noms(array $filtres = []): array
    {
        return app(AnnuaireParents::class)->requete($filtres)->pluck('nom')->all();
    }

    public function test_une_seule_fiche_par_parent_avec_tous_ses_enfants(): void
    {
        $this->assertSame(['KOUASSI', 'TRAORÉ'], $this->noms());

        $annuaire = app(AnnuaireParents::class);
        $enfants = $annuaire->enfants($this->kouassi);
        $this->assertSame(['Marc', 'Aya'], $enfants->map(fn (array $e) => $e['eleve']->prenoms)->all(), 'Ses deux enfants du collège, du plus âgé au plus jeune.');
        $this->assertSame(['Tle D1', '6e 1'], $enfants->map(fn (array $e) => $e['inscription']->classe->nom)->all());
        $this->assertTrue($enfants->every(fn (array $e) => $e['en_cours'] && $e['lien'] === 'Père'));

        // L'enfant du lycée est compté, sans être nommé.
        $this->assertSame(['Lycée Les Flamboyants' => 1], $annuaire->enfantsAilleurs($this->kouassi));
    }

    public function test_un_parent_connu_du_seul_lycee_est_introuvable_depuis_le_college(): void
    {
        $yao = Tuteur::query()->where('nom', 'YAO')->firstOrFail();
        $this->assertNotContains('YAO', $this->noms(['enfants' => 'tous']));

        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(ListeParents::class)->call('ouvrir', $yao->id)->assertNotFound();

        // Depuis le lycée, il apparaît, avec son seul enfant.
        $this->connecter($this->creerUtilisateur($this->lycee, 'secretaire'), $this->lycee);
        app(EntiteCourante::class)->definir([$this->lycee->id]);
        $this->assertSame(['KOUASSI', 'YAO'], $this->noms());
        $this->assertSame(['Paul'], app(AnnuaireParents::class)->enfants($this->kouassi)->map(fn (array $e) => $e['eleve']->prenoms)->all());
    }

    public function test_la_recherche_par_nom_telephone_et_e_mail(): void
    {
        $this->assertSame(['KOUASSI'], $this->noms(['recherche' => 'Jean Kouassi']));
        $this->assertSame(['KOUASSI'], $this->noms(['recherche' => 'kouassi jean']));
        $this->assertSame(['TRAORÉ'], $this->noms(['recherche' => 'fatou']));
        $this->assertSame(['TRAORÉ'], $this->noms(['recherche' => '05 05 00 00 01']));
        $this->assertSame(['KOUASSI'], $this->noms(['recherche' => 'jean.kouassi@']));
        $this->assertSame([], $this->noms(['recherche' => 'Yao']), 'Une famille du lycée ne se trouve pas depuis le collège.');
    }

    public function test_les_filtres_classe_anciens_et_compte(): void
    {
        $this->assertSame(['TRAORÉ'], $this->noms(['classe' => $this->sixieme2->id]));
        $this->assertSame(['KOUASSI'], $this->noms(['classe' => $this->terminaleD->id]));

        // Ali Traoré quitte l'établissement : sa mère passe chez les parents d'anciens élèves.
        app(Mouvements::class)->enregistrerDepart($this->traore, TypeDepart::Transfert, CarbonImmutable::today(), 'Déménagement', 'Lycée moderne de Bouaké');
        $this->assertSame(['KOUASSI'], $this->noms());
        $this->assertSame(['TRAORÉ'], $this->noms(['enfants' => 'anciens']));
        $this->assertSame(['KOUASSI', 'TRAORÉ'], $this->noms(['enfants' => 'tous']));

        // Compte du portail : ouvert (code remis, jamais connecté), puis connecté, puis désactivé.
        $this->assertSame(['KOUASSI'], $this->noms(['compte' => 'aucun']));
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $responsabilite = Responsabilite::query()->where('eleve_id', $this->aya->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $this->assertSame(['KOUASSI'], $this->noms(['compte' => 'attente']));
        $this->assertSame('attente', AnnuaireParents::etatCompte($compte->fresh()));

        $compte->forceFill(['derniere_connexion_le' => now()])->save();
        $this->assertSame(['KOUASSI'], $this->noms(['compte' => 'actif']));
        $compte->forceFill(['actif' => false])->save();
        $this->assertSame(['KOUASSI'], $this->noms(['compte' => 'desactive']));
        $this->assertSame([], $this->noms(['compte' => 'aucun']));

        // Valeurs inconnues : filtres par défaut, sans erreur.
        $this->assertSame(['recherche' => '', 'classe' => null, 'enfants' => 'inscrits', 'compte' => null], AnnuaireParents::filtres(['enfants' => 'x', 'compte' => 'y', 'classe' => 'abc']));
    }

    public function test_l_ecran_affiche_la_fiche_et_modifie_les_coordonnees(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $ecran = Livewire::test(ListeParents::class)
            ->assertSee('KOUASSI Jean')->assertSee('TRAORÉ Fatou')->assertDontSee('YAO')
            ->call('ouvrir', $this->kouassi->id)
            ->assertSet('panneau', true)
            ->assertSee('Lycée Les Flamboyants')
            ->assertSee('Pas de compte');

        $ecran->call('modifier')->assertSet('edition', true)
            ->set('profession', 'Comptable')->set('telephone_2', '01 02 03 04 05')
            ->call('enregistrer')->assertHasNoErrors()->assertSet('edition', false);
        $this->assertSame('Comptable', $this->kouassi->fresh()->profession);
        $this->assertSame('+2250102030405', $this->kouassi->fresh()->telephone_2);

        // S2-11 : le numéro d'un autre parent est accepté (deux parents, un numéro), avec un avertissement
        // à l'écran et une ligne au journal.
        $ecran->call('modifier')->set('telephone', '05 05 00 00 01')
            ->assertSee('Ce numéro est déjà celui de :')->assertSee('TRAORÉ Fatou')
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('+2250505000001', $this->kouassi->fresh()->telephone);
        $this->assertSame(1, DB::table('journal_audit')->where('action', 'numero_partage')->count());
        $ecran->call('modifier')->set('telephone', '07 07 12 34 56')->call('enregistrer')->assertHasNoErrors();

        // L'adresse ouvre directement la fiche (lien depuis la fiche de l'élève).
        Livewire::withQueryParams(['fiche' => $this->kouassi->id])->test(ListeParents::class)->assertSet('panneau', true)->assertSee('Comptable');
    }

    public function test_les_droits_de_l_ecran_et_des_exports(): void
    {
        $comptable = $this->creerUtilisateur($this->entite, 'comptable');
        $this->connecter($comptable, $this->entite);
        $this->get(route('parents'))->assertOk();
        $this->get(route('parents.excel'))->assertForbidden();
        $this->get(route('parents.pdf'))->assertForbidden();
        Livewire::test(ListeParents::class)->call('ouvrir', $this->kouassi->id)->call('modifier')->assertForbidden();
        $this->assertNull($this->kouassi->fresh()->profession);

        $this->connecter($this->creerUtilisateur($this->entite, 'enseignant'), $this->entite);
        $this->get(route('parents'))->assertForbidden();
        $this->get(route('eleves.fiche', $this->aya->eleve_id))->assertForbidden();
    }

    public function test_l_export_excel_et_pdf_suivent_les_filtres(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        $reponse = $this->get(route('parents.excel', ['classe' => $this->terminaleD->id]))->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $reponse->headers->get('Content-Type'));
        $fichier = tempnam(sys_get_temp_dir(), 'parents').'.xlsx';
        file_put_contents($fichier, $reponse->getContent());
        $lignes = IOFactory::load($fichier)->getActiveSheet()->toArray();
        @unlink($fichier);

        $this->assertCount(2, $lignes, 'En-tête et un seul parent : celui de la classe choisie.');
        $this->assertSame('KOUASSI', $lignes[1][1]);
        $this->assertStringStartsWith('07', (string) $lignes[1][3], 'Le téléphone garde son 0 initial.');
        $this->assertStringContainsString('KOUASSI Marc (Tle D1)', (string) $lignes[1][8]);
        $this->assertStringContainsString('KOUASSI Aya (6e 1)', (string) $lignes[1][8]);
        $this->assertStringNotContainsString('Paul', (string) $lignes[1][8], 'L’enfant du lycée n’apparaît pas.');
        $this->assertSame('Pas de compte', $lignes[1][9]);

        $pdf = $this->get(route('parents.pdf', ['enfants' => 'tous']))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
    }

    /** 30/12/2026 : la liste des inscriptions s'exporte, avec les filtres de l'écran. */
    public function test_les_inscriptions_s_exportent_en_excel_et_en_pdf(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('inscriptions', ['classe' => $this->terminaleD->id]))->assertOk()
            ->assertSee('/inscriptions/excel?', false)->assertSee('/inscriptions/pdf?', false)->assertSee('classe='.$this->terminaleD->id, false);

        $reponse = $this->get(route('inscriptions.excel', ['classe' => $this->terminaleD->id]))->assertOk();
        $fichier = tempnam(sys_get_temp_dir(), 'inscriptions').'.xlsx';
        file_put_contents($fichier, $reponse->getContent());
        $lignes = IOFactory::load($fichier)->getActiveSheet()->toArray();
        @unlink($fichier);
        $this->assertSame(['Matricule', 'Nom', 'Prénoms'], array_slice($lignes[0], 1, 3));
        $this->assertCount(2, $lignes, 'En-tête et le seul élève de la classe choisie.');
        $this->assertSame(['KOUASSI', 'Marc', 'Tle D1'], [$lignes[1][2], $lignes[1][3], $lignes[1][6]]);

        $pdf = $this->get(route('inscriptions.pdf', ['incomplets' => 1]))->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->assertSame(2, DB::table('journal_audit')->where('action', 'export')->count());

        // Le censeur exporte des listes d'élèves, mais ne voit pas les inscriptions.
        $this->connecter($this->creerUtilisateur($this->entite, 'censeur'), $this->entite);
        $this->get(route('inscriptions.excel'))->assertForbidden();
        $this->get(route('inscriptions.pdf'))->assertForbidden();
    }

    /** Audit B-04 : chaque export laisse au journal qui l'a fait, quand et avec quels filtres. */
    public function test_chaque_export_est_note_au_journal(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('parents.excel', ['classe' => $this->terminaleD->id, 'page' => 2]))->assertOk();
        $this->get(route('parents.pdf'))->assertOk();

        $exports = DB::table('journal_audit')->where('action', 'export')->orderBy('id')->get();
        $this->assertCount(2, $exports);
        $premier = $exports->first();
        $this->assertSame([$this->secretaire->id, $this->entite->id, 'export', 0], [(int) $premier->user_id, (int) $premier->entite_id, $premier->sujet_type, (int) $premier->sujet_id]);
        $this->assertEquals(['libelle' => 'Liste des parents (Excel)', 'filtres' => ['classe' => (string) $this->terminaleD->id]], json_decode((string) $premier->apres, true));
        $this->assertSame(['libelle' => 'Liste des parents (PDF)'], json_decode((string) $exports[1]->apres, true), 'Sans filtre, pas de clé « filtres ».');

        // Un export refusé n'est pas un export.
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable'), $this->entite);
        $this->get(route('parents.excel'))->assertForbidden();
        $this->assertSame(2, DB::table('journal_audit')->where('action', 'export')->count());
    }

    public function test_l_ecran_par_la_vraie_requete(): void
    {
        $this->action($this->secretaire, $this->entite, route('parents'), 'ouvrir', [$this->kouassi->id])->assertOk();
    }

    public function test_une_requete_forgee_n_ouvre_pas_un_parent_du_lycee(): void
    {
        $this->assertSame($this->lycee->id, $this->auLycee->entite_id);
        $this->action($this->secretaire, $this->entite, route('parents'), 'ouvrir', [Tuteur::query()->where('nom', 'YAO')->value('id')])->assertNotFound();
    }

    /** Action Livewire par la vraie requête (middlewares persistants rejoués). */
    private function action(User $utilisateur, Entite $entite, string $url, string $methode, array $parametres = []): TestResponse
    {
        $this->actingAs($utilisateur)->withSession(['entite_id' => $entite->id]);
        $page = $this->get($url)->assertOk();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'eleves.liste-parents');
        $this->assertNotNull($snapshot);

        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs(User::query()->findOrFail($utilisateur->id));

        return $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => $methode, 'params' => $parametres]]]],
        ]);
    }
}
