<?php

namespace App\Livewire\Rapports;

use App\Domaine\Eleves\Ministere\ExporteurMinistere;
use App\Domaine\Eleves\Ministere\RapportsMinistere;
use App\Domaine\Eleves\Ministere\TableauMinistere;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * S2-07 : Rapports › Ministère. État mensuel des élèves affectés et statistiques d'effectifs,
 * exportés par l'exporteur choisi (générique tant qu'aucun format officiel n'est fourni).
 */
#[Title('Rapports au ministère')]
class Ministere extends Component
{
    #[Url]
    public string $rapport = 'affectes';

    #[Url]
    public string $mois = '';

    #[Url]
    public string $classe = '';

    public string $exporteur = 'generique';

    public function mount(): void
    {
        $this->authorize('rapports.ministere');
        if ($this->mois === '') {
            $this->mois = now()->format('Y-m');
        }
    }

    public function exporter(string $format, JournalAudit $journal): ?StreamedResponse
    {
        $this->authorize('rapports.ministere');
        $annee = $this->annee();
        if ($annee === null) {
            return null;
        }
        $exporteur = collect($this->exporteurs())->first(fn (ExporteurMinistere $e) => $e->cle() === $this->exporteur);
        try {
            if ($exporteur === null) {
                throw new RegleMetierException('Choisissez un format d’export.');
            }
            $fichier = $exporteur->exporter($this->tableaux($annee), $format, Entite::query()->findOrFail(app(EntiteCourante::class)->principale()));
        } catch (RegleMetierException $erreur) {
            $this->addError('export', $erreur->getMessage());

            return null;
        }
        $journal->noterExport('Rapport au ministère', ['modele' => $this->exporteur, 'format' => $format, 'mois' => $this->mois]);

        return response()->streamDownload(fn () => print ($fichier['contenu']), $fichier['nom'], ['Content-Type' => $fichier['type']]);
    }

    /** @return list<TableauMinistere> */
    private function tableaux(AnneeScolaire $annee): array
    {
        $rapports = app(RapportsMinistere::class);

        return $this->rapport === 'statistiques'
            ? $rapports->statistiques($annee)
            : [$rapports->etatAffectes($annee, $this->mois, $this->classe === '' ? null : (int) $this->classe)];
    }

    /** @return list<ExporteurMinistere> */
    private function exporteurs(): array
    {
        return array_map(fn (string $classe) => app($classe), (array) config('talensys.ministere.exporteurs'));
    }

    private function annee(): ?AnneeScolaire
    {
        return AnneeScolaire::active();
    }

    public function render()
    {
        $annee = $this->annee();
        $mois = [];
        if ($annee !== null) {
            for ($m = $annee->date_debut->startOfMonth(); $m->lte($annee->date_fin); $m = $m->addMonth()) {
                $mois[$m->format('Y-m')] = ucfirst($m->translatedFormat('F Y'));
            }
        }
        if (! array_key_exists($this->mois, $mois) && $mois !== []) {
            $this->mois = (string) array_key_first($mois);
        }

        return view('livewire.rapports.ministere', [
            'annee' => $annee,
            'listeMois' => $mois,
            'classes' => $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)->orderBy('nom')->get() : collect(),
            'tableaux' => $annee ? $this->tableaux($annee) : [],
            'exporteurs' => $this->exporteurs(),
        ]);
    }
}
