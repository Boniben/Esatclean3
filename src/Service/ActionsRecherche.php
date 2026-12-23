<?php

namespace App\Service;

use App\Entity\Actions;
use App\Repository\ActionsRepository;

/**
 * Contenu des actions actives (tâche, nécessaires, MEO produit) au format JSON,
 * pour la recherche d'actions de la fiche d'intervention et de la liste des actions.
 */
final class ActionsRecherche
{
    public function __construct(private readonly ActionsRepository $actionsRepository)
    {
    }

    public function json(): string
    {
        $actions = $this->actionsRepository->findAllActif();
        $data = array_map(fn(Actions $action) => $this->serializeAction($action), $actions);

        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    private function serializeAction(Actions $action): array
    {
        $tache = null;
        $necessaires = [];

        foreach ($action->getNecessaire() as $nec) {
            $typeId  = $nec->getTypeNecessaire()?->getId();
            $typeNom = strtolower((string) $nec->getTypeNecessaire()?->getNom());
            if ($typeId === 4) {
                $tache = ['nom' => $nec->getNom(), 'code' => $nec->getCode()];
            } else {
                $necessaires[] = ['code' => $nec->getCode(), 'nom' => $nec->getNom(), 'type_nom' => $typeNom, 'type_id' => $typeId];
            }
        }

        $meo = null;
        if ($mp = $action->getMeoProduit()) {
            // Libellé du contenant de mise en œuvre, ex. « sceau 8 L »
            $contenant = $mp->getContenant();
            $contenantNom = null;
            if ($contenant) {
                $contenantNom = trim((string) $contenant->getNom());
                if ($contenant->getVolumeEau() !== null) {
                    $contenantNom .= ' ' . $contenant->getVolumeEau() . ' ' . $contenant->getUniteVolume()?->getNom();
                }
                $contenantNom = trim($contenantNom);
            }
            $meo = [
                'produit_code'      => $mp->getProduit()?->getCode(),
                'produit_nom'       => $mp->getProduit()?->getNom(),
                'produit_couleur'   => $mp->getProduit()?->getCouleur(),
                'contenant_id'      => $mp->getContenant()?->getId(),
                'contenant_nom'     => $contenantNom,
                'volume_eau'        => $mp->getContenant()?->getVolumeEau(),
                'moyen_dosage_id'   => $mp->getMoyenDosage()?->getId(),
                'moyen_dosage_code' => $mp->getMoyenDosage()?->getCode(),
                'volume_produit'    => $mp->getVolumeProduit(),
                'temps_contact_id'  => $mp->getTempsContact()?->getId(),
            ];
        }

        return [
            'id'          => $action->getId(),
            'label'       => $tache ? $tache['nom'] : ('Action #' . $action->getId()),
            'tache'       => $tache,
            'necessaires' => $necessaires,
            'meo'         => $meo,
        ];
    }
}
