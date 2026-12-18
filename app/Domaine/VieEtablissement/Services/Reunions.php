<?php

namespace App\Domaine\VieEtablissement\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\VieEtablissement\Enums\StatutReunion;
use App\Domaine\VieEtablissement\Enums\TypeReunion;
use App\Domaine\VieEtablissement\Modeles\MembreCoges;
use App\Domaine\VieEtablissement\Modeles\ParticipantReunion;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Réunions de l'établissement (ETB-02) : programmation, convocation par e-mail et notification,
 * présences, procès-verbal en PDF. CA-ETB-02 : les parents sont convoqués par leur contact
 * prioritaire ; ceux qui n'ont pas d'adresse reçoivent un courrier papier (« Courriers aux
 * familles », D21). RG-ETB-03 : un PV validé est figé ; une correction crée une nouvelle version.
 */
final class Reunions
{
    public const MODELE = 'convocation_reunion';

    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly MessagesFamilles $familles,
        private readonly Messagerie $messagerie,
        private readonly ModelesMessages $modeles,
        private readonly Pdf $pdf,
        private readonly JournalAudit $journal,
    ) {}

    /** @param  array<string, mixed>  $donnees  type, titre, debut_le (Y-m-d\TH:i), lieu, ordre_du_jour, classes, personnels */
    public function programmer(array $donnees, User $auteur): Reunion
    {
        $this->exigerDroit($auteur, 'reunions.gerer');
        [$valeurs, $classes, $personnels] = $this->valeurs($donnees);

        return DB::transaction(function () use ($valeurs, $classes, $personnels, $auteur) {
            $reunion = Reunion::query()->create($valeurs + [
                'entite_id' => $this->entiteCourante->pourSaisie(),
                'statut' => StatutReunion::Prevue,
                'creee_par' => $auteur->id,
            ]);
            $reunion->classes()->sync($classes);
            $reunion->personnels()->sync($personnels);

            return $reunion;
        });
    }

    /** @param  array<string, mixed>  $donnees */
    public function modifier(Reunion $reunion, array $donnees, User $auteur): Reunion
    {
        $this->exigerDroit($auteur, 'reunions.gerer');
        if ($reunion->statut !== StatutReunion::Prevue) {
            throw new RegleMetierException('Cette réunion est '.mb_strtolower($reunion->statut->libelle()).' : sa programmation ne change plus.');
        }
        [$valeurs, $classes, $personnels] = $this->valeurs($donnees);
        DB::transaction(function () use ($reunion, $valeurs, $classes, $personnels) {
            $reunion->update($valeurs);
            $avant = $this->public($reunion);
            $reunion->classes()->sync($classes);
            $reunion->personnels()->sync($personnels);
            $apres = $this->public($reunion);
            if ($avant !== $apres) {
                $this->journal->noter($reunion, 'public_modifie', null, ['avant' => $avant, 'apres' => $apres]);
            }
        });

        return $reunion->refresh();
    }

    public function annuler(Reunion $reunion, string $motif, User $auteur): void
    {
        $this->exigerDroit($auteur, 'reunions.gerer');
        if ($reunion->statut !== StatutReunion::Prevue) {
            throw new RegleMetierException('Seule une réunion prévue peut être annulée.');
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif de l’annulation.');
        }
        $reunion->update(['statut' => StatutReunion::Annulee, 'motif_annulation' => mb_substr(trim($motif), 0, 255)]);
    }

    /**
     * Convoque les parents des classes choisies (contact prioritaire de chaque élève), le personnel
     * choisi et, pour l'assemblée générale, les membres du COGES en mandat. Une seconde convocation
     * (date ou lieu changés) prévient de nouveau tout le monde.
     *
     * @return array{emails: int, papier: int, notifies: int}
     */
    public function convoquer(Reunion $reunion, User $auteur): array
    {
        $this->exigerDroit($auteur, 'reunions.gerer');
        if ($reunion->statut !== StatutReunion::Prevue) {
            throw new RegleMetierException('Seule une réunion prévue peut être convoquée.');
        }
        if ($reunion->debut_le->isPast()) {
            throw new RegleMetierException('La date de la réunion est passée : changez-la avant de convoquer.');
        }

        return DB::transaction(function () use ($reunion) {
            $entiteId = $reunion->entite_id;
            $entite = Entite::query()->findOrFail($entiteId);
            $variables = [
                'titre' => $reunion->titre,
                'date' => $reunion->debut_le->translatedFormat('l j F Y'),
                'heure' => $reunion->debut_le->format('H\hi'),
                'lieu' => $reunion->lieu ?: 'l’établissement',
                'ordre_du_jour' => $reunion->ordre_du_jour ?: '—',
                'etablissement' => $entite->sigle ?: $entite->nom,
            ];
            $bilan = ['emails' => 0, 'papier' => 0, 'notifies' => 0];
            $maintenant = now();

            // Parents : le contact prioritaire de chaque élève, une seule fois par responsable (fratries).
            if ($reunion->type->convoqueParents()) {
                $vus = [];
                foreach ($this->inscriptionsCiblees($reunion) as $inscription) {
                    $responsabilites = $inscription->eleve->responsabilites;
                    $prioritaire = $responsabilites->sortByDesc('contact_prioritaire')->first();
                    if ($prioritaire === null || isset($vus[$prioritaire->tuteur_id])) {
                        continue;
                    }
                    $vus[$prioritaire->tuteur_id] = true;
                    $tuteur = $prioritaire->tuteur;
                    $adresse = $this->familles->adresse($tuteur, $this->familles->canal($entiteId));
                    // S2-11 : deux fiches au même numéro ou à la même adresse : une seule convocation.
                    if ($adresse !== null && isset($vus['adresse:'.$adresse])) {
                        continue;
                    }
                    if ($adresse !== null) {
                        $vus['adresse:'.$adresse] = true;
                    }
                    $message = null;
                    if ($adresse !== null) {
                        $message = $this->familles->envoyer($adresse, self::MODELE, $variables, $reunion, $entiteId);
                        $bilan['emails']++;
                    } else {
                        $this->familles->courrier(collect([$prioritaire]), $inscription->eleve->nomComplet(), self::MODELE, $variables, $reunion, $entiteId);
                        $bilan['papier']++;
                    }
                    $this->participant($reunion, ['tuteur_id' => $tuteur->id], trim($tuteur->nom.' '.$tuteur->prenoms).' (parent de '.$inscription->eleve->nomComplet().', '.$inscription->classe->nom.')', $message?->id, null, $maintenant);
                }
            }

            // Personnel : e-mail s'il a une adresse, notification dans l'application s'il a un compte.
            if ($reunion->type->convoquePersonnel()) {
                foreach ($this->personnelCible($reunion) as $personnel) {
                    $message = null;
                    if (filter_var((string) $personnel->email, FILTER_VALIDATE_EMAIL)) {
                        $message = $this->messagerie->email((string) $personnel->email, $this->familles->sujet(self::MODELE, $variables), $this->modeles->rendre(self::MODELE, $variables, $entiteId), $reunion, $entiteId);
                        $bilan['emails']++;
                    }
                    $compte = $personnel->compte;
                    if ($compte !== null && $compte->actif) {
                        $compte->notify(new NotificationInterne('Convocation : '.$reunion->titre, $variables['date'].' à '.$variables['heure'].', '.$variables['lieu'].'.', 'reunions'));
                        $bilan['notifies']++;
                    }
                    if ($message === null && ($compte === null || ! $compte->actif)) {
                        $bilan['papier']++;
                    }
                    $this->participant($reunion, ['personnel_id' => $personnel->id], $personnel->nomComplet(), $message?->id, $compte?->actif ? $compte->id : null, $maintenant);
                }
            }

            // Assemblée générale du COGES : les membres en mandat.
            if ($reunion->type === TypeReunion::AgCoges) {
                foreach (MembreCoges::query()->enMandat(CarbonImmutable::parse($reunion->debut_le->toDateString()))->get() as $membre) {
                    $message = null;
                    if (filter_var((string) $membre->email, FILTER_VALIDATE_EMAIL)) {
                        $message = $this->messagerie->email((string) $membre->email, $this->familles->sujet(self::MODELE, $variables), $this->modeles->rendre(self::MODELE, $variables, $entiteId), $reunion, $entiteId);
                        $bilan['emails']++;
                    } else {
                        $bilan['papier']++;
                    }
                    $this->participant($reunion, ['membre_coges_id' => $membre->id], $membre->nomComplet().' ('.$membre->fonction->libelle().' du COGES)', $message?->id, null, $maintenant);
                }
            }

            $reunion->update(['convoquee_le' => $maintenant]);

            return $bilan;
        });
    }

    /** @param  array<int|string, mixed>  $presences  [participant_id => bool] */
    public function noterPresences(Reunion $reunion, array $presences, User $auteur): void
    {
        $this->exigerDroit($auteur, 'reunions.gerer');
        if ($reunion->statut === StatutReunion::Annulee) {
            throw new RegleMetierException('Cette réunion est annulée.');
        }
        if ($reunion->debut_le->isFuture()) {
            throw new RegleMetierException('Les présences se notent le jour de la réunion.');
        }
        if ($reunion->pv_valide_le !== null) {
            throw new RegleMetierException('Le procès-verbal est validé : la réunion est figée.');
        }
        DB::transaction(function () use ($reunion, $presences) {
            foreach (ParticipantReunion::query()->where('reunion_id', $reunion->id)->get() as $participant) {
                $participant->update(['present' => (bool) ($presences[$participant->id] ?? false)]);
            }
            $reunion->update(['statut' => StatutReunion::Tenue]);
        });
    }

    /** Ajoute une personne présente non convoquée (invité, parent venu sans convocation). */
    public function ajouterPresent(Reunion $reunion, string $nom, User $auteur): ParticipantReunion
    {
        $this->exigerDroit($auteur, 'reunions.gerer');
        if ($reunion->pv_valide_le !== null || $reunion->statut === StatutReunion::Annulee) {
            throw new RegleMetierException('Cette réunion ne se modifie plus.');
        }
        $nom = trim($nom);
        if ($nom === '') {
            throw new RegleMetierException('Indiquez le nom de la personne présente.');
        }

        return ParticipantReunion::query()->create(['reunion_id' => $reunion->id, 'nom' => mb_substr($nom, 0, 200), 'present' => true]);
    }

    public function redigerPv(Reunion $reunion, string $contenu, User $auteur): void
    {
        $this->exigerDroit($auteur, 'reunions.gerer');
        if ($reunion->statut === StatutReunion::Annulee) {
            throw new RegleMetierException('Cette réunion est annulée : pas de procès-verbal.');
        }
        if ($reunion->debut_le->isFuture()) {
            throw new RegleMetierException('Le procès-verbal se rédige après la réunion.');
        }
        if ($reunion->pv_valide_le !== null) {
            throw new RegleMetierException('Le procès-verbal est validé et figé : demandez une correction, qui crée une nouvelle version.');
        }
        $reunion->update(['pv_contenu' => trim($contenu), 'statut' => StatutReunion::Tenue]);
    }

    /** Validation par le directeur : le PV est figé en PDF (RG-ETB-03). */
    public function validerPv(Reunion $reunion, User $auteur): void
    {
        $this->exigerDroit($auteur, 'reunions.valider', 'Seul le directeur valide le procès-verbal.');
        if ($reunion->pv_valide_le !== null) {
            throw new RegleMetierException('Ce procès-verbal est déjà validé.');
        }
        if (trim((string) $reunion->pv_contenu) === '') {
            throw new RegleMetierException('Le procès-verbal est vide : il doit d’abord être rédigé.');
        }
        DB::transaction(function () use ($reunion, $auteur) {
            $maintenant = CarbonImmutable::now();
            $chemin = $this->cheminPv($reunion, $reunion->pv_version);
            Storage::disk('local')->put($chemin, $this->genererPv($reunion, ['par' => $auteur, 'le' => $maintenant]));
            $reunion->update(['pv_valide_le' => $maintenant, 'pv_valide_par' => $auteur->id, 'pv_chemin' => $chemin]);
        });
    }

    /** RG-ETB-03 : la correction d'un PV validé crée la version suivante ; la précédente reste. */
    public function corrigerPv(Reunion $reunion, string $motif, User $auteur): void
    {
        $this->exigerDroit($auteur, 'reunions.gerer');
        if ($reunion->pv_valide_le === null) {
            throw new RegleMetierException('Ce procès-verbal n’est pas encore validé : modifiez-le directement.');
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif de la correction.');
        }
        $reunion->update([
            'pv_version' => $reunion->pv_version + 1, 'pv_valide_le' => null, 'pv_valide_par' => null, 'pv_chemin' => null,
            'pv_motif_correction' => mb_substr(trim($motif), 0, 255),
        ]);
    }

    /** PDF du PV : une version validée (figée), ou le projet en cours. */
    public function pdfPv(Reunion $reunion, ?int $version = null): string
    {
        if ($version !== null && ($version < $reunion->pv_version || $reunion->pv_valide_le !== null)) {
            $contenu = Storage::disk('local')->get($this->cheminPv($reunion, $version));
            if ($contenu === null) {
                throw new RegleMetierException('Cette version du procès-verbal est introuvable : restaurez-la depuis une sauvegarde.');
            }

            return $contenu;
        }

        return $this->genererPv($reunion, null);
    }

    /** @return list<int> versions validées dont le PDF est conservé */
    public function versionsValidees(Reunion $reunion): array
    {
        $derniere = $reunion->pv_valide_le !== null ? $reunion->pv_version : $reunion->pv_version - 1;

        return $derniere < 1 ? [] : range(1, $derniere);
    }

    // --- Interne ----------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $donnees
     * @return array{0: array<string, mixed>, 1: list<int>, 2: list<int>} colonnes de la réunion, classes et personnel convoqués
     */
    private function valeurs(array $donnees): array
    {
        $type = TypeReunion::tryFrom((string) ($donnees['type'] ?? '')) ?? throw new RegleMetierException('Choisissez le type de réunion.');
        $titre = trim((string) ($donnees['titre'] ?? '')) ?: $type->libelle();
        $saisie = trim((string) ($donnees['debut_le'] ?? ''));
        $debut = $saisie === '' ? false : CarbonImmutable::createFromFormat('Y-m-d\TH:i', $saisie);
        if ($debut === false) {
            throw new RegleMetierException('Indiquez la date et l’heure de la réunion.');
        }
        $classes = $type->convoqueParents() ? $this->classesDeLEtablissement($donnees['classes'] ?? []) : [];
        $personnels = $type->convoquePersonnel() ? $this->personnelDeLEtablissement($donnees['personnels'] ?? []) : [];
        if ($type === TypeReunion::Parents && $classes === []) {
            throw new RegleMetierException('Choisissez au moins une classe dont les parents sont convoqués.');
        }

        return [[
            'type' => $type, 'titre' => mb_substr($titre, 0, 150), 'debut_le' => $debut,
            'lieu' => mb_substr(trim((string) ($donnees['lieu'] ?? '')), 0, 120) ?: null,
            'ordre_du_jour' => trim((string) ($donnees['ordre_du_jour'] ?? '')) ?: null,
        ], $classes, $personnels];
    }

    /** @return list<int> */
    private function classesDeLEtablissement(mixed $saisie): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) $saisie))));
        $connues = Classe::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($connues) !== count($ids)) {
            throw new RegleMetierException('Une des classes choisies n’existe pas dans cet établissement : rechargez la page.');
        }

        return $ids;
    }

    /** @return list<int> */
    private function personnelDeLEtablissement(mixed $saisie): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) $saisie))));
        $connus = Personnel::query()->deLEntiteCourante()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($connus) !== count($ids)) {
            throw new RegleMetierException('Une des personnes choisies ne fait pas partie du personnel de cet établissement : rechargez la page.');
        }

        return $ids;
    }

    /** @return array{classes: list<int>, personnels: list<int>} */
    private function public(Reunion $reunion): array
    {
        return [
            'classes' => $reunion->classes()->allRelatedIds()->map(fn ($id) => (int) $id)->sort()->values()->all(),
            'personnels' => $reunion->personnels()->allRelatedIds()->map(fn ($id) => (int) $id)->sort()->values()->all(),
        ];
    }

    /** @return Collection<int, Inscription> */
    private function inscriptionsCiblees(Reunion $reunion): Collection
    {
        $classes = $reunion->classes()->allRelatedIds()->all();
        if ($classes === []) {
            return collect();
        }

        return Inscription::query()->actives()->with(['eleve.responsabilites.tuteur', 'classe'])->whereIn('classe_id', $classes)->get()
            ->sortBy(fn (Inscription $i) => [$i->classe->nom, mb_strtoupper($i->eleve->nom.' '.$i->eleve->prenoms)])->values()->toBase();
    }

    /** @return Collection<int, Personnel> */
    private function personnelCible(Reunion $reunion): Collection
    {
        $choisis = $reunion->personnels()->allRelatedIds()->all();
        // Réunion du personnel ou conseil d'enseignement sans choix : tout le personnel actif.
        if ($choisis === [] && $reunion->type === TypeReunion::Autre) {
            return collect();
        }

        return Personnel::query()->deLEntiteCourante()->with('compte')->where('actif', true)
            ->when($choisis !== [], fn ($q) => $q->whereIn('id', $choisis))
            ->orderBy('nom')->orderBy('prenoms')->get()->toBase();
    }

    /** @param  array<string, int>  $cle */
    private function participant(Reunion $reunion, array $cle, string $nom, ?int $messageId, ?int $userId, mixed $le): void
    {
        $participant = ParticipantReunion::query()->firstOrNew(['reunion_id' => $reunion->id] + $cle);
        $participant->fill(['nom' => mb_substr($nom, 0, 200), 'convoque_le' => $le, 'message_sortant_id' => $messageId, 'user_id' => $userId])->save();
    }

    private function cheminPv(Reunion $reunion, int $version): string
    {
        return 'reunions/'.$reunion->entite_id.'/'.$reunion->id.'/pv-v'.$version.'.pdf';
    }

    /** @param  array{par: User, le: CarbonImmutable}|null  $visa */
    private function genererPv(Reunion $reunion, ?array $visa): string
    {
        $annee = AnneeScolaire::query()->where('date_debut', '<=', $reunion->debut_le->toDateString())->where('date_fin', '>=', $reunion->debut_le->toDateString())->first()
            ?? AnneeScolaire::active() ?? AnneeScolaire::query()->latest('date_debut')->firstOrFail();

        return $this->pdf->depuisVue('pdf.reunions.proces-verbal', [
            'entite' => Entite::query()->findOrFail($reunion->entite_id),
            'annee' => $annee,
            'reunion' => $reunion,
            'participants' => ParticipantReunion::query()->where('reunion_id', $reunion->id)->orderBy('nom')->get(),
            'visa' => $visa,
        ]);
    }

    private function exigerDroit(User $auteur, string $permission, string $message = 'Votre rôle ne permet pas d’organiser les réunions.'): void
    {
        if (! $auteur->can($permission)) {
            throw new RegleMetierException($message);
        }
    }
}
