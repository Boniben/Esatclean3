import { Controller } from '@hotwired/stimulus';

/**
 * Contrôleur Stimulus pour la section supports/actions du formulaire intervention.
 *
 * Responsabilités :
 * - Chargement AJAX des supports selon la zone sélectionnée
 * - Toggle sélection des supports (style tile-card)
 * - Drag-and-drop natif HTML5 pour réordonner les supports sélectionnés
 * - Barre de recherche pour ajouter des actions : cherche dans la tâche, les nécessaires et le produit
 * - Filtres par code (T, SUP, P = produit, MAT, REU, ACC, CON) qui ne montrent que les choix possibles
 * - Checkboxes pour associer chaque action aux supports sélectionnés
 * - Sérialisation JSON dans un champ hidden pour soumission au serveur
 */
export default class extends Controller {
    static targets = [
        'zone',
        'supportsSection',
        'supportsGrid',
        'actionsSection',
        'actionSearch',
        'actionDropdown',
        'filterChips',
        'actionsList',
        'hiddenData',
    ];

    static values = {
        supportsUrl: String,
        actions: Array,
        initialData: String,
        initialZoneId: String,
        pictoUrl: String,
        contenantUrl: String,
        moyenDosageUrl: String,
        tempsContactUrl: String,
        typeSupportPictoUrl: String,
    };

    // État interne
    allSupports = [];        // [{id, nom, type_support_id}] depuis l'API
    selectedSupports = [];   // [{supportClientId, orderPosition, nom}]
    addedActions = [];       // [{actionsId, label, tache, necessaires, meo, suppInterPositions, orderPosition}]
    activeFilters = [];      // codes de nécessaires actifs (ex: ['t.3', 'SUP.1'])
    searchWords = [];        // mots validés (Rechercher / Entrée), cumulés : ['désinfecter', 'microfibre']
    dragSrcId = null;
    isDragging = false;
    dragActionSrcPos = null;
    isDraggingAction = false;

    connect() {
        // Pré-charger les données en mode édition
        const initial = this.initialDataValue;
        if (initial && initial !== 'null' && initial !== '') {
            try {
                const parsed = JSON.parse(initial);
                this.selectedSupports = (parsed.supports || []).map(s => ({
                    supportClientId: s.support_client_id,
                    orderPosition: s.order_position,
                    nom: s.nom || '',
                }));
                this.addedActions = (parsed.actions || []).map((a, idx) => {
                    const full = this.actionsValue.find(av => av.id === a.actionsId) || {};
                    return {
                        actionsId: a.actionsId,
                        label: full.label || a.label || ('Action #' + a.actionsId),
                        tache: full.tache || a.tache || null,
                        necessaires: full.necessaires || a.necessaires || [],
                        meo: full.meo || a.meo || null,
                        suppInterPositions: [...(a.suppInterPositions || [])],
                        orderPosition: a.orderPosition || (idx + 1),
                        frequence: a.frequence || '',
                    };
                });
                this._renumeroterSupports();
            } catch (e) {
                console.error('supp_inter: erreur parsing initialData', e);
            }
        }

        // Charger les supports si une zone est déjà sélectionnée
        const zoneId = this.hasZoneTarget ? this.zoneTarget.value : this.initialZoneIdValue;
        if (zoneId) {
            this.loadSupports(zoneId);
        }

        // Rendre les chips de filtre (dépendent uniquement de actionsValue)
        this.renderFilterSelects();
    }

    /**
     * Remet les supports de la fiche à 1, 2, 3… et fait suivre les actions associées.
     * Une fiche enregistrée peut avoir des trous (support archivé retiré) : sans cela,
     * déplacer, ajouter ou retirer un support décalerait les associations.
     */
    _renumeroterSupports() {
        this.selectedSupports.sort((a, b) => a.orderPosition - b.orderPosition);
        const nouvelles = new Map();
        this.selectedSupports.forEach((s, i) => {
            nouvelles.set(s.orderPosition, i + 1);
            s.orderPosition = i + 1;
        });
        this.addedActions.forEach(a => {
            a.suppInterPositions = a.suppInterPositions.filter(p => nouvelles.has(p)).map(p => nouvelles.get(p));
        });
    }

    onZoneChange(event) {
        const zoneId = event.target.value;
        // Réinitialiser l'état
        this.selectedSupports = [];
        this.addedActions = [];
        this.allSupports = [];
        this.activeFilters = [];
        this.searchWords = [];
        this.serialize();
        this.renderFilterSelects();

        if (zoneId) {
            this.loadSupports(zoneId);
        } else {
            this.hideSections();
        }
    }

    async loadSupports(zoneId) {
        try {
            const url = this.supportsUrlValue.replace('__ZONE_ID__', zoneId);
            const response = await fetch(url);
            this.allSupports = await response.json();

            // En mode édition, les noms peuvent manquer dans selectedSupports → les remplir
            this.selectedSupports.forEach(sel => {
                if (!sel.nom) {
                    const found = this.allSupports.find(s => s.id === sel.supportClientId);
                    if (found) sel.nom = found.nom;
                }
            });

            this.renderSupportsGrid();
            this.showSupportsSection();

            if (this.selectedSupports.length > 0) {
                this.renderActionsList();
                this.showActionsSection();
            }
        } catch (e) {
            console.error('supp_inter: erreur chargement supports', e);
        }
    }

    // ─── Rendu de la grille de supports ────────────────────────────────────────

    renderSupportsGrid() {
        const grid = this.supportsGridTarget;
        grid.innerHTML = '';

        // Supports sélectionnés en premier (triés par position)
        const sortedSelected = [...this.selectedSupports].sort((a, b) => a.orderPosition - b.orderPosition);
        for (const sel of sortedSelected) {
            const support = this.allSupports.find(s => s.id === sel.supportClientId);
            if (support) {
                grid.appendChild(this.createSupportCard(support, true, sel.orderPosition));
            }
        }

        // Supports non sélectionnés
        for (const support of this.allSupports) {
            if (!this.selectedSupports.some(s => s.supportClientId === support.id)) {
                grid.appendChild(this.createSupportCard(support, false, null));
            }
        }

        this.serialize();
    }

    createSupportCard(support, selected, position) {
        const card = document.createElement('div');
        card.className = 'tile-item supp-card' + (selected ? ' selected' : '');
        card.dataset.supportId = support.id;
        card.style.cssText += 'display:flex;flex-direction:column;align-items:center;gap:0.3rem;padding:0.5rem;';

        if (support.picto) {
            const img = document.createElement('img');
            img.src = this.typeSupportPictoUrlValue + support.picto;
            img.alt = support.nom;
            img.style.cssText = 'width:40px;height:40px;object-fit:contain;pointer-events:none;';
            img.onerror = () => { img.style.display = 'none'; };
            card.appendChild(img);
        }

        const nameSpan = document.createElement('span');
        nameSpan.textContent = support.nom;
        nameSpan.style.cssText = 'font-size:0.78rem;text-align:center;';
        card.appendChild(nameSpan);

        if (selected && position !== null) {
            const badge = document.createElement('span');
            badge.className = 'supp-position-badge';
            badge.textContent = '⠿ ' + position;
            card.appendChild(badge);

            card.setAttribute('draggable', 'true');
            card.addEventListener('dragstart', this._onDragStart.bind(this));
            card.addEventListener('dragover', this._onDragOver.bind(this));
            card.addEventListener('dragleave', this._onDragLeave.bind(this));
            card.addEventListener('drop', this._onDrop.bind(this));
            card.addEventListener('dragend', this._onDragEnd.bind(this));
        }

        card.addEventListener('click', () => {
            if (this.isDragging) return;
            this.toggleSupport(support.id, support.nom);
        });

        return card;
    }

    toggleSupport(supportId, nom) {
        const idx = this.selectedSupports.findIndex(s => s.supportClientId === supportId);

        if (idx >= 0) {
            // Désélectionner
            const removedPos = this.selectedSupports[idx].orderPosition;
            this.selectedSupports.splice(idx, 1);

            // Renommer les positions restantes
            this.selectedSupports.sort((a, b) => a.orderPosition - b.orderPosition);
            this.selectedSupports.forEach((s, i) => { s.orderPosition = i + 1; });

            // Mettre à jour les positions dans les actions
            this.addedActions.forEach(a => {
                a.suppInterPositions = a.suppInterPositions
                    .filter(p => p !== removedPos)
                    .map(p => p > removedPos ? p - 1 : p);
            });
            // Supprimer les actions qui n'ont plus aucun support
            this.addedActions = this.addedActions.filter(a => a.suppInterPositions.length > 0);
        } else {
            // Sélectionner à la fin
            const newPos = this.selectedSupports.length + 1;
            this.selectedSupports.push({ supportClientId: supportId, orderPosition: newPos, nom });
        }

        this.renderSupportsGrid();
        this.renderActionsList();

        if (this.selectedSupports.length > 0) {
            this.showActionsSection();
        } else {
            this.hideActionsSection();
        }
    }

    // ─── Drag-and-drop ─────────────────────────────────────────────────────────

    _onDragStart(event) {
        this.isDragging = true;
        this.dragSrcId = parseInt(event.currentTarget.dataset.supportId);
        event.dataTransfer.effectAllowed = 'move';
    }

    _onDragOver(event) {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        event.currentTarget.classList.add('drag-over');
    }

    _onDragLeave(event) {
        event.currentTarget.classList.remove('drag-over');
    }

    _onDrop(event) {
        event.stopPropagation();
        const targetEl = event.currentTarget;
        targetEl.classList.remove('drag-over');

        const tgtId = parseInt(targetEl.dataset.supportId);
        if (this.dragSrcId === tgtId) return;

        const srcIdx = this.selectedSupports.findIndex(s => s.supportClientId === this.dragSrcId);
        const tgtIdx = this.selectedSupports.findIndex(s => s.supportClientId === tgtId);
        if (srcIdx < 0 || tgtIdx < 0) return;

        // Positions avant échange
        const srcOldPos = this.selectedSupports[srcIdx].orderPosition;
        const tgtOldPos = this.selectedSupports[tgtIdx].orderPosition;

        // Échanger les supports dans le tableau
        [this.selectedSupports[srcIdx], this.selectedSupports[tgtIdx]] =
            [this.selectedSupports[tgtIdx], this.selectedSupports[srcIdx]];

        this.selectedSupports.forEach((s, i) => { s.orderPosition = i + 1; });

        const srcNewPos = this.selectedSupports[tgtIdx].orderPosition;
        const tgtNewPos = this.selectedSupports[srcIdx].orderPosition;

        // Mettre à jour les positions dans les actions
        this.addedActions.forEach(a => {
            a.suppInterPositions = a.suppInterPositions.map(p => {
                if (p === srcOldPos) return srcNewPos;
                if (p === tgtOldPos) return tgtNewPos;
                return p;
            });
        });

        this.renderSupportsGrid();
        this.renderActionsList();
    }

    _onDragEnd(event) {
        event.currentTarget.classList.remove('drag-over');
        // Délai pour éviter que le clic post-drag ne déclenche toggleSupport
        setTimeout(() => { this.isDragging = false; }, 50);
        this.dragSrcId = null;
    }

    // ─── Recherche + filtres (préselection) ────────────────────────────────────
    //
    // La barre cherche dans TOUT le contenu d'une action : tâche, support,
    // matériel, réutilisable, accessoire, consommable et produit (nom + code).
    // Plusieurs mots = tous doivent être trouvés (ex. « laver vitre »).
    // Les listes de filtres ne montrent que les choix encore possibles, avec
    // le nombre d'actions, et les cartes s'affichent dès qu'un filtre est choisi.

    static GROUP_ORDER = ['T', 'SUP', 'P', 'CNT', 'MAT', 'REU', 'ACC', 'CON'];
    static GROUP_LABELS = { T: 'Tâche', SUP: 'Support', P: 'Produit', CNT: 'Contenant', MAT: 'Matériel', REU: 'Réutilisable', ACC: 'Accessoire', CON: 'Consommable' };
    static DROPDOWN_LIMIT = 40;

    _norm(str) {
        return String(str || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    }

    _prefix(code) {
        return String(code).split('.')[0].toUpperCase();
    }

    /** Produit réel de l'action (hors « Pas de produit »), au format nécessaire. */
    _produitOf(action) {
        const m = action.meo;
        if (!m || !m.produit_code || m.produit_code === 'P.00') return null;
        return { code: m.produit_code, nom: m.produit_nom || m.produit_code, type_nom: 'produit' };
    }

    /** Contenant de mise en œuvre de l'action (code interne CNT.<id>). */
    _contenantOf(action) {
        const m = action.meo;
        if (!m || !m.contenant_id) return null;
        return { code: 'CNT.' + m.contenant_id, nom: m.contenant_nom || ('Contenant ' + m.contenant_id), type_nom: 'contenant' };
    }

    /** Tous les éléments filtrables d'une action : tâche + nécessaires + produit + contenant. */
    _itemsOf(action) {
        const items = [];
        if (action.tache) items.push({ code: action.tache.code, nom: action.tache.nom, type_nom: 'tâche' });
        (action.necessaires || []).forEach(n => items.push(n));
        const p = this._produitOf(action);
        if (p) items.push(p);
        const c = this._contenantOf(action);
        if (c) items.push(c);
        return items;
    }

    /** Nom lisible d'un code (tâche, nécessaire ou produit). */
    _nomOf(code) {
        for (const a of this.actionsValue) {
            const found = this._itemsOf(a).find(i => i.code === code);
            if (found) return found.nom || code;
        }
        return code;
    }

    _codesOf(action) {
        return this._itemsOf(action).map(i => i.code);
    }

    /** Mots recherchés : les mots validés + ce qui est en cours de frappe. */
    _searchTerms() {
        const q = this.hasActionSearchTarget ? this._norm(this.actionSearchTarget.value) : '';
        return [...this.searchWords, q].map(w => this._norm(w)).join(' ').split(/\s+/).filter(Boolean);
    }

    /** Valide le mot tapé : il devient une étiquette et la barre se vide pour affiner. */
    _lockSearchWord() {
        if (!this.hasActionSearchTarget) return;
        const word = this.actionSearchTarget.value.trim();
        if (word && !this.searchWords.some(w => this._norm(w) === this._norm(word))) {
            this.searchWords.push(word);
        }
        this.actionSearchTarget.value = '';
    }

    _removeSearchWord(word) {
        this.searchWords = this.searchWords.filter(w => w !== word);
        this._refreshSearch();
    }

    /** Vrai si chaque mot recherché est présent quelque part dans l'action. */
    _matchesSearch(action, terms) {
        if (terms.length === 0) return true;
        const hay = this._itemsOf(action).map(i => this._norm(i.nom) + ' ' + this._norm(i.code)).join(' | ');
        return terms.every(t => hay.includes(t));
    }

    /** Vrai si l'action respecte les filtres actifs (en ignorant éventuellement un groupe). */
    _matchesFilters(action, ignorePrefix = null) {
        const codes = this._codesOf(action);
        return this.activeFilters.every(fc => this._prefix(fc) === ignorePrefix || codes.includes(fc));
    }

    /** Actions pas encore ajoutées à la fiche. */
    _availableActions() {
        return this.actionsValue.filter(a => !this.addedActions.some(added => added.actionsId === a.id));
    }

    /** Actions qui correspondent à la recherche ET aux filtres. */
    _getFilteredPool() {
        const terms = this._searchTerms();
        return this._availableActions().filter(a => this._matchesFilters(a) && this._matchesSearch(a, terms));
    }

    /**
     * Groupes de filtres avec, pour chaque choix, le nombre d'actions encore
     * possibles compte tenu de la recherche et des AUTRES filtres.
     */
    _buildNecessaireGroups() {
        const terms = this._searchTerms();
        const base = this._availableActions().filter(a => this._matchesSearch(a, terms));
        const groups = {};

        base.forEach(action => {
            this._itemsOf(action).forEach(item => {
                const prefix = this._prefix(item.code);
                if (!groups[prefix]) {
                    const fallback = item.type_nom ? item.type_nom.charAt(0).toUpperCase() + item.type_nom.slice(1) : prefix;
                    groups[prefix] = { label: this.constructor.GROUP_LABELS[prefix] || fallback, counts: {} };
                }
                if (!this._matchesFilters(action, prefix)) return;
                const g = groups[prefix].counts;
                if (!g[item.code]) g[item.code] = { code: item.code, nom: item.nom || item.code, count: 0 };
                g[item.code].count++;
            });
        });

        // Un filtre actif reste toujours visible dans sa liste, même à 0
        this.activeFilters.forEach(code => {
            const g = groups[this._prefix(code)];
            if (g && !g.counts[code]) g.counts[code] = { code, nom: this._nomOf(code), count: 0 };
        });

        const sorted = {};
        const order = this.constructor.GROUP_ORDER;
        [...order, ...Object.keys(groups).filter(p => !order.includes(p))].forEach(p => {
            if (!groups[p]) return;
            const items = Object.values(groups[p].counts);
            // Choix actif en premier, « pas de … » en dernier, puis ordre alphabétique
            const rank = i => (this.activeFilters.includes(i.code) ? 0 : (/^pas d/i.test(i.nom) ? 2 : 1));
            items.sort((a, b) => rank(a) - rank(b) || a.nom.localeCompare(b.nom, 'fr'));
            sorted[p] = { label: groups[p].label, items };
        });
        return sorted;
    }

    _toggleFilter(code) {
        const prefix = this._prefix(code);
        const wasActive = this.activeFilters.includes(code);
        // Un seul choix par groupe
        this.activeFilters = this.activeFilters.filter(c => this._prefix(c) !== prefix);
        if (!wasActive) this.activeFilters.push(code);
        this._refreshSearch();
    }

    clearFilters() {
        this.activeFilters = [];
        this.searchWords = [];
        if (this.hasActionSearchTarget) this.actionSearchTarget.value = '';
        this._refreshSearch();
    }

    renderFilterSelects() {
        if (!this.hasFilterChipsTarget) return;
        const container = this.filterChipsTarget;
        container.innerHTML = '';

        const groups = this._buildNecessaireGroups();

        // Rappel des filtres actifs
        if (this.activeFilters.length > 0 || this.searchWords.length > 0) {
            const bar = document.createElement('div');
            bar.className = 'filter-active-bar';
            const title = document.createElement('span');
            title.className = 'filter-active-title';
            title.textContent = 'Filtres :';
            bar.appendChild(title);
            this.searchWords.forEach(word => {
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'filter-active-chip filter-active-chip--search';
                chip.title = 'Retirer ce mot';
                chip.textContent = 'Recherche : ' + word + '  ✕';
                chip.addEventListener('click', () => this._removeSearchWord(word));
                bar.appendChild(chip);
            });
            this.activeFilters.forEach(code => {
                const prefix = this._prefix(code);
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'filter-active-chip';
                chip.title = 'Retirer ce filtre';
                chip.textContent = (this.constructor.GROUP_LABELS[prefix] || prefix) + ' : ' + this._nomOf(code) + '  ✕';
                chip.addEventListener('click', () => this._toggleFilter(code));
                bar.appendChild(chip);
            });
            const reset = document.createElement('button');
            reset.type = 'button';
            reset.className = 'filter-reset-btn';
            reset.textContent = 'Tout effacer';
            reset.addEventListener('click', () => this.clearFilters());
            bar.appendChild(reset);
            container.appendChild(bar);
        }

        const row = document.createElement('div');
        row.className = 'filter-selects-row';

        Object.entries(groups).forEach(([prefix, group]) => {
            const groupDiv = document.createElement('div');
            groupDiv.className = 'filter-select-group';

            const label = document.createElement('div');
            label.className = 'filter-select-label';
            label.textContent = group.label;
            const nb = document.createElement('span');
            nb.className = 'filter-select-count';
            nb.textContent = group.items.length;
            label.appendChild(nb);
            groupDiv.appendChild(label);

            const list = document.createElement('div');
            list.className = 'filter-list';

            if (group.items.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'filter-list-empty';
                empty.textContent = 'Aucun choix';
                list.appendChild(empty);
            }

            group.items.forEach(item => {
                const itemEl = document.createElement('div');
                itemEl.className = 'filter-list-item' + (this.activeFilters.includes(item.code) ? ' active' : '');
                itemEl.dataset.code = item.code;
                itemEl.title = item.nom;
                const nom = document.createElement('span');
                nom.className = 'filter-list-nom';
                nom.textContent = item.nom;
                const count = document.createElement('span');
                count.className = 'filter-list-count';
                count.textContent = item.count;
                itemEl.append(nom, count);
                itemEl.addEventListener('click', () => this._toggleFilter(item.code));
                list.appendChild(itemEl);
            });

            groupDiv.appendChild(list);
            row.appendChild(groupDiv);
        });

        container.appendChild(row);
    }

    // ─── Recherche d'actions ────────────────────────────────────────────────────

    /** Met à jour filtres + cartes après une saisie ou un clic sur un filtre. */
    _refreshSearch() {
        this.renderFilterSelects();
        if (this._searchTerms().length > 0 || this.activeFilters.length > 0) {
            this._applySearch();
        } else {
            this.hideDropdown();
        }
    }

    _applySearch() {
        const terms = this._searchTerms();
        const filtered = this._getFilteredPool();
        const q = terms.join(' ');

        // Tâche qui commence par la recherche, puis tâche qui la contient, puis le reste
        const score = a => {
            const t = this._norm(a.tache ? a.tache.nom : a.label);
            if (!q) return 2;
            if (t.startsWith(q)) return 0;
            if (terms.every(w => t.includes(w))) return 1;
            return 2;
        };
        filtered.sort((a, b) => score(a) - score(b) || a.label.localeCompare(b.label, 'fr'));

        this.showDropdown(filtered, terms);
    }

    onActionSearch() {
        this._lockSearchWord();
        this._refreshSearch();
        if (this.hasActionSearchTarget) this.actionSearchTarget.focus();
    }

    onActionSearchInput() {
        this._refreshSearch();
    }

    onActionSearchKeydown(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            this.onActionSearch();
        } else if (event.key === 'Escape') {
            this.hideDropdown();
        }
    }

    /** Où la recherche a été trouvée, quand ce n'est pas dans le nom de la tâche. */
    _matchHint(action, terms) {
        if (terms.length === 0) return '';
        const tache = this._norm(action.tache ? action.tache.nom : action.label);
        if (terms.every(t => tache.includes(t))) return '';
        const hits = this._itemsOf(action)
            .filter(i => i.type_nom !== 'tâche' && terms.some(t => (this._norm(i.nom) + ' ' + this._norm(i.code)).includes(t)));
        if (hits.length === 0) return '';
        const h = hits[0];
        const lab = this.constructor.GROUP_LABELS[this._prefix(h.code)] || h.type_nom;
        return lab + ' : ' + h.nom;
    }

    showDropdown(actions, terms = []) {
        const dropdown = this.actionDropdownTarget;
        dropdown.innerHTML = '';

        const head = document.createElement('div');
        head.className = 'action-dropdown-head';
        const limit = this.constructor.DROPDOWN_LIMIT;
        head.textContent = actions.length === 0
            ? 'Aucune action trouvée'
            : actions.length + (actions.length > 1 ? ' actions trouvées' : ' action trouvée')
              + (actions.length > limit ? ' — ' + limit + ' affichées, affinez avec un filtre' : '')
              + ' · cliquez une carte pour l\'ajouter';
        dropdown.appendChild(head);

        // Bouton de fermeture (croix rouge en haut à droite)
        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'action-dropdown-close';
        closeBtn.title = 'Fermer';
        closeBtn.textContent = '✕';
        closeBtn.addEventListener('click', () => this.hideDropdown());
        dropdown.appendChild(closeBtn);

        if (actions.length > 0) {
            const grid = document.createElement('div');
            grid.className = 'action-dropdown-grid';

            actions.slice(0, limit).forEach(action => {
                const item = document.createElement('div');
                item.className = 'action-dropdown-picto-item';
                item.title = this._itemsOf(action).filter(i => !/^pas d/i.test(i.nom)).map(i => i.nom).join(' · ');
                item.appendChild(this._buildPictoCard(action));
                const hint = this._matchHint(action, terms);
                if (hint) {
                    const h = document.createElement('div');
                    h.className = 'action-dropdown-match';
                    h.textContent = hint;
                    item.appendChild(h);
                }
                item.addEventListener('click', () => {
                    this.addAction(action);
                });
                grid.appendChild(item);
            });

            dropdown.appendChild(grid);
        }

        dropdown.style.display = 'block';
    }

    hideDropdown() {
        if (this.hasActionDropdownTarget) {
            this.actionDropdownTarget.style.display = 'none';
        }
    }

    addAction(action) {
        if (this.addedActions.some(a => a.actionsId === action.id)) return;
        const newPos = this.addedActions.length + 1;
        this.addedActions.push({
            actionsId: action.id,
            label: action.label,
            tache: action.tache || null,
            necessaires: action.necessaires || [],
            meo: action.meo || null,
            suppInterPositions: [],
            orderPosition: newPos,
            frequence: '',
        });
        // On garde la recherche et les filtres : la carte ajoutée disparaît de la
        // liste, et on peut enchaîner avec les autres actions de la préselection.
        this.renderActionsList();
        this._refreshSearch();
        this.serialize();
    }

    removeAction(actionsId) {
        this.addedActions = this.addedActions.filter(a => a.actionsId !== actionsId);
        // Renuméroter
        this.addedActions.sort((a, b) => a.orderPosition - b.orderPosition);
        this.addedActions.forEach((a, i) => { a.orderPosition = i + 1; });
        this.renderActionsList();
        this.serialize();
        // L'action retirée redevient disponible dans la recherche
        if (this.hasActionDropdownTarget && this.actionDropdownTarget.style.display !== 'none') {
            this._refreshSearch();
        } else {
            this.renderFilterSelects();
        }
    }

    toggleActionSupport(actionsId, position) {
        const action = this.addedActions.find(a => a.actionsId === actionsId);
        if (!action) return;
        const idx = action.suppInterPositions.indexOf(position);
        if (idx >= 0) {
            action.suppInterPositions.splice(idx, 1);
        } else {
            action.suppInterPositions.push(position);
        }
        this.serialize();
    }

    // ─── Rendu de la liste des actions ─────────────────────────────────────────

    renderActionsList() {
        if (!this.hasActionsListTarget) return;
        const list = this.actionsListTarget;
        list.innerHTML = '';

        if (this.addedActions.length === 0) {
            return;
        }

        const sortedSelected = [...this.selectedSupports].sort((a, b) => a.orderPosition - b.orderPosition);
        const sortedActions = [...this.addedActions].sort((a, b) => a.orderPosition - b.orderPosition);

        sortedActions.forEach(action => {
            const row = document.createElement('div');
            row.className = 'action-row';
            row.dataset.actionId = action.actionsId;
            row.setAttribute('draggable', 'true');

            // Poignée de drag + badge numéro
            const dragHandle = document.createElement('div');
            dragHandle.className = 'action-drag-handle';
            dragHandle.innerHTML = `<span class="action-order-badge">${action.orderPosition}</span><span class="drag-dots">⠿</span>`;
            row.appendChild(dragHandle);

            // En-tête de l'action : carte picto
            const header = document.createElement('div');
            header.className = 'action-row-header';
            header.appendChild(this._buildPictoCard(action));

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'action-remove-btn';
            removeBtn.title = 'Retirer cette action';
            removeBtn.textContent = '✕';
            removeBtn.addEventListener('click', () => this.removeAction(action.actionsId));
            header.appendChild(removeBtn);
            row.appendChild(header);

            // Checkboxes par support sélectionné
            const checksDiv = document.createElement('div');
            checksDiv.className = 'action-support-checks';

            const assocLabel = document.createElement('span');
            assocLabel.className = 'action-associate-label';
            assocLabel.textContent = 'Associer à :';
            checksDiv.appendChild(assocLabel);

            sortedSelected.forEach(sel => {
                const label = document.createElement('label');
                label.className = 'action-support-check';

                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.checked = action.suppInterPositions.includes(sel.orderPosition);
                cb.addEventListener('change', () => {
                    this.toggleActionSupport(action.actionsId, sel.orderPosition);
                });

                label.appendChild(cb);
                const txt = document.createElement('span');
                txt.textContent = sel.nom;
                label.appendChild(txt);
                checksDiv.appendChild(label);
            });

            row.appendChild(checksDiv);

            // Champ fréquence
            const freqDiv = document.createElement('div');
            freqDiv.className = 'action-frequence-wrap';

            const freqInput = document.createElement('input');
            freqInput.type = 'text';
            freqInput.className = 'action-frequence-input';
            freqInput.placeholder = 'Fréquence (ex: 1 fois/mois)';
            freqInput.value = action.frequence || '';
            freqInput.addEventListener('input', (e) => {
                action.frequence = e.target.value;
                this.serialize();
            });
            freqDiv.appendChild(freqInput);
            row.appendChild(freqDiv);

            // Drag & drop handlers
            row.addEventListener('dragstart', this._onActionDragStart.bind(this));
            row.addEventListener('dragover', this._onActionDragOver.bind(this));
            row.addEventListener('dragleave', this._onActionDragLeave.bind(this));
            row.addEventListener('drop', this._onActionDrop.bind(this));
            row.addEventListener('dragend', this._onActionDragEnd.bind(this));

            list.appendChild(row);
        });
    }

    // ─── Drag-and-drop actions ──────────────────────────────────────────────────

    _onActionDragStart(event) {
        this.isDraggingAction = true;
        this.dragActionSrcPos = parseInt(event.currentTarget.dataset.actionId);
        event.dataTransfer.effectAllowed = 'move';
        event.currentTarget.classList.add('action-dragging');
    }

    _onActionDragOver(event) {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        event.currentTarget.classList.add('action-drag-over');
    }

    _onActionDragLeave(event) {
        event.currentTarget.classList.remove('action-drag-over');
    }

    _onActionDrop(event) {
        event.stopPropagation();
        const targetEl = event.currentTarget;
        targetEl.classList.remove('action-drag-over');

        const tgtId = parseInt(targetEl.dataset.actionId);
        if (this.dragActionSrcPos === tgtId) return;

        const srcIdx = this.addedActions.findIndex(a => a.actionsId === this.dragActionSrcPos);
        const tgtIdx = this.addedActions.findIndex(a => a.actionsId === tgtId);
        if (srcIdx < 0 || tgtIdx < 0) return;

        // Échanger les positions
        const srcPos = this.addedActions[srcIdx].orderPosition;
        const tgtPos = this.addedActions[tgtIdx].orderPosition;
        this.addedActions[srcIdx].orderPosition = tgtPos;
        this.addedActions[tgtIdx].orderPosition = srcPos;

        this.renderActionsList();
        this.serialize();
    }

    _onActionDragEnd(event) {
        event.currentTarget.classList.remove('action-dragging');
        event.currentTarget.classList.remove('action-drag-over');
        setTimeout(() => { this.isDraggingAction = false; }, 50);
        this.dragActionSrcPos = null;
    }

    // ─── Rendu carte picto action ───────────────────────────────────────────────

    _buildPictoCard(action) {
        const card = document.createElement('div');
        card.className = 'action-picto-card';

        // Section haute : nom tâche + picto tâche
        const top = document.createElement('div');
        top.className = 'action-picto-top';

        if (action.tache) {
            const nom = document.createElement('div');
            nom.className = 'action-picto-tache-nom';
            nom.textContent = action.tache.nom;
            top.appendChild(nom);

            const img = document.createElement('img');
            img.src = this.pictoUrlValue + action.tache.code + '.png';
            img.onerror = () => { img.style.display = 'none'; };
            img.className = 'action-picto-tache-img';
            top.appendChild(img);
        } else {
            const nom = document.createElement('div');
            nom.className = 'action-picto-tache-nom';
            nom.textContent = action.label;
            top.appendChild(nom);
        }
        card.appendChild(top);

        // Section basse : 4 slots fixes (matériel/réutilisable/accessoire/consommable) + carte MEO
        const bottom = document.createElement('div');
        bottom.className = 'action-picto-bottom';

        // Catégoriser les nécessaires par type_id (1=matériel, 2=réutilisable, 3=accessoire, 6=consommable)
        const slots = { 1: null, 2: null, 3: null, 6: null };
        (action.necessaires || []).forEach(nec => {
            if (slots.hasOwnProperty(nec.type_id) && slots[nec.type_id] === null) {
                slots[nec.type_id] = nec;
            }
        });

        const grid = document.createElement('div');
        grid.className = 'action-picto-grid';
        [1, 2, 3, 6].forEach(typeId => {
            const cell = document.createElement('div');
            cell.className = 'action-picto-nec-cell';
            const nec = slots[typeId];
            if (nec) {
                const filename = typeId === 6 ? '_' + nec.code : nec.code;
                const img = document.createElement('img');
                img.src = this.pictoUrlValue + filename + '.png';
                img.onerror = () => { img.style.display = 'none'; };
                img.alt = nec.nom || '';
                cell.appendChild(img);
            }
            grid.appendChild(cell);
        });
        bottom.appendChild(grid);

        // Carte MEO toujours présente (vide si pas de produit réel)
        const hasRealMeo = action.meo && action.meo.produit_code && action.meo.produit_code !== 'P.00';
        if (hasRealMeo) {
            bottom.appendChild(this._buildMeoCard(action.meo));
        } else {
            const emptyMeo = document.createElement('div');
            emptyMeo.className = 'action-picto-meo-empty';
            bottom.appendChild(emptyMeo);
        }

        card.appendChild(bottom);
        return card;
    }

    _buildMeoCard(meo) {
        const colorMap = {
            'vert': '#22c55e', 'rouge': '#ef4444', 'bleu': '#3b82f6',
            'jaune': '#f4d40b', 'orange': '#fb923c', 'violet': '#a855f7',
            'rose': '#ec4899', 'noir': '#111827', 'blanc': '#ffffff',
            'gris': '#9ca3af', 'marron': '#92400e',
        };
        let bg = '#ffffff';
        if (meo.produit_couleur) {
            const c = meo.produit_couleur.toLowerCase().trim();
            bg = c.startsWith('#') ? c : (colorMap[c] || '#ffffff');
        }

        const div = document.createElement('div');
        div.className = 'action-picto-meo';
        div.style.background = '#fff';

        const contenantImg = meo.contenant_id
            ? `<img src="${this.contenantUrlValue}${meo.contenant_id}.png" onerror="this.style.display='none'" style="max-width:16px;max-height:16px;">`
            : '';
        const moyenImg = meo.moyen_dosage_id
            ? `<img src="${this.moyenDosageUrlValue}${meo.moyen_dosage_id}.png" onerror="this.style.display='none'" style="max-width:20px;max-height:20px;">`
            : '';
        const tcImg = meo.temps_contact_id
            ? `<img src="${this.tempsContactUrlValue}${meo.temps_contact_id}.png" onerror="this.style.display='none'" style="max-width:16px;max-height:16px;">`
            : '';

        div.innerHTML = `
            <div style="display:flex;">
                <div style="width:50%;padding:2px;border-right:1px solid #4b5563;background:${bg};display:flex;flex-direction:column;justify-content:space-between;align-items:center;">
                    ${contenantImg}
                    <span style="font-size:7px;font-weight:700;text-align:center;color:#111;line-height:1;">${meo.produit_code || ''}${meo.moyen_dosage_code ? '.' + meo.moyen_dosage_code : ''}</span>
                </div>
                <div style="width:50%;padding:2px;display:flex;flex-direction:column;justify-content:center;align-items:center;">
                    <span style="font-size:6px;color:#6b7280;line-height:1;">Eau</span>
                    <span style="font-size:7px;font-weight:700;line-height:1;">${meo.volume_eau || ''}</span>
                </div>
            </div>
            <div style="display:flex;border-top:1px solid #4b5563;">
                <div style="width:50%;padding:2px;border-right:1px solid #4b5563;display:flex;align-items:center;justify-content:center;">${moyenImg}</div>
                <div style="width:50%;display:flex;flex-direction:column;">
                    <div style="flex:1;padding:2px;display:flex;align-items:center;justify-content:center;">
                        <span style="font-size:7px;font-weight:700;line-height:1;">${meo.volume_produit != null ? meo.volume_produit : ''}</span>
                    </div>
                    <div style="flex:1;padding:2px;display:flex;align-items:center;justify-content:center;">${tcImg}</div>
                </div>
            </div>`;
        return div;
    }

    // ─── Sérialisation ─────────────────────────────────────────────────────────

    serialize() {
        if (!this.hasHiddenDataTarget) return;

        const data = {
            supports: this.selectedSupports
                .sort((a, b) => a.orderPosition - b.orderPosition)
                .map(s => ({
                    support_client_id: s.supportClientId,
                    order_position: s.orderPosition,
                })),
            actions: [...this.addedActions]
                .sort((a, b) => a.orderPosition - b.orderPosition)
                .map(a => ({
                    actions_id: a.actionsId,
                    ordre: a.orderPosition,
                    frequence: a.frequence || null,
                    supp_inter_positions: [...a.suppInterPositions],
                })),
        };

        this.hiddenDataTarget.value = JSON.stringify(data);
    }

    // ─── Visibilité des sections ────────────────────────────────────────────────

    showSupportsSection() {
        if (this.hasSupportsSectionTarget) {
            this.supportsSectionTarget.style.display = '';
        }
    }

    showActionsSection() {
        if (this.hasActionsSectionTarget) {
            this.actionsSectionTarget.style.display = '';
        }
    }

    hideActionsSection() {
        if (this.hasActionsSectionTarget) {
            this.actionsSectionTarget.style.display = 'none';
        }
    }

    hideSections() {
        if (this.hasSupportsSectionTarget) {
            this.supportsSectionTarget.style.display = 'none';
            if (this.hasSupportsGridTarget) this.supportsGridTarget.innerHTML = '';
        }
        this.hideActionsSection();
        if (this.hasActionsListTarget) this.actionsListTarget.innerHTML = '';
    }
}
