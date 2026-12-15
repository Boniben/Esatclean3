<?php

namespace App\Twig;

use App\Entity\Client;
use App\Entity\Contrat;
use App\Entity\SitesClient;
use App\Service\SuppressionReferentiel;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * bilan_suppression(element) : phrase décrivant ce que la suppression emportera.
 * suppression_cascade(element) : vrai si l'élément peut être supprimé même s'il est utilisé.
 */
class SuppressionExtension extends AbstractExtension
{
    public function __construct(private readonly SuppressionReferentiel $suppression)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('bilan_suppression', $this->bilan(...)),
            new TwigFunction('suppression_cascade', $this->suppression->gereCascade(...)),
        ];
    }

    public function bilan(object $element): string
    {
        if ($element instanceof Client) {
            $nbZones = 0;
            foreach ($element->getSitesClients() as $site) {
                $nbZones += $site->getZonesClients()->count();
            }

            return sprintf('Seront supprimés avec lui : %d site(s), %d zone(s) et leurs supports, %d contrat(s) et %d fiche(s) d\'intervention.',
                $element->getSitesClients()->count(), $nbZones, count($element->getContrats()), count($element->getInterventions()));
        }
        if ($element instanceof SitesClient) {
            return sprintf('Seront supprimés avec lui : %d zone(s) et leurs supports, %d contrat(s) et %d fiche(s) d\'intervention.',
                $element->getZonesClients()->count(), $element->getContrats()->count(), count($element->getInterventions()));
        }
        if ($element instanceof Contrat) {
            return sprintf('Ses %d fiche(s) d\'intervention seront supprimées avec lui.', $element->getInterventions()->count());
        }
        $b = $this->suppression->bilan($element);
        $parts = [];
        if ($b['meo'] > 0) {
            $parts[] = $b['meo'].' mise(s) en œuvre';
        }
        if ($b['actions'] > 0) {
            $parts[] = $b['actions'].' action(s)';
        }
        $texte = $parts ? 'Seront aussi supprimées : '.implode(' et ', $parts).'.' : '';
        if ($b['fiches'] > 0) {
            $texte .= ($texte ? ' ' : '').$b['fiches'].' fiche(s) d\'intervention seront modifiées et passeront au rouge.';
        }

        return $texte;
    }
}
