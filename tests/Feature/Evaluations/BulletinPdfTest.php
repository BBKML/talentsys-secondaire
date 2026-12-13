<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Appreciations;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Socle\Documents\Pdf;
use Illuminate\Support\Facades\Storage;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/** S3-11 : bulletin professionnel, une page A4 même avec 15 matières. */
class BulletinPdfTest extends EvaluationsTestCase
{
    /** @return array<string, mixed> données d'un vrai bulletin validé */
    private function donneesBulletin(): array
    {
        $evaluation = $this->evaluation(['type_evaluation_id' => TypeEvaluation::query()->where('code', 'IE')->value('id'), 'date_evaluation' => '2026-10-05']);
        foreach ($this->eleves as $eleve) {
            app(Notes::class)->saisir($evaluation, $eleve, '12', $this->professeur);
        }
        $this->noterEspagnolCommeLesMaths();
        $this->connecter($this->censeur, $this->entite);
        $conseil = app(ConseilsClasse::class)->ouvrir($evaluation->periode, $this->sixieme1);
        foreach ($this->eleves as $eleve) {
            app(ConseilsClasse::class)->enregistrer($conseil, $eleve, 'note_conduite', '15', $this->censeur);
        }
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);

        return Bulletin::query()->where('inscription_id', $this->eleves[0]->id)->sole()->donnees;
    }

    /**
     * Bulletin chargé : 15 matières en 3 groupes (noms longs compris), colonnes rang et
     * professeur, appréciations de la banque (« Très bon travail »…), appréciation du conseil
     * longue, bulletin rectificatif.
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private static function quinzeMatieres(array $donnees): array
    {
        $modele = $donnees['contenu']['groupes'][0]['lignes'][0];
        $matieres = ['Français', 'Anglais', 'Espagnol', 'Histoire-géographie', 'Éducation aux droits de l’homme', 'Philosophie',
            'Mathématiques', 'Physique-chimie', 'Sciences de la vie et de la terre', 'Informatique',
            'Éducation physique et sportive', 'Arts plastiques', 'Éducation musicale', 'Conduite', 'Technologie'];
        $groupes = [];
        foreach ([['Lettres', 0, 6], ['Sciences', 6, 4], ['Autres matières', 10, 5]] as [$libelle, $debut, $nombre]) {
            $lignes = [];
            foreach (array_slice($matieres, $debut, $nombre) as $matiere) {
                $lignes[] = ['matiere' => $matiere, 'enseignant' => 'KOUASSI-BROU Awa', 'rang' => '12e ex', 'moyenne_classe' => '11,25',
                    'appreciation' => 'Très bon travail'] + $modele;
            }
            $groupes[] = ['libelle' => $libelle, 'lignes' => $lignes, 'coefficients' => 10, 'moyenne' => '12,50', 'points' => '125,00'];
        }
        $donnees['contenu']['groupes'] = $groupes;
        $donnees['contenu']['colonnes'] = ['rang' => true, 'professeurs' => true];
        $donnees['contenu']['appreciation'] = 'Bon trimestre dans l’ensemble ; poursuivre les efforts en mathématiques et en physique-chimie.';
        $donnees['rectificatif'] = 'correction d’une note de physique-chimie après le conseil.';
        $donnees['version'] = 2;

        return $donnees;
    }

    public function test_un_bulletin_de_15_matieres_tient_sur_une_page_a4(): void
    {
        $donnees = self::quinzeMatieres($this->donneesBulletin());
        $parametres = [
            'bulletins' => [['donnees' => $donnees, 'adresse' => 'https://exemple.test/verification/bulletin/abcdef', 'qr' => 'data:image/svg+xml;base64,'.base64_encode((string) QrCode::format('svg')->size(200)->margin(0)->errorCorrection('M')->generate('https://exemple.test/verification/bulletin/abcdef'))]],
            'logo' => null, 'cachet' => null, 'titre' => 'Bulletins',
        ];

        $pdf = app(Pdf::class)->depuisVue('pdf.evaluations.bulletins', $parametres, 'portrait', 'a4', false);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page(?![a-z])/', $pdf), 'Un bulletin de 15 matières sur une seule page A4.');

        // Deux bulletins : deux pages, chacune numérotée et datée.
        $parametres['bulletins'][] = $parametres['bulletins'][0];
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page(?![a-z])/', app(Pdf::class)->depuisVue('pdf.evaluations.bulletins', $parametres, 'portrait', 'a4', false)));
        $html = view('pdf.evaluations.bulletins', $parametres + ['police' => fn (string $f) => $f])->render();
        $this->assertStringContainsString('Page 2 sur 2 · édité le '.now()->format('d/m/Y'), $html);
    }

    public function test_appreciation_generale_de_300_caracteres_et_15_matieres_sur_une_page(): void
    {
        $donnees = self::quinzeMatieres($this->donneesBulletin());
        $donnees['contenu']['appreciation'] = AppreciationGeneraleLongueurTest::texte(Appreciations::LONGUEUR_MAX_GENERALE);
        $this->assertSame(300, mb_strlen($donnees['contenu']['appreciation']));
        $parametres = [
            'bulletins' => [['donnees' => $donnees, 'adresse' => 'https://exemple.test/verification/bulletin/abcdef', 'qr' => 'data:image/svg+xml;base64,'.base64_encode((string) QrCode::format('svg')->size(200)->margin(0)->errorCorrection('M')->generate('https://exemple.test/verification/bulletin/abcdef'))]],
            'logo' => null, 'cachet' => null, 'titre' => 'Bulletins',
        ];

        $pdf = app(Pdf::class)->depuisVue('pdf.evaluations.bulletins', $parametres, 'portrait', 'a4', false);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page(?![a-z])/', $pdf), 'Appréciation de 300 caractères et 15 matières : une seule page A4.');
    }

    /** Bulletin « aéré » le plus chargé (11 matières, appréciation de 160 caractères, rectificatif) : une page. */
    public function test_bulletin_aere_le_plus_charge_sur_une_page(): void
    {
        $donnees = self::quinzeMatieres($this->donneesBulletin());
        array_splice($donnees['contenu']['groupes'][0]['lignes'], 4);
        array_splice($donnees['contenu']['groupes'][1]['lignes'], 3);
        array_splice($donnees['contenu']['groupes'][2]['lignes'], 4);
        $donnees['contenu']['appreciation'] = AppreciationGeneraleLongueurTest::texte(160);
        $donnees['contenu']['complements']['rappel'] = [
            ['libelle' => 'Premier trimestre', 'moyenne' => '11,03', 'rang' => '20e', 'classes' => 53],
            ['libelle' => 'Deuxième trimestre', 'moyenne' => '10,94', 'rang' => '24e', 'classes' => 53],
        ];
        $parametres = [
            'bulletins' => [['donnees' => $donnees, 'adresse' => 'https://exemple.test/verification/bulletin/abcdef', 'qr' => 'data:image/svg+xml;base64,'.base64_encode((string) QrCode::format('svg')->size(200)->margin(0)->errorCorrection('M')->generate('https://exemple.test/verification/bulletin/abcdef'))]],
            'logo' => null, 'cachet' => null, 'titre' => 'Bulletins',
        ];

        $html = view('pdf.evaluations.bulletins', $parametres + ['police' => fn (string $f) => $f])->render();
        $this->assertStringContainsString('class="bulletin dernier aere"', $html, '11 matières et 160 caractères : mise en page aérée.');
        $pdf = app(Pdf::class)->depuisVue('pdf.evaluations.bulletins', $parametres, 'portrait', 'a4', false);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page(?![a-z])/', $pdf), 'Bulletin aéré le plus chargé : une seule page A4.');
    }

    /**
     * Modèle des bulletins ivoiriens : photo officielle dans le cadre d'identité, distinctions et
     * sanctions en cases cochées, rappel des périodes précédentes ; ces mentions ajoutées ne
     * rendent pas un bulletin rectificatif à elles seules.
     */
    public function test_bulletin_au_modele_ivoirien_avec_photo(): void
    {
        $this->stockageIsole();
        $donnees = $this->donneesBulletin();
        // MySQL réordonne les clés JSON : comparaison sans ordre.
        $this->assertEquals(['nationalite' => $this->eleves[0]->eleve->nationalite, 'email' => $this->entite->email, 'rappel' => [], 'distinction_refusee' => false],
            $donnees['contenu']['complements'], 'Premier trimestre : rien à rappeler.');

        // Cases cochées d'après les décisions figées.
        $donnees['contenu']['sanction_conduite'] = Sanction::Blame->libelle('de conduite');
        $donnees['contenu']['complements']['distinction_refusee'] = true;
        $donnees['contenu']['complements']['rappel'] = [['libelle' => 'Premier trimestre', 'moyenne' => '11,03', 'rang' => '20e', 'classes' => 53]];
        $html = view('pdf.evaluations.bulletins', [
            'bulletins' => [['donnees' => $donnees, 'adresse' => 'https://exemple.test/v', 'qr' => '', 'photo' => 'data:image/jpeg;base64,UEhPVE8=']],
            'logo' => null, 'cachet' => null, 'titre' => 'Bulletins', 'police' => fn (string $f) => $f,
        ])->render();
        $this->assertSame(2, substr_count($html, '<table class="case"><tr><td>X</td>'), 'Blâme de conduite et « Refusé » cochés, rien d’autre.');
        foreach (['data:image/jpeg;base64,UEhPVE8=', 'Appréciation / Émargement', 'Blâme pour mauvaise conduite', 'Premier trimestre : <strong>11,03</strong>/20', 'Visa du chef d’établissement'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }

        // La photo officielle de l'élève est lue au rendu du bulletin figé.
        $bulletin = Bulletin::query()->where('inscription_id', $this->eleves[0]->id)->sole();
        $images = fn (string $pdf) => preg_match_all('/\/Subtype\s*\/Image/', $pdf);
        $sansPhoto = $images(app(Bulletins::class)->pdf($bulletin));
        $photo = imagecreatetruecolor(35, 45);
        ob_start();
        imagejpeg($photo);
        Storage::disk('local')->put('photos/eleves/essai.jpg', (string) ob_get_clean());
        $this->eleves[0]->eleve->update(['photo_chemin' => 'photos/eleves/essai.jpg']);
        $this->assertSame($sansPhoto + 1, $images(app(Bulletins::class)->pdf($bulletin->fresh())));

        // Nationalité modifiée puis conseil revalidé : aucun bulletin rectificatif pour si peu.
        $conseil = ConseilClasse::query()->where('classe_id', $this->sixieme1->id)->sole();
        app(ConseilsClasse::class)->rouvrir($conseil, 'Contrôle des bulletins', $this->censeur);
        $this->eleves[0]->eleve->update(['nationalite' => 'Burkinabè']);
        app(ConseilsClasse::class)->valider($conseil->refresh(), $this->censeur);
        $this->assertEquals(['nouveaux' => 0, 'rectificatifs' => 0, 'inchanges' => 3], $conseil->refresh()->generation_compte);
    }
}
