import SuppInterController from './supp_inter_controller.js';

/**
 * Recherche dans la liste des actions.
 *
 * Reprend telle quelle la recherche de la fiche d'intervention (mots cumulés,
 * filtres par tâche, support, produit, contenant…) : seul le résultat change,
 * on garde visibles les lignes du tableau qui correspondent.
 */
export default class extends SuppInterController {
    static targets = ['ligne', 'compteur'];

    connect() {
        this._refreshSearch();
    }

    _refreshSearch() {
        this.renderFilterSelects();

        const trouvees = new Set(this._getFilteredPool().map(a => String(a.id)));
        this.ligneTargets.forEach(ligne => {
            ligne.hidden = !trouvees.has(ligne.dataset.actionId);
        });

        const n = trouvees.size;
        this.compteurTarget.textContent = n === 0
            ? 'Aucune action trouvée'
            : n + (n > 1 ? ' actions' : ' action');
    }

    /** Pas de fenêtre de résultats ici : Échap ne ferme rien. */
    hideDropdown() {}
}
