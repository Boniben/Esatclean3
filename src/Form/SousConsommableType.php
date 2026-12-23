<?php

namespace App\Form;

use App\Entity\SousConsommable;

/** Une ligne « sous-consommable » du formulaire d'un consommable. */
class SousConsommableType extends DeclinaisonType
{
    protected function classe(): string
    {
        return SousConsommable::class;
    }

    protected function exempleNom(): string
    {
        return 'ex. Taille S';
    }
}
