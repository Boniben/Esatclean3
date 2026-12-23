<?php

namespace App\Entity;

/**
 * Déclinaison d'un article telle que le fournisseur la vend : sous-consommable (gant taille S)
 * ou sous-produit (bidon de 5 L). Les actions et les fiches d'intervention ne connaissent que
 * l'article ; les déclinaisons servent au lexique, aux magnets, à la fiche des
 * besoins au chargement et aux demandes de devis.
 */
interface Declinaison
{
    public function getId(): ?int;

    /** L'article décliné : consommable ou produit. */
    public function getParent(): Necessaire|Produit|null;

    public function getNumero(): ?int;

    public function setNumero(?int $numero): static;

    /** Clé de sa fiche dans le lexique (« s12 »), distincte des ids des articles. */
    public function getCleFiche(): string;

    /** Code de l'article suivi du numéro (« CON.01.1 », « P.18.2 »). */
    public function getCode(): string;

    public function getNom(): ?string;

    /** Nom de l'article suivi de celui de la déclinaison. */
    public function getNomComplet(): string;

    /** Texte de la fiche du lexique : celui de l'article. */
    public function getPrecisions(): ?string;

    public function getReferenceClient(): ?string;

    public function getFournisseur(): ?Fournisseur;

    public function setFournisseur(?Fournisseur $fournisseur): static;

    public function getPicto(): ?string;

    public function setPicto(?string $picto): static;

    /** Dossier de public/ où sont rangés ses pictos. */
    public static function dossierPicto(): string;

    /** Chemin du picto dans public/ : le sien, sinon l'image de l'article. */
    public function getPictoChemin(): ?string;

    /** « Sous-consommable » ou « Sous-produit ». */
    public static function libelleType(): string;

    public function isActif(): bool;

    /** @param ?\DateTimeInterface $date date de la désactivation (par défaut : maintenant) */
    public function setActif(bool $actif, ?\DateTimeInterface $date = null): static;

    public function getDateDesactivation(): ?\DateTimeInterface;
}
