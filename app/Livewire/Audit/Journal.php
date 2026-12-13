<?php

namespace App\Livewire\Audit;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Concerns\Pagine;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title("Journal d'audit")]
class Journal extends Component
{
    use Pagine;

    public const ACTIONS = [
        'creation' => 'Création',
        'modification' => 'Modification',
        'suppression' => 'Suppression',
        'reouverture' => 'Réouverture',
        'reinitialisation_mdp' => 'Mot de passe réinitialisé',
        'changement_mdp' => 'Mot de passe changé',
        'attribution_roles' => 'Rôles attribués',
        'export' => 'Export',
        'annulation_appel' => 'Appel annulé',
        'annulation_justif' => 'Justification annulée',
        'public_modifie' => 'Public modifié',
    ];

    public const OBJETS = [
        'utilisateur' => 'Compte',
        'entite' => 'Entité',
        'annee_scolaire' => 'Année scolaire',
        'periode' => 'Période',
        'sauvegarde' => 'Sauvegarde',
        'export' => 'Export de données',
    ];

    #[Url(except: '')]
    public string $objet = '';

    #[Url(except: '')]
    public string $utilisateur = '';

    #[Url(except: '')]
    public string $du = '';

    #[Url(except: '')]
    public string $au = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(EntiteCourante $entiteCourante)
    {
        // Entrées de l'entité active et entrées de niveau groupe (comptes, années…), entité vide = 0.
        // Écrit sans « OR » : MySQL lit alors les dernières entrées par la clé primaire (7 ms au
        // lieu de 180 ms sur 90 000 entrées) au lieu de trier tout le journal de l'entité.
        $entites = [0, ...$entiteCourante->ids()];
        $entrees = DB::table('journal_audit')
            ->leftJoin('users', 'users.id', '=', 'journal_audit.user_id')
            ->whereRaw('COALESCE(journal_audit.entite_id, 0) IN ('.implode(', ', array_fill(0, count($entites), '?')).')', $entites)
            ->when($this->objet !== '', fn ($q) => $q->where('sujet_type', $this->objet))
            ->when($this->utilisateur !== '', fn ($q) => $q->where('journal_audit.user_id', (int) $this->utilisateur))
            ->when($this->du !== '', fn ($q) => $q->where('cree_le', '>=', $this->du.' 00:00:00'))
            ->when($this->au !== '', fn ($q) => $q->where('cree_le', '<=', $this->au.' 23:59:59.999'))
            ->orderByDesc('journal_audit.id')
            ->select('journal_audit.*', 'users.nom as auteur_nom', 'users.prenoms as auteur_prenoms')
            ->paginate(50);

        return view('livewire.audit.journal', [
            'entrees' => $entrees,
            'auteurs' => User::query()->whereIn('id', DB::table('journal_audit')->whereNotNull('user_id')->distinct()->pluck('user_id'))->orderBy('nom')->get(['id', 'nom', 'prenoms']),
            'actions' => self::ACTIONS,
            'objets' => self::OBJETS,
        ]);
    }
}
