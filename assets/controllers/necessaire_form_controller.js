import { Controller } from '@hotwired/stimulus';

/**
 * Formulaire Créer / Modifier un nécessaire.
 *
 * 1) Le type se choisit en cliquant sur une case (boutons radio cachés).
 * 2) Le code est alors pré-rempli avec le prochain code libre du type
 *    (préfixe en base + plus grand numéro + 1, ex. MAT.37), toujours modifiable.
 *    Si l'utilisateur a tapé son propre code, on ne l'écrase pas : on propose
 *    seulement la suggestion avec un bouton « Utiliser ».
 * 3) Nom, 4) Action chimique (tâche seulement), 4 ou 5) Picto (pas pour un support).
 */
export default class extends Controller {
    static targets = ['suite', 'code', 'doublon', 'suggestion', 'suggestionCode', 'picto', 'sansPicto'];
    static values = {
        suggestions: Object,  // { idType: { prefixe, code, nom } }
        codes: Array,         // codes déjà pris (majuscules), sauf celui modifié
        typeOrigine: String,  // modification : type et code enregistrés
        codeOrigine: String,
    };

    connect() {
        this.dernierAuto = this.codeTarget.value;
        const coche = this.element.querySelector('input[type=radio]:checked');
        this.majPicto(coche ? coche.value : null);
        this.verifierCode();
    }

    choisirType(event) {
        const id = event.target.value;
        this.suiteTarget.classList.remove('nf-masque');
        this.majPicto(id);

        // Retour au type enregistré : on remet le code enregistré
        const propose = (this.typeOrigineValue && id === this.typeOrigineValue && this.codeOrigineValue)
            ? this.codeOrigineValue
            : (this.suggestionsValue[id]?.code ?? '');
        const actuel = this.codeTarget.value.trim();
        const remplacable = actuel === '' || actuel === this.dernierAuto || actuel === this.codeOrigineValue;

        if (remplacable) {
            this.codeTarget.value = propose;
            this.dernierAuto = propose;
            this.suggestionTarget.classList.add('nf-masque');
        } else if (propose && propose !== actuel) {
            this.suggestionCodeTarget.textContent = propose;
            this.suggestionTarget.classList.remove('nf-masque');
        }
        this.verifierCode();
    }

    utiliserSuggestion() {
        this.codeTarget.value = this.suggestionCodeTarget.textContent;
        this.dernierAuto = this.codeTarget.value;
        this.suggestionTarget.classList.add('nf-masque');
        this.verifierCode();
        this.codeTarget.focus();
    }

    verifierCode() {
        const code = this.codeTarget.value.trim().toUpperCase();
        const pris = code !== '' && this.codesValue.includes(code);
        this.doublonTarget.classList.toggle('nf-masque', !pris);
        if (this.suggestionCodeTarget.textContent.toUpperCase() === code) {
            this.suggestionTarget.classList.add('nf-masque');
        }
    }

    majPicto(id) {
        const support = id && (this.suggestionsValue[id]?.nom ?? '').toLowerCase() === 'support';
        this.pictoTarget.classList.toggle('nf-masque', !!support);
        this.sansPictoTarget.classList.toggle('nf-masque', !support);
    }
}
