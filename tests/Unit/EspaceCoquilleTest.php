<?php

namespace Tests\Unit;

use App\View\Composers\Coquille;
use PHPUnit\Framework\TestCase;

/** Refonte UX : l'espace visuel d'un compte se déduit de ses rôles dans l'établissement ouvert. */
class EspaceCoquilleTest extends TestCase
{
    public function test_un_enseignant_ou_un_professeur_principal_ouvre_l_espace_enseignant(): void
    {
        $this->assertSame('enseignant', Coquille::espace(['enseignant']));
        $this->assertSame('enseignant', Coquille::espace(['enseignant', 'professeur_principal']));
    }

    public function test_un_role_d_administration_l_emporte(): void
    {
        $this->assertSame('administration', Coquille::espace(['censeur', 'enseignant']));
        $this->assertSame('administration', Coquille::espace(['super_administrateur']));
        $this->assertSame('administration', Coquille::espace(['surveillant']));
    }

    public function test_sans_role_dans_l_etablissement_l_espace_administration_reste_le_defaut(): void
    {
        $this->assertSame('administration', Coquille::espace([]));
    }
}
