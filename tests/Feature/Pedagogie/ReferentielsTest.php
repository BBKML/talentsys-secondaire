<?php

namespace Tests\Feature\Pedagogie;

use App\Domaine\Pedagogie\Enums\GroupeBulletin;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\ChargeurReferentiels;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Referentiels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Tests\FeatureTestCase;

/** STR-01, STR-02, STR-04 : référentiels préchargés et modifiables. */
class ReferentielsTest extends FeatureTestCase
{
    public function test_les_referentiels_ivoiriens_sont_precharges(): void
    {
        $ajouts = app(ChargeurReferentiels::class)->charger();

        $this->assertSame(['cycles' => 2, 'niveaux' => 7, 'series' => 8, 'options' => 2, 'matieres' => 14, 'pieces' => 5, 'types_frais' => 10, 'modes_paiement' => 7, 'types_evaluation' => 5, 'banque_appreciations' => 14, 'motifs_absence' => 7, 'types_sanction' => 5, 'motifs_disciplinaires' => 8, 'mesures_conseil' => 10], $ajouts);
        $this->assertSame(['6e', '5e', '4e', '3e', '2nde', '1ère', 'Tle'], Niveau::query()->orderBy('ordre')->pluck('code')->all());
        $this->assertSame('2nde', Niveau::query()->where('code', '3e')->first()?->niveauSuivant?->code);
        $this->assertSame(['3e', 'Tle'], Niveau::query()->where('est_niveau_examen', true)->orderBy('ordre')->pluck('code')->all());
        $this->assertSame(['2nde', '1ère', 'Tle'], Niveau::query()->where('avec_serie', true)->orderBy('ordre')->pluck('code')->all());
        $this->assertSame(['2nde', '1ère', 'Tle'], Serie::query()->where('code', 'C')->first()?->niveaux->pluck('code')->all());
        // Séries techniques fournies comme exemple, archivées.
        $this->assertSame(['A', 'A1', 'A2', 'C', 'D'], Serie::query()->actives()->orderBy('code')->pluck('code')->all());
        $this->assertSame('conduite', Matiere::query()->where('code', 'COND')->first()?->nature->value);
    }

    public function test_un_second_chargement_n_ajoute_rien_et_n_ecrase_rien(): void
    {
        $chargeur = app(ChargeurReferentiels::class);
        $chargeur->charger();
        Matiere::query()->where('code', 'FR')->update(['libelle_court' => 'Français (LV1)']);
        Matiere::query()->where('code', 'AP')->delete();

        $ajouts = $chargeur->charger();

        $this->assertSame(['cycles' => 0, 'niveaux' => 0, 'series' => 0, 'options' => 0, 'matieres' => 1, 'pieces' => 0, 'types_frais' => 0, 'modes_paiement' => 0, 'types_evaluation' => 0, 'banque_appreciations' => 0, 'motifs_absence' => 0, 'types_sanction' => 0, 'motifs_disciplinaires' => 0, 'mesures_conseil' => 0], $ajouts);
        $this->assertSame('Français (LV1)', Matiere::query()->where('code', 'FR')->value('libelle_court'));
        $this->assertSame(14, Matiere::query()->count());
    }

    public function test_modifier_un_niveau_et_ses_series(): void
    {
        $this->chargerReferentiels();
        $referentiels = app(Referentiels::class);
        $seconde = Niveau::query()->where('code', '2nde')->firstOrFail();
        $serieA = Serie::query()->where('code', 'A')->firstOrFail();

        $referentiels->modifierNiveau($seconde, 'Classe de seconde', false, Niveau::query()->where('code', '1ère')->value('id'), [$serieA->id]);

        $seconde->refresh();
        $this->assertSame('Classe de seconde', $seconde->libelle);
        $this->assertSame(['A'], $seconde->series->pluck('code')->all());
        $this->assertTrue($seconde->avec_serie);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Le niveau suivant doit venir après 2nde.');
        $referentiels->modifierNiveau($seconde, 'Seconde', false, Niveau::query()->where('code', '3e')->value('id'), [$serieA->id]);
    }

    public function test_retirer_une_serie_utilisee_par_des_classes_est_refuse(): void
    {
        $this->chargerReferentiels();
        $entite = $this->creerEntite();
        $annee = $this->creerAnnee();
        $terminale = Niveau::query()->where('code', 'Tle')->firstOrFail();
        $serieD = Serie::query()->where('code', 'D')->firstOrFail();
        app(EntiteCourante::class)->pour($entite->id, fn () => app(Classes::class)->creerGroupe($annee, $terminale, $serieD, 1, 50));

        $autres = $terminale->series()->where('code', '!=', 'D')->pluck('series.id')->all();

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Des classes utilisent encore cette série en Tle (Tle D1)');
        app(Referentiels::class)->modifierNiveau($terminale, 'Terminale', true, null, $autres);
    }

    public function test_creer_une_serie_et_valider_son_code(): void
    {
        $this->chargerReferentiels();
        $referentiels = app(Referentiels::class);
        $niveaux = Niveau::query()->whereIn('code', ['1ère', 'Tle'])->pluck('id')->all();

        $serie = $referentiels->creerSerie(['code' => 'g2', 'libelle' => 'Techniques quantitatives de gestion', 'type' => 'technique'], $niveaux);
        $this->assertSame('G2', $serie->code);
        $this->assertSame(['1ère', 'Tle'], $serie->niveaux->pluck('code')->all());

        foreach (['G2' => 'existe déjà', 'Tle D' => 'Code de série invalide', '' => 'Code de série invalide'] as $code => $message) {
            try {
                $referentiels->creerSerie(['code' => $code, 'libelle' => 'Essai', 'type' => 'generale'], []);
                $this->fail("Le code « $code » aurait dû être refusé.");
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString($message, $erreur->getMessage());
            }
        }
    }

    public function test_une_nouvelle_matiere_se_place_en_fin_de_groupe_et_peut_etre_deplacee(): void
    {
        $this->chargerReferentiels();
        $referentiels = app(Referentiels::class);

        $info = $referentiels->creerMatiere(['code' => 'info', 'libelle' => 'Informatique', 'libelle_court' => 'Informatique', 'groupe_bulletin' => 'sciences', 'nature' => 'normale']);
        $sciences = fn () => Matiere::query()->where('groupe_bulletin', GroupeBulletin::Sciences)->ordreBulletin()->pluck('code')->all();
        $this->assertSame(['MATH', 'PC', 'SVT', 'INFO'], $sciences());

        $referentiels->deplacerMatiere($info, true);
        $this->assertSame(['MATH', 'PC', 'INFO', 'SVT'], $sciences());

        // Le premier du groupe ne monte pas plus haut.
        $referentiels->deplacerMatiere(Matiere::query()->where('code', 'MATH')->firstOrFail(), true);
        $this->assertSame(['MATH', 'PC', 'INFO', 'SVT'], $sciences());

        // Changer de groupe place la matière à la fin du nouveau groupe.
        $referentiels->modifierMatiere($info->refresh(), ['libelle' => 'Informatique', 'libelle_court' => 'Info.', 'groupe_bulletin' => 'autres', 'nature' => 'normale', 'actif' => true]);
        $this->assertSame('INFO', Matiere::query()->where('groupe_bulletin', GroupeBulletin::Autres)->ordreBulletin()->get()->last()?->code);
    }
}
