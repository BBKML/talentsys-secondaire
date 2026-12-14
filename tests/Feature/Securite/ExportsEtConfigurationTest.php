<?php

namespace Tests\Feature\Securite;

use App\Domaine\Socle\Services\EtatSysteme;
use App\Domaine\Socle\Support\CellulesSansFormule;
use Illuminate\Support\Facades\Route;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Feature\Eleves\ElevesTestCase;

/** Audit de sécurité, lot C : S-06 (formules dans les exports Excel) et S-07 (configuration). */
class ExportsEtConfigurationTest extends ElevesTestCase
{
    public function test_s06_un_texte_commencant_par_egal_reste_du_texte(): void
    {
        $this->assertInstanceOf(CellulesSansFormule::class, Cell::getValueBinder());

        $feuille = (new Spreadsheet)->getActiveSheet();
        $feuille->fromArray(['=1+1', 12, '0707123456', 'Abidjan']);

        $this->assertSame(DataType::TYPE_STRING, $feuille->getCell('A1')->getDataType());
        $this->assertSame('=1+1', $feuille->getCell('A1')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $feuille->getCell('B1')->getDataType(), 'Les nombres restent des nombres.');
        $this->assertSame(DataType::TYPE_STRING, $feuille->getCell('C1')->getDataType());
        $this->assertSame(DataType::TYPE_STRING, $feuille->getCell('D1')->getDataType());
    }

    public function test_s06_la_liste_de_classe_n_execute_pas_une_saisie(): void
    {
        $piege = '=HYPERLINK("http://exemple.invalid";"Cliquez ici")';
        $this->inscrire(['identite' => ['lieu_naissance' => $piege]]);
        $this->connecter($this->secretaire, $this->entite);

        $reponse = $this->get(route('classes.export', $this->sixieme1->id))->assertOk();

        $fichier = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($fichier, (string) $reponse->getContent());
        $cellule = IOFactory::load($fichier)->getActiveSheet()->getCell('G2');
        unlink($fichier);

        $this->assertSame(DataType::TYPE_STRING, $cellule->getDataType());
        $this->assertSame($piege, $cellule->getValue());
    }

    public function test_s07_le_disque_prive_n_est_pas_servi(): void
    {
        $this->assertFalse(Route::has('storage.local'));
        $this->assertFalse(Route::has('storage.local.upload'));
        $this->get('/storage/essai.txt')->assertNotFound();
    }

    public function test_s07_le_cookie_de_session_suit_le_https(): void
    {
        $this->assertDoesNotMatchRegularExpression('/^SESSION_SECURE_COOKIE=/m', (string) file_get_contents(base_path('.env.example')), 'Le modèle de .env ne doit pas forcer le cookie en clair.');

        // Réglage absent du .env : le cookie est réservé au https dès que le site est ouvert en https.
        config(['session.secure' => null]);
        $nom = (string) config('session.cookie');

        $this->assertTrue($this->get('https://localhost/connexion')->assertOk()->getCookie($nom, false)?->isSecure());
        $this->assertFalse($this->get('http://localhost/connexion')->assertOk()->getCookie($nom, false)?->isSecure());
    }

    public function test_s07_alerte_si_le_cookie_est_force_en_clair_sur_un_site_https(): void
    {
        $alerte = fn () => collect(app(EtatSysteme::class)->releve()['alertes'])->firstWhere('cle', 'cookie_session');

        config(['app.url' => 'https://ecole.exemple.ci', 'session.secure' => false]);
        $this->assertSame('orange', $alerte()['niveau'] ?? null);

        config(['session.secure' => null]);
        $this->assertNull($alerte());

        config(['app.url' => 'http://192.168.1.10', 'session.secure' => false]);
        $this->assertNull($alerte(), 'Site ouvert en http dans l\'établissement : rien à signaler.');
    }
}
