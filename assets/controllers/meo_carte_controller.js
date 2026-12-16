import { Controller } from '@hotwired/stimulus';

/**
 * Écran de création / modification d'une mise en œuvre produit (MEO).
 *
 * Le picto MEO est affiché en grand ; chaque case est une zone cliquable
 * (Produit, Contenant, Moyen de dosage, Volume, Temps de contact). Un clic
 * affiche à droite la liste de ses choix (picto + nom, recherche) ; le picto
 * se met à jour tout de suite. Une seule liste est visible à la fois.
 *
 * Les vraies listes Symfony sont gardées, cachées (attribut
 * data-meo-carte-champ) : ce contrôleur ne fait que les sélectionner.
 */

const NOMS_ZONES = {
    produit: 'Produit',
    contenant: 'Contenant',
    dosage: 'Moyen de dosage',
    volume: 'Volume de produit',
    contact: 'Temps de contact',
};
// Zone → liste Symfony qu'elle remplit (la zone « volume » choisit l'unité)
const CHAMP_DE_ZONE = { produit: 'produit', contenant: 'contenant', dosage: 'dosage', contact: 'contact', volume: 'unite' };

export default class extends Controller {
    static targets = ['titre', 'recherche', 'retirer', 'grille', 'vide', 'volume'];
    static values = { contenant: String, dosage: String, contact: String };

    connect() {
        this.zoneActive = null;
        this.rafraichir();
        this.afficherZone(this.champ('produit').value ? 'contenant' : 'produit', false);
    }

    /* ── Actions ─────────────────────────────────────────── */

    ouvrir(event) {
        this.afficherZone(event.currentTarget.dataset.zone, true);
    }

    choisir(event) {
        const tuile = event.currentTarget;
        const select = this.champ(tuile.dataset.type);
        // Un 2e clic sur le choix en cours le retire
        select.value = select.value === tuile.dataset.id ? '' : tuile.dataset.id;
        this.rafraichir();
    }

    retirer() {
        const zone = this.zoneActive;
        this.champ(CHAMP_DE_ZONE[zone]).value = '';
        if (zone === 'volume') this.volumeTarget.value = '';
        this.rafraichir();
    }

    filtrer() {
        const terme = this.rechercheTarget.value.trim().toLowerCase();
        const groupe = this.element.querySelector(`[data-groupe="${this.zoneActive}"]`);
        if (!groupe) return;
        let visibles = 0;
        groupe.querySelectorAll('.ac-tile').forEach((t) => {
            const ok = !terme || t.dataset.cherche.includes(terme);
            t.hidden = !ok;
            if (ok) visibles++;
        });
        this.videTarget.hidden = visibles > 0;
    }

    /* ── Affichage ───────────────────────────────────────── */

    afficherZone(zone, focus) {
        if (this.zoneActive !== zone) {
            this.zoneActive = zone;
            this.rechercheTarget.value = '';
        }
        this.titreTarget.textContent = 'Choisir : ' + NOMS_ZONES[zone];
        // Pour le volume : saisie du nombre + choix de l'unité, pas de recherche
        this.rechercheTarget.hidden = zone === 'volume';
        this.element.querySelectorAll('[data-groupe]').forEach((g) => { g.hidden = g.dataset.groupe !== zone; });
        this.element.querySelectorAll('[data-groupe-entete]').forEach((g) => { g.hidden = g.dataset.groupeEntete !== zone; });
        this.element.querySelectorAll('.ac-zone').forEach((z) => { z.classList.toggle('is-active', z.dataset.zone === zone); });
        this.filtrer();
        this.marquerSelection();
        this.grilleTarget.scrollTop = 0;
        if (focus) {
            const cible = zone === 'volume' ? this.volumeTarget : this.rechercheTarget;
            cible.focus({ preventScroll: true });
        }
    }

    rafraichir() {
        const tuile = (type) => {
            const id = this.champ(type).value;
            return id ? this.element.querySelector(`.ac-tile[data-type="${type}"][data-id="${id}"]`) : null;
        };
        const produit = tuile('produit');
        const contenant = tuile('contenant');
        const dosage = tuile('dosage');
        const contact = tuile('contact');
        const unite = tuile('unite');
        const volume = this.volumeTarget.value.trim();

        // Case haut-gauche : couleur du produit + picto contenant + code produit.dosage
        this.element.querySelectorAll('[data-fond]').forEach((c) => {
            c.style.background = produit ? produit.dataset.couleur : '#fff';
        });
        this.remplir('produit', produit, produit ? produit.dataset.code + (dosage ? '.' + dosage.dataset.code : '') : '');
        this.image('contenant', contenant, this.contenantValue);
        this.element.querySelector('[data-plein="eau"]').textContent = contenant ? (contenant.dataset.eau || '—') : '—';
        this.image('dosage', dosage, this.dosageValue);
        this.image('contact', contact, this.contactValue);
        this.remplir('volume', volume || unite, volume ? volume + (unite ? ' ' + unite.dataset.nom : '') : '');

        this.marquerSelection();
    }

    remplir(zone, plein, texte) {
        this.element.querySelectorAll(`.ac-zone[data-zone="${zone}"]`).forEach((z) => z.classList.toggle('is-filled', !!plein));
        this.element.querySelector(`[data-plein="${zone}"]`).textContent = texte;
    }

    image(zone, tuile, base) {
        const img = this.element.querySelector(`[data-plein="${zone}"]`);
        this.element.querySelectorAll(`.ac-zone[data-zone="${zone}"]`).forEach((z) => z.classList.toggle('is-filled', !!tuile));
        if (tuile) {
            img.src = `${base}${tuile.dataset.id}.png`;
            img.hidden = false;
        } else {
            img.removeAttribute('src');
            img.hidden = true;
        }
    }

    marquerSelection() {
        this.element.querySelectorAll('.ac-tile').forEach((t) => {
            t.classList.toggle('is-selected', this.champ(t.dataset.type).value === t.dataset.id);
        });
        if (this.zoneActive && this.hasRetirerTarget) {
            const vide = !this.champ(CHAMP_DE_ZONE[this.zoneActive]).value
                && !(this.zoneActive === 'volume' && this.volumeTarget.value.trim());
            this.retirerTarget.hidden = vide;
        }
    }

    champ(nom) {
        return this.element.querySelector(`[data-meo-carte-champ="${nom}"]`);
    }
}
