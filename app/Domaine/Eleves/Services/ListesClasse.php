<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Support\Classeur;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Listes de classe (ELV-09) : alphabétique, liste d'appel, fiche de notes
 * vierge (PDF), et export Excel. Un élève parti n'y figure plus à partir de
 * sa date de départ (CA-ELV-03).
 */
final class ListesClasse
{
    public const MODELES = ['alphabetique' => 'Liste alphabétique', 'appel' => "Liste d'appel", 'notes' => 'Fiche de notes vierge'];

    public function __construct(private readonly Pdf $pdf, private readonly RolesClasse $roles) {}

    /**
     * Qui imprime les listes d'une classe : qui voit les élèves (secrétariat, direction), ou un
     * enseignant affecté à cette classe (en cours ou à venir), depuis son écran « Notes ».
     */
    public function peutImprimer(User $utilisateur, Classe $classe): bool
    {
        return $utilisateur->can('eleves.voir') || ($utilisateur->personnel_id !== null
            && Affectation::query()->where('personnel_id', $utilisateur->personnel_id)->where('classe_id', $classe->id)
                ->enCoursOuAVenir(CarbonImmutable::today())->exists());
    }

    /** @return Collection<int, Inscription> */
    public function eleves(Classe $classe, ?CarbonImmutable $le = null): Collection
    {
        return Inscription::query()
            ->with(['eleve.responsabilites.tuteur'])
            ->where('classe_id', $classe->id)
            ->presentesLe($le ?? CarbonImmutable::today())
            ->get()
            ->sortBy(fn (Inscription $i) => mb_strtoupper($i->eleve->nom.' '.$i->eleve->prenoms))
            ->values();
    }

    public function pdf(Classe $classe, string $modele): string
    {
        if (! array_key_exists($modele, self::MODELES)) {
            throw new RegleMetierException('Modèle de liste inconnu.');
        }

        return $this->pdf->depuisVue("pdf.listes.$modele", [
            'classe' => $classe,
            'annee' => $classe->anneeScolaire,
            'entite' => Entite::query()->findOrFail($classe->entite_id),
            'inscriptions' => $this->eleves($classe),
            'roles' => $this->rolesParInscription($classe),
            // Liste d'appel en portrait à lignes serrées : une classe de 40 tient sur une page (critique du 20/12/2026).
        ], in_array($modele, ['alphabetique', 'appel'], true) ? 'portrait' : 'landscape');
    }

    /**
     * Rôles en cours dans la classe (ELV-15), par inscription : « Chef de classe ».
     *
     * @return array<int, string>
     */
    private function rolesParInscription(Classe $classe): array
    {
        return $this->roles->enCours($classe)->groupBy('inscription_id')
            ->map(fn ($mandats) => $mandats->map(fn ($m) => $m->role->libelle)->implode(', '))->all();
    }

    /** Export Excel : une ligne par élève présent, avec son contact prioritaire. */
    public function excel(Classe $classe): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle(mb_substr(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $classe->nom), 0, 31));

        $entetes = ['N°', 'Matricule', 'Nom', 'Prénoms', 'Sexe', 'Date de naissance', 'Lieu de naissance', 'Statut', 'Régime', 'Redoublant', 'Contact prioritaire', 'Téléphone', 'Rôle dans la classe'];
        $feuille->fromArray($entetes, null, 'A1');
        $roles = $this->rolesParInscription($classe);

        foreach ($this->eleves($classe) as $rang => $inscription) {
            $eleve = $inscription->eleve;
            $contact = $eleve->responsabilites->firstWhere('contact_prioritaire', true)?->tuteur;
            $feuille->fromArray([
                $rang + 1, $eleve->matricule, $eleve->nom, $eleve->prenoms, $eleve->sexe,
                $eleve->date_naissance->format('d/m/Y'), $eleve->lieu_naissance, $inscription->statut_affectation->libelle(),
                $inscription->regime->libelle(), $inscription->redoublant ? 'Oui' : 'Non',
                $contact?->nomComplet(), Telephone::formater($contact?->telephone), $roles[$inscription->id] ?? null,
            ], null, 'A'.($rang + 2), true);
        }

        Classeur::presenter($feuille, formats: ['N°' => Classeur::ENTIER, 'Date de naissance' => Classeur::DATE],
            titre: 'Liste de la classe '.$classe->nom, etablissement: Entite::query()->find($classe->entite_id)?->nom);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }
}
