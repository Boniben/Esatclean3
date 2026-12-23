import { Controller } from '@hotwired/stimulus';

/**
 * Compter les supports d'une zone, en nombre ou en m² (fenêtre templates/support_client/_compter.html.twig).
 *
 * - Page de la zone : chaque pastille a une adresse (data-url), la valeur est enregistrée tout de suite.
 * - Page « Ajouter des supports » : pas d'adresse, la valeur est rangée dans le champ caché de la carte
 *   et part avec le formulaire.
 *
 * Les règles de lecture (« 5x4 », virgule, nombre entier) sont celles de SupportClient::lireValeur.
 */
const VALEUR_MAX = 999999.99;

export default class extends Controller {
    static targets = ['dialogue', 'pastille', 'position', 'picto', 'nom', 'champ', 'unite', 'moins', 'plus',
        'aide', 'passer', 'valider', 'arreter', 'compteur'];
    static values = { jeton: String };

    ouvrir(event) {
        event.stopPropagation(); // sur « Ajouter des supports », un clic sur la carte la désélectionne
        this.file = [event.currentTarget];
        this.index = 0;
        this.afficher();
    }

    toutCompter() {
        this.file = this.pastilleTargets;
        this.index = 0;
        if (this.file.length) this.afficher();
    }

    get pastille() { return this.file[this.index]; }

    get enSurface() { return this.pastille.dataset.unite === 'surface'; }

    afficher() {
        const { nom, picto, valeur } = this.pastille.dataset;
        const serie = this.file.length > 1;
        this.positionTarget.textContent = serie ? `${this.index + 1} sur ${this.file.length}` : '';
        this.pictoTarget.hidden = !picto;
        if (picto) this.pictoTarget.src = picto;
        this.nomTarget.textContent = nom;
        this.champTarget.value = this.formater(Number(valeur));
        this.champTarget.inputMode = this.enSurface ? 'text' : 'numeric';
        this.uniteTarget.hidden = !this.enSurface;
        this.moinsTarget.hidden = this.plusTarget.hidden = this.enSurface;
        this.passerTarget.textContent = serie ? 'Passer' : 'Annuler';
        this.validerTarget.textContent = serie && this.index < this.file.length - 1 ? 'Suivant' : 'Valider';
        this.arreterTarget.hidden = !serie;
        this.aider();
        if (!this.dialogueTarget.open) this.dialogueTarget.showModal();
        this.champTarget.focus();
        this.champTarget.select();
    }

    /** Valeur saisie, ou null si elle n'est pas valable. */
    lire() {
        const morceaux = this.champTarget.value.replace(/,/g, '.').split(/[x×*]/i).map(m => m.trim());
        if (morceaux.length > (this.enSurface ? 2 : 1) || morceaux.some(m => !/^\d+(\.\d+)?$/.test(m))) return null;
        const valeur = Math.round(morceaux.reduce((total, m) => total * Number(m), 1) * 100) / 100;
        if (valeur <= 0 || valeur > VALEUR_MAX || (!this.enSurface && !Number.isInteger(valeur))) return null;

        return valeur;
    }

    aider() {
        const valeur = this.lire();
        let texte = '';
        if (valeur === null) {
            texte = this.enSurface ? 'Tapez une surface, ou longueur x largeur' : 'Tapez un nombre entier, 1 ou plus';
        } else if (this.enSurface) {
            texte = /[x×*]/i.test(this.champTarget.value) ? `= ${this.formater(valeur)} m²` : 'Vous pouvez taper 5x4 pour 5 m sur 4 m';
        }
        this.aideTarget.textContent = texte;
    }

    moins() { this.changer(-1); }

    plus() { this.changer(1); }

    changer(pas) {
        this.champTarget.value = Math.max(1, (this.lire() ?? 0) + pas);
        this.aider();
    }

    async valider(event) {
        event.preventDefault();
        const valeur = this.lire();
        if (valeur === null || this.envoi) {
            this.champTarget.focus();
            return;
        }
        const pastille = this.pastille;
        if (pastille.dataset.url) {
            this.envoi = true;
            const enregistre = await this.enregistrer(pastille.dataset.url, valeur);
            this.envoi = false;
            if (!enregistre) {
                this.aideTarget.textContent = 'Valeur non enregistrée. Rechargez la page et recommencez.';
                return;
            }
        } else {
            const champ = pastille.closest('.support-tile').querySelector('input[name^="valeurs["]');
            champ.value = valeur;
            champ.disabled = false;
        }
        this.marquer(pastille, valeur);
        // la fenêtre a pu être fermée (Échap) pendant l'enregistrement
        if (this.dialogueTarget.open) this.suivant();
    }

    async enregistrer(url, valeur) {
        try {
            const reponse = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new URLSearchParams({ valeur, _token: this.jetonValue }),
            });
            // une session expirée renvoie vers la page de connexion, avec un code 200
            return reponse.ok && !reponse.redirected;
        } catch {
            return false;
        }
    }

    marquer(pastille, valeur) {
        pastille.dataset.valeur = valeur;
        pastille.classList.add('support-valeur--compte');
        pastille.querySelector('b').textContent = this.formater(valeur) + (pastille.dataset.unite === 'surface' ? ' m²' : '');
        if (this.hasCompteurTarget) {
            this.compteurTarget.textContent = this.pastilleTargets.filter(p => p.classList.contains('support-valeur--compte')).length;
        }
    }

    suivant() {
        this.index++;
        if (this.index < this.file.length) this.afficher();
        else this.fermer();
    }

    fermer() { this.dialogueTarget.close(); }

    formater(valeur) { return String(valeur).replace('.', ','); }
}
