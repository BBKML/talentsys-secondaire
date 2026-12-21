<?php

namespace Tests\Feature\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Socle\Modeles\Entite;
use App\Livewire\Gestion\PersonnelPaie;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Demande du client du 14/12/2026 : « Imprimer le contrat » produit un contrat pré-rempli, prêt à
 * signer, pour tout contrat (en cours ou clôturé), réservé au comptable et au directeur (RG-GES-06).
 */
class ContratAImprimerTest extends EvaluationsTestCase
{
    private User $comptable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00'));
        $this->entite->update(['signataire_nom' => 'Mme Yao Affoué', 'signataire_titre' => 'La Directrice']);
    }

    /** Texte du contrat tel qu'il est mis en page avant le PDF. */
    private function texte(Contrat $contrat): string
    {
        $html = view('pdf.gestion.contrat', ['contrat' => $contrat->fresh('personnel'), 'entite' => Entite::query()->findOrFail($this->entite->id),
            'police' => fn (string $fichier) => resource_path('fonts/'.$fichier)])->render();

        return (string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html)));
    }

    public function test_le_contrat_reprend_la_fiche_selon_son_type(): void
    {
        $contrats = app(Contrats::class);
        $permanent = $contrats->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2025-09-01', 'salaire_base' => '250000', 'numero_cnps' => '1234567',
            'primes_fixes' => [['libelle' => 'Transport', 'montant' => '30000', 'type' => 'transport'], ['libelle' => 'Logement', 'montant' => '50000', 'type' => 'imposable']]], $this->comptable);
        $texte = $this->texte($permanent);
        foreach (['Contrat de travail à durée indéterminée', 'représenté par Mme Yao Affoué, directrice', $this->kouassi->nomComplet(), 'matricule '.$this->kouassi->matricule,
            'en qualité d’enseignant', 'à compter du 1er septembre 2025', 'durée indéterminée', '250 000', 'Transport : 30 000', 'Logement : 50 000', 'Numéro CNPS', '1234567',
            'Fait le 14 décembre 2026, en deux exemplaires originaux.', 'Lu et approuvé', 'La Directrice'] as $attendu) {
            $this->assertStringContainsString($attendu, str_replace("\u{202F}", ' ', $texte), "Contrat permanent : « $attendu ».");
        }
        $this->assertStringNotContainsString('Copie d’un contrat', $texte);
        // Critique des documents du 20/12/2026 : « Transport (indemnité de transport) » ne se répète plus.
        $this->assertStringNotContainsString('(indemnité de transport)', $texte);

        $temporaire = $contrats->enregistrer($this->bamba, null, ['type' => 'temporaire', 'date_debut' => '2026-09-16', 'date_fin' => '2027-06-30', 'salaire_base' => '200000'], $this->comptable);
        $texte = $this->texte($temporaire);
        $this->assertStringContainsString('Contrat de travail à durée déterminée', $texte);
        $this->assertStringContainsString('durée déterminée, du 16 septembre 2026 au 30 juin 2027', $texte);
        $this->assertStringContainsString('prend fin à la date prévue', $texte);

        // Vacataire : payé à l'heure, sans article sur les cotisations (la fiche de vacation n'en retient pas).
        $contrats->cloturer($temporaire, Contrat::TERMINE, '2026-11-30', null, $this->comptable);
        $vacation = $contrats->enregistrer($this->bamba, null, ['type' => 'vacation', 'date_debut' => '2026-12-01', 'date_fin' => '2027-07-16', 'taux_horaire' => '2500'], $this->comptable);
        $texte = str_replace("\u{202F}", ' ', $this->texte($vacation));
        $this->assertStringContainsString('Contrat de vacation', $texte);
        $this->assertStringContainsString('au taux de 2 500', $texte);
        $this->assertStringContainsString('pour la période du 1er décembre 2026 au 16 juillet 2027', $texte);
        $this->assertStringNotContainsString('Cotisations et impôt', $texte);
    }

    public function test_un_contrat_cloture_s_imprime_comme_copie(): void
    {
        $contrat = app(Contrats::class)->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2020-09-01', 'salaire_base' => '300000'], $this->comptable);
        app(Contrats::class)->cloturer($contrat, Contrat::RESILIE, '2026-12-12', 'Démission', $this->comptable);

        $this->assertStringContainsString('Copie d’un contrat résilié le 12 décembre 2026 (Démission).', $this->texte($contrat));
    }

    public function test_imprimer_le_contrat_depuis_l_ecran(): void
    {
        $contrat = app(Contrats::class)->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2025-09-01', 'salaire_base' => '250000'], $this->comptable);
        $this->connecter($this->comptable, $this->entite);

        Livewire::test(PersonnelPaie::class)->assertSee('Imprimer le contrat')->assertSee(route('personnel-paie.contrat', $contrat->id));
        $this->get(route('personnel-paie.contrat', $contrat->id))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="contrat-'.$this->kouassi->matricule.'-2025-09-01.pdf"');

        // Réservé au comptable et au directeur ; un contrat d'un autre campus n'existe pas ici.
        $secretaire = $this->creerUtilisateur($this->entite, 'secretaire', ['doit_changer_mdp' => false]);
        $this->connecter($secretaire, $this->entite);
        $this->get(route('personnel-paie.contrat', $contrat->id))->assertForbidden();
        $autre = $this->creerEntite();
        $comptableAutre = $this->creerUtilisateur($autre, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptableAutre, $autre);
        $this->get(route('personnel-paie.contrat', $contrat->id))->assertNotFound();
    }
}
