<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Licence\VerificateurLicence;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Entités du groupe (SOC-03), appelées « campus » dans les écrans du groupe (Phase 2, module 4).
 * Leur nombre est limité par la licence (D7) : une entité désactivée reste comptée, sinon
 * désactiver puis créer contournerait la limite.
 */
final class Entites
{
    public function __construct(
        private readonly VerificateurLicence $licence,
        private readonly AnneesScolaires $annees,
        private readonly Comptes $comptes,
        private readonly JournalAudit $journal,
    ) {}

    /** @param  array<string, mixed>  $donnees */
    public function creer(array $donnees): Entite
    {
        $limite = $this->licence->limiteEntites();

        if (Entite::query()->count() >= $limite) {
            throw new RegleMetierException($limite === 1
                ? 'Sans licence de groupe, une seule entité peut être créée. Contactez l’éditeur pour étendre votre licence.'
                : "Votre licence couvre $limite entités. Contactez l’éditeur pour l’étendre.");
        }

        $donnees['code'] = mb_strtoupper(trim((string) $donnees['code']));

        if (Entite::query()->where('code', $donnees['code'])->exists()) {
            throw new RegleMetierException("Le code {$donnees['code']} est déjà utilisé par une autre entité.");
        }

        return DB::transaction(function () use ($donnees) {
            // Le premier campus du groupe en devient le siège.
            $siege = Entite::query()->whereNotNull('siege_unique')->exists() ? null : 1;
            $entite = Entite::query()->create($donnees + ['actif' => true, 'siege_unique' => $siege]);

            // La nouvelle entité reçoit les périodes des années ouvertes.
            AnneeScolaire::query()->where('etat', '!=', EtatAnnee::Cloturee)->get()
                ->each(fn (AnneeScolaire $annee) => $this->annees->creerPeriodes($annee, $entite->id, TypePeriode::Trimestre));

            $this->comptes->ouvrirAuxSuperAdministrateurs($entite);

            return $entite;
        });
    }

    /**
     * Logo ou cachet des documents officiels (SOC-03) : PNG ou JPEG, ramené à
     * 600 px au plus (transparence gardée), rangé hors du dossier public.
     */
    public function enregistrerImage(Entite $entite, string $quoi, string $contenu): void
    {
        if (! in_array($quoi, ['logo', 'cachet'], true)) {
            throw new RegleMetierException('Image inconnue.');
        }
        $infos = @getimagesizefromstring($contenu);
        if ($infos === false || ! in_array($infos[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || strlen($contenu) > 4 * 1024 * 1024) {
            throw new RegleMetierException('Le '.$quoi.' doit être une image PNG ou JPEG de 4 Mo au plus.');
        }

        $source = imagecreatefromstring($contenu) ?: throw new RegleMetierException('Cette image ne peut pas être lue.');
        $echelle = min(1, 600 / max(imagesx($source), imagesy($source)));
        [$largeur, $hauteur] = [max(1, (int) round(imagesx($source) * $echelle)), max(1, (int) round(imagesy($source) * $echelle))];
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $largeur, $hauteur, imagesx($source), imagesy($source));

        ob_start();
        imagepng($image);
        $chemin = 'entites/'.$entite->id.'/'.$quoi.'-'.Str::uuid().'.png';
        Storage::disk('local')->put($chemin, (string) ob_get_clean());

        $champ = $quoi.'_chemin';
        $ancien = $entite->{$champ};
        $entite->update([$champ => $chemin]);
        if ($ancien) {
            Storage::disk('local')->delete($ancien);
        }
    }

    /**
     * Icône de l'onglet du navigateur tirée du logo : carré transparent de 96 px (net jusqu'à
     * un écran trois fois plus dense) où le logo est centré sans être déformé, même s'il est
     * en longueur. Null sans logo lisible.
     */
    public function iconeOnglet(Entite $entite): ?string
    {
        $chemin = $entite->logo_chemin;
        if ($chemin === null || ! Storage::disk('local')->exists($chemin)) {
            return null;
        }
        $source = @imagecreatefromstring((string) Storage::disk('local')->get($chemin));
        if ($source === false) {
            return null;
        }

        $cote = 96;
        $echelle = $cote / max(imagesx($source), imagesy($source));
        [$largeur, $hauteur] = [max(1, (int) round(imagesx($source) * $echelle)), max(1, (int) round(imagesy($source) * $echelle))];
        $icone = imagecreatetruecolor($cote, $cote);
        imagealphablending($icone, false);
        imagesavealpha($icone, true);
        imagefill($icone, 0, 0, (int) imagecolorallocatealpha($icone, 0, 0, 0, 127));
        imagecopyresampled($icone, $source, intdiv($cote - $largeur, 2), intdiv($cote - $hauteur, 2), 0, 0, $largeur, $hauteur, imagesx($source), imagesy($source));

        ob_start();
        imagepng($icone);

        return (string) ob_get_clean();
    }

    public function retirerImage(Entite $entite, string $quoi): void
    {
        $champ = $quoi === 'cachet' ? 'cachet_chemin' : 'logo_chemin';
        $ancien = $entite->{$champ};
        $entite->update([$champ => null]);
        if ($ancien) {
            Storage::disk('local')->delete($ancien);
        }
    }

    /**
     * Informations du campus. Avec un auteur : il doit avoir le droit de modifier dans ce campus-là
     * (un administrateur du collège ne retouche pas la fiche du lycée).
     *
     * @param  array<string, mixed>  $donnees
     */
    public function modifier(Entite $entite, array $donnees, ?User $auteur = null): void
    {
        if ($auteur !== null && ! $this->peut($auteur, $entite, 'entites.modifier')) {
            throw new RegleMetierException('Vous ne pouvez modifier que les campus où vous avez ce droit.');
        }
        $donnees = array_intersect_key($donnees, array_flip([
            'nom', 'sigle', 'type', 'adresse', 'telephone', 'email', 'numero_autorisation', 'reglement_interieur', 'signataire_nom', 'signataire_titre',
        ]));
        $entite->update($donnees);
    }

    /** Le siège change : l'ancien redevient un campus ordinaire. */
    public function designerSiege(Entite $entite, User $auteur): void
    {
        $this->exigerAdministration($auteur, $entite);
        if (! $entite->actif) {
            throw new RegleMetierException('Un campus désactivé ne peut pas être le siège : réactivez-le d’abord.');
        }
        if ($entite->estSiege()) {
            return;
        }

        DB::transaction(function () use ($entite) {
            $ancien = Entite::query()->where('siege_unique', 1)->lockForUpdate()->first();
            $ancien?->update(['siege_unique' => null]);
            $entite->update(['siege_unique' => 1]);
            $this->journal->noter($entite, 'siege_designe', null, ['ancien' => $ancien?->code]);
        });
    }

    /**
     * Responsable du campus : un compte actif du personnel qui a un rôle dans ce campus.
     * Le titre ne donne aucun droit : les droits restent ceux de ses rôles.
     */
    public function nommerResponsable(Entite $entite, ?int $responsableId, User $auteur): void
    {
        if (! $this->peut($auteur, $entite, 'entites.modifier')) {
            throw new RegleMetierException('Vous ne pouvez nommer le responsable que d’un campus où vous avez le droit de le modifier.');
        }
        if ($responsableId !== null && ! $this->responsablesPossibles($entite)->contains('id', $responsableId)) {
            throw new RegleMetierException('Le responsable doit être un compte actif du personnel ayant un rôle dans ce campus. Donnez-lui d’abord un rôle ici, dans Utilisateurs.');
        }
        if ($entite->responsable_id === $responsableId) {
            return;
        }

        DB::transaction(function () use ($entite, $responsableId) {
            $entite->update(['responsable_id' => $responsableId]);
            $this->journal->noter($entite, 'responsable_nomme', null, ['responsable_id' => $responsableId]);
        });
    }

    /**
     * Désactiver un campus : plus personne n'y travaille (ses comptes n'y ont plus accès), mais
     * rien n'est effacé et il reste compté par la licence. Le siège et le dernier campus actif
     * ne se désactivent pas.
     */
    public function desactiver(Entite $entite, string $motif, User $auteur): void
    {
        $this->exigerAdministration($auteur, $entite);
        $motif = trim($motif);
        if (mb_strlen($motif) < 3) {
            throw new RegleMetierException('Indiquez le motif de la désactivation (3 caractères au moins).');
        }
        if (! $entite->actif) {
            throw new RegleMetierException('Ce campus est déjà désactivé.');
        }
        if ($entite->estSiege()) {
            throw new RegleMetierException('Le siège ne se désactive pas : désignez d’abord un autre campus comme siège.');
        }
        if (Entite::query()->actives()->whereKeyNot($entite->id)->doesntExist()) {
            throw new RegleMetierException('C’est le dernier campus actif du groupe : il ne peut pas être désactivé.');
        }

        DB::transaction(function () use ($entite, $motif, $auteur) {
            $entite->update(['actif' => false, 'desactivee_le' => now(), 'desactivee_par' => $auteur->id, 'motif_desactivation' => mb_substr($motif, 0, 255)]);
            $this->journal->noter($entite, 'campus_desactive', $motif);
        });
    }

    public function reactiver(Entite $entite, User $auteur): void
    {
        $this->exigerAdministration($auteur, $entite);
        if ($entite->actif) {
            return;
        }

        DB::transaction(function () use ($entite) {
            $entite->update(['actif' => true, 'desactivee_le' => null, 'desactivee_par' => null, 'motif_desactivation' => null]);
            $this->journal->noter($entite, 'campus_reactive', null);
        });
    }

    /**
     * Campus que le compte voit dans les paramètres : tous pour celui qui administre le groupe,
     * sinon ceux auxquels il est rattaché.
     *
     * @return Collection<int, Entite>
     */
    public function visiblesPar(User $utilisateur): Collection
    {
        return Entite::query()
            ->with('responsable:id,nom,prenoms')
            ->when(! $this->comptes->estSuperAdministrateur($utilisateur), fn ($q) => $q->whereIn('id', $utilisateur->attributions()->keys()))
            ->orderByDesc('siege_unique')->orderBy('nom')
            ->get()->toBase();
    }

    /** @return Collection<int, User> */
    public function responsablesPossibles(Entite $entite): Collection
    {
        $exclus = [Comptes::SUPER_ADMINISTRATEUR, 'parent', 'eleve'];

        return User::query()
            ->where('actif', true)
            ->whereIn('id', DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', (new User)->getMorphClass())
                ->where('model_has_roles.'.config('permission.column_names.team_foreign_key'), $entite->id)
                ->whereNotIn('roles.name', $exclus)
                ->select('model_has_roles.model_id'))
            ->orderBy('nom')->orderBy('prenoms')
            ->get(['id', 'nom', 'prenoms'])->toBase();
    }

    /**
     * Effectifs de chaque campus : élèves inscrits pour l'année active, personnel en poste,
     * comptes actifs qui y ont accès.
     *
     * @param  list<int>  $ids
     * @return array<int, array{eleves: int, personnel: int, comptes: int, seulement_ici: int}>
     */
    public function effectifs(array $ids): array
    {
        $annee = AnneeScolaire::active();
        $eleves = $annee === null ? collect() : DB::table('inscriptions')
            ->where('annee_scolaire_id', $annee->id)->where('etat', EtatInscription::Active->value)->whereIn('entite_id', $ids)
            ->groupBy('entite_id')->pluck(DB::raw('count(*)'), 'entite_id');
        $personnel = DB::table('entite_personnel')->join('personnels', 'personnels.id', '=', 'entite_personnel.personnel_id')
            ->where('personnels.actif', true)->whereIn('entite_personnel.entite_id', $ids)
            ->groupBy('entite_personnel.entite_id')->pluck(DB::raw('count(*)'), 'entite_personnel.entite_id');
        $comptes = DB::table('entite_user')->join('users', 'users.id', '=', 'entite_user.user_id')
            ->where('users.actif', true)->whereIn('entite_user.entite_id', $ids)
            ->groupBy('entite_user.entite_id')->pluck(DB::raw('count(*)'), 'entite_user.entite_id');
        // Comptes qui ne travaillent que là : la désactivation leur fermerait l'application.
        $seuls = DB::table('entite_user as eu')->join('users', 'users.id', '=', 'eu.user_id')
            ->where('users.actif', true)->whereIn('eu.entite_id', $ids)
            ->whereNotExists(fn ($q) => $q->from('entite_user as autre')->join('entites', 'entites.id', '=', 'autre.entite_id')
                ->whereColumn('autre.user_id', 'eu.user_id')->whereColumn('autre.entite_id', '!=', 'eu.entite_id')->where('entites.actif', true))
            ->groupBy('eu.entite_id')->pluck(DB::raw('count(*)'), 'eu.entite_id');

        return collect($ids)->mapWithKeys(fn (int $id) => [$id => [
            'eleves' => (int) ($eleves[$id] ?? 0),
            'personnel' => (int) ($personnel[$id] ?? 0),
            'comptes' => (int) ($comptes[$id] ?? 0),
            'seulement_ici' => (int) ($seuls[$id] ?? 0),
        ]])->all();
    }

    public function peut(User $auteur, Entite $entite, string $permission): bool
    {
        return in_array($permission, $this->comptes->permissionsDans($auteur, $entite->id), true);
    }

    private function exigerAdministration(User $auteur, Entite $entite): void
    {
        if (! $this->peut($auteur, $entite, 'entites.administrer')) {
            throw new RegleMetierException('Seul un super administrateur désactive un campus ou désigne le siège.');
        }
    }
}
