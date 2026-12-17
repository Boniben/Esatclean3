import { Controller } from '@hotwired/stimulus';

/**
 * Écran de création / modification d'une action.
 *
 * La carte (dessin identique à celui de la fiche imprimée) est découpée en zones
 * cliquables : Tâche, Support, Matériel, Réutilisable, Accessoire, Consommable,
 * Produit. Un clic sur une zone affiche à droite la liste de ses choix (picto,
 * nom, code) avec une recherche ; un clic sur un choix met la carte à jour tout
 * de suite. Une seule liste est visible à la fois.
 *
 * Les vrais champs Symfony (cases « nécessaire » et liste « MEO produit ») sont
 * gardés, cachés : ce contrôleur ne fait que les cocher / sélectionner.
 */

const NOMS_ZONES = {
    '4': 'Tâche',
    '5': 'Support',
    '1': 'Matériel',
    '2': 'Réutilisable',
    '3': 'Accessoire',
    '6': 'Consommable',
    produit: 'MEO produit',
};
const ZONES_OBLIGATOIRES = ['4', '5'];
// Zones facultatives : vides → préremplies avec leur « 00 » (MAT.00, REU.00, ACC.00, CON.00, P.00)
const ZONES_FACULTATIVES = ['1', '2', '3', '6'];

const COULEURS = {
    vert: '#22c55e', green: '#22c55e',
    rouge: '#ef4444', red: '#ef4444',
    bleu: '#3b82f6', blue: '#3b82f6',
    jaune: '#f4d40b', yellow: '#f4d40b',
    orange: '#fb923c',
    violet: '#a855f7', purple: '#a855f7',
    rose: '#ec4899', pink: '#ec4899',
    noir: '#111827', black: '#111827',
    blanc: '#ffffff', white: '#ffffff',
    gris: '#9ca3af', gray: '#9ca3af', grey: '#9ca3af',
    marron: '#92400e', brown: '#92400e',
};

const echapper = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => (
    { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
));

export default class extends Controller {
    static targets = ['meoSelect', 'titre', 'recherche', 'retirer', 'grille', 'vide'];
    static values = {
        meos: Array,
        picto: String,
        contenant: String,
        dosage: String,
        contact: String,
    };

    connect() {
        this.meosParId = {};
        this.meosValue.forEach((m) => { this.meosParId[String(m.id)] = m; });

        // Dessin MEO miniature dans chaque vignette « Produit »
        this.element.querySelectorAll('[data-meo-dessin]').forEach((el) => {
            el.innerHTML = this.dessinMeo(this.meosParId[el.dataset.meoDessin]);
        });

        this.rafraichir();

        // Première zone ouverte : la première obligatoire encore vide, sinon la Tâche
        const vide = ZONES_OBLIGATOIRES.find((z) => !this.choixDe(z));
        this.zoneActive = null;
        this.afficherZone(vide ?? '4', false);
    }

    /* ── Actions ─────────────────────────────────────────── */

    ouvrir(event) {
        this.afficherZone(event.currentTarget.dataset.zone, true);
    }

    choisir(event) {
        const tuile = event.currentTarget;
        const type = tuile.dataset.type;
        const id = tuile.dataset.id;

        if (type === 'produit') {
            this.meoSelectTarget.value = id;
        } else {
            const dejaChoisi = this.choixDe(type) === id;
            // Une seule valeur par type : on décoche les autres du même type
            this.casesDuType(type).forEach((c) => { c.checked = false; });
            if (!dejaChoisi) {
                const caseNec = this.caseNecessaire(id);
                if (caseNec) caseNec.checked = true;
            }
        }
        this.rafraichir();
    }

    retirer() {
        // Zone facultative : revient à son « 00 » (fait par rafraichir)
        const zone = this.zoneActive;
        if (zone === 'produit') {
            this.meoSelectTarget.value = '';
        } else {
            this.casesDuType(zone).forEach((c) => { c.checked = false; });
        }
        this.rafraichir();
    }

    filtrer() {
        const terme = this.rechercheTarget.value.trim().toLowerCase();
        const groupe = this.groupeActif();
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
        this.element.querySelectorAll('[data-groupe]').forEach((g) => {
            g.hidden = g.dataset.groupe !== zone;
        });
        this.element.querySelectorAll('.ac-zone').forEach((z) => {
            z.classList.toggle('is-active', z.dataset.zone === zone);
        });
        this.filtrer();
        this.marquerSelection();
        this.grilleTarget.scrollTop = 0;
        const choisie = this.groupeActif()?.querySelector('.ac-tile.is-selected');
        if (choisie) choisie.scrollIntoView({ block: 'nearest' });
        if (focus) this.rechercheTarget.focus({ preventScroll: true });
    }

    rafraichir() {
        this.preremplir();
        Object.keys(NOMS_ZONES).forEach((zone) => this.dessinerZone(zone));
        this.marquerSelection();
    }

    /** Zones facultatives et produit vides → leur valeur « 00 ». */
    preremplir() {
        ZONES_FACULTATIVES.forEach((zone) => {
            if (this.choixDe(zone)) return;
            const zero = this.element.querySelector(`.ac-tile[data-type="${zone}"][data-code$=".00"]`);
            const caseNec = zero ? this.caseNecessaire(zero.dataset.id) : null;
            if (caseNec) caseNec.checked = true;
        });
        if (!this.meosParId[this.meoSelectTarget.value]) {
            const p00 = this.meosValue.find((m) => m.actif && m.produit && m.produit.code === 'P.00');
            if (p00) this.meoSelectTarget.value = String(p00.id);
        }
    }

    dessinerZone(zone) {
        const id = this.choixDe(zone);
        const zones = this.element.querySelectorAll(`.ac-zone[data-zone="${zone}"]`);

        if (zone === 'produit') {
            const meo = this.meosParId[id];
            const rempli = !!meo;
            zones.forEach((z) => z.classList.toggle('is-filled', rempli));
            const cible = this.element.querySelector('[data-plein="produit"]');
            if (cible) cible.innerHTML = rempli ? this.dessinMeo(meo) : '';
            return;
        }

        const tuile = id ? this.element.querySelector(`.ac-tile[data-type="${zone}"][data-id="${id}"]`) : null;
        const caseNec = id ? this.caseNecessaire(id) : null;
        const nom = tuile ? tuile.dataset.nom : (caseNec ? caseNec.labels[0]?.textContent : '');
        const code = tuile ? tuile.dataset.code : '';
        zones.forEach((z) => z.classList.toggle('is-filled', !!id));

        if (zone === '4') {
            this.element.querySelector('[data-plein="4-nom"]').textContent = id ? nom : '';
            const img = this.element.querySelector('[data-plein="4-img"]');
            if (id && tuile?.dataset.img) { img.src = tuile.dataset.img; img.hidden = false; } else { img.removeAttribute('src'); img.hidden = true; }
        } else if (zone === '5') {
            this.element.querySelector('[data-plein="5"]').innerHTML =
                id ? `${echapper(nom)} <small>${echapper(code)}</small>` : '';
        } else {
            const img = this.element.querySelector(`[data-plein="${zone}"]`);
            if (id && tuile?.dataset.img) { img.src = tuile.dataset.img; img.alt = nom; img.hidden = false; } else { img.removeAttribute('src'); img.hidden = true; }
        }
    }

    marquerSelection() {
        this.element.querySelectorAll('.ac-tile').forEach((t) => {
            t.classList.toggle('is-selected', this.choixDe(t.dataset.type) === t.dataset.id);
        });
        const zone = this.zoneActive;
        if (zone && this.hasRetirerTarget) {
            // Rien à retirer sur une zone obligatoire vide ou une zone déjà à « 00 »
            const id = this.choixDe(zone);
            const estZero = zone === 'produit'
                ? this.meosParId[id]?.produit?.code === 'P.00'
                : !!this.element.querySelector(`.ac-tile[data-type="${zone}"][data-id="${id}"][data-code$=".00"]`);
            this.retirerTarget.hidden = !id || estZero;
        }
    }

    /* ── Lecture / écriture des champs Symfony ───────────── */

    caseNecessaire(id) {
        return this.element.querySelector(`input[type="checkbox"][name$="[necessaire][]"][value="${id}"]`);
    }

    casesDuType(type) {
        // Toutes les cases du type, y compris un élément désactivé déjà sur l'action
        return [...this.element.querySelectorAll(`input[type="checkbox"][name$="[necessaire][]"][data-type="${type}"]`)];
    }

    choixDe(zone) {
        if (zone === 'produit') return this.meoSelectTarget.value || null;
        const cochee = this.casesDuType(zone).find((c) => c.checked);
        return cochee ? cochee.value : null;
    }

    groupeActif() {
        return this.element.querySelector(`[data-groupe="${this.zoneActive}"]`);
    }

    /* ── Dessin MEO (même grille 2×2 que la fiche) ───────── */

    dessinMeo(meo) {
        if (!meo) return '';
        if (!meo.produit || meo.produit.code === 'P.00') {
            return '<div class="meo-mini-aucun">Pas de MEO produit</div>';
        }
        let couleur = '#ffffff';
        const c = (meo.produit.couleur || '').toLowerCase().trim();
        if (c.startsWith('#')) couleur = c; else if (COULEURS[c]) couleur = COULEURS[c];

        const img = (base, id) => (id ? `<img src="${base}${id}.png" alt="" onerror="this.style.display='none'">` : '');
        const eau = meo.contenant && meo.contenant.volumeEau !== null
            ? `${meo.contenant.volumeEau}${meo.contenant.uniteVolumeEau ? ' ' + meo.contenant.uniteVolumeEau : ''}` : '';
        const vol = meo.volume !== null ? `${meo.volume}${meo.uniteVolume ? ' ' + meo.uniteVolume : ''}` : '';

        return `
            <div class="meo-mini">
                <div class="meo-mini-col" style="background:${couleur};">
                    ${img(this.contenantValue, meo.contenant?.id)}
                    <span style="font-weight:700;color:#111;">${echapper(meo.produit.code)}${meo.moyenDosage ? '.' + echapper(meo.moyenDosage.code) : ''}</span>
                </div>
                <div class="meo-mini-col">
                    <span style="color:#888;font-size:.8em;">Eau</span>
                    <span style="font-weight:700;">${echapper(eau)}</span>
                </div>
                <div class="meo-mini-col">${img(this.dosageValue, meo.moyenDosage?.id)}</div>
                <div class="meo-mini-col meo-bas-droite">
                    <span style="font-weight:700;">${echapper(vol)}</span>
                    ${img(this.contactValue, meo.tempsContact?.id)}
                </div>
            </div>`;
    }
}
