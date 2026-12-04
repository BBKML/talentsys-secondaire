<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Socle\Services\EntiteCourante;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** ELV-09 : listes de classe imprimables (PDF) et exportables (Excel). */
class ListesClasseTest extends ElevesTestCase
{
    public function test_les_trois_listes_pdf(): void
    {
        $this->inscrire();
        $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Issa', 'sexe' => 'M']]);
        $this->connecter($this->secretaire, $this->entite);

        foreach (['alphabetique', 'appel', 'notes'] as $modele) {
            $reponse = $this->get(route('classes.liste', ['classe' => $this->sixieme1->id, 'modele' => $modele]));

            $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $pdf = (string) $reponse->getContent();
            $this->assertStringStartsWith('%PDF', $pdf, $modele);
            // Police du design system embarquée : rendu identique sur tous les serveurs.
            $this->assertStringContainsString('SourceSans3', $pdf, $modele);
        }

        $this->get(route('classes.liste', ['classe' => $this->sixieme1->id, 'modele' => 'inconnu']))->assertNotFound();
    }

    public function test_export_excel_relu(): void
    {
        $this->inscrire();
        $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Issa', 'sexe' => 'M']]);
        $this->connecter($this->secretaire, $this->entite);

        $reponse = $this->get(route('classes.export', $this->sixieme1->id));
        $reponse->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="eleves-6e-1.xlsx"');

        $fichier = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($fichier, (string) $reponse->getContent());
        $lignes = IOFactory::load($fichier)->getActiveSheet()->toArray();
        unlink($fichier);

        $this->assertSame(['N°', 'Matricule', 'Nom', 'Prénoms'], array_slice($lignes[0], 0, 4));
        $this->assertSame(['BAMBA', 'KOUASSI'], [$lignes[1][2], $lignes[2][2]]);
        $this->assertSame('07 07 12 34 56', $lignes[2][11]);
    }

    public function test_droits_et_cloisonnement_des_listes(): void
    {
        $this->inscrire();

        // Le comptable consulte et imprime, sans exporter les données personnelles.
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable'), $this->entite);
        $this->get(route('classes.liste', ['classe' => $this->sixieme1->id, 'modele' => 'alphabetique']))->assertOk();
        $this->get(route('classes.export', $this->sixieme1->id))->assertForbidden();

        $this->connecter($this->creerUtilisateur($this->entite, 'enseignant'), $this->entite);
        $this->get(route('classes.liste', ['classe' => $this->sixieme1->id, 'modele' => 'alphabetique']))->assertForbidden();

        // La classe d'une autre entité est introuvable.
        $lycee = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($lycee, 'secretaire'), $lycee);
        $this->get(route('classes.export', $this->sixieme1->id))->assertNotFound();
        $this->assertSame($this->entite->id, app(EntiteCourante::class)->sansCloisonnement(fn () => $this->sixieme1->refresh()->entite_id));
    }

    public function test_boutons_d_impression_sur_la_liste_des_eleves(): void
    {
        $this->inscrire();
        $this->connecter($this->secretaire, $this->entite);

        $this->get(route('eleves', ['classe' => $this->sixieme1->id]))->assertOk()
            ->assertSee('Liste alphabétique')->assertSee("Liste d'appel")->assertSee('Fiche de notes vierge')->assertSee('Excel');
    }
}
