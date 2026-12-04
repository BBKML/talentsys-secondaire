<?php

namespace App\Livewire\Concerns;

use Livewire\WithPagination;

/**
 * Pagination Livewire avec la vue du design system (en français), compilée
 * avec le reste du CSS : les vues de pagination de vendor/ ne le sont pas.
 */
trait Pagine
{
    use WithPagination;

    public function paginationView(): string
    {
        return 'pagination.talensys';
    }
}
