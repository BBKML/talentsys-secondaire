<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\ParcoursAnterieur;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;

/**
 * Parcours scolaire d'un élève (ELV-14) : une ligne par année. Les années passées dans le groupe
 * sont lues sur les bulletins annuels validés, tels qu'ils ont été remis (CA-ELV-07) ; les années
 * d'avant l'arrivée viennent de la saisie (parcours_anterieurs). Imprimable pour un transfert.
 */
final class Parcours
{
    public const EXAMENS = ['BEPC', 'BAC'];

    public function __construct(private readonly EntiteCourante $entiteCourante) {}

    /**
     * Lignes du parcours, de la plus ancienne année à la plus récente.
     *
     * @return list<array{annee: string, etablissement: string, classe: string, serie: ?string, moyenne: ?string, rang: ?string, decision: ?string, examen: ?string, anterieur: ?ParcoursAnterieur}>
     */
    public function lignes(Eleve $eleve): array
    {
        $lignes = [];
        foreach (ParcoursAnterieur::query()->where('eleve_id', $eleve->id)->get() as $anterieure) {
            $lignes[] = [
                'annee' => $anterieure->annee_libelle,
                'etablissement' => $anterieure->etablissement,
                'classe' => $anterieure->classe_libelle,
                'serie' => $anterieure->serie_libelle,
                'moyenne' => $anterieure->moyenne_annuelle === null ? null : str_replace('.', ',', $anterieure->moyenne_annuelle),
                'rang' => $anterieure->rang === null ? null : (string) $anterieure->rang,
                'decision' => $anterieure->decision,
                'examen' => $anterieure->examen === null ? null : trim($anterieure->examen.' : '.$anterieure->resultat_examen, ' :'),
                'anterieur' => $anterieure,
            ];
        }

        // Toutes les années du groupe, quel que soit l'établissement où l'on consulte la fiche.
        $this->entiteCourante->sansCloisonnement(function () use ($eleve, &$lignes) {
            $inscriptions = Inscription::query()->with(['anneeScolaire', 'classe.serie', 'entite'])->where('eleve_id', $eleve->id)->get();
            $annuels = Bulletin::query()->whereIn('inscription_id', $inscriptions->modelKeys())->whereNull('periode_id')
                ->where('statut', StatutBulletin::Valide)->orderByDesc('version')->get()->unique('inscription_id')->keyBy('inscription_id');
            foreach ($inscriptions as $inscription) {
                $contenu = $annuels->get($inscription->id)?->donnees['contenu'] ?? null;
                $examen = $contenu['examen'] ?? null;
                $lignes[] = [
                    'annee' => $inscription->anneeScolaire->libelle,
                    'etablissement' => (string) $inscription->entite?->nom,
                    'classe' => $inscription->classe->nom,
                    'serie' => $inscription->classe->serie?->code,
                    'moyenne' => $contenu['moyenne'] ?? null,
                    'rang' => $contenu === null || ($contenu['non_classe'] ?? false) ? null : ($contenu['rang'] ?? null),
                    'decision' => $contenu['decision'] ?? null,
                    'examen' => $examen === null ? null : $examen['nom'].' : '.$examen['resultat'].($examen['mention'] ? ' ('.$examen['mention'].')' : ''),
                    'anterieur' => null,
                ];
            }
        });

        usort($lignes, fn (array $a, array $b) => strcmp($a['annee'], $b['annee']));

        return $lignes;
    }

    /**
     * Saisit ou corrige une année d'avant l'arrivée.
     *
     * @param  array<string, mixed>  $donnees  annee, etablissement, classe, serie, moyenne, rang, decision, examen, resultat_examen
     */
    public function enregistrer(Eleve $eleve, array $donnees, User $auteur, ?ParcoursAnterieur $ligne = null): ParcoursAnterieur
    {
        if (! $auteur->can('eleves.modifier')) {
            throw new RegleMetierException('Votre rôle ne permet pas de compléter le parcours d’un élève.');
        }
        if ($ligne !== null && $ligne->eleve_id !== $eleve->id) {
            throw new RegleMetierException('Cette ligne n’appartient pas au parcours de cet élève.');
        }
        $valeurs = $this->valider($donnees);
        $dejaDansLeGroupe = $this->entiteCourante->sansCloisonnement(fn () => Inscription::query()->where('eleve_id', $eleve->id)
            ->whereHas('anneeScolaire', fn ($q) => $q->where('libelle', $valeurs['annee_libelle']))->exists());
        if ($dejaDansLeGroupe) {
            throw new RegleMetierException("En {$valeurs['annee_libelle']}, l’élève était déjà inscrit chez nous : cette année vient de son bulletin annuel.");
        }
        $doublon = ParcoursAnterieur::query()->where('eleve_id', $eleve->id)->where('annee_libelle', $valeurs['annee_libelle'])
            ->when($ligne, fn ($q) => $q->whereKeyNot($ligne->id))->exists();
        if ($doublon) {
            throw new RegleMetierException("L’année {$valeurs['annee_libelle']} figure déjà dans le parcours : corrigez la ligne existante.");
        }

        if ($ligne !== null) {
            $ligne->update($valeurs);

            return $ligne;
        }

        return ParcoursAnterieur::query()->create($valeurs + ['eleve_id' => $eleve->id, 'saisi_par' => $auteur->id]);
    }

    /** Ligne saisie par erreur : retirée, la trace reste dans le journal d'audit. */
    public function retirer(ParcoursAnterieur $ligne, User $auteur): void
    {
        if (! $auteur->can('eleves.modifier')) {
            throw new RegleMetierException('Votre rôle ne permet pas de modifier le parcours d’un élève.');
        }
        $ligne->delete();
    }

    /**
     * Contrôle d'une saisie, aussi utilisé par l'écran d'inscription avant d'inscrire l'élève.
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    public function valider(array $donnees): array
    {
        $texte = fn (string $cle, int $max) => ($v = trim((string) ($donnees[$cle] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $annee = $texte('annee', 9);
        if ($annee === null || ! preg_match('/^(\d{4})-(\d{4})$/', $annee, $m) || (int) $m[2] !== (int) $m[1] + 1) {
            throw new RegleMetierException('Indiquez l’année scolaire sous la forme 2024-2025.');
        }
        $etablissement = $texte('etablissement', 150);
        $classe = $texte('classe', 30);
        if ($etablissement === null || $classe === null) {
            throw new RegleMetierException('Indiquez l’établissement et la classe de cette année.');
        }
        $moyenne = $texte('moyenne', 6);
        if ($moyenne !== null) {
            $moyenne = str_replace(',', '.', $moyenne);
            if (! preg_match('/^\d{1,2}(\.\d{1,2})?$/', $moyenne) || bccomp($moyenne, '20', 2) > 0) {
                throw new RegleMetierException('La moyenne annuelle est une note sur 20, par exemple 11,25.');
            }
        }
        $rang = $texte('rang', 4);
        if ($rang !== null && ! ctype_digit($rang)) {
            throw new RegleMetierException('Le rang est un nombre entier, par exemple 12.');
        }
        $examen = $texte('examen', 10);
        if ($examen !== null && ! in_array(mb_strtoupper($examen), self::EXAMENS, true)) {
            throw new RegleMetierException('L’examen est le BEPC ou le BAC.');
        }

        return [
            'annee_libelle' => $annee,
            'etablissement' => $etablissement,
            'classe_libelle' => $classe,
            'serie_libelle' => $texte('serie', 20),
            'moyenne_annuelle' => $moyenne,
            'rang' => $rang === null ? null : (int) $rang,
            'decision' => $texte('decision', 30),
            'examen' => $examen === null ? null : mb_strtoupper($examen),
            'resultat_examen' => $examen === null ? null : $texte('resultat_examen', 20),
        ];
    }
}
