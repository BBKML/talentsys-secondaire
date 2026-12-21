<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\VieScolaire\Modeles\MotParent;
use Illuminate\Support\Facades\DB;

/**
 * Carnet de correspondance : e-mail, publication au portail et accusé de lecture (VIE-12).
 * Une famille sans adresse e-mail lit le mot sur le portail ; l'auteur peut l'imprimer (D21, RG-VIE-07).
 */
final class MotsParents
{
    public function __construct(
        private readonly Messagerie $messagerie,
        private readonly ModelesMessages $modeles,
        private readonly MessagesFamilles $familles,
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
        private readonly Pdf $pdf,
    ) {}

    public function ecrire(Inscription $inscription, string $objet, string $contenu, User $auteur): MotParent
    {
        if (! $auteur->can('mots-parents.creer')) {
            throw new RegleMetierException('Votre rôle ne permet pas d’écrire aux responsables.');
        }

        $inscription = Inscription::query()->actives()->whereKey($inscription->id)->first()
            ?? throw new RegleMetierException('Cette inscription n’est pas active dans l’entité courante.');
        if (! $this->peutAcceder($inscription, $auteur)) {
            throw new RegleMetierException('Vous ne pouvez écrire qu’aux responsables des classes qui vous sont affectées.');
        }
        $objet = trim($objet);
        $contenu = trim($contenu);
        if ($objet === '' || mb_strlen($objet) > 150) {
            throw new RegleMetierException('Indiquez un objet (150 caractères au maximum).');
        }
        if ($contenu === '' || mb_strlen($contenu) > 5000) {
            throw new RegleMetierException('Saisissez le message (5 000 caractères au maximum).');
        }

        $inscription->loadMissing('eleve.responsabilites.tuteur');
        $destinataire = $inscription->eleve->responsabilites->where('recoit_emails', true)
            ->sortByDesc('contact_prioritaire')
            ->map(fn (Responsabilite $r) => $this->familles->adresse($r->tuteur, MessagesFamilles::EMAIL))
            ->first(fn ($adresse) => $adresse !== null);
        // D21 : sans adresse e-mail, le mot est publié sur le portail seulement ; l'auteur l'imprime
        // pour le carnet (message_sortant_id reste vide).

        return DB::transaction(function () use ($inscription, $objet, $contenu, $auteur, $destinataire) {
            $mot = MotParent::query()->create([
                'entite_id' => $inscription->entite_id,
                'inscription_id' => $inscription->id,
                'objet' => $objet,
                'contenu' => $contenu,
                'auteur_id' => $auteur->id,
                'cree_le' => now(),
            ]);
            $etablissement = (string) Entite::query()->whereKey($inscription->entite_id)->value('nom');
            $variables = [
                'nom' => $inscription->eleve->nomComplet(),
                'objet' => $objet,
                'contenu' => $contenu,
                'etablissement' => $etablissement,
            ];
            if ($destinataire !== null) {
                $message = $this->messagerie->email(
                    $destinataire,
                    $this->familles->sujet('mot_parent', $variables),
                    $this->modeles->rendre('mot_parent', $variables, $inscription->entite_id),
                    $mot,
                    $inscription->entite_id,
                );
                $mot->update(['message_sortant_id' => $message->id]);
            }
            $this->journal->noter($mot, 'mot_parent');

            return $mot->refresh();
        });
    }

    public function accuserLecture(int $motId, User $parent): MotParent
    {
        if ($parent->tuteur_id === null) {
            abort(404);
        }

        return $this->entiteCourante->sansCloisonnement(function () use ($motId, $parent) {
            $mot = MotParent::query()->with('inscription')->findOrFail($motId);
            $autorise = Responsabilite::query()->where('eleve_id', $mot->inscription->eleve_id)
                ->whereIn('tuteur_id', app(Responsables::class)->tuteursDuCompte($parent))->where('acces_portail', true)->exists();
            abort_unless($autorise, 404);

            if ($parent->exists && $mot->lu_le === null) {
                $mot->update(['lu_le' => now(), 'lu_par' => $parent->id]);
                $this->journal->noter($mot, 'lecture_mot');
            }

            return $mot->refresh();
        });
    }

    public function signalerNonLus(): int
    {
        return $this->entiteCourante->sansCloisonnement(function () {
            $mots = MotParent::query()->with(['auteur', 'inscription.eleve'])
                ->whereNull('lu_le')->whereNull('signale_non_lu_le')
                ->where('cree_le', '<=', now()->subDays(3))->orderBy('cree_le')->get();

            foreach ($mots as $mot) {
                $mot->update(['signale_non_lu_le' => now()]);
                if ($mot->auteur->actif) {
                    $mot->auteur->notify(new NotificationInterne(
                        'Mot aux parents non lu',
                        'Votre mot pour '.$mot->inscription->eleve->nomComplet().' n’a pas été lu depuis trois jours. Vous pouvez l’imprimer dans son carnet.',
                        'eleves',
                        'attention',
                    ));
                }
            }

            return $mots->count();
        });
    }

    public function pdf(MotParent $mot, User $auteur): string
    {
        $mot->loadMissing(['inscription.eleve', 'inscription.classe', 'inscription.anneeScolaire', 'auteur']);
        if (! $this->peutAcceder($mot->inscription, $auteur)) {
            throw new RegleMetierException('Vous ne pouvez imprimer que les mots des classes auxquelles vous avez accès.');
        }

        return $this->pdf->depuisVue('pdf.vie-scolaire.mot-parent', ['mot' => $mot, 'entite' => Entite::query()->findOrFail($mot->entite_id)], numeroterPages: false);
    }

    public function peutAcceder(Inscription $inscription, User $auteur): bool
    {
        if (! $auteur->can('mots-parents.creer')) {
            return false;
        }
        if (! $auteur->hasAnyRole(['enseignant', 'professeur_principal'])) {
            return true;
        }

        $aujourdhui = now()->toDateString();

        if ($auteur->personnel_id === null) {
            return false;
        }

        return Affectation::query()
            ->where('personnel_id', $auteur->personnel_id)
            ->where('classe_id', $inscription->classe_id)
            ->where('date_debut', '<=', $aujourdhui)
            ->where(fn ($requete) => $requete->whereNull('date_fin')->orWhere('date_fin', '>=', $aujourdhui))
            ->exists()
            || ($auteur->hasRole('professeur_principal') && Classe::query()
                ->whereKey($inscription->classe_id)
                ->where('professeur_principal_id', $auteur->personnel_id)
                ->exists());
    }
}
