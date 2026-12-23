<?php

namespace App\Service;

use App\Entity\Actions;
use App\Entity\Client;
use App\Entity\Contenant;
use App\Entity\Contrat;
use App\Entity\ElementSecurite;
use App\Entity\Intervention;
use App\Entity\MeoProduit;
use App\Entity\MoyenDosage;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\Redacteur;
use App\Entity\SitesClient;
use App\Entity\TempsContact;
use App\Entity\TypeSupport;
use App\Entity\TypeZone;
use App\Entity\Vigilance;

/**
 * Calcule ce qu'entraîne la désactivation d'une donnée de référence, avant de la valider :
 * mises en œuvre et actions désactivées en cascade (même règles que les contrôleurs toggle-actif)
 * et fiches d'intervention dont le voyant passera au rouge.
 */
class ImpactDesactivation
{
    /**
     * @return array{
     *   meos: MeoProduit[],
     *   actions: Actions[],
     *   sous: \App\Entity\Declinaison[],
     *   fiches: array<int, array{fiche: Intervention, raisons: string[]}>,
     *   nbZones: int,
     *   nbSupports: int,
     *   archive: bool,
     *   contrats: Contrat[],
     *   sites: SitesClient[]
     * }
     */
    public function calculer(object $element): array
    {
        $meos = match (true) {
            $element instanceof Produit, $element instanceof Contenant, $element instanceof MoyenDosage, $element instanceof TempsContact
                => array_values(array_filter($element->getMeoProduits()->toArray(), fn (MeoProduit $m) => $m->isActif())),
            default => [],
        };

        $actions = [];
        $ajouter = function (Actions $a) use (&$actions): void {
            if ($a->isActif()) {
                $actions[spl_object_id($a)] = $a;
            }
        };
        if ($element instanceof Actions) {
            $ajouter($element);
        } elseif ($element instanceof MeoProduit) {
            foreach ($element->getActions() as $a) { $ajouter($a); }
        } elseif ($element instanceof Necessaire) {
            foreach ($element->getActions() as $a) { $ajouter($a); }
        } elseif ($element instanceof Produit || $element instanceof Contenant || $element instanceof MoyenDosage || $element instanceof TempsContact) {
            foreach ($element->getMeoProduits() as $m) {
                foreach ($m->getActions() as $a) { $ajouter($a); }
            }
        }

        $fiches = [];
        $noter = function (?Intervention $f, string $raison) use (&$fiches): void {
            if (!$f) {
                return;
            }
            $fiches[$f->getId()] ??= ['fiche' => $f, 'raisons' => []];
            if (!in_array($raison, $fiches[$f->getId()]['raisons'], true)) {
                $fiches[$f->getId()]['raisons'][] = $raison;
            }
        };
        foreach ($actions as $a) {
            foreach ($a->getSuppInterActions() as $sia) {
                $noter($sia->getSuppInter()?->getIntervention(), sprintf('Action « %s »', $a->getLabel()));
            }
        }
        if ($element instanceof Contrat) {
            foreach ($element->getInterventions() as $f) {
                $noter($f, 'Fiche de ce contrat');
            }
        }
        $contrats = [];
        $sites = $element instanceof Client
            ? array_values(array_filter($element->getSitesClients()->toArray(), fn (SitesClient $s) => $s->isActif()))
            : [];
        if ($element instanceof Client || $element instanceof SitesClient) {
            $liste = $element instanceof Client ? $element->getContrats() : $element->getContrats()->toArray();
            foreach ($liste as $c) {
                if ($c->isActif()) {
                    $contrats[] = $c;
                    foreach ($c->getInterventions() as $f) {
                        $noter($f, sprintf('Contrat « %s »', $c->getNumero()));
                    }
                }
            }
        }
        if ($element instanceof Vigilance) {
            foreach ($element->getVigilanceInterventions() as $vi) {
                $noter($vi->getIntervention(), sprintf('Vigilance « %s »', $element->getDefinition()));
            }
        }

        if ($element instanceof ElementSecurite) {
            foreach ($element->getIntervention() as $f) {
                $noter($f, sprintf('Élément de sécurité « %s »', $element->getNom()));
            }
        }

        uasort($fiches, fn ($x, $y) => strcmp($this->cle($x['fiche']), $this->cle($y['fiche'])));

        return [
            'meos'       => $meos,
            'sous'       => $element instanceof Produit || $element instanceof Necessaire ? $element->getDeclinaisonsActives() : [],
            'actions'    => array_values($actions),
            'fiches'     => $fiches,
            'nbZones'    => $element instanceof TypeZone ? $element->getZonesClients()->count() : 0,
            'nbSupports' => $element instanceof TypeSupport ? $element->getSupportClients()->count() : 0,
            // Contrat : ses fiches ne passent pas au rouge, elles sont archivées avec lui
            'archive'    => $element instanceof Contrat || $element instanceof Client || $element instanceof SitesClient,
            // Client / site : ses contrats actifs, désactivés avec lui
            'contrats'   => $contrats,
            'sites'      => $sites,
            // Rédacteur : ses fiches gardent ses initiales et restent vertes
            'nbFichesRedacteur' => $element instanceof Redacteur ? $element->getInterventions()->count() : 0,
        ];
    }

    private function cle(Intervention $f): string
    {
        $zone = $f->getZonesClient();
        $site = $zone?->getSitesClient();

        return mb_strtolower(($site?->getClient()?->getNom() ?? '').'|'.($site?->getNom() ?? '').'|'.($zone?->getNom() ?? ''));
    }
}
