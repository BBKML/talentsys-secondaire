<?php

namespace Tests\Feature\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Finances\Services\SuiviPaiements;
use App\Livewire\Finances\Caisse;
use App\Livewire\Finances\PaiementsEleves;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Eleves\ElevesTestCase;

/** Échéanciers et arriérés de tous les élèves, avec filtres (31/12/2026). */
class SuiviPaiementsTest extends ElevesTestCase
{
    private User $comptable;

    private SuiviPaiements $suivi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->suivi = app(SuiviPaiements::class);
    }

    private function eleve(string $nom, string $telephone, $classe = null): Inscription
    {
        return $this->inscrire(['identite' => ['nom' => $nom], 'responsables' => [['telephone' => $telephone]]], $classe);
    }

    /** @return Collection<int, Echeance> */
    private function echeances(Inscription $inscription): Collection
    {
        return Echeance::query()->whereHas('obligation', fn ($q) => $q->where('inscription_id', $inscription->id))->orderBy('id')->get()->toBase();
    }

    /** Toutes les tranches à cette date, avec cette part déjà payée. */
    private function placer(Inscription $inscription, string $date, bool $soldee = false): void
    {
        foreach ($this->echeances($inscription) as $e) {
            $e->update(['date_limite' => $date] + ($soldee ? ['montant_regle' => $e->montant, 'etat' => 'soldee'] : []));
        }
    }

    /** @return list<string> */
    private function noms(array $filtres = []): array
    {
        return $this->suivi->echeanciers($this->annee, SuiviPaiements::filtresEcheanciers($filtres))->get()->map(fn (Inscription $i) => $i->eleve->nom)->all();
    }

    public function test_les_echeanciers_se_filtrent_par_situation_classe_frais_et_periode(): void
    {
        $retard = $this->eleve('Adou', '0701010101');
        $jour = $this->eleve('Brou', '0701010102', $this->sixieme2);
        $solde = $this->eleve('Coulibaly', '0701010103', $this->terminaleD);
        $this->placer($retard, '2026-10-01');
        $this->placer($jour, '2026-12-01');
        $this->placer($solde, '2026-10-01', true);
        $this->connecter($this->comptable, $this->entite);

        $this->assertCount(3, $this->noms());
        $this->assertSame([$retard->eleve->nom], $this->noms(['situation' => 'en_retard']));
        $this->assertSame([$jour->eleve->nom], $this->noms(['situation' => 'a_jour']));
        $this->assertSame([$solde->eleve->nom], $this->noms(['situation' => 'solde']));
        $this->assertSame([$jour->eleve->nom], $this->noms(['classe' => $this->sixieme2->id]));
        $this->assertSame([$solde->eleve->nom], $this->noms(['niveau' => $this->terminaleD->niveau_id]));
        $this->assertSame([$jour->eleve->nom], $this->noms(['q' => 'brou']));
        $this->assertSame([$jour->eleve->nom], $this->noms(['du' => '2026-11-01', 'au' => '2026-12-31']));
        // Ancienneté du retard : 14 jours.
        $this->assertSame([$retard->eleve->nom], $this->noms(['retard' => '0-30']));
        $this->assertSame([], $this->noms(['retard' => '31-60']));
        $this->assertCount(3, $this->noms(['inscrit' => 'inscrit']));
        $this->assertSame([], $this->noms(['inscrit' => 'parti']));
        // Une valeur inconnue venue de l'adresse ne filtre pas.
        $this->assertCount(3, $this->noms(['situation' => 'pirate', 'du' => '2026-99-99']));

        // Le filtre « frais » compte les seules tranches de ce frais, et le détail donne la même somme.
        $obligation = $retard->obligations()->with('echeances')->firstOrFail();
        $filtres = SuiviPaiements::filtresEcheanciers(['frais' => $obligation->type_frais_id, 'q' => 'Adou']);
        $totaux = $this->suivi->totaux($this->annee, $filtres);
        $this->assertSame($obligation->montantNet(), $totaux['total']);
        $this->assertSame([1, $totaux['total'], $totaux['total']], [$totaux['eleves'], $totaux['reste'], $totaux['echu']]);
        $this->assertSame($totaux['reste'], $this->suivi->tranches([$retard->id], $filtres)->sum(fn (Echeance $e) => $e->reste()));

        // La page s'ouvre sur les retards ; chaque bouton dit combien d'élèves il montre.
        $this->assertSame(['en_retard' => 1, 'a_jour' => 1, 'solde' => 1, 'tous' => 3], $this->suivi->compteurs($this->annee, SuiviPaiements::filtresEcheanciers([])));
        Livewire::test(PaiementsEleves::class)->assertOk()->assertSee('ADOU')->assertDontSee('BROU')->assertSee('Relancer la famille en retard')
            ->call('basculer', $retard->id)->assertSee('À payer avant le')->assertSee('Relevé de compte')
            ->call('choisirVue', 'solde')->assertDontSee('ADOU')->assertSee('COULIBALY')->assertSee('Tout est payé')
            ->call('choisirVue', 'tous')->set('recherche', 'brou')->assertDontSee('ADOU')->assertSee('BROU')
            ->call('effacerFiltres')->assertSet('recherche', '')->assertSee('ADOU')->assertSee('COULIBALY');
    }

    public function test_les_arrieres_reunissent_les_annees_passees_et_les_eleves_partis(): void
    {
        $reinscrit = $this->eleve('Adou', '0701010101');
        $ancien = $this->eleve('Brou', '0701010102');
        $parti = $this->eleve('Coulibaly', '0701010103');
        $present = $this->eleve('Diallo', '0701010104');
        foreach ([$reinscrit, $ancien, $parti, $present] as $i) {
            $this->placer($i, '2026-10-01');
        }
        $passee = $this->annee->replicate();
        $passee->forceFill(['date_debut' => '2024-09-09', 'date_fin' => '2025-07-31', 'libelle' => '2024-2025', 'etat' => 'cloturee', 'active_unique' => null])->save();
        // Brou n'est plus inscrit : sa seule inscription est de l'année passée, avec un acompte.
        Inscription::query()->whereKey($ancien->id)->update(['annee_scolaire_id' => $passee->id]);
        $this->placer($ancien, '2024-10-01');
        $this->echeances($ancien)->first()->update(['montant_regle' => 5000]);
        app(Mouvements::class)->enregistrerDepart($parti, TypeDepart::Abandon, CarbonImmutable::parse('2026-10-15'), 'Déménagement', null, $this->secretaire);
        $this->connecter($this->comptable, $this->entite);

        $noms = fn (array $f = []) => $this->suivi->completer($this->suivi->arrieres(SuiviPaiements::filtresArrieres($f)))->map(fn (array $l) => mb_strtoupper($l['eleve']->nom))->sort()->values()->all();
        // Une dette de l'année en cours d'un élève présent reste dans les impayés, pas ici.
        $this->assertSame(['BROU', 'COULIBALY'], $noms());
        $this->assertSame(['BROU'], $noms(['origine' => $passee->id]));
        $this->assertSame(['BROU'], $noms(['paiement' => 'partiel']));
        $this->assertSame(['COULIBALY'], $noms(['paiement' => 'aucun']));
        $this->assertSame(['BROU'], $noms(['anciennete' => '24']));
        $this->assertSame(['COULIBALY'], $noms(['anciennete' => '0-6']));
        $this->assertSame(['COULIBALY'], $noms(['q' => 'coulibaly']));
        $this->assertSame([], $noms(['inscrit' => 'inscrit']));

        $ligne = $this->suivi->arrieres(SuiviPaiements::filtresArrieres(['q' => 'brou']))->sole();
        $this->assertSame([5000, $ligne['total'] - 5000], [$ligne['regle'], $ligne['reste']]);
        Livewire::test(PaiementsEleves::class)->call('choisirVue', 'dettes')->assertOk()->assertSee('BROU')->assertSee('Non réinscrit')->assertSee('Parti le 15/10/2026')->assertDontSee('DIALLO')
            ->set('inscrit', 'inscrit')->assertSee('Aucun élève ne correspond')->call('effacerFiltres')->assertSee('BROU');
        $this->get(route('arrieres.excel'))->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $this->get(route('arrieres.pdf'))->assertOk()->getContent());
    }

    /** Un élève parti ou non réinscrit vient payer sa dette : la caisse le trouve et numérote le reçu dans l'année en cours. */
    public function test_la_caisse_encaisse_la_dette_d_un_ancien_eleve(): void
    {
        $ancien = $this->eleve('Brou', '0701010102');
        $quitte = $this->eleve('Coulibaly', '0701010103');
        $solde = $this->eleve('Diallo', '0701010104');
        $passee = $this->annee->replicate();
        $passee->forceFill(['date_debut' => '2024-09-09', 'date_fin' => '2025-07-31', 'libelle' => '2024-2025', 'etat' => 'cloturee', 'active_unique' => null])->save();
        Inscription::query()->whereKey([$ancien->id, $solde->id])->update(['annee_scolaire_id' => $passee->id]);
        $this->placer($ancien, '2024-10-01');
        $this->placer($quitte, '2026-10-01');
        $this->placer($solde, '2024-10-01', true);
        app(Mouvements::class)->enregistrerDepart($quitte, TypeDepart::Abandon, CarbonImmutable::parse('2026-10-15'), 'Déménagement', null, $this->secretaire);
        $this->connecter($this->comptable, $this->entite);
        $dette = (int) $this->echeances($ancien)->sum(fn (Echeance $e) => $e->reste());

        // Depuis les dettes d'années passées, caisse fermée : l'élève attend dans la recherche.
        Livewire::withQueryParams(['inscription' => $ancien->id])->test(Caisse::class)
            ->assertSet('recherche', $ancien->eleve->matricule)->assertSet('inscriptionId', null);
        app(SessionsCaisse::class)->ouvrir($this->comptable, 0);
        Livewire::test(PaiementsEleves::class)->call('choisirVue', 'dettes')->assertSee(route('caisse', ['inscription' => $ancien->id]), false);

        Livewire::withQueryParams(['inscription' => $ancien->id])->test(Caisse::class)
            ->assertSet('inscriptionId', $ancien->id)->assertSet('montant', (string) $dette)->assertSee('Élève non réinscrit')
            ->set('montant', '10000')->call('encaisser')->assertHasNoErrors()->assertSet('montant', (string) ($dette - 10000));
        $recu = Encaissement::query()->sole();
        $this->assertSame([$ancien->id, 10000], [$recu->inscription_id, $recu->montant]);
        $this->assertStringStartsWith('R-2026-', $recu->numero_recu);
        $this->assertSame($dette - 10000, $this->suivi->arrieres(SuiviPaiements::filtresArrieres(['q' => 'brou']))->sole()['reste']);
        $this->get(route('encaissements.recu', $recu->id))->assertOk()->assertSee('2024-2025');

        // À la recherche : le parti et l'ancien qui doivent ; pas celui qui a tout payé.
        Livewire::withQueryParams([])->test(Caisse::class)->set('recherche', 'Coulibaly')->assertSee('Parti · 2026-2027')
            ->call('selectionner', $quitte->id)->assertSee('Élève parti')
            ->set('recherche', 'Diallo')->assertSee('Aucun élève trouvé');
    }

    /** Un élève réinscrit paie sur son inscription de l'année, même choisi par une ancienne. */
    public function test_un_eleve_reinscrit_paie_sur_son_inscription_de_l_annee(): void
    {
        $actuelle = $this->eleve('Adou', '0701010101');
        $passee = $this->annee->replicate();
        $passee->forceFill(['date_debut' => '2024-09-09', 'date_fin' => '2025-07-31', 'libelle' => '2024-2025', 'etat' => 'cloturee', 'active_unique' => null])->save();
        $ancienne = $actuelle->replicate();
        $ancienne->forceFill(['annee_scolaire_id' => $passee->id, 'numero' => '2024-00001'])->save();

        $this->assertSame($actuelle->id, app(Encaissements::class)->inscriptionAEncaisser($ancienne)->id);
        $this->assertCount(0, app(Encaissements::class)->anciensDebiteurs([$actuelle->eleve_id], $this->annee));
    }

    /** « Relancer les N familles » prend toute la liste : les élèves en retard présents, jamais un parti. */
    public function test_relancer_toutes_les_familles_en_retard(): void
    {
        $retard = $this->eleve('Adou', '0701010101');
        $jour = $this->eleve('Brou', '0701010102');
        $parti = $this->eleve('Coulibaly', '0701010103');
        $this->placer($retard, '2026-10-01');
        $this->placer($jour, '2026-12-01');
        $this->placer($parti, '2026-10-01');
        app(Mouvements::class)->enregistrerDepart($parti, TypeDepart::Abandon, CarbonImmutable::parse('2026-10-15'), 'Déménagement', null, $this->secretaire);
        $this->connecter($this->comptable, $this->entite);

        $ecran = Livewire::test(PaiementsEleves::class)->assertSee('COULIBALY')->call('relancerTous')->assertHasNoErrors()->assertSee('Aperçu des relances');
        $this->assertSame([$retard->id], $ecran->get('inscriptionsSelectionnees'));
        $this->assertSame([$retard->id], array_merge(array_keys($ecran->get('previsualisation')), array_keys($ecran->get('sansAdresse'))));

        // Sans le droit de relancer : la liste seule, et l'action refusée.
        $this->connecter($this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]), $this->entite);
        if (auth()->user()->can('impayes.voir') && ! auth()->user()->can('impayes.relancer')) {
            Livewire::test(PaiementsEleves::class)->assertDontSee('Relancer')->call('relancerTous')->assertForbidden();
        }
    }

    public function test_les_exports_suivent_les_filtres_et_demandent_le_droit_d_exporter(): void
    {
        $this->placer($this->eleve('Adou', '0701010101'), '2026-10-01');
        $this->placer($this->eleve('Brou', '0701010102'), '2026-12-01');
        $this->connecter($this->comptable, $this->entite);

        $fichier = tempnam(sys_get_temp_dir(), 'ech');
        file_put_contents($fichier, (string) $this->get(route('echeanciers.excel', ['situation' => 'en_retard']))->assertOk()->getContent());
        $classeur = IOFactory::createReader('Xlsx')->load($fichier);
        unlink($fichier);
        $contenu = json_encode($classeur->getSheet(0)->toArray(), JSON_UNESCAPED_UNICODE) ?: '';
        $this->assertStringContainsStringIgnoringCase('Adou', $contenu);
        $this->assertStringNotContainsStringIgnoringCase('Brou', $contenu);
        $this->assertSame('Tranches', $classeur->getSheet(1)->getTitle());
        $this->assertStringStartsWith('%PDF', (string) $this->get(route('echeanciers.pdf'))->assertOk()->getContent());

        $this->connecter($this->secretaire, $this->entite);
        foreach (['impayes', 'echeanciers.excel', 'arrieres.pdf'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
    }
}
