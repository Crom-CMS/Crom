/*
 * Crom control panel behaviour. Alpine.js is provided by Livewire; components
 * are registered on "alpine:init" so this file must load before Livewire's script.
 */

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

async function request(url, { method = 'GET', body = null, query = null } = {}) {
    const target = new URL(url, window.location.origin);

    if (query) {
        Object.entries(query).forEach(([key, value]) => {
            if (Array.isArray(value)) {
                value.forEach((item) => target.searchParams.append(`${key}[]`, item));
            } else if (value !== null && value !== undefined) {
                target.searchParams.set(key, value);
            }
        });
    }

    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' };

    if (body && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(body);
    }

    const response = await fetch(target, { method, headers, body, credentials: 'same-origin' });
    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
        const error = new Error(firstError || data.message || `Request failed (${response.status})`);
        error.errors = data.errors || {};
        throw error;
    }

    return data;
}

const Crom = {
    request,

    slugify(value) {
        return String(value ?? '')
            .normalize('NFKD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/&/g, ' and ')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    },

    /** Evaluate a blueprint "if" condition ({ field: value } or { field: [a, b] }) against form values. */
    when(values, conditions) {
        return Object.entries(conditions || {}).every(([path, expected]) => {
            const actual = path.split('.').reduce((carry, key) => (carry == null ? undefined : carry[key]), values);
            const matches = (candidate) => candidate == actual || (typeof candidate === 'boolean' && candidate === Boolean(actual));

            return Array.isArray(expected) ? expected.some(matches) : matches(expected);
        });
    },
};

window.Crom = Crom;

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    Alpine.data('cromShell', ({ searchUrl, preferencesUrl, theme, go }) => ({
        nav: false,
        searchOpen: false,
        helpOpen: false,
        query: '',
        results: [],
        active: 0,
        theme: theme || 'system',
        goChord: null,
        searchUrl,
        preferencesUrl,
        go: go || {},
        applyTheme() {
            const dark = this.theme === 'dark' || (this.theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.setAttribute('data-theme', this.theme);
        },
        themeLabel() {
            return ({ light: 'Light', dark: 'Dark', system: 'System' })[this.theme] || 'Theme';
        },
        async cycleTheme() {
            const order = ['system', 'light', 'dark'];
            this.theme = order[(order.indexOf(this.theme) + 1) % order.length];
            this.applyTheme();
            try {
                await request(this.preferencesUrl, { method: 'POST', body: { theme: this.theme } });
            } catch (error) {
                /* local theme still applied */
            }
        },
        openSearch() {
            this.searchOpen = true;
            this.helpOpen = false;
            this.$nextTick(() => {
                this.$refs.searchInput?.focus();
                this.runSearch();
            });
        },
        async runSearch() {
            try {
                this.results = await request(this.searchUrl, { query: { q: this.query } });
                this.active = 0;
            } catch (error) {
                this.results = [];
            }
        },
        highlight(step) {
            if (!this.results.length) return;
            this.active = (this.active + step + this.results.length) % this.results.length;
        },
        goResult() {
            const item = this.results[this.active];
            if (item?.url) window.location.href = item.url;
        },
        onKey(event) {
            const tag = event.target?.tagName;
            const typing = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || event.target?.isContentEditable;
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                this.openSearch();
                return;
            }
            if (typing) return;
            if (event.key === '?' && !event.metaKey && !event.ctrlKey) {
                event.preventDefault();
                this.helpOpen = !this.helpOpen;
                return;
            }
            const key = event.key.toLowerCase();
            if (this.goChord && Date.now() - this.goChord.at < 1200) {
                if (this.go[key]) {
                    event.preventDefault();
                    window.location.href = this.go[key];
                }
                this.goChord = null;
                return;
            }
            if (key === 'g' && !event.metaKey && !event.ctrlKey) {
                this.goChord = { at: Date.now() };
            }
        },
        init() {
            this.applyTheme();
            window.__cromPreferencesUrl = this.preferencesUrl;
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
                if (this.theme === 'system') this.applyTheme();
            });
        },
    }));

    Alpine.data('cromWidgets', (selected) => ({
        open: false,
        selected: selected || [],
        async save() {
            try {
                await request(window.__cromPreferencesUrl, {
                    method: 'POST',
                    body: { widgets: this.selected },
                });
                window.location.reload();
            } catch (error) {
                toast(error.message, 'error');
            }
        },
    }));

    Alpine.data('cromEntryPreview', () => ({
        dirty: false,
        leaving: false,
        open: false,
        loading: false,
        init() {
            this.onBeforeUnload = (event) => {
                if (this.dirty && !this.leaving) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };
            window.addEventListener('beforeunload', this.onBeforeUnload);
            this.$el.addEventListener('click', (event) => {
                if (event.target.closest('[wire\\:click]')) {
                    this.leaving = true;
                    setTimeout(() => (this.leaving = false), 4000);
                }
            });
        },
        destroy() {
            window.removeEventListener('beforeunload', this.onBeforeUnload);
        },
        markDirty() {
            this.dirty = true;
        },
        async toggle() {
            this.open = !this.open;
            if (this.open) await this.refresh();
        },
        async refresh() {
            this.loading = true;
            try {
                const html = await this.$wire.livePreview();
                if (this.$refs.frame) this.$refs.frame.srcdoc = html;
            } catch (error) {
                if (this.$refs.frame) this.$refs.frame.srcdoc = `<p style="padding:2rem;color:#b91c1c">${error.message || 'Preview failed'}</p>`;
            } finally {
                this.loading = false;
            }
        },
    }));

    Alpine.data('cromToasts', (initial = null) => ({
        toasts: [],
        nextId: 1,
        init() {
            if (initial) this.push({ message: initial });
        },
        push(detail) {
            const toast = { id: this.nextId++, message: detail.message, type: detail.type || 'success' };
            this.toasts.push(toast);
            setTimeout(() => this.dismiss(toast.id), toast.type === 'error' ? 8000 : 3500);
        },
        dismiss(id) {
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        },
    }));

    Alpine.data('cromDirtyForm', () => ({
        dirty: false,
        leaving: false,
        init() {
            this.onBeforeUnload = (event) => {
                if (this.dirty && !this.leaving) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };
            window.addEventListener('beforeunload', this.onBeforeUnload);
            this.$el.addEventListener('click', (event) => {
                if (event.target.closest('[wire\\:click]')) {
                    this.leaving = true;
                    setTimeout(() => (this.leaving = false), 4000);
                }
            });
        },
        destroy() {
            window.removeEventListener('beforeunload', this.onBeforeUnload);
        },
        markDirty() {
            this.dirty = true;
        },
    }));

    Alpine.data('cromSlug', (model, source) => ({
        auto: false,
        init() {
            this.auto = !this.$wire.$get(model);
            this.$wire.$watch(source, (value) => {
                if (this.auto) this.$wire.$set(model, Crom.slugify(value), false);
            });
        },
    }));

    Alpine.data('cromMarkdown', (model) => ({
        mode: 'write',
        html: '',
        async preview() {
            this.mode = 'preview';
            this.html = '<p class="text-zinc-400">…</p>';
            this.html = (await this.$wire.previewMarkdown(this.$wire.$get(model) || '')) || '';
        },
    }));

    Alpine.data('cromEntriesField', ({ model, initial, max, searchUrl, collections }) => ({
        items: initial || [],
        query: '',
        results: [],
        active: 0,
        open: false,
        get canAdd() {
            return !max || this.items.length < max;
        },
        sync() {
            const ids = this.items.map((item) => item.id);
            this.$wire.$set(model, max === 1 ? (ids[0] ?? null) : ids, false);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        async search() {
            try {
                const found = await request(searchUrl, { query: { q: this.query, collections } });
                const chosen = new Set(this.items.map((item) => item.id));
                this.results = found.filter((item) => !chosen.has(item.id));
                this.active = 0;
                this.open = true;
            } catch (error) {
                this.results = [];
            }
        },
        highlight(step) {
            if (!this.results.length) return;
            this.active = (this.active + step + this.results.length) % this.results.length;
        },
        choose(result) {
            if (!result || !this.canAdd) return;
            this.items.push(result);
            this.query = '';
            this.open = false;
            this.sync();
        },
        remove(index) {
            this.items.splice(index, 1);
            this.sync();
        },
        move(index, step) {
            const target = index + step;
            if (target < 0 || target >= this.items.length) return;
            [this.items[index], this.items[target]] = [this.items[target], this.items[index]];
            this.sync();
        },
    }));

    Alpine.data('cromResourceField', ({ model, initial, max, searchUrl }) => ({
        items: initial || [],
        query: '',
        results: [],
        active: 0,
        open: false,
        searchUrl: searchUrl || null,
        get canAdd() {
            return (!max || this.items.length < max) && !!this.searchUrl;
        },
        sync() {
            const ids = this.items.map((item) => item.id);
            this.$wire.$set(model, max === 1 ? (ids[0] ?? null) : ids, false);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        async search() {
            if (!this.searchUrl) return;
            try {
                const found = await request(this.searchUrl, { query: { q: this.query } });
                const chosen = new Set(this.items.map((item) => String(item.id)));
                this.results = found.filter((item) => !chosen.has(String(item.id)));
                this.active = 0;
                this.open = true;
            } catch (error) {
                this.results = [];
            }
        },
        highlight(step) {
            if (!this.results.length) return;
            this.active = (this.active + step + this.results.length) % this.results.length;
        },
        choose(result) {
            if (!result || !this.canAdd) return;
            this.items.push(result);
            this.query = '';
            this.open = false;
            this.sync();
        },
        remove(index) {
            this.items.splice(index, 1);
            this.sync();
        },
        move(index, step) {
            const target = index + step;
            if (target < 0 || target >= this.items.length) return;
            [this.items[index], this.items[target]] = [this.items[target], this.items[index]];
            this.sync();
        },
    }));

    Alpine.data('cromTermsField', ({ model, selected, options, max, create }) => ({
        items: selected || [],
        options: options || [],
        query: '',
        active: 0,
        open: false,
        get canAdd() {
            return !max || this.items.length < max;
        },
        get matches() {
            const chosen = new Set(this.items.map((item) => item.value));
            const query = this.query.trim().toLowerCase();
            return this.options
                .filter((option) => !chosen.has(option.value))
                .filter((option) => !query || option.label.toLowerCase().includes(query) || option.value.includes(query))
                .slice(0, 50);
        },
        get creatable() {
            const query = this.query.trim().toLowerCase();
            if (!create || !query) return false;
            return ![...this.options, ...this.items].some((option) => option.label.toLowerCase() === query || option.value === query);
        },
        sync() {
            const values = this.items.map((item) => item.value);
            this.$wire.$set(model, max === 1 ? (values[0] ?? null) : values, false);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        highlight(step) {
            if (!this.matches.length) return;
            this.active = (this.active + step + this.matches.length) % this.matches.length;
        },
        choose(option = null) {
            const query = this.query.trim();
            option ??= this.matches[this.active] && query ? this.matches[this.active] : null;
            if (!option && this.creatable) option = { value: query, label: query };
            if (!option || !this.canAdd) return;
            const existing = this.options.find((item) => item.label.toLowerCase() === option.label.toLowerCase());
            this.items.push(existing || option);
            this.query = '';
            this.active = 0;
            this.sync();
        },
        remove(index) {
            this.items.splice(index, 1);
            this.sync();
        },
    }));

    Alpine.data('cromListField', ({ model, initial, max }) => ({
        items: Array.isArray(initial) ? [...initial] : [],
        get canAdd() {
            return !max || this.items.length < max;
        },
        sync() {
            this.$wire.$set(model, this.items.map((item) => String(item ?? '')), false);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        add() {
            if (!this.canAdd) return;
            this.items.push('');
            this.sync();
        },
        remove(index) {
            this.items.splice(index, 1);
            this.sync();
        },
    }));

    Alpine.data('cromArrayField', ({ model, initial, keyed }) => ({
        rows: Array.isArray(initial) ? initial.map((row) => ({ key: row.key ?? '', value: row.value ?? '' })) : [],
        keyed: keyed !== false,
        sync() {
            this.$wire.$set(model, this.rows.map((row) => ({ key: row.key, value: this.keyed ? row.value : row.key })), false);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        add() {
            this.rows.push({ key: '', value: '' });
            this.sync();
        },
        remove(index) {
            this.rows.splice(index, 1);
            this.sync();
        },
    }));

    Alpine.data('cromTableField', ({ model, initial, maxRows, maxCols }) => ({
        headers: [...(initial?.headers || ['', ''])],
        rows: (initial?.rows || [['', '']]).map((row) => [...row]),
        get canAddRow() {
            return !maxRows || this.rows.length < maxRows;
        },
        get canAddCol() {
            return !maxCols || this.headers.length < maxCols;
        },
        sync() {
            this.$wire.$set(model, { headers: [...this.headers], rows: this.rows.map((row) => [...row]) }, false);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        addRow() {
            if (!this.canAddRow) return;
            this.rows.push(this.headers.map(() => ''));
            this.sync();
        },
        removeRow(index) {
            this.rows.splice(index, 1);
            this.sync();
        },
        addCol() {
            if (!this.canAddCol) return;
            this.headers.push('');
            this.rows.forEach((row) => row.push(''));
            this.sync();
        },
    }));

    Alpine.data('cromGridField', ({ model, emptyRow, max }) => ({
        get canAdd() {
            const rows = this.$wire.$get(model) || [];
            return !max || rows.length < max;
        },
        add() {
            if (!this.canAdd) return;
            const rows = [...(this.$wire.$get(model) || []), { ...emptyRow }];
            this.$wire.$set(model, rows);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        remove(index) {
            const rows = [...(this.$wire.$get(model) || [])];
            rows.splice(index, 1);
            this.$wire.$set(model, rows);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
    }));

    Alpine.data('cromReplicatorField', ({ model, empties, max }) => ({
        get canAdd() {
            const blocks = this.$wire.$get(model) || [];
            return !max || blocks.length < max;
        },
        add(type) {
            if (!this.canAdd || !empties[type]) return;
            const blocks = [...(this.$wire.$get(model) || []), { ...empties[type] }];
            this.$wire.$set(model, blocks);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        remove(index) {
            const blocks = [...(this.$wire.$get(model) || [])];
            blocks.splice(index, 1);
            this.$wire.$set(model, blocks);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        move(index, step) {
            const blocks = [...(this.$wire.$get(model) || [])];
            const target = index + step;
            if (target < 0 || target >= blocks.length) return;
            [blocks[index], blocks[target]] = [blocks[target], blocks[index]];
            this.$wire.$set(model, blocks);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
    }));

    Alpine.data('cromRichText', ({ model, initial, buttons }) => ({
        buttons: buttons || ['bold', 'italic', 'underline', 'h2', 'h3', 'ul', 'ol', 'blockquote', 'link'],
        init() {
            this.$refs.editor.innerHTML = initial || '';
        },
        label(btn) {
            return ({
                bold: 'B', italic: 'I', underline: 'U', strike: 'S', h2: 'H2', h3: 'H3',
                ul: '•', ol: '1.', blockquote: '“', link: 'Link', code: '</>',
            })[btn] || btn;
        },
        command(btn) {
            const map = {
                bold: () => document.execCommand('bold'),
                italic: () => document.execCommand('italic'),
                underline: () => document.execCommand('underline'),
                strike: () => document.execCommand('strikeThrough'),
                h2: () => document.execCommand('formatBlock', false, 'h2'),
                h3: () => document.execCommand('formatBlock', false, 'h3'),
                ul: () => document.execCommand('insertUnorderedList'),
                ol: () => document.execCommand('insertOrderedList'),
                blockquote: () => document.execCommand('formatBlock', false, 'blockquote'),
                code: () => document.execCommand('formatBlock', false, 'pre'),
                link: () => {
                    const url = window.prompt('URL');
                    if (url) document.execCommand('createLink', false, url);
                },
            };
            (map[btn] || (() => {}))();
            this.sync();
        },
        sync() {
            const html = this.$refs.editor.innerHTML;
            this.$wire.$set(model, html === '<br>' ? '' : html, false);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
    }));

    Alpine.data('cromUsersField', ({ model, initial, options, max }) => ({
        items: initial || [],
        options: options || [],
        query: '',
        active: 0,
        open: false,
        get canAdd() {
            return !max || this.items.length < max;
        },
        get matches() {
            const chosen = new Set(this.items.map((item) => item.id));
            const query = this.query.trim().toLowerCase();
            return this.options
                .filter((option) => !chosen.has(option.id))
                .filter((option) => !query || option.name.toLowerCase().includes(query) || option.email.toLowerCase().includes(query))
                .slice(0, 50);
        },
        sync() {
            const ids = this.items.map((item) => item.id);
            this.$wire.$set(model, max === 1 ? (ids[0] ?? null) : ids, false);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        highlight(step) {
            if (!this.matches.length) return;
            this.active = (this.active + step + this.matches.length) % this.matches.length;
        },
        choose(result) {
            if (!result || !this.canAdd) return;
            this.items.push(result);
            this.query = '';
            this.open = false;
            this.sync();
        },
        remove(index) {
            this.items.splice(index, 1);
            this.sync();
        },
    }));

    Alpine.data('cromAssetsField', ({ model, initial, max }) => ({
        items: initial || [],
        open: false,
        get canAdd() {
            return !max || this.items.length < max;
        },
        sync() {
            const paths = this.items.map((item) => item.path);
            this.$wire.$set(model, max === 1 ? (paths[0] ?? null) : paths, false);
            this.$root.dispatchEvent(new Event('input', { bubbles: true }));
        },
        pick(assets) {
            const existing = new Set(this.items.map((item) => item.path));
            const fresh = assets.filter((asset) => !existing.has(asset.path));
            this.items = max === 1 ? fresh.slice(0, 1) : [...this.items, ...fresh].slice(0, max || Infinity);
            this.open = false;
            this.sync();
        },
        remove(index) {
            this.items.splice(index, 1);
            this.sync();
        },
    }));

    Alpine.data('cromAssetBrowser', ({ mode, folder, max, urls, text }) => ({
        mode,
        folder: folder || '',
        folders: [],
        assets: [],
        selected: [],
        details: null,
        layout: 'grid',
        loading: true,
        uploading: false,
        dropping: false,
        error: null,
        init() {
            this.open(this.folder);
        },
        get breadcrumbs() {
            const parts = this.folder ? this.folder.split('/') : [];
            return parts.map((name, index) => ({ name, path: parts.slice(0, index + 1).join('/') }));
        },
        async open(path) {
            this.loading = true;
            this.error = null;
            this.details = null;
            try {
                const data = await request(urls.browse, { query: { folder: path } });
                this.folder = data.folder;
                this.folders = data.folders;
                this.assets = data.assets;
            } catch (error) {
                this.error = error.message;
            } finally {
                this.loading = false;
            }
        },
        isSelected(asset) {
            return this.mode === 'pick'
                ? this.selected.some((item) => item.path === asset.path)
                : this.details?.path === asset.path;
        },
        select(asset) {
            if (this.mode === 'manage') {
                this.details = { ...asset };
                return;
            }
            if (this.isSelected(asset)) {
                this.selected = this.selected.filter((item) => item.path !== asset.path);
            } else {
                this.selected = max === 1 ? [asset] : [...this.selected, asset];
            }
        },
        async upload(files) {
            if (!files || !files.length) return;
            const form = new FormData();
            Array.from(files).forEach((file) => form.append('files[]', file));
            form.append('folder', this.folder);
            this.uploading = true;
            this.error = null;
            try {
                const data = await request(urls.upload, { method: 'POST', body: form });
                await this.open(this.folder);
                if (this.mode === 'pick') data.assets.forEach((asset) => this.select(asset));
            } catch (error) {
                this.error = error.message;
            } finally {
                this.uploading = false;
            }
        },
        setFocus(event) {
            if (!this.details?.is_image) return;
            const rect = event.currentTarget.getBoundingClientRect();
            this.details.focus_x = Math.round(((event.clientX - rect.left) / rect.width) * 10000) / 100;
            this.details.focus_y = Math.round(((event.clientY - rect.top) / rect.height) * 10000) / 100;
        },
        async saveMeta() {
            try {
                const data = await request(urls.meta, {
                    method: 'PATCH',
                    body: {
                        path: this.details.path,
                        alt: this.details.alt,
                        title: this.details.title,
                        focus_x: this.details.focus_x,
                        focus_y: this.details.focus_y,
                    },
                });
                this.assets = this.assets.map((asset) => (asset.path === data.asset.path ? data.asset : asset));
                this.details = { ...data.asset };
                window.dispatchEvent(new CustomEvent('crom-toast', { detail: { message: text.saved } }));
            } catch (error) {
                this.error = error.message;
            }
        },
        async destroy(asset) {
            if (!confirm(text.confirmDelete)) return;
            try {
                await request(urls.destroy, { method: 'DELETE', body: { path: asset.path } });
                this.details = null;
                await this.open(this.folder);
            } catch (error) {
                this.error = error.message;
            }
        },
        async createFolder() {
            const name = prompt(text.folderName);
            if (!name) return;
            try {
                const data = await request(urls.folders, { method: 'POST', body: { parent: this.folder, name } });
                await this.open(data.path);
            } catch (error) {
                this.error = error.message;
            }
        },
        async deleteFolder(path) {
            if (!confirm(text.confirmFolder)) return;
            try {
                await request(urls.deleteFolder, { method: 'DELETE', body: { path } });
                await this.open(this.folder);
            } catch (error) {
                this.error = error.message;
            }
        },
        formatSize(bytes) {
            if (!bytes) return '—';
            const units = ['B', 'KB', 'MB', 'GB'];
            let size = bytes;
            let unit = 0;
            while (size >= 1024 && unit < units.length - 1) {
                size /= 1024;
                unit++;
            }
            return `${size.toFixed(unit ? 1 : 0)} ${units[unit]}`;
        },
    }));

    Alpine.data('cromTree', (tree, saveUrl) => withTree({
        tree,
        dirty: false,
        saving: false,
        dragging: null,
        dropTarget: null,
        async save() {
            const strip = (nodes) => nodes.map((node) => ({ id: node.id, children: strip(node.children) }));
            this.saving = true;
            try {
                const data = await request(saveUrl, { method: 'POST', body: { tree: strip(this.tree) } });
                if (data.tree) this.tree = data.tree;
                this.dirty = false;
                window.dispatchEvent(new CustomEvent('crom-toast', { detail: { message: data.message } }));
            } catch (error) {
                window.dispatchEvent(new CustomEvent('crom-toast', { detail: { message: error.message, type: 'error' } }));
            } finally {
                this.saving = false;
            }
        },
    }));

    Alpine.data('cromMenuEditor', menuEditor);
    Alpine.data('cromBlueprintEditor', blueprintEditor);
});

const toast = (message, type = 'success') => window.dispatchEvent(new CustomEvent('crom-toast', { detail: { message, type } }));

/**
 * Moving nodes of a nested tree (`this.tree`, nodes with `id` and `children`):
 * drag and drop before / after / inside a row, or the arrow buttons.
 * Getters are copied as getters, so they stay reactive.
 */
const treeOperations = {
    get rows() {
        const rows = [];
        const walk = (nodes, depth, path) => nodes.forEach((node, index) => {
            rows.push({ node, depth, path: `${path}.${index}` });
            walk(node.children, depth + 1, `${path}.${index}.children`);
        });
        walk(this.tree, 0, 'tree');
        return rows;
    },
    locate(id, nodes = this.tree, parent = null) {
        for (let index = 0; index < nodes.length; index++) {
            if (nodes[index].id === id) return { list: nodes, index, parent };
            const found = this.locate(id, nodes[index].children, nodes[index]);
            if (found) return found;
        }
        return null;
    },
    contains(node, id) {
        return node.children.some((child) => child.id === id || this.contains(child, id));
    },
    detach(id) {
        const spot = this.locate(id);
        return spot ? spot.list.splice(spot.index, 1)[0] : null;
    },
    moveTo(id, targetId, zone) {
        if (id === targetId) return;
        const moving = this.locate(id)?.list[this.locate(id).index];
        if (!moving || this.contains(moving, targetId)) return;
        this.detach(id);
        const target = this.locate(targetId);
        if (zone === 'inside') {
            target.list[target.index].children.push(moving);
        } else {
            target.list.splice(zone === 'before' ? target.index : target.index + 1, 0, moving);
        }
        this.dirty = true;
    },
    dragStart(event, id) {
        this.dragging = id;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', id);
    },
    dragEnd() {
        this.dragging = null;
        this.dropTarget = null;
    },
    dragOver(event, id) {
        if (!this.dragging || this.dragging === id) return;
        const rect = event.currentTarget.getBoundingClientRect();
        const ratio = (event.clientY - rect.top) / rect.height;
        this.dropTarget = { id, zone: ratio < 0.25 ? 'before' : ratio > 0.75 ? 'after' : 'inside' };
    },
    drop() {
        if (this.dragging && this.dropTarget) this.moveTo(this.dragging, this.dropTarget.id, this.dropTarget.zone);
        this.dragEnd();
    },
    moveUp(id) {
        const spot = this.locate(id);
        if (spot && spot.index > 0) this.moveTo(id, spot.list[spot.index - 1].id, 'before');
    },
    moveDown(id) {
        const spot = this.locate(id);
        if (spot && spot.index < spot.list.length - 1) this.moveTo(id, spot.list[spot.index + 1].id, 'after');
    },
    indent(id) {
        const spot = this.locate(id);
        if (spot && spot.index > 0) this.moveTo(id, spot.list[spot.index - 1].id, 'inside');
    },
    outdent(id) {
        const spot = this.locate(id);
        if (spot && spot.parent) this.moveTo(id, spot.parent.id, 'after');
    },
};

const withTree = (component) => Object.defineProperties(component, Object.getOwnPropertyDescriptors(treeOperations));

/**
 * Navigation menu editor: a tree of links to entries, terms and URLs, saved as JSON.
 */
function menuEditor({ menu, saveUrl, searchUrl, terms, text }) {
    let uid = 0;
    const tag = (nodes) => nodes.map((node) => ({ ...node, id: `n${++uid}`, children: tag(node.children || []) }));

    return withTree({
        title: menu.title,
        maxDepth: menu.max_depth ?? '',
        tree: tag(menu.tree),
        terms,
        text,
        form: null,
        dirty: false,
        saving: false,
        errors: {},
        dragging: null,
        dropTarget: null,

        init() {
            this.$nextTick(() => this.$watch('JSON.stringify([title, maxDepth, payload()])', () => (this.dirty = true)));
            this.onBeforeUnload = (event) => {
                if (this.dirty) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };
            window.addEventListener('beforeunload', this.onBeforeUnload);
        },
        destroy() {
            window.removeEventListener('beforeunload', this.onBeforeUnload);
        },

        label(node) {
            return node.title || node.target?.label || node.url || text.untitled;
        },
        hint(node) {
            if (node.type === 'url') return node.url;
            if (node.type === 'text') return text.noLink;
            return node.target ? node.target.hint : text.missing;
        },
        rowError(path) {
            return this.errors[path]?.[0] ?? null;
        },

        openAdd(parentId = null) {
            this.form = { mode: 'add', parentId, type: 'entry', entry: null, term: null, url: '', title: '', new_window: false, target: null, extra: {}, query: '', results: [], error: null };
            this.search();
            this.$nextTick(() => this.$refs.formQuery?.focus());
        },
        openEdit(id) {
            const spot = this.locate(id);
            if (!spot) return;
            const node = spot.list[spot.index];
            this.form = { mode: 'edit', nodeId: id, type: node.type, entry: node.entry, term: node.term, url: node.url || '', title: node.title || '', new_window: node.new_window, target: node.target, extra: node.extra, query: '', results: [], error: null };
            this.search();
        },
        setType(type) {
            Object.assign(this.form, { type, error: null, query: '' });
            this.search();
        },
        async search() {
            if (!this.form || this.form.type !== 'entry') return;
            const query = this.form.query;
            try {
                const results = await request(searchUrl, { query: { q: query } });
                if (this.form && this.form.query === query) this.form.results = results;
            } catch (error) {
                toast(error.message, 'error');
            }
        },
        get termMatches() {
            const query = (this.form?.query || '').trim().toLowerCase();
            return this.terms.filter((term) => !query || term.label.toLowerCase().includes(query) || term.group.toLowerCase().includes(query)).slice(0, 50);
        },
        pickEntry(result) {
            Object.assign(this.form, { entry: result.id, target: { label: result.title, hint: result.collection, status: result.status }, error: null });
        },
        pickTerm(term) {
            Object.assign(this.form, { term: term.value, target: { label: term.label, hint: term.group, status: 'published' }, error: null });
        },
        applyForm() {
            const form = this.form;
            const missing = {
                entry: form.type === 'entry' && !form.entry && text.chooseEntry,
                term: form.type === 'term' && !form.term && text.chooseTerm,
                url: form.type === 'url' && !form.url.trim() && text.enterUrl,
                text: form.type === 'text' && !form.title.trim() && text.enterTitle,
            }[form.type];
            if (missing) {
                form.error = missing;
                return;
            }

            const fields = {
                type: form.type,
                entry: form.type === 'entry' ? form.entry : null,
                term: form.type === 'term' ? form.term : null,
                url: form.type === 'url' ? form.url.trim() : null,
                title: form.title.trim(),
                new_window: form.type !== 'text' && form.new_window,
                target: ['entry', 'term'].includes(form.type) ? form.target : null,
                extra: form.extra,
            };

            if (form.mode === 'edit') {
                const spot = this.locate(form.nodeId);
                if (spot) Object.assign(spot.list[spot.index], fields);
            } else {
                const node = { ...fields, id: `n${++uid}`, children: [] };
                const parent = form.parentId ? this.locate(form.parentId) : null;
                (parent ? parent.list[parent.index].children : this.tree).push(node);
            }
            this.form = null;
        },
        remove(id) {
            const spot = this.locate(id);
            if (!spot) return;
            const node = spot.list[spot.index];
            if (node.children.length && !confirm(text.confirmRemove)) return;
            this.detach(id);
        },

        payload() {
            const strip = (nodes) => nodes.map(({ type, entry, term, url, title, new_window, extra, children }) => ({ type, entry, term, url, title, new_window, extra, children: strip(children) }));
            return strip(this.tree);
        },
        async save() {
            this.saving = true;
            this.errors = {};
            try {
                const data = await request(saveUrl, {
                    method: 'PUT',
                    body: { title: this.title, max_depth: this.maxDepth === '' || this.maxDepth === null ? null : Number(this.maxDepth), tree: this.payload() },
                });
                this.tree = tag(data.menu.tree);
                this.$nextTick(() => (this.dirty = false));
                toast(data.message);
            } catch (error) {
                this.errors = error.errors || {};
                toast(error.message, 'error');
            } finally {
                this.saving = false;
            }
        },
    });
}

const handleize = (value) => {
    const handle = Crom.slugify(value).replace(/-/g, '_');
    return /^[a-z]/.test(handle) ? handle : handle ? `field_${handle}` : '';
};

/**
 * Blueprint and fieldset editor: tabs of fields and fieldset imports, edited in place
 * and saved as JSON. The server converts the state back to YAML (BlueprintSchema).
 */
function blueprintEditor({ blueprint, fieldtypes, fieldsets, saveUrl, tabbed, text }) {
    let uid = 0;
    const tag = (state) => {
        state.tabs.forEach((tab) => {
            tab._id = ++uid;
            tab._autoHandle = false;
            tab.items.forEach((item) => (item._id = ++uid));
        });
        return state;
    };

    return {
        blueprint: tag(blueprint),
        fieldtypes,
        fieldsets,
        tabbed,
        text,
        activeTab: 0,
        editing: null,
        picker: false,
        pickerSearch: '',
        dirty: false,
        saving: false,
        errors: {},
        dragging: null,
        dropAt: null,

        init() {
            this.$watch('blueprint', () => (this.dirty = true), { deep: true });
            this.onBeforeUnload = (event) => {
                if (this.dirty) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };
            window.addEventListener('beforeunload', this.onBeforeUnload);
        },
        destroy() {
            window.removeEventListener('beforeunload', this.onBeforeUnload);
        },

        get tab() {
            return this.blueprint.tabs[this.activeTab] ?? null;
        },
        get filteredTypes() {
            const search = this.pickerSearch.trim().toLowerCase();
            return this.fieldtypes.filter((type) => !search || `${type.title} ${type.handle} ${type.description}`.toLowerCase().includes(search));
        },
        get editingType() {
            return this.editing ? this.fieldtype(this.editing.type) : null;
        },
        fieldtype(handle) {
            return this.fieldtypes.find((type) => type.handle === handle) ?? { handle, title: handle, description: '', options: [] };
        },
        label(item) {
            if (item.kind === 'import') return item.fieldset || this.text.fieldset;
            return item.config.display || item.handle || this.text.untitled;
        },

        // Tabs
        addTab() {
            const number = this.blueprint.tabs.length + 1;
            this.blueprint.tabs.push({ _id: ++uid, _autoHandle: true, handle: `tab_${number}`, title: `${this.text.tab} ${number}`, items: [] });
            this.activeTab = this.blueprint.tabs.length - 1;
        },
        renameTab(tab, title) {
            tab.title = title;
            if (tab._autoHandle) tab.handle = handleize(title) || tab.handle;
        },
        removeTab(index) {
            const tab = this.blueprint.tabs[index];
            if (tab.items.length && !window.confirm(this.text.confirmTab)) return;
            this.blueprint.tabs.splice(index, 1);
            this.activeTab = Math.max(0, Math.min(this.activeTab, this.blueprint.tabs.length - 1));
        },
        moveTab(index, offset) {
            const target = index + offset;
            if (target < 0 || target >= this.blueprint.tabs.length) return;
            const [tab] = this.blueprint.tabs.splice(index, 1);
            this.blueprint.tabs.splice(target, 0, tab);
            this.activeTab = target;
        },

        // Fields
        defaults(type) {
            const config = { display: '', instructions: '', width: 100, required: false, rules: '', conditions: [] };
            this.fieldtype(type).options.forEach((option) => {
                config[option.key] = { toggle: false, integer: null, list: [], options: [] }[option.type] ?? '';
            });
            return config;
        },
        openPicker() {
            if (!this.tab) this.addTab();
            this.pickerSearch = '';
            this.picker = true;
            this.$nextTick(() => this.$refs.pickerSearch?.focus());
        },
        addField(type) {
            const item = { _id: ++uid, _autoHandle: true, kind: 'field', handle: '', type, config: this.defaults(type), extra: {} };
            this.tab.items.push(item);
            this.picker = false;
            this.edit(item);
        },
        addImport(fieldset) {
            this.tab.items.push({ _id: ++uid, kind: 'import', fieldset, prefix: '' });
            this.picker = false;
        },
        edit(item) {
            this.editing = item;
            this.$nextTick(() => this.$refs.settings?.querySelector('input, select, textarea')?.focus());
        },
        closeEditor() {
            this.editing = null;
        },
        setDisplay(value) {
            this.editing.config.display = value;
            if (this.editing._autoHandle) this.editing.handle = handleize(value);
        },
        setHandle(value) {
            this.editing._autoHandle = false;
            this.editing.handle = value;
        },
        changeType(type) {
            const defaults = this.defaults(type);
            Object.keys(defaults).forEach((key) => {
                if (!(key in this.editing.config)) this.editing.config[key] = defaults[key];
            });
            this.editing.type = type;
        },
        remove(tabIndex, index) {
            const [item] = this.blueprint.tabs[tabIndex].items.splice(index, 1);
            if (this.editing === item) this.editing = null;
        },
        duplicate(tabIndex, index) {
            const copy = JSON.parse(JSON.stringify(this.blueprint.tabs[tabIndex].items[index]));
            copy._id = ++uid;
            if (copy.kind === 'field') copy.handle = `${copy.handle}_copy`;
            this.blueprint.tabs[tabIndex].items.splice(index + 1, 0, copy);
        },
        addOption(key) {
            this.editing.config[key].push({ value: '', label: '' });
        },
        addCondition() {
            this.editing.config.conditions.push({ field: '', value: '' });
        },
        toggleListValue(key, value) {
            const list = this.editing.config[key];
            const index = list.indexOf(value);
            index === -1 ? list.push(value) : list.splice(index, 1);
        },

        // Drag and drop (also between tabs, by dropping on a tab button)
        dragStart(event, index) {
            this.dragging = { tab: this.activeTab, index };
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', String(index));
        },
        dragEnd() {
            this.dragging = null;
            this.dropAt = null;
        },
        dragOver(event, index) {
            if (!this.dragging) return;
            const rect = event.currentTarget.getBoundingClientRect();
            this.dropAt = { tab: this.activeTab, index: event.clientY - rect.top < rect.height / 2 ? index : index + 1 };
        },
        dropOnTab(tabIndex) {
            if (!this.dragging) return;
            this.move(this.dragging, { tab: tabIndex, index: this.blueprint.tabs[tabIndex].items.length });
            this.activeTab = tabIndex;
            this.dragEnd();
        },
        drop() {
            if (this.dragging && this.dropAt) this.move(this.dragging, this.dropAt);
            this.dragEnd();
        },
        move(from, to) {
            const source = this.blueprint.tabs[from.tab].items;
            let index = to.index;
            if (from.tab === to.tab && from.index < index) index--;
            const [item] = source.splice(from.index, 1);
            this.blueprint.tabs[to.tab].items.splice(index, 0, item);
        },
        moveItem(index, offset) {
            const target = index + offset;
            if (target < 0 || target >= this.tab.items.length) return;
            this.move({ tab: this.activeTab, index }, { tab: this.activeTab, index: offset > 0 ? target + 1 : target });
        },

        // Errors and saving
        error(path) {
            return this.errors[path]?.[0] ?? null;
        },
        itemHasError(tabIndex, index) {
            return Object.keys(this.errors).some((key) => key.startsWith(`tabs.${tabIndex}.items.${index}.`));
        },
        tabHasError(tabIndex) {
            return Object.keys(this.errors).some((key) => key.startsWith(`tabs.${tabIndex}.`));
        },
        payload() {
            return JSON.parse(JSON.stringify(this.blueprint, (key, value) => (key.startsWith('_') ? undefined : value)));
        },
        async save() {
            this.saving = true;
            this.errors = {};
            try {
                const data = await request(saveUrl, { method: 'PUT', body: { blueprint: this.payload() } });
                this.editing = null;
                this.blueprint = tag(data.blueprint);
                this.$nextTick(() => (this.dirty = false));
                toast(data.message);
            } catch (error) {
                this.errors = error.errors || {};
                const tabWithError = this.blueprint.tabs.findIndex((tab, index) => this.tabHasError(index));
                if (tabWithError !== -1) this.activeTab = tabWithError;
                toast(error.message, 'error');
            } finally {
                this.saving = false;
            }
        },
    };
}
