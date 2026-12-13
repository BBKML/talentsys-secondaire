<?php

namespace App\Livewire\Examens;

use App\Domaine\Eleves\Services\CandidatsExamens;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * S2-06 : Examens › Candidats. Liste des candidats au BEPC ou au BAC (par série), contrôle des
 * anomalies avant l'export, exports Excel et PDF, colonnes choisies par l'établissement.
 * Droit : `eleves.exporter` (exporter des listes d'élèves), sans nouveau droit.
 */
#[Title('Candidats aux examens')]
class Candidats extends Component
{
    #[Url]
    public string $examen = 'BEPC';

    #[Url]
    public string $serie = '';

    public bool $panneau = false;

    /** @var list<string> colonnes cochées, dans l'ordre */
    public array $colonnes = [];

    public function mount(CandidatsExamens $candidats): void
    {
        $this->authorize('eleves.exporter');
        if (! in_array($this->examen, CandidatsExamens::EXAMENS, true)) {
            $this->examen = 'BEPC';
        }
    }

    public function updatedExamen(): void
    {
        $this->serie = '';
    }

    public function exporterExcel(CandidatsExamens $candidats, JournalAudit $journal): StreamedResponse
    {
        $this->authorize('eleves.exporter');
        $contenu = $candidats->excel($this->examen, $this->serieId());
        $journal->noterExport('Candidats aux examens (Excel)', ['examen' => $this->examen, 'serie' => $this->serieId()]);

        return response()->streamDownload(fn () => print ($contenu), 'candidats-'.strtolower($this->examen).'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function exporterPdf(CandidatsExamens $candidats, JournalAudit $journal): StreamedResponse
    {
        $this->authorize('eleves.exporter');
        $contenu = $candidats->pdf($this->examen, $this->serieId());
        $journal->noterExport('Candidats aux examens (PDF)', ['examen' => $this->examen, 'serie' => $this->serieId()]);

        return response()->streamDownload(fn () => print ($contenu), 'candidats-'.strtolower($this->examen).'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function ouvrirColonnes(CandidatsExamens $candidats): void
    {
        $this->authorize('eleves.exporter');
        $this->colonnes = $candidats->colonnes();
        $this->panneau = true;
    }

    public function deplacer(string $colonne, int $sens): void
    {
        $i = array_search($colonne, $this->colonnes, true);
        if ($i === false || ! isset($this->colonnes[$i + $sens])) {
            return;
        }
        [$this->colonnes[$i], $this->colonnes[$i + $sens]] = [$this->colonnes[$i + $sens], $this->colonnes[$i]];
    }

    public function basculer(string $colonne): void
    {
        $this->colonnes = in_array($colonne, $this->colonnes, true)
            ? array_values(array_diff($this->colonnes, [$colonne]))
            : [...$this->colonnes, $colonne];
    }

    public function enregistrerColonnes(CandidatsExamens $candidats): void
    {
        $this->authorize('eleves.exporter');
        try {
            $candidats->definirColonnes($this->colonnes, app(EntiteCourante::class)->principale());
        } catch (RegleMetierException $erreur) {
            $this->addError('colonnes', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Colonnes de l’export enregistrées.');
    }

    public function parDefaut(): void
    {
        $this->colonnes = CandidatsExamens::COLONNES_PAR_DEFAUT;
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
    }

    private function serieId(): ?int
    {
        return $this->examen === 'BAC' && $this->serie !== '' ? (int) $this->serie : null;
    }

    public function render(CandidatsExamens $candidats)
    {
        $candidatsListe = $candidats->candidats($this->examen, $this->serieId());
        $colonnes = $candidats->colonnes();

        return view('livewire.examens.candidats', [
            'series' => $candidats->classes('BAC')->pluck('serie')->filter()->unique('id')->sortBy('code')->values(),
            'candidats' => $candidatsListe,
            'anomalies' => $candidats->anomalies($this->examen, $this->serieId()),
            'titres' => array_map(fn (string $c) => CandidatsExamens::COLONNES[$c], $colonnes),
            'lignes' => $candidats->lignes($candidatsListe, $colonnes),
            'toutes' => CandidatsExamens::COLONNES,
            'classes' => $candidats->classes($this->examen)->map(fn (Classe $c) => $c->nom)->all(),
        ]);
    }
}
