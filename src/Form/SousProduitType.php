<?php

namespace App\Form;

use App\Entity\SousProduit;

/** Une ligne « sous-produit » du formulaire d'un produit. */
class SousProduitType extends DeclinaisonType
{
    protected function classe(): string
    {
        return SousProduit::class;
    }

    protected function exempleNom(): string
    {
        return 'ex. Bidon 5 L';
    }
}
