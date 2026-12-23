<?php

namespace App\Controller\Traits;

use App\Entity\Declinaison;
use App\Entity\Necessaire;
use App\Entity\Produit;
use Doctrine\Persistence\ObjectRepository;
use Symfony\Component\Form\FormInterface;

/** Sous-consommables d'un consommable et sous-produits d'un produit. À utiliser avec ImageImportTrait. */
trait DeclinaisonsTrait
{
    /** Plus grand numéro de déclinaison (désactivées comprises), 0 s'il n'y en a pas. */
    private function dernierNumero(Necessaire|Produit $article): int
    {
        return max([0, ...array_map(fn (Declinaison $s) => (int) $s->getNumero(), $article->getDeclinaisons()->toArray())]);
    }

    /**
     * Donne leur numéro aux nouvelles déclinaisons (à la suite, sans reprendre celui d'une ligne
     * qu'on supprime ni un code déjà porté par un article) et range les pictos importés.
     */
    private function enregistrerDeclinaisons(FormInterface $lignes, Necessaire|Produit $article, ObjectRepository $articles, int $dernierNumero = 0): void
    {
        foreach ($lignes as $ligne) {
            /** @var Declinaison $sous */
            $sous = $ligne->getData();
            if (!$article->getDeclinaisons()->contains($sous)) {
                continue;
            }
            if ($sous->getNumero() === null) {
                do {
                    $sous->setNumero(++$dernierNumero);
                } while ($articles->findOneBy(['code' => $sous->getCode()]));
            }
            if ($fichier = $ligne->get('pictoFile')->getData()) {
                $dossier = $this->getParameter('kernel.project_dir').'/public/'.$sous::dossierPicto();
                if (!is_dir($dossier)) {
                    mkdir($dossier, 0775, true);
                }
                $ancien = $sous->getPicto();
                // Nom différent à chaque import : le navigateur et les voyants « à imprimer » voient le changement.
                $nom = preg_replace('/[^A-Za-z0-9.]/', '_', $sous->getCode()).'-'.bin2hex(random_bytes(4)).'.png';
                $this->imageImport->enregistrer($fichier, $dossier, $nom);
                $sous->setPicto($nom);
                if ($ancien && is_file($dossier.'/'.$ancien)) {
                    unlink($dossier.'/'.$ancien);
                }
            }
        }
    }
}
