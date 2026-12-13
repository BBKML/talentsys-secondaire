<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Nombre;
use Illuminate\Support\Facades\DB;

/**
 * Réglages des notes, des moyennes et des bulletins d'un établissement (EVA-04, §6,
 * EVA-10), lus et contrôlés ensemble. Valeurs proposées ⚠ ; arrondi et base de la moyenne
 * générale réglés par défaut comme le bulletin ivoirien réel fourni par le client (D14).
 *
 * @phpstan-type Reglages array{pas: string, methode: string, absence: string, decimales: string, arrondi: string, generale: string, seuil: string, facultative: string,
 *     tableau_honneur: string, encouragements: string, felicitations: string, avertissement: string, blame: string,
 *     rang_matiere: bool, professeurs: bool, pied: string, annuelle: string, admission: string, exclusion: string, redoublements: string, retenue: bool}
 */
final class ReglagesEvaluations
{
    private const CHOIX = [
        'pas' => ['0.25', '0.5', '1'],
        'methode' => ['par_type', 'directe'],
        'absence' => ['zero', 'exclue'],
        'decimales' => ['1', '2'],
        'arrondi' => ['defaut', 'plus_proche'],
        'generale' => ['imprimees', 'exactes'],
        'facultative' => ['bonus', 'normale'],
        'annuelle' => ['periodes', 'matieres'],
        'redoublements' => ['0', '1', '2'],
    ];

    public function __construct(private readonly Parametres $parametres) {}

    /** @return Reglages valeurs à afficher (virgule décimale) */
    public function lire(?int $entiteId): array
    {
        $p = fn (string $cle) => $this->parametres->valeur($cle, $entiteId);
        $distinctions = (array) $p('evaluations.distinctions');
        $sanctions = (array) $p('evaluations.sanctions_travail');

        return [
            'pas' => (string) $p('evaluations.pas_note'),
            'methode' => (string) $p('evaluations.moyenne.methode'),
            'absence' => (string) $p('evaluations.moyenne.absence'),
            'decimales' => (string) $p('evaluations.moyenne.decimales'),
            'arrondi' => (string) $p('evaluations.moyenne.arrondi'),
            'generale' => (string) $p('evaluations.moyenne.generale'),
            'seuil' => Nombre::decimal((string) $p('evaluations.classement.seuil')),
            'facultative' => (string) $p('evaluations.facultative'),
            'tableau_honneur' => Nombre::decimal((string) $distinctions['tableau_honneur']),
            'encouragements' => Nombre::decimal((string) $distinctions['encouragements']),
            'felicitations' => Nombre::decimal((string) $distinctions['felicitations']),
            'avertissement' => Nombre::decimal((string) $sanctions['avertissement']),
            'blame' => Nombre::decimal((string) $sanctions['blame']),
            'rang_matiere' => (bool) $p('bulletins.rang_matiere'),
            'professeurs' => (bool) $p('bulletins.professeurs'),
            'pied' => (string) $p('bulletins.pied'),
            'annuelle' => (string) $p('evaluations.annuelle.methode'),
            'admission' => Nombre::decimal((string) $p('evaluations.admission.seuil')),
            'exclusion' => Nombre::decimal((string) $p('evaluations.exclusion.seuil')),
            'redoublements' => (string) $p('evaluations.redoublements_max_cycle'),
            'retenue' => (bool) $p('bulletins.retenue_impayes'),
        ];
    }

    /** @param  array<string, mixed>  $saisie */
    public function enregistrer(array $saisie, ?int $entiteId): void
    {
        foreach (self::CHOIX as $champ => $valeurs) {
            if (! in_array((string) ($saisie[$champ] ?? ''), $valeurs, true)) {
                throw new RegleMetierException('Choisissez une valeur proposée pour chaque réglage.');
            }
        }
        $seuil = $this->nombre($saisie['seuil'] ?? '', '100', 'Le seuil de classement est un pourcentage entre 0 et 100.');
        $moyennes = [];
        foreach (['tableau_honneur', 'encouragements', 'felicitations', 'avertissement', 'blame'] as $champ) {
            $moyennes[$champ] = $this->nombre($saisie[$champ] ?? '', '20', 'Les seuils des distinctions et des sanctions sont des moyennes entre 0 et 20.');
        }
        if (bccomp($moyennes['tableau_honneur'], $moyennes['encouragements'], 2) > 0 || bccomp($moyennes['encouragements'], $moyennes['felicitations'], 2) > 0) {
            throw new RegleMetierException('Les seuils doivent monter : tableau d’honneur, puis encouragements, puis félicitations.');
        }
        if (bccomp($moyennes['blame'], $moyennes['avertissement'], 2) > 0) {
            throw new RegleMetierException('Le seuil du blâme doit être inférieur ou égal à celui de l’avertissement.');
        }
        $admission = $this->nombre($saisie['admission'] ?? '', '20', 'Le seuil d’admission est une moyenne entre 0 et 20.');
        $exclusion = trim((string) ($saisie['exclusion'] ?? '')) === '' ? '' : $this->nombre($saisie['exclusion'], '20', 'Le seuil d’exclusion est une moyenne entre 0 et 20, ou vide pour ne jamais la proposer.');
        if ($exclusion !== '' && bccomp($exclusion, $admission, 2) > 0) {
            throw new RegleMetierException('Le seuil d’exclusion doit être inférieur ou égal au seuil d’admission.');
        }
        $pied = trim((string) ($saisie['pied'] ?? ''));
        if (mb_strlen($pied) > 200) {
            throw new RegleMetierException('Le texte du pied de bulletin tient en 200 caractères.');
        }

        DB::transaction(function () use ($saisie, $seuil, $moyennes, $pied, $admission, $exclusion, $entiteId) {
            $d = fn (string $cle, mixed $valeur) => $this->parametres->definir($cle, $valeur, $entiteId);
            $d('evaluations.pas_note', (string) $saisie['pas']);
            $d('evaluations.moyenne.methode', (string) $saisie['methode']);
            $d('evaluations.moyenne.absence', (string) $saisie['absence']);
            $d('evaluations.moyenne.decimales', (int) $saisie['decimales']);
            $d('evaluations.moyenne.arrondi', (string) $saisie['arrondi']);
            $d('evaluations.moyenne.generale', (string) $saisie['generale']);
            $d('evaluations.classement.seuil', $seuil);
            $d('evaluations.facultative', (string) $saisie['facultative']);
            $d('evaluations.distinctions', ['tableau_honneur' => $moyennes['tableau_honneur'], 'encouragements' => $moyennes['encouragements'], 'felicitations' => $moyennes['felicitations']]);
            $d('evaluations.sanctions_travail', ['avertissement' => $moyennes['avertissement'], 'blame' => $moyennes['blame']]);
            $d('bulletins.rang_matiere', (bool) ($saisie['rang_matiere'] ?? false));
            $d('bulletins.professeurs', (bool) ($saisie['professeurs'] ?? false));
            $d('bulletins.pied', $pied);
            $d('evaluations.annuelle.methode', (string) $saisie['annuelle']);
            $d('evaluations.admission.seuil', $admission);
            $d('evaluations.exclusion.seuil', $exclusion);
            $d('evaluations.redoublements_max_cycle', (int) $saisie['redoublements']);
            $d('bulletins.retenue_impayes', (bool) ($saisie['retenue'] ?? false));
        });
    }

    private function nombre(mixed $saisie, string $maximum, string $message): string
    {
        $valeur = str_replace(',', '.', trim((string) $saisie));
        if (! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $valeur) || bccomp($valeur, $maximum, 2) > 0) {
            throw new RegleMetierException($message);
        }

        return Nombre::decimal(bcadd($valeur, '0', 2)) === '' ? '0' : str_replace(',', '.', Nombre::decimal(bcadd($valeur, '0', 2)));
    }
}
