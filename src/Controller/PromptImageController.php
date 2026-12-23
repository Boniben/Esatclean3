<?php

namespace App\Controller;

use App\Service\PromptsImage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Modification des prompts copiés depuis les pages des nécessaires et des produits. */
#[IsGranted('ROLE_ADMIN')]
final class PromptImageController extends AbstractController
{
    #[Route('/admin/prompts/{cle}', name: 'app_prompt_image_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, PromptsImage $prompts, string $cle = 'tache'): Response
    {
        $type = PromptsImage::TYPES[$cle] ?? throw $this->createNotFoundException('Ce prompt n\'existe pas.');
        $texte = $prompts->textes()[$cle];
        $erreur = null;

        if ($request->isMethod('POST')) {
            $envoi = $request->getPayload();
            $retour = $envoi->has('origine');
            $texte = $retour ? $prompts->origine($cle) : $envoi->getString('texte');
            $erreur = $this->isCsrfTokenValid('prompt_image_'.$cle, $envoi->getString('_token'))
                ? $prompts->erreur($cle, $texte)
                : 'La page a expiré : enregistrez à nouveau.';

            if ($erreur === null) {
                $prompts->enregistrer($cle, $texte);
                $this->addFlash('success', $retour
                    ? 'Le prompt « '.$type['nom'].' » a retrouvé son texte d\'origine.'
                    : 'Le prompt « '.$type['nom'].' » est enregistré.');

                return $this->redirectToRoute('app_prompt_image_edit', ['cle' => $cle], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('prompt_image/edit.html.twig', [
            'cle' => $cle,
            'type' => $type,
            'texte' => $texte,
            'erreur' => $erreur,
            'mots' => $prompts->mots($cle),
            'modifie' => $prompts->textes()[$cle] !== $prompts->origine($cle),
            'longueur_max' => PromptsImage::LONGUEUR_MAX,
        ], new Response(status: $erreur === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
