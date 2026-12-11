<?php

namespace App\Livewire;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Cahier des charges §8, documentation : aide dans l'application. Le lien « Aide » de la barre du
 * haut ouvre le guide court du rôle de la personne (docs/guides/roles), lu tel qu'il est livré ; un
 * établissement qui adapte ses guides les voit donc ici aussitôt.
 */
#[Title('Aide')]
class Aide extends Component
{
    /** Rôle => guide ; les rôles sans guide propre ont « autres-roles ». */
    public const GUIDES = [
        'super_administrateur' => 'administrateur', 'administrateur' => 'administrateur', 'directeur' => 'directeur',
        'censeur' => 'censeur', 'secretaire' => 'secretaire', 'comptable' => 'comptable', 'caissier' => 'comptable',
        'surveillant' => 'surveillant', 'enseignant' => 'enseignant', 'professeur_principal' => 'enseignant',
    ];

    public const TITRES = [
        'administrateur' => 'Administrateur', 'directeur' => 'Directeur', 'censeur' => 'Censeur', 'secretaire' => 'Secrétariat',
        'comptable' => 'Comptable et caissier', 'surveillant' => 'Vie scolaire', 'enseignant' => 'Enseignant', 'autres-roles' => 'Infirmerie, magasin, bibliothèque, COGES, familles',
    ];

    /** Rôle => guide illustré en PDF (GuideController::FICHIERS) ; sans correspondance, le guide complet. */
    public const PDF = [
        'super_administrateur' => 'administrateur', 'administrateur' => 'administrateur', 'directeur' => 'directeur',
        'censeur' => 'censeur', 'secretaire' => 'secretaire', 'comptable' => 'comptable', 'caissier' => 'caissier',
        'surveillant' => 'educateur', 'enseignant' => 'enseignant', 'professeur_principal' => 'enseignant',
    ];

    #[Url(except: '')]
    public string $guide = '';

    public function mount(EntiteCourante $entite): void
    {
        if (! array_key_exists($this->guide, self::TITRES)) {
            $this->guide = $this->guideDuRole($entite);
        }
    }

    public function render()
    {
        $texte = File::get(base_path('docs/guides/roles/'.$this->guide.'.md'));
        // Les liens entre guides restent dans l'application.
        $texte = preg_replace('~\]\((?:roles/)?([a-z-]+)\.md\)~', '](?guide=$1)', $texte) ?? $texte;
        $communs = Str::after(File::get(base_path('docs/guides/README.md')), '## Pour tous');

        return view('livewire.aide', [
            'contenu' => Str::markdown($texte, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
            'communs' => Str::markdown($communs, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
            'titres' => self::TITRES,
            'guidePdf' => $this->guidePdf(app(EntiteCourante::class)),
        ]);
    }

    private function guidePdf(EntiteCourante $entite): string
    {
        $roles = $this->roles($entite);
        foreach (self::PDF as $role => $guide) {
            if (in_array($role, $roles, true)) {
                return $guide;
            }
        }

        return 'complet';
    }

    /** @return list<string> */
    private function roles(EntiteCourante $entite): array
    {
        $utilisateur = Auth::user();

        return $utilisateur instanceof User ? ($utilisateur->attributions()->get((int) $entite->principale()) ?? $utilisateur->attributions()->flatten()->all()) : [];
    }

    private function guideDuRole(EntiteCourante $entite): string
    {
        $roles = $this->roles($entite);
        foreach (self::GUIDES as $role => $guide) {
            if (in_array($role, $roles, true)) {
                return $guide;
            }
        }

        return 'autres-roles';
    }
}
