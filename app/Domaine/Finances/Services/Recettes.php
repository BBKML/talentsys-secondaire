<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\CategorieRecette;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Enums\TypeMouvementCaisse;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\MouvementCaisse;
use App\Domaine\Finances\Modeles\Recette;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Recettes hors frais des élèves (30/12/2026, écoles privées) : versements de l'État, locations, dons… En
 * espèces, la recette entre dans la caisse ouverte de celui qui la reçoit. Une erreur s'annule avec un
 * motif, par la direction seulement (celui qui encaisse n'efface pas ce qu'il a reçu).
 */
final class Recettes
{
    public function __construct(private readonly EntiteCourante $entite) {}

    /** @param  array<string, mixed>  $donnees  categorie, annee_scolaire_id, libelle, payeur, montant, mode, reference, date */
    public function enregistrer(array $donnees, User $auteur): Recette
    {
        if (! $auteur->can('recettes.creer')) {
            throw new RegleMetierException('Votre rôle ne permet pas d’enregistrer une recette.');
        }
        $categorie = CategorieRecette::tryFrom((string) ($donnees['categorie'] ?? '')) ?? throw new RegleMetierException('Choisissez le type de recette.');
        $mode = ModeReglement::tryFrom((string) ($donnees['mode'] ?? '')) ?? throw new RegleMetierException('Indiquez si l’argent entre en caisse ou à la banque.');
        $montant = Montant::lire($donnees['montant'] ?? null);
        if ($montant === null || $montant < 1) {
            throw new RegleMetierException('Saisissez un montant entier supérieur à zéro, sans décimales.');
        }
        $annee = $categorie === CategorieRecette::Etat
            ? (AnneeScolaire::query()->find((int) ($donnees['annee_scolaire_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez l’année scolaire que ce versement paie.')) : null;
        $libelle = trim((string) ($donnees['libelle'] ?? ''));
        $payeur = trim((string) ($donnees['payeur'] ?? ''));
        if ($annee !== null) {
            $libelle = $libelle ?: 'Élèves affectés, année '.$annee->libelle;
            $payeur = $payeur ?: 'État';
        }
        if ($libelle === '' || $payeur === '') {
            throw new RegleMetierException('Indiquez le motif de la recette et qui a payé.');
        }
        if (mb_strlen($libelle) > 150 || mb_strlen($payeur) > 150) {
            throw new RegleMetierException('Le motif et le nom de celui qui paie tiennent en 150 caractères chacun.');
        }
        // Une entrée en caisse se note le jour même ; un versement en banque peut être plus ancien.
        $date = $mode === ModeReglement::Caisse ? CarbonImmutable::today() : $this->date($donnees['date'] ?? null);

        return DB::transaction(function () use ($categorie, $annee, $libelle, $payeur, $montant, $mode, $date, $donnees, $auteur) {
            $entiteId = $this->entite->pourSaisie();
            $session = $mode === ModeReglement::Caisse
                ? ($this->sessionOuverte($entiteId, $auteur->id) ?? throw new RegleMetierException('Ouvrez votre caisse avant de recevoir cette recette en espèces.')) : null;
            $recette = Recette::query()->create([
                'entite_id' => $entiteId, 'categorie' => $categorie, 'annee_scolaire_id' => $annee?->id, 'libelle' => $libelle, 'payeur' => $payeur,
                'montant' => $montant, 'mode_reglement' => $mode, 'reference' => mb_substr(trim((string) ($donnees['reference'] ?? '')), 0, 80) ?: null,
                'date_recette' => $date->toDateString(), 'session_caisse_id' => $session?->id, 'saisie_par' => $auteur->id,
            ]);
            if ($session !== null) {
                $this->mouvement($session, $recette, $montant);
            }

            return $recette;
        });
    }

    /** En espèces, l'argent ressort de la caisse ouverte de celui qui l'avait reçu. */
    public function annuler(Recette $recette, string $motif, User $directeur): Recette
    {
        if (! $directeur->can('recettes.annuler')) {
            throw new RegleMetierException('Seule la direction annule une recette.');
        }
        $motif = trim($motif);
        if (mb_strlen($motif) < 5) {
            throw new RegleMetierException('Indiquez le motif de l’annulation.');
        }

        return DB::transaction(function () use ($recette, $motif, $directeur) {
            $recette = Recette::query()->lockForUpdate()->findOrFail($recette->id);
            if ($recette->annulee_le !== null) {
                throw new RegleMetierException('Cette recette est déjà annulée.');
            }
            if ($recette->saisie_par === $directeur->id) {
                throw new RegleMetierException('Vous avez enregistré cette recette : une autre personne de la direction doit l’annuler.');
            }
            if ($recette->mode_reglement === ModeReglement::Caisse) {
                $session = $this->sessionOuverte($recette->entite_id, $recette->saisie_par)
                    ?? throw new RegleMetierException('Cette recette était en espèces : '.$recette->auteur->nomComplet().' doit d’abord ouvrir sa caisse, d’où l’argent ressort.');
                $disponible = $session->fond_initial + (int) MouvementCaisse::query()->where('session_caisse_id', $session->id)
                    ->whereIn('mode_paiement_id', ModePaiement::query()->where('est_especes', true)->select('id'))->sum('montant');
                if ($recette->montant > $disponible) {
                    throw new RegleMetierException('La caisse contient '.Montant::formater(max(0, $disponible)).' : pas assez pour rendre cette recette.');
                }
                $this->mouvement($session, $recette, -$recette->montant);
            }
            $recette->update(['annulee_le' => now(), 'annulee_par' => $directeur->id, 'motif_annulation' => mb_substr($motif, 0, 255)]);

            return $recette;
        });
    }

    private function sessionOuverte(int $entiteId, int $caissierId): ?SessionCaisse
    {
        return SessionCaisse::query()->where('entite_id', $entiteId)->where('caissier_id', $caissierId)->whereNull('cloturee_le')->lockForUpdate()->first();
    }

    private function mouvement(SessionCaisse $session, Recette $recette, int $montant): void
    {
        MouvementCaisse::query()->create([
            'session_caisse_id' => $session->id, 'type' => TypeMouvementCaisse::Recette, 'montant' => $montant, 'recette_id' => $recette->id,
            'mode_paiement_id' => ModePaiement::query()->where('est_especes', true)->firstOrFail()->id, 'survenu_le' => now(),
        ]);
    }

    private function date(mixed $saisie): CarbonImmutable
    {
        $texte = trim((string) $saisie);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $texte) : null;
        if (! $date) {
            throw new RegleMetierException('Indiquez la date où l’argent a été reçu.');
        }
        if ($date->isFuture()) {
            throw new RegleMetierException('La date de la recette ne peut pas être dans le futur.');
        }

        return $date;
    }
}
