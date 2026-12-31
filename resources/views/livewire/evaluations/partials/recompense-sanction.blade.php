{{-- Récompense et sanctions d'un élève, en toutes lettres (29/12/2026). Null : pas encore décidé. --}}
@php
    use App\Domaine\Evaluations\Enums\Distinction;
    use App\Domaine\Evaluations\Enums\Sanction;

    $etiquettes = [];
    if ($distinction !== null && $distinction !== Distinction::Aucune) {
        $etiquettes[] = [$distinction === Distinction::TableauHonneur ? 'info' : 'succes', $distinction->libelle()];
    }
    foreach ([[$travail, 'de travail'], [$conduite, 'de conduite']] as [$sanction, $pour]) {
        if ($sanction !== null && $sanction !== Sanction::Aucune) {
            $etiquettes[] = [$sanction === Sanction::Blame ? 'erreur' : 'attention', $sanction->libelle($pour)];
        }
    }
    $attente = match (true) {
        $distinction === null && $travail === null => 'Non décidé',
        $distinction === null => 'Récompense non décidée',
        $travail === null => 'Sanction de travail non décidée',
        default => null,
    };
@endphp
<span class="flex flex-wrap items-center gap-1.5">
    @foreach ($etiquettes as [$ton, $libelle])<x-ui.etiquette :ton="$ton">{{ $libelle }}</x-ui.etiquette>@endforeach
    @if ($attente !== null)<span class="text-texte-2">{{ $attente }}</span>@elseif ($etiquettes === [])<span class="text-texte-2">Rien à signaler</span>@endif
</span>
