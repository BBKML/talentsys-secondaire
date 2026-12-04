<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\Eleves;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** ELV-02 à ELV-05, RG-ELV-01 à RG-ELV-04, RG-STR-06, CA-ELV-02, CA-SOC-04. */
class InscriptionTest extends ElevesTestCase
{
    private function refus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    public function test_une_inscription_cree_la_fiche_le_responsable_et_les_numeros(): void
    {
        $inscription = $this->inscrire();
        $eleve = $inscription->eleve;

        $this->assertSame(['KOUASSI', 'Aya', '26-00001'], [$eleve->nom, $eleve->prenoms, $eleve->matricule]);
        $this->assertSame(['2026-00001', 'nouvelle', 'active'], [$inscription->numero, $inscription->type->value, $inscription->etat->value]);
        $this->assertSame($this->entite->id, $inscription->entite_id);
        $this->assertSame('Ivoirienne', $eleve->nationalite);

        // RG-ELV-04 : le premier responsable est contact prioritaire et responsable financier.
        $lien = Responsabilite::query()->sole();
        $this->assertSame(['+2250707123456', true, true], [$lien->tuteur->telephone, $lien->contact_prioritaire, $lien->responsable_financier]);

        // Le second élève suit dans la numérotation ; le matricule ne se réutilise pas.
        $second = $this->inscrire(['identite' => ['prenoms' => 'Koffi', 'sexe' => 'M']]);
        $this->assertSame(['26-00002', '2026-00002'], [$second->eleve->matricule, $second->numero]);
    }

    /** CA-ELV-02 : le téléphone d'un parent connu le retrouve, avec ses autres enfants. */
    public function test_un_parent_connu_est_partage_entre_freres_et_soeurs(): void
    {
        $aine = $this->inscrire();
        $cadet = $this->inscrire(['identite' => ['prenoms' => 'Koffi', 'sexe' => 'M', 'date_naissance' => '2015-02-01'], 'responsables' => [['telephone' => '+225 07 07 12 34 56', 'nom' => '', 'prenoms' => '', 'lien' => 'pere']]], $this->sixieme2);

        $this->assertSame(1, Tuteur::query()->count());
        $parent = app(Responsables::class)->parTelephone('0707123456');
        $enfants = app(Responsables::class)->enfants($parent);
        $this->assertSame([$aine->eleve_id, $cadet->eleve_id], $enfants['visibles']->pluck('id')->sort()->values()->all());
        $this->assertSame(0, $enfants['ailleurs']);
    }

    /** RG-ELV-01 : une seule inscription par an, dans tout le groupe. */
    public function test_une_seule_inscription_par_an_dans_le_groupe(): void
    {
        $inscription = $this->inscrire();
        $eleve = $inscription->eleve;

        $this->refus(fn () => app(Inscriptions::class)->inscrire(['eleve_id' => $eleve->id, 'classe_id' => $this->sixieme2->id, 'type' => 'reinscription', 'statut_affectation' => 'non_affecte', 'regime' => 'externe'], $this->secretaire), 'est déjà inscrit en 6e 1 pour 2026-2027');

        $lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        app(EntiteCourante::class)->pour($lycee->id, function () use ($eleve) {
            $classe = app(Classes::class)->creerGroupe($this->annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, 1, 50)->first();
            $this->refus(fn () => app(Inscriptions::class)->inscrire(['eleve_id' => $eleve->id, 'classe_id' => $classe->id, 'type' => 'nouvelle', 'statut_affectation' => 'non_affecte', 'regime' => 'externe'], $this->secretaire), 'dans un autre établissement du groupe (Collège Les Flamboyants)');
        });

        $this->assertSame(1, app(EntiteCourante::class)->sansCloisonnement(fn () => Inscription::query()->count()));
    }

    /** RG-ELV-02 : homonyme exact = alerte ; on passe outre seulement en le confirmant (journalisé). */
    public function test_doublons_jumeaux_et_confirmation(): void
    {
        $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Awa']]);

        // Sans accent ni majuscule : c'est le même nom.
        $this->refus(fn () => $this->inscrire(['identite' => ['nom' => 'KONE', 'prenoms' => 'awa']]), 'Un élève porte déjà ce nom et cette date de naissance');

        // Jumeaux : mêmes parents, même date, prénoms différents : pas de doublon.
        $jumeau = $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Adama', 'sexe' => 'M']]);
        $this->assertSame('ADAMA', mb_strtoupper($jumeau->eleve->prenoms));

        $homonyme = $this->inscrire(['identite' => ['nom' => 'Kone', 'prenoms' => 'Awa'], 'autre_personne_confirmee' => true, 'responsables' => [['telephone' => '0505050505', 'nom' => 'Traoré', 'prenoms' => 'Mariam', 'lien' => 'mere']]]);
        $this->assertTrue(DB::table('journal_audit')->where('sujet_id', $homonyme->eleve_id)->where('action', 'doublon_ecarte')->exists());
        $this->assertSame(3, Eleve::query()->count());
    }

    public function test_l_identite_est_controlee(): void
    {
        $this->inscrire(['identite' => ['matricule_national' => 'ci-123456']]);

        $cas = [
            'Date de naissance invalide' => ['identite' => ['prenoms' => 'Bébé', 'date_naissance' => '2025-01-01']],
            'Indiquez le sexe' => ['identite' => ['prenoms' => 'Sans', 'sexe' => '']],
            'déjà celui d\'un autre élève' => ['identite' => ['prenoms' => 'Autre', 'matricule_national' => 'CI-123456']],
            'au moins un responsable' => ['identite' => ['prenoms' => 'Seul'], 'responsables' => [['telephone' => '']]],
            'Précisez le lien' => ['identite' => ['prenoms' => 'Lien'], 'responsables' => [['telephone' => '0101010101', 'nom' => 'A', 'prenoms' => 'B', 'lien' => '']]],
        ];
        foreach ($cas as $message => $valeurs) {
            $this->refus(fn () => $this->inscrire($valeurs), $message);
        }

        // Rien n'est enregistré à moitié : l'élève refusé n'existe pas.
        $this->assertSame(1, Eleve::query()->count());
        $this->assertSame(1, Inscription::query()->count());
    }

    /** P-SEC-1 : la classe la moins chargée est proposée ; RG-STR-06 : dépasser la capacité avertit. */
    public function test_classe_proposee_et_capacite(): void
    {
        $this->inscrire();
        $proposees = app(Inscriptions::class)->classesProposees($this->annee, $this->sixieme1->niveau, null);
        $this->assertSame(['6e 2', '6e 1'], $proposees->pluck('nom')->all());

        app(Classes::class)->modifier($this->sixieme1, ['nom' => '6e 1', 'capacite' => 1, 'salle_id' => null]);
        $resultat = app(Inscriptions::class)->inscrire([
            'classe_id' => $this->sixieme1->id, 'type' => 'nouvelle', 'statut_affectation' => 'non_affecte', 'regime' => 'externe',
            'identite' => ['nom' => 'Bamba', 'prenoms' => 'Issa', 'sexe' => 'M', 'date_naissance' => '2014-01-01'],
            'responsables' => [['telephone' => '0101010101', 'nom' => 'Bamba', 'prenoms' => 'Ali', 'lien' => 'pere']],
        ], $this->secretaire);

        $this->assertSame(['La classe 6e 1 compte désormais 2 élèves pour 1 places.'], $resultat['avertissements']);
    }

    public function test_options_proposees_et_exclusives(): void
    {
        $programmes = app(Programmes::class);
        foreach (['ESP' => 'LV2-ESP', 'ALL' => 'LV2-ALL'] as $matiere => $option) {
            $programmes->definirCoefficient($this->annee, Matiere::query()->where('code', $matiere)->firstOrFail(), $this->terminaleD->niveau, $this->terminaleD->serie, '2');
            $programmes->definirOption($this->annee, Matiere::query()->where('code', $matiere)->firstOrFail(), Option::query()->where('code', $option)->firstOrFail());
        }
        [$espagnol, $allemand] = [Option::query()->where('code', 'LV2-ESP')->value('id'), Option::query()->where('code', 'LV2-ALL')->value('id')];

        $this->assertSame(['LV2'], app(Inscriptions::class)->optionsProposees($this->terminaleD)->keys()->all());
        $this->refus(fn () => $this->inscrire(['identite' => ['date_naissance' => '2008-03-03'], 'options' => [$espagnol, $allemand]], $this->terminaleD), 'Une seule option LV2 par élève');
        $this->refus(fn () => $this->inscrire(['options' => [$espagnol]]), "Cette option n'est pas proposée en 6e 1");

        $inscription = $this->inscrire(['identite' => ['date_naissance' => '2008-03-03'], 'options' => [$espagnol]], $this->terminaleD);
        $this->assertSame([$espagnol], $inscription->options()->pluck('options.id')->all());
    }

    /** ELV-05 : pièces exigées selon le type et le statut ; « dossier complet » quand tout est reçu. */
    public function test_pieces_du_dossier(): void
    {
        $service = app(Inscriptions::class);
        $inscription = $this->inscrire(['statut_affectation' => 'affecte']);

        $exigees = $service->pieces($inscription)->pluck('piece.libelle')->all();
        $this->assertSame(["Extrait d'acte de naissance", "Photos d'identité", "Bulletins de l'année précédente", "Décision d'affectation"], $exigees);
        $this->assertFalse($inscription->dossier_complet);

        foreach (PieceRequise::query()->whereIn('libelle', $exigees)->get() as $piece) {
            $service->marquerPiece($inscription, $piece, true, $this->secretaire);
        }
        $this->assertTrue($inscription->refresh()->dossier_complet);

        // Un élève non affecté n'a pas à fournir la décision d'affectation… mais une pièce reçue reste listée.
        $service->corriger($inscription, ['statut_affectation' => 'non_affecte', 'regime' => 'externe'], $this->secretaire);
        $this->assertTrue($inscription->refresh()->dossier_complet);
        $service->marquerPiece($inscription, PieceRequise::query()->where('libelle', "Photos d'identité")->firstOrFail(), false, $this->secretaire);
        $this->assertFalse($inscription->refresh()->dossier_complet);
    }

    /** RG-ELV-04 : au moins un responsable, un seul prioritaire, au moins un responsable financier. */
    public function test_regles_des_responsables(): void
    {
        $eleve = $this->inscrire()->eleve;
        $service = app(Responsables::class);
        $pere = Responsabilite::query()->sole();

        $this->refus(fn () => $service->retirer($pere), 'au moins un responsable');
        $this->refus(fn () => $service->modifierLien($pere, ['lien' => 'pere', 'contact_prioritaire' => true, 'responsable_financier' => false, 'recoit_emails' => true, 'acces_portail' => false]), 'au moins un responsable financier');

        $mere = $service->rattacher($eleve, ['telephone' => '0505050505', 'nom' => 'Yao', 'prenoms' => 'Akissi'], ['lien' => 'mere', 'contact_prioritaire' => true]);
        $this->assertTrue($mere->contact_prioritaire);
        $this->assertFalse($pere->refresh()->contact_prioritaire);

        // Le contact prioritaire retiré est remplacé par le responsable restant.
        $service->retirer($mere);
        $this->assertTrue($pere->refresh()->contact_prioritaire);
        $this->refus(fn () => $service->rattacher($eleve, ['telephone' => '0707123456'], ['lien' => 'pere']), 'déjà responsable de cet élève');
    }

    /** CA-SOC-04 : un élève du lycée est introuvable depuis le collège. */
    public function test_un_eleve_d_une_autre_entite_est_introuvable(): void
    {
        $lycee = $this->creerEntite();
        $this->tarifsDeBase($this->annee, $lycee);
        $eleveDuLycee = app(EntiteCourante::class)->pour($lycee->id, function () {
            $classe = app(Classes::class)->creerGroupe($this->annee, Niveau::query()->where('code', '2nde')->firstOrFail(), Serie::query()->where('code', 'C')->firstOrFail(), 1, 50)->first();

            return $this->inscrire(['identite' => ['nom' => 'Lycéen', 'date_naissance' => '2010-01-01']], $classe)->eleve;
        });
        $this->inscrire();

        $this->assertSame(['KOUASSI'], Eleve::query()->visibles()->pluck('nom')->all());
        $this->assertNull(Eleve::query()->visibles()->find($eleveDuLycee->id));
    }

    public function test_une_annee_cloturee_n_accepte_plus_d_inscription(): void
    {
        app(AnneesScolaires::class)->cloturer($this->annee, $this->creerUtilisateur($this->entite, 'administrateur'));

        $this->refus(fn () => $this->inscrire(), "L'année 2026-2027 est clôturée");
    }

    public function test_photo_et_correction_du_matricule(): void
    {
        $eleve = $this->inscrire()->eleve;
        $service = app(Eleves::class);

        $image = imagecreatetruecolor(800, 600);
        ob_start();
        imagepng($image);
        $service->enregistrerPhoto($eleve, (string) ob_get_clean());

        $eleve->refresh();
        $this->assertNotNull($eleve->photo_chemin);
        [$largeur, $hauteur, $type] = getimagesizefromstring(Storage::disk('local')->get($eleve->photo_chemin));
        $this->assertSame([480, 600, IMAGETYPE_JPEG], [$largeur, $hauteur, $type]);
        Storage::disk('local')->delete($eleve->photo_chemin);

        $this->refus(fn () => $service->enregistrerPhoto($eleve, 'pas une image'), 'Format de photo non reconnu');

        $this->refus(fn () => $service->corrigerMatricule($eleve, '26-99999', 'court'), 'motif');
        $service->corrigerMatricule($eleve, '26-99999', 'Erreur de saisie lors de la reprise');
        $this->assertSame('26-99999', $eleve->refresh()->matricule);
        $this->assertTrue(DB::table('journal_audit')->where('sujet_id', $eleve->id)->where('action', 'correction_matricule')->exists());
    }

    public function test_les_informations_de_sante_sont_chiffrees(): void
    {
        $eleve = $this->inscrire()->eleve;
        app(Eleves::class)->modifier($eleve, ['nom' => 'Kouassi', 'prenoms' => 'Aya', 'sexe' => 'F', 'date_naissance' => '2014-05-12', 'sante' => 'Asthme : ventoline dans le cartable']);

        $this->assertSame('Asthme : ventoline dans le cartable', $eleve->refresh()->sante);
        $this->assertStringNotContainsString('Asthme', (string) DB::table('eleves')->where('id', $eleve->id)->value('sante'));
        $this->assertStringNotContainsString('Asthme', (string) DB::table('journal_audit')->where('sujet_id', $eleve->id)->pluck('apres')->implode(' '));
    }
}
