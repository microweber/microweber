function MwAi() {
    return {
        async init() {
            //todo

        },

        generateImage(messages, options = {}) {
            return new Promise((resolve, reject) => {
                let data = {
                    messages: messages,
                    options: options
                };

                let ajaxSettings = {
                    url: mw.settings.site_url + 'api/ai/generateImage',
                    type: 'POST',
                    data: data,
                    dataType: "json",
                };

                const csrf = $('meta[name="csrf-token"]')

                if (csrf.length) {
                    ajaxSettings.headers = {
                        "X-CSRF-TOKEN": csrf.attr("content")
                    };
                }

                $.post(ajaxSettings)
                    .then(function(res) {
                        if (res.success) {
                            resolve(res);
                        } else {
                            reject('Image generation failed');
                        }
                    })
                    .fail(function(jqXHR, textStatus, errorThrown) {
                        reject(errorThrown || 'AI Image Generation Error');
                    });
            });
        },

        async sendToChat(messages, options = {}) {
            return new Promise((resolve, reject) => {
                let  data = {
                    messages: messages,
                    options: options
                };

                let  ajaxSettings = {
                    url: mw.settings.site_url + 'api/ai/chat',
                    type: 'POST',
                    data: data,
                    dataType: "json",
               };

               const csrf = $('meta[name="csrf-token"]')

                if ( csrf.length) {
                    ajaxSettings.headers = {
                        "X-CSRF-TOKEN": csrf.attr("content")
                    };
                }

                $.post(ajaxSettings)
                    .then(function(res) {
                        if (res.success && res.data) {
                            resolve(res);
                        } else {
                            reject(res);
                        }
                    })
                    .fail(function(jqXHR, textStatus, errorThrown) {

                        mw.notification.error('Error')
                        reject(errorThrown);


                    });
            })
        },

        // ------------------------------------------------------------------
        // Live-Edit AI: frontend tools + streaming transport
        //
        // The Live-Edit tools are FRONTEND tools: the backend agent (NeuronAI +
        // Kimi) only decides which to call; the actual work runs here, on the
        // live canvas, in real time. The server streams each tool call as a
        // Server-Sent Event ({tool, args}); applyEdit() dispatches it to the
        // matching frontendTools implementation below. Every edit goes through
        // the normal Live-Edit primitives so the existing SAVE button persists
        // it (CSS via cssEditor, content via registerChangedState).
        // ------------------------------------------------------------------

        // Return the live canvas document (the page the user is editing).
        canvasDocument() {
            try {
                if (mw.top().app && mw.top().app.canvas && mw.top().app.canvas.getDocument) {
                    return mw.top().app.canvas.getDocument();
                }
            } catch (e) {}
            // Fallback: if mw-ai runs inside the canvas frame itself.
            return document;
        },

        // The Live-Edit element actions (deleteElement/cloneElement/… with a
        // skipConfirm arg), reached via the element handle. Null if unavailable.
        elementActions() {
            try {
                const le = mw.top().app.liveEdit;
                if (le && le.elementHandle && le.elementHandle.elementActions) {
                    return le.elementHandle.elementActions;
                }
                if (le && le.handles && le.handles.get) {
                    const h = le.handles.get('element');
                    if (h && h.elementActions) { return h.elementActions; }
                }
            } catch (e) {}
            return null;
        },

        // Trigger the normal Live-Edit SAVE (content + custom CSS). Used by the
        // save_page tool and by the conversation's auto-save after each AI turn.
        saveCanvas() {
            let done = false;
            // Preferred path: fire the toolbar SaveButton's SILENT save via a
            // window event. It runs the SAME full publish a manual Save does
            // (content + CSS + mounted actions) but WITHOUT the "Saved &
            // published" success toast — AI edits auto-save after every turn, so
            // a toast per turn is noise, not information. The AI sidebar runs in
            // the top window where mw.liveEditSaveService (a canvas-window
            // object) is undefined, which is why the old fallback below clicked
            // #save-button directly and tripped the non-silent toast.
            // task-2026-12-24-aisilentsave.
            try {
                const topWin = (typeof window !== 'undefined' && window.top) ? window.top : null;
                const topDoc = topWin ? topWin.document : null;
                if (topWin && topDoc && topDoc.querySelector('#save-button') && topWin.dispatchEvent) {
                    topWin.dispatchEvent(new topWin.CustomEvent('liveEditSilentSave'));
                    done = true;
                }
            } catch (e) {}
            if (!done) {
                try {
                    if (mw.liveEditSaveService && typeof mw.liveEditSaveService.save === 'function') {
                        mw.liveEditSaveService.save();
                        done = true;
                    }
                } catch (e) {}
            }
            if (!done) {
                try {
                    const btn = mw.top().doc.querySelector('#save-button');
                    if (btn) { btn.click(); done = true; }
                } catch (e) {}
            }
            try { if (mw.top().app.cssEditor) { mw.top().app.cssEditor.publishIfChanged(); } } catch (e) {}
            // Persist the AI global CSS immediately (don't wait on its debounce) so
            // the design survives even if the user refreshes right after saving.
            try { this.flushGlobalCss(); } catch (e) {}
            // AI edits are AUTO-SAVED — the user asked the AI to change the page, so
            // clear the "unsaved changes" flag on every relevant window so navigating
            // away (or the next AI action) never trips the browser's beforeunload
            // "Leave site? Changes may not be saved" dialog. task-2026-11-07.
            try { this.clearUnsavedFlag(); } catch (e) {}
            return done;
        },

        // Clear mw.askusertostay on the canvas iframe + parent + top windows so the
        // native beforeunload prompt doesn't fire after an AI auto-save.
        clearUnsavedFlag() {
            var wins = [];
            try { var cwin = mw.top().app.canvas.getWindow && mw.top().app.canvas.getWindow(); if (cwin) { wins.push(cwin); } } catch (e) {}
            try { wins.push(mw.top()); } catch (e) {}
            try { if (typeof mw.parent === 'function') { wins.push(mw.parent()); } } catch (e) {}
            try { wins.push(window); } catch (e) {}
            wins.forEach(function (w) { try { if (w && w.mw) { w.mw.askusertostay = false; } } catch (e) {} });
        },

        // Awaitable save. Resolves once the content save round-trips (or a
        // safety timeout). Uses the canvas window's promise-based saveLiveEdit
        // (live-edit-page-scripts.js), which clears `.edit.changed` AND
        // `mw.askusertostay` on success — so callers can then navigate without
        // tripping the browser's native "Leave site? Changes may not be saved"
        // beforeunload dialog. Falls back to the sync saveCanvas() path when the
        // canvas promise isn't available. task-2026-09-06-aisave.
        saveCanvasAsync() {
            const api = this;
            return new Promise(function (resolve) {
                let settled = false;
                const finish = function (ok) { if (!settled) { settled = true; resolve(ok); } };
                // Publish any global/custom CSS edits first (synchronous).
                try { if (mw.top().app.cssEditor) { mw.top().app.cssEditor.publishIfChanged(); } } catch (e) {}
                // Persist the AI global CSS immediately (cancel its debounce) so the
                // design is written at the end of every turn, not 800ms later.
                try { api.flushGlobalCss(); } catch (e) {}
                try {
                    const cwin = mw.top().app.canvas.getWindow && mw.top().app.canvas.getWindow();
                    if (cwin && cwin.mw && typeof cwin.mw.saveLiveEdit === 'function') {
                        cwin.mw.saveLiveEdit().then(function (ok) { finish(!!ok); },
                                                   function () { finish(false); });
                        // Safety net so a hung XHR can't block navigation forever.
                        setTimeout(function () { finish(true); }, 4000);
                        return;
                    }
                } catch (e) {}
                // Fallback: fire the sync save path, resolve after a short beat.
                try { api.saveCanvas(); } catch (e) {}
                setTimeout(function () { finish(true); }, 600);
            });
        },

        // Reload one (or all) module(s) on the canvas so a server-side edit
        // (module option, custom field) shows without a full page refresh. Uses
        // the canvas frame's mw.reload_module. Pass a module id/element, a CSS
        // selector, or nothing (reload every .module on the page).
        reloadCanvasModule(target) {
            try {
                const doc = this.canvasDocument();
                const win = doc.defaultView || (mw.top().app.canvas.getWindow && mw.top().app.canvas.getWindow());
                const reload = win && win.mw && win.mw.reload_module;
                if (!reload) { return false; }

                let els = [];
                if (!target) {
                    els = Array.from(doc.querySelectorAll('.module[data-type], .module[type]'));
                } else if (typeof target === 'string') {
                    const byId = doc.getElementById(target);
                    els = byId ? [byId] : Array.from(doc.querySelectorAll(target));
                } else if (target && target.nodeType) {
                    els = [target];
                }
                const doReload = function () {
                    els.forEach(function (el) { try { reload.call(win.mw, el); } catch (e) {} });
                };
                // reload_module re-fetches and REPLACES the module's DOM, which
                // DISCARDS any unsaved edit-field text inside it (an `.edit.changed`
                // region that has not round-tripped to the server yet). So if there
                // are unsaved edit fields on the page, persist them FIRST, then
                // reload — otherwise a module-settings change (set_module_option,
                // add_list_item, add_form_field, set_custom_field) silently wipes
                // in-progress text the user or AI just typed.
                let hasUnsaved = false;
                try { hasUnsaved = !!doc.querySelector('.edit.changed'); } catch (e) {}
                if (hasUnsaved && typeof this.saveCanvasAsync === 'function') {
                    this.saveCanvasAsync().then(doReload).catch(doReload);
                } else {
                    doReload();
                }
                return els.length > 0;
            } catch (e) {
                return false;
            }
        },

        // Which canvas modules a given tool's data change affects — so after the
        // AI edits module-backed data (a menu, product field, form, post…) we can
        // reload exactly those modules on the canvas instead of a full refresh.
        // Returns a CSS selector (or null). Menu edits are the common case: adding
        // a nav item must reload the menu module for the link to appear.
        moduleReloadSelectorForTool(tool, args) {
            const MENU = '.module[data-type="menu"], .module[type="menu"], .module-menu, [data-mw-title][data-type="menu"]';
            switch (tool) {
                case 'add_menu_item':
                case 'edit_menu_item':
                    return MENU;
                case 'create_content':
                    // A new page is usually added to the navigation → refresh menus.
                    return MENU;
                case 'create_post':
                    return '.module[data-type="posts"], .module[data-type="post"], .module[type="posts"]';
                case 'set_custom_field':
                    return '.module[data-type="shop"], .module[data-type="products"], .module[data-type="shop/products"]';
                case 'add_form_field': {
                    const id = args && args.module_id ? String(args.module_id) : '';
                    return id ? ('#' + id + ', [id="' + id + '"]') : '.module[data-type="contact_form"]';
                }
                case 'set_module_option': {
                    const g = args && args.module_id ? String(args.module_id) : '';
                    return g ? ('#' + g + ', [id="' + g + '"]') : null;
                }
                default:
                    return null;
            }
        },

        // Capture a module selector to reload when the current AI turn finishes.
        _moduleReloadQueue: [],
        queueModuleReload(tool, args) {
            const sel = this.moduleReloadSelectorForTool(tool, args);
            if (sel && this._moduleReloadQueue.indexOf(sel) === -1) {
                this._moduleReloadQueue.push(sel);
            }
        },

        // Reload every module captured during the turn (once), then clear.
        flushModuleReloads() {
            const q = this._moduleReloadQueue.slice();
            this._moduleReloadQueue = [];
            if (!q.length) { return; }
            const self = this;
            // Small delay so any server-side write has fully committed first.
            setTimeout(function () {
                q.forEach(function (sel) { try { self.reloadCanvasModule(sel); } catch (e) {} });
            }, 300);
        },

        // The id of the content/page currently open in Live Edit (0 if unknown).
        canvasContentId() {
            try {
                const data = mw.top().app.canvas.getLiveEditData();
                if (data && data.content && data.content.id) {
                    return parseInt(data.content.id, 10) || 0;
                }
            } catch (e) {}
            return 0;
        },

        // A cleaned snapshot of the canvas markup to send to the model as
        // context, so it writes selectors that actually exist on the page.
        collectCanvas(maxLen = 30000) {
            let html = '';
            try {
                const doc = this.canvasDocument();
                html = (doc && doc.body) ? doc.body.innerHTML : '';
            } catch (e) {
                html = '';
            }
            if (!html) {
                return '';
            }
            html = html
                .replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '')
                .replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi, '')
                .replace(/<svg\b[^>]*>[\s\S]*?<\/svg>/gi, '')
                .replace(/<!--[\s\S]*?-->/g, '')
                .replace(/\s+/g, ' ')
                .trim();
            if (html.length > maxLen) {
                html = html.slice(0, maxLen) + ' …';
            }
            return html;
        },

        // Find the page's main editable content region — where built sections
        // must live so the Live-Edit SAVE persists them. Prefer the biggest
        // .edit[rel][field] content area; fall back to the largest layout, then
        // the canvas body.
        contentRegion() {
            const doc = this.canvasDocument();
            const regions = Array.from(doc.querySelectorAll('.edit[rel][field]'))
                .filter((el) => !el.classList.contains('module'));
            if (regions.length) {
                // Prefer a content field; otherwise the tallest region.
                const byField = regions.filter((el) => (el.getAttribute('field') || '').toLowerCase().indexOf('content') !== -1);
                const pool = byField.length ? byField : regions;
                pool.sort((a, b) => b.getBoundingClientRect().height - a.getBoundingClientRect().height);
                return pool[0];
            }
            const layout = doc.querySelector('.module-layouts, .edit');
            return layout || doc.body;
        },

        // Collect the editable fields/regions + module instances on the canvas so
        // the backend get_edit_fields tool can tell the model where it can write
        // text or drop a module (instead of guessing selectors).
        collectEditFields() {
            const out = [];
            try {
                const doc = this.canvasDocument();
                doc.querySelectorAll('.edit[rel][field]').forEach((el) => {
                    if (el.classList.contains('module')) { return; }
                    out.push({
                        kind: 'region',
                        field: el.getAttribute('field') || '',
                        rel: el.getAttribute('rel') || '',
                        tag: el.tagName.toLowerCase(),
                        id: el.id || '',
                    });
                });
                doc.querySelectorAll('.module[type], .module[data-type], [id^="module-"]').forEach((el) => {
                    out.push({
                        kind: 'module',
                        id: el.id || '',
                        type: el.getAttribute('type') || el.getAttribute('data-type') || '',
                    });
                });
            } catch (e) {}
            return out.slice(0, 200);
        },

        // Collect a compact computed-style summary of the design-critical elements
        // so the backend get_computed_styles tool can let the model SEE rendered
        // CSS (colours, backgrounds, fonts, padding, borders) — a screenshot alone
        // does not reveal these, so unstyled areas (e.g. a nav with a transparent
        // background) are otherwise invisible to the model.
        collectComputedStyles() {
            const out = [];
            try {
                const doc = this.canvasDocument();
                const win = doc.defaultView || window;
                // The FIRST non-transparent surface behind an element — so contrast can
                // be judged for a transparent/outline/ghost button against the section
                // it actually sits on (a transparent button's own background is useless).
                const effBg = function (el) {
                    var cur = el && el.parentElement;
                    while (cur && cur.nodeType === 1 && cur !== doc.documentElement) {
                        var cc = win.getComputedStyle(cur);
                        if (cc.backgroundColor && cc.backgroundColor !== 'rgba(0, 0, 0, 0)' && cc.backgroundColor !== 'transparent') { return cc.backgroundColor; }
                        if (cc.backgroundImage && cc.backgroundImage !== 'none') { return 'image:' + cc.backgroundImage.slice(0, 34); }
                        cur = cur.parentElement;
                    }
                    try { return win.getComputedStyle(doc.body).backgroundColor; } catch (e) { return ''; }
                };
                const pick = function (el, selector) {
                    const c = win.getComputedStyle(el);
                    return {
                        selector: selector,
                        text: (el.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 40),
                        color: c.color,
                        background: c.backgroundColor,
                        // The real surface behind it (for an outline/ghost/link button
                        // whose own background is transparent) — compare color to THIS.
                        effectiveBackground: effBg(el),
                        backgroundImage: (c.backgroundImage || 'none').slice(0, 40),
                        fontSize: c.fontSize,
                        fontWeight: c.fontWeight,
                        padding: c.padding,
                        border: c.border,
                        borderRadius: c.borderRadius,
                        display: c.display,
                    };
                };
                const seen = {};
                const add = function (el, sel) {
                    if (!el) { return; }
                    var key = sel + '|' + (el.textContent || '').slice(0, 14);
                    if (seen[key]) { return; }
                    seen[key] = 1;
                    out.push(pick(el, sel));
                };
                // Design-critical singletons.
                ['body', 'nav', 'header', 'nav a', 'header a', 'h1', 'h2', 'h3', 'p', 'a'].forEach(function (sel) {
                    add(doc.querySelector(sel), sel);
                });
                // EVERY button / CTA — the classic contrast failures are here: a label
                // the same colour as its button fill, or an OUTLINE/GHOST/LIGHT button
                // whose text matches the section behind it (white-on-cream, white-on-
                // white). The old code only sampled the first `.btn`/`button`, so the
                // AI's own .xx-btn-ghost / .xx-btn-light buttons were never seen. Sample
                // them ALL, each with its EFFECTIVE background.
                var btnSel = 'button, .btn, [class*="btn"], [class*="button"], [role="button"], a.element[class]';
                var btns = [];
                try { btns = Array.prototype.slice.call(doc.querySelectorAll(btnSel)); } catch (e) {}
                btns.slice(0, 40).forEach(function (b) {
                    try {
                        if (b.closest && b.closest('.mw-editor, .no-select, .mw-powered-by')) { return; }
                        var t = (b.textContent || '').trim();
                        if (!t) { return; }
                        var cls = (b.className || '').split(/\s+/).filter(function (x) { return x && x !== 'element'; })[0];
                        add(b, (cls ? '.' + cls : b.tagName.toLowerCase()) + ' (button)');
                    } catch (e) {}
                });
                // The AI's sections + their first class (surfaces).
                doc.querySelectorAll('.mw-ai-built-section, .element[class]').forEach(function (s) {
                    var cls = (s.className || '').split(/\s+/).filter(function (x) {
                        return x && x !== 'element' && x !== 'mw-ai-built-section' && x !== 'edit' && x !== 'module';
                    })[0];
                    if (cls) { add(s, '.' + cls); }
                });
            } catch (e) {}
            return out.slice(0, 90);
        },

        // Collect the template's CSS custom properties (design tokens) from the
        // canvas :root/body so the backend get_css_vars tool can let the model SEE
        // the theme palette — brand colour, button colours, link colour, text and
        // background tokens, fonts, radii. Without this the model writes buttons
        // that inherit e.g. --mw-primary-color (orange) and end up orange-on-orange
        // against a section it also tinted with the same token. Brand/colour tokens
        // are sorted first and the list is capped to keep the payload small.
        collectCssVars() {
            const map = {};
            try {
                const doc = this.canvasDocument();
                const win = doc.defaultView || window;
                [doc.documentElement, doc.body].filter(Boolean).forEach(function (el) {
                    const cs = win.getComputedStyle(el);
                    for (let i = 0; i < cs.length; i++) {
                        const prop = cs[i];
                        if (prop && prop.indexOf('--') === 0 && !(prop in map)) {
                            const val = cs.getPropertyValue(prop).trim();
                            if (val) { map[prop] = val.slice(0, 80); }
                        }
                    }
                });
            } catch (e) {}
            const isBrand = function (k) {
                return /primary|secondary|accent|brand|colou?r|\bbg\b|background|link|text|btn|button|border|heading|paragraph|font|radius/i.test(k);
            };
            const keys = Object.keys(map).sort(function (a, b) { return (isBrand(b) ? 1 : 0) - (isBrand(a) ? 1 : 0); });
            const out = {};
            keys.slice(0, 90).forEach(function (k) { out[k] = map[k]; });
            return out;
        },

        // Detect which JS libraries are actually LOADED on the page (globals the
        // published page exposes), so the model drives motion/behaviour with them
        // (gsap/ScrollTrigger for motion, jQuery, Swiper, …) instead of guessing.
        // Checks the canvas window first (where the published page runs), then the
        // top window, and de-dupes by name.
        collectLibraries() {
            const found = [];
            const add = function (name, obj, ver) {
                if (obj) { found.push(ver ? { name: name, version: String(ver).slice(0, 16) } : { name: name }); }
            };
            const probe = function (w) {
                if (!w) { return; }
                try {
                    add('jQuery', w.jQuery || w.$, w.jQuery && w.jQuery.fn && w.jQuery.fn.jquery);
                    add('gsap', w.gsap, w.gsap && w.gsap.version);
                    add('ScrollTrigger', w.ScrollTrigger || (w.gsap && w.gsap.plugins && w.gsap.plugins.ScrollTrigger), w.ScrollTrigger && w.ScrollTrigger.version);
                    add('Swiper', w.Swiper, w.Swiper && w.Swiper.version);
                    add('bootstrap', w.bootstrap, w.bootstrap && w.bootstrap.Tooltip && w.bootstrap.Tooltip.VERSION);
                    add('Alpine', w.Alpine, w.Alpine && w.Alpine.version);
                    add('THREE', w.THREE, w.THREE && w.THREE.REVISION);
                    add('lottie', w.lottie || w.bodymovin);
                    add('anime', w.anime);
                    add('Splide', w.Splide);
                    add('AOS', w.AOS);
                } catch (e) {}
            };
            try {
                const doc = this.canvasDocument();
                const cwin = (doc && doc.defaultView) || null;
                probe(cwin);
                if (cwin !== window) { probe(window); }
            } catch (e) { probe(window); }
            const seen = {};
            const dedup = [];
            found.forEach(function (l) { if (!seen[l.name]) { seen[l.name] = 1; dedup.push(l); } });
            return dedup;
        },

        // Capture the element/layout the user has currently SELECTED in Live Edit,
        // so phrases like "change THIS to red" resolve to a real target. Assigns a
        // stable id if the selected node has none and returns a selector + a small
        // description the get_selected_element / get_selected_layout tools expose.
        capturedSelection() {
            const out = {};
            const describe = (el) => {
                if (!el || !el.tagName) { return null; }
                if (!el.id) { el.id = 'mw-ai-sel-' + Math.floor(Math.random() * 1e9).toString(36); }
                let styles = {};
                try {
                    const win = el.ownerDocument.defaultView;
                    const c = win.getComputedStyle(el);
                    styles = { color: c.color, background: c.backgroundColor, fontSize: c.fontSize, padding: c.padding, borderRadius: c.borderRadius };
                } catch (e) {}
                return {
                    selector: '#' + el.id,
                    tag: el.tagName.toLowerCase(),
                    id: el.id,
                    classes: String(el.className || '').split(/\s+/).filter(function (x) { return x && x.indexOf('mw-ai-sel-') !== 0; }).slice(0, 8),
                    text: (el.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 100),
                    styles: styles,
                };
            };
            try {
                const le = mw.top().app.liveEdit;
                const handles = le && le.handles;
                if (handles && handles.get) {
                    const elH = handles.get('element');
                    const layH = handles.get('layout');
                    out.element = describe(elH && elH.getTarget && elH.getTarget());
                    out.layout = describe(layH && layH.getTarget && layH.getTarget());
                }
            } catch (e) {}
            return out;
        },

        // Escape a plain string for safe insertion into HTML text.
        escapeHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        },

        // Is this node inside a NAVIGATION MENU module? Menus are DB-backed modules
        // rendered from menu-item records, so editing their text/link/visibility in
        // the DOM does NOT persist (a reload/reload_module re-renders from the DB).
        // Returns {menuId, itemId} when the node is in a menu (itemId '' if the menu
        // container but not a specific item), or null when it isn't a menu at all.
        menuTargetInfo(el) {
            if (!el || !el.closest) { return null; }
            const menu = el.closest('.module[data-type="menu"], .module[type="menu"], [data-type="menu"], .module-menu, .mw-menu-skin-com, nav .menu, ul.nav, .navbar-nav');
            if (!menu) { return null; }
            const item = el.closest('[data-item-id], [data-id], .nav-item, .menu-item, li');
            const itemId = item ? (item.getAttribute('data-item-id') || item.getAttribute('data-id') || '') : '';
            const menuModule = el.closest('.module[data-type="menu"], .module[type="menu"], [data-type="menu"], .module-menu');
            return { menuId: (menuModule && menuModule.id) || '', itemId: String(itemId || '') };
        },

        // Strip every <script> (block, stray or unclosed) from an HTML string. A
        // <script> never belongs in content HTML — the backend routes any inline JS
        // to the site custom-JS layer (apply_js file); this stops a corrupt / half-
        // streamed <script> chunk from leaking into the canvas as escaped, visible text.
        stripScripts(html) {
            return String(html == null ? '' : html)
                .replace(/<script\b[^>]*>[\s\S]*?<\/script\s*>/gi, '')
                .replace(/<\/?script[^>]*>/gi, '');
        },

        // Sanitise AI-authored section HTML before it touches the canvas: no
        // scripts, styles, iframes, Microweber <module> tags, or inline event
        // handlers / javascript: URLs. Returns a safe HTML string.
        // True (returns the offending scheme name) when a URL would execute as a
        // script or carry markup on the published page. Normalises the way a
        // browser does before dispatching a scheme — strips ALL leading/embedded
        // control + whitespace chars (so java&#9;script: can't slip past a
        // leading-only test) and lowercases — then blocks javascript:/vbscript:
        // and data: (except an inline data:image/* on a src, which is legit).
        isUnsafeUrl(val, isSrc) {
            const s = String(val || '').replace(/[\u0000- ]+/g, '').toLowerCase();
            if (/^(javascript|vbscript):/.test(s)) { return s.slice(0, s.indexOf(':')); }
            if (/^data:/.test(s)) {
                if (isSrc && /^data:image\//.test(s)) { return ''; }
                return 'data';
            }
            return '';
        },

        // Scrub a CSS string of script-executing / binding vectors while keeping
        // ordinary styling. Mirrors the server-side LiveEditXSSClean so a rich
        // <style> block the AI authors survives both gates identically. Carefully
        // worded so modern props that merely contain a substring (scroll-behavior,
        // overscroll-behavior) are NOT removed.
        sanitizeCssText(css) {
            let out = String(css || '');
            // Strip comments (can hide / split payloads).
            out = out.replace(/\/\*[\s\S]*?\*\//g, '');
            // Drop @import (remote pull / exfil).
            out = out.replace(/@import\b[^;]*;?/gi, '');
            // Blank dangerous url(...) payloads, keep the property using url().
            out = out.replace(/url\s*\(\s*["']?\s*(?:javascript|vbscript|livescript|mocha)\s*:[^)]*\)/gi, 'url()');
            out = out.replace(/url\s*\(\s*["']?\s*data\s*:\s*text\s*\/\s*html[^)]*\)/gi, 'url()');
            // Drop declarations whose PROPERTY is a binding/behavior/expression vector.
            out = out.replace(/(^|[^-\w])(?:-moz-binding|behaviou?r|expression)\s*:[^;{}]*;?/gi, '$1');
            // Drop declarations whose VALUE carries a vector.
            out = out.replace(/[a-z-]+\s*:\s*[^;{}]*(?:expression\s*\(|(?:javascript|vbscript|mocha|livescript)\s*:|-moz-binding)[^;{}]*;?/gi, '');
            // CSS never legitimately contains markup — strip any embedded tag
            // (</style> breakout or a swallowed <style>/<script> opening tag, which
            // would otherwise leave its on*= attributes as text) outright, then
            // drop any stray '<' so nothing can reconstitute a tag.
            out = out.replace(/<\s*\/?[a-zA-Z!][^>]*>?/g, '').replace(/</g, '');
            return out;
        },

        sanitizeSectionHtml(html) {
            const doc = this.canvasDocument();
            const tmp = doc.createElement('div');
            tmp.innerHTML = String(html || '');
            // Tags that never belong in content HTML: scripts, plugin embeds,
            // external resource links, and Microweber <module> tags (the backend
            // routes inline JS via apply_js; module markup must be emitted, not
            // injected as a string). <style> and <iframe> are kept but sanitised
            // below so AI-authored rich/designed pages survive.
            tmp.querySelectorAll('script,object,embed,link,module,base,meta').forEach((n) => n.remove());
            // Sanitise <style> blocks in place (keep the CSS, scrub the vectors).
            tmp.querySelectorAll('style').forEach((el) => {
                el.textContent = this.sanitizeCssText(el.textContent || '');
            });
            // Sanitise <iframe>: drop srcdoc, validate src scheme, remove if unsafe.
            tmp.querySelectorAll('iframe').forEach((el) => {
                el.removeAttribute('srcdoc');
                const src = String(el.getAttribute('src') || '');
                if (src && this.isUnsafeIframeSrc(src)) {
                    el.remove();
                }
            });
            tmp.querySelectorAll('*').forEach((el) => {
                Array.from(el.attributes).forEach((attr) => {
                    const name = attr.name.toLowerCase();
                    const val = String(attr.value || '');
                    if (name.indexOf('on') === 0) { el.removeAttribute(attr.name); return; }
                    if ((name === 'href' || name === 'src') && this.isUnsafeUrl(val, name === 'src')) {
                        el.removeAttribute(attr.name);
                    }
                });
            });
            return tmp.innerHTML;
        },

        // An <iframe> src is safe only on a scheme that can't execute script in
        // the embedded document. Mirrors LiveEditXSSClean::isSafeIframeSrc.
        isUnsafeIframeSrc(val) {
            const s = String(val || '').replace(/[\u0000- ]+/g, '').toLowerCase();
            if (s === '') { return true; }
            if (/^(javascript|vbscript|livescript|mocha|data):/.test(s)) { return true; }
            if (/^https?:\/\//.test(s)) { return false; }
            if (s.indexOf('//') === 0 || s.indexOf('/') === 0 || s.indexOf('{site_url}') === 0) { return false; }
            if (s.indexOf(':') === -1) { return false; } // scheme-less relative path
            return true;
        },

        // Inject AI CSS into a single global <style> kept LAST in the canvas head
        // (so it wins by source order). Accumulates across the session.
        injectGlobalCss(css) {
            const doc = this.canvasDocument();
            let el = doc.getElementById('mw-ai-global-css');
            if (!el) {
                el = doc.createElement('style');
                el.id = 'mw-ai-global-css';
            }
            // Merge the new CSS into the accumulated block BY SELECTOR rather than
            // blindly appending. Repeated apply_css calls (the model iterating on a
            // design) otherwise stack contradictory rules — the classic failure being
            // a later "background:#fff" landing on top of an earlier "color:#fff",
            // leaving white text on a white background (invisible section). Merging
            // keeps the latest value per property, and when a rule restates the
            // background without the text colour (or vice-versa) the now-orphaned
            // counterpart is dropped so contrast can't silently break. @media / at-
            // rule blocks are preserved verbatim (deduped by text).
            el.textContent = this.mergeGlobalCss(el.textContent || '', css);
            doc.head.appendChild(el); // move/keep last
        },

        // ── Per-PAGE custom CSS/JS (apply_page_css / apply_page_js) ───────────
        // The content-id current page being edited in Live Edit, or 0.
        currentPageContentId() {
            try {
                const led = mw.top().app.canvas.getLiveEditData();
                return (led && led.content && led.content.id) ? led.content.id : 0;
            } catch (e) { return 0; }
        },

        // Preview the page-scoped CSS in the canvas in a SEPARATE style block, kept
        // AFTER #mw-ai-global-css so (like on the published page) the page layer
        // overrides the global one. Returns the full merged page CSS.
        injectPageCss(css) {
            const doc = this.canvasDocument();
            let el = doc.getElementById('mw-ai-page-css');
            if (!el) { el = doc.createElement('style'); el.id = 'mw-ai-page-css'; }
            el.textContent = this.mergeGlobalCss(el.textContent || '', css);
            doc.head.appendChild(el); // keep last → wins over #mw-ai-global-css
            return el.textContent;
        },

        // Persist the full per-page CSS/JS immediately (overwrite semantics) via the
        // template-custom-css endpoints — no Live-Edit SAVE needed.
        savePageCssToServer(fullCss) {
            const id = this.currentPageContentId();
            if (!id) { return; }
            const ajax = { url: mw.settings.site_url + 'api/page_save_custom_css', type: 'POST', data: { content_id: id, css: fullCss } };
            const csrf = $('meta[name="csrf-token"]');
            if (csrf.length) { ajax.headers = { 'X-CSRF-TOKEN': csrf.attr('content') }; }
            try { $.ajax(ajax); } catch (e) {}
        },
        savePageJsToServer(fullJs) {
            const id = this.currentPageContentId();
            if (!id) { return; }
            const ajax = { url: mw.settings.site_url + 'api/page_save_custom_js', type: 'POST', data: { content_id: id, js: fullJs } };
            const csrf = $('meta[name="csrf-token"]');
            if (csrf.length) { ajax.headers = { 'X-CSRF-TOKEN': csrf.attr('content') }; }
            try { $.ajax(ajax); } catch (e) {}
        },

        // Split CSS into top-level blocks, respecting brace nesting so @media / at-
        // rules keep their nested content. Returns [{type:'rule', selector, body} |
        // {type:'at', text}].
        splitTopLevelCss(css) {
            const blocks = [];
            let i = 0; const n = css.length; let buf = '';
            while (i < n) {
                const ch = css[i];
                if (ch === '}') {
                    // A stray closing brace at top level (no open rule) — the sign of
                    // a malformed/truncated apply_css that desynced the stream. DROP it
                    // so the rest of the accumulated CSS re-syncs instead of every
                    // following rule being swallowed into a broken block (that is the
                    // bug where the whole #mw-ai-global-css layer stops parsing and the
                    // page renders unstyled). The text gathered so far is discarded.
                    buf = ''; i++; continue;
                }
                if (ch === '{') {
                    let depth = 1; let j = i + 1;
                    while (j < n && depth > 0) {
                        if (css[j] === '{') { depth++; }
                        else if (css[j] === '}') { depth--; }
                        j++;
                    }
                    const header = buf.trim();
                    // Unclosed block (depth never returned to 0): take the rest as its
                    // body and stop, rather than dropping the final char / mis-slicing.
                    const closed = depth === 0;
                    const inner = css.slice(i + 1, closed ? j - 1 : n);
                    if (header.charAt(0) === '@') { blocks.push({ type: 'at', text: header + ' {' + inner + '}' }); }
                    else if (header) { blocks.push({ type: 'rule', selector: header, body: inner }); }
                    buf = '';
                    i = closed ? j : n;
                } else { buf += ch; i++; }
            }
            return blocks;
        },

        // Guarantee balanced braces: drop stray '}' and close any unclosed '{'. A
        // last-resort guard so whatever we write into a <style> always parses fully
        // (one malformed rule can otherwise kill every rule after it).
        balanceCssBraces(css) {
            let out = ''; let depth = 0;
            const s = String(css || '');
            for (let i = 0; i < s.length; i++) {
                const ch = s[i];
                if (ch === '{') { depth++; out += ch; }
                else if (ch === '}') { if (depth > 0) { depth--; out += ch; } /* drop stray */ }
                else { out += ch; }
            }
            while (depth > 0) { out += '\n}'; depth--; }
            return out;
        },

        // Merge `add` CSS into `existing`, deduping flat rules by selector (later
        // declarations win) and dropping an orphaned color/background when only its
        // counterpart is restated. At-rule blocks are kept verbatim (deduped).
        mergeGlobalCss(existingCss, addCss) {
            const order = []; const bySel = {}; const atSeen = {}; const ats = [];
            const parseProps = function (body) {
                const p = {};
                String(body).split(';').forEach(function (decl) {
                    const idx = decl.indexOf(':');
                    if (idx > 0) {
                        const k = decl.slice(0, idx).trim(); const v = decl.slice(idx + 1).trim();
                        if (k && v) { p[k] = v; }
                    }
                });
                return p;
            };
            const handle = (blocks) => {
                blocks.forEach(function (b) {
                    if (b.type === 'at') {
                        const key = b.text.replace(/\s+/g, ' ').trim();
                        if (key && !atSeen[key]) { atSeen[key] = 1; ats.push(b.text); }
                        return;
                    }
                    const sel = b.selector;
                    if (!bySel[sel]) { bySel[sel] = {}; order.push(sel); }
                    const props = bySel[sel];
                    const np = parseProps(b.body);
                    const setsBg = ('background' in np) || ('background-color' in np);
                    const setsColor = ('color' in np);
                    if (setsBg && !setsColor) { delete props['color']; }
                    if (setsColor && !setsBg) { delete props['background']; delete props['background-color']; }
                    Object.keys(np).forEach(function (k) { props[k] = np[k]; });
                });
            };
            // STRIP CSS COMMENTS before parsing. The model likes to annotate its CSS
            // with /* section headers */; a comment can contain a stray { or } (e.g.
            // "/* use { } */") which desyncs the brace matcher, and on re-serialisation
            // a leading comment becomes part of the SELECTOR ("/* … */ .pz-hero {…}")
            // which the browser then fails to parse — breaking EVERY rule after it, so
            // the whole AI CSS layer goes dead and the page renders unstyled. Comments
            // carry no styling, so drop them. (Also self-heals an already-corrupted
            // accumulated layer on the next merge.)
            const stripComments = function (s) {
                return String(s || '')
                    .replace(/\/\*[\s\S]*?\*\//g, '')  // closed /* … */ comments
                    .replace(/\/\*[\s\S]*$/, '')        // an UNCLOSED/truncated comment → drop to end
                    .replace(/\*\//g, '');              // any orphan */ left by invalid nesting
            };
            handle(this.splitTopLevelCss(stripComments(existingCss || '')));
            handle(this.splitTopLevelCss(stripComments(addCss || '')));
            let out = '';
            order.forEach(function (sel) {
                const props = bySel[sel];
                const keys = Object.keys(props);
                if (!keys.length) { return; }
                out += sel + ' {\n' + keys.map(function (k) { return '  ' + k + ': ' + props[k] + ';'; }).join('\n') + '\n}\n';
            });
            ats.forEach(function (t) { out += '\n' + t.trim() + '\n'; });
            // Final guard: whatever we hand to the <style> must have balanced braces
            // so the browser parses every rule (a single stray/missing brace upstream
            // otherwise kills every rule after it → the page renders unstyled).
            return this.balanceCssBraces(out.trim()) + '\n';
        },

        // Rewrite LITERAL, token-backed declarations on BASE-ELEMENT selectors into
        // `var(--mw-token, <literal>)` so the Live-Edit "Customize Styles" panel (and
        // layout/template token edits) can still override the AI's design afterwards.
        // WHY: apply_css forces !important on every declaration, so a literal like
        // `h1 { color:#182433 !important }` can NOT be beaten by a later :root /
        // #layout token write — the panel edit then appears dead (the exact bug the
        // user hit: "editing the layout setting does nothing"). Wrapping the literal
        // in var() keeps the design identical by default BUT lets a token write win,
        // because custom-property resolution is independent of the consuming rule's
        // !important/source-order precedence.
        // BOUNDED ON PURPOSE: only rules whose rightmost simple selector is a base
        // element (body / h1-h6 / .h1-.h6 / p / li / blockquote / dd / dt /
        // figcaption / a) — the surfaces the Customize-Styles panel governs — and
        // only the handful of properties the --mw-* design tokens cover. The AI's own
        // decorative classes (.ot-card, .hero-badge) keep their literals untouched,
        // and a value already using var() is left alone (idempotent).
        tokenizeDesignCss(css) {
            const MAPS = {
                heading: { 'color': '--mw-heading-color', 'line-height': '--mw-line-height', 'letter-spacing': '--mw-letter-spacing', 'font-weight': '--mw-font-weight', 'text-transform': '--mw-text-transform', 'font-family': '--mw-heading-font-family' },
                body: { 'color': '--mw-body-color', 'background-color': '--mw-background-color', 'background': '--mw-background-color', 'line-height': '--mw-line-height', 'letter-spacing': '--mw-letter-spacing', 'font-weight': '--mw-font-weight', 'text-transform': '--mw-text-transform', 'font-family': '--mw-body-font-family' },
                text: { 'color': '--mw-paragraph-color', 'line-height': '--mw-line-height', 'letter-spacing': '--mw-letter-spacing', 'font-weight': '--mw-font-weight', 'text-transform': '--mw-text-transform' },
                link: { 'color': '--mw-link-color' },
                linkHover: { 'color': '--mw-link-hover-color' },
            };
            const kindOfPart = function (selPart) {
                const hover = /:hover\b/.test(selPart);
                // rightmost simple selector (after the last descendant/child/sibling combinator)
                let s = String(selPart).trim().split(/[\s>+~]+/).pop() || '';
                s = s.replace(/::?[a-z-]+(\([^)]*\))?/gi, ''); // strip pseudo-classes/elements
                s = s.replace(/\[[^\]]*\]/g, '');              // strip attribute selectors
                if (/\.h[1-6](\b|$)/.test(s)) { return 'heading'; }
                const m = s.match(/^([a-z0-9]+)/i);
                const el = m ? m[1].toLowerCase() : '';
                if (/^h[1-6]$/.test(el)) { return 'heading'; }
                if (el === 'body' || el === 'html') { return 'body'; }
                if (el === 'p' || el === 'li' || el === 'blockquote' || el === 'dd' || el === 'dt' || el === 'figcaption') { return 'text'; }
                if (el === 'a') { return hover ? 'linkHover' : 'link'; }
                return null;
            };
            // One shared kind for the whole selector list, or null if mixed/none —
            // keeps rules intact (no splitting) so the later merge-by-selector holds.
            const kindOfSelector = function (selector) {
                const parts = String(selector).split(',');
                let kind = null;
                for (let i = 0; i < parts.length; i++) {
                    const k = kindOfPart(parts[i]);
                    if (!k) { return null; }
                    if (kind === null) { kind = k; }
                    else if (kind !== k) { return null; }
                }
                return kind;
            };
            // A plain solid colour (hex / rgb[a] / hsl[a] / named) — NOT a gradient,
            // url(), or multi-layer `background` shorthand, which must stay literal.
            const isSimpleColor = function (v) {
                const s = String(v).trim();
                if (/url\s*\(|gradient|,|\//i.test(s)) { return false; }
                if (/\s/.test(s)) { return false; } // multiple tokens = shorthand, not a solid colour
                return /^#[0-9a-f]{3,8}$|^rgba?\([^)]*\)$|^hsla?\([^)]*\)$|^[a-z]+$/i.test(s);
            };
            const rewriteBody = function (body, map) {
                return String(body).split(';').map(function (decl) {
                    const raw = decl;
                    if (!decl.trim()) { return raw; }
                    const idx = decl.indexOf(':');
                    if (idx < 0) { return raw; }
                    const prop = decl.slice(0, idx).trim().toLowerCase();
                    let val = decl.slice(idx + 1).trim();
                    const token = map[prop];
                    if (!token || !val) { return raw; }
                    if (prop.indexOf('--') === 0) { return raw; } // a token assignment we already emitted (idempotent)
                    if (/var\s*\(/i.test(val)) { return raw; } // already tokenised
                    // `background` shorthand only tokenises a solid colour — a gradient /
                    // image / multi-layer value stays a literal so we don't lose it.
                    if (prop === 'background' && !isSimpleColor(val)) { return raw; }
                    // Lift a trailing !important OUTSIDE the var() — an !important
                    // inside a var() fallback is invalid CSS (would void the whole
                    // declaration). Matters when re-tokenising CSS that already ran
                    // through forceImportant (e.g. migrating a stored live_edit.css).
                    let bang = '';
                    const imp = val.match(/^([\s\S]*?)\s*!\s*important\s*$/i);
                    if (imp) { val = imp[1].trim(); bang = ' !important'; }
                    if (!val) { return raw; }
                    // Preserve the original leading whitespace/indent of the declaration.
                    const lead = decl.slice(0, decl.length - decl.trimStart().length);
                    // Emit TWO declarations:
                    //  1. the design TOKEN (clean, no !important) — the theme's own
                    //     token-consumer rules (which carry the template's !important)
                    //     then apply it, so the edit LANDS even on token-driven themes
                    //     (the "AI background does nothing" bug) with no !important of ours.
                    //  2. a var()-backed literal fallback for templates that have NO
                    //     consumer rule for this token — forceImportant later escalates
                    //     only THIS one (the custom property is left clean, see below).
                    return lead + token + ': ' + val + '; ' + lead + prop + ': var(' + token + ', ' + val + ')' + bang;
                }).join(';');
            };
            // A selector is "bare/global base" when EVERY comma-part is just a base
            // element (body / h1-h6 / .h1-.h6 / p / li / a / …) with NO ancestor,
            // class or id — i.e. the GLOBAL surface the Customize/Template panel
            // governs. For those, HOIST the design-token assignment to :root (where
            // set_css_var and the panel write it) instead of pinning it on the
            // element. A pinned `h1 { --mw-heading-color: … }` LOCALLY shadows :root,
            // so a later panel/global token write can never reach it — "editing the
            // heading colour does nothing after the AI styled it". The var()-backed
            // consumer stays on the element, so the AI value still renders by default.
            // SCOPED selectors (.hero h1) keep their LOCAL token — that is a
            // deliberate surface-contrast override, not meant to track the panel.
            const isBareBasePart = function (part) {
                let s = String(part).trim().replace(/::?[a-z-]+(\([^)]*\))?/gi, '');
                if (/[\s>+~]/.test(s)) { return false; }            // has a combinator → scoped
                if (/^\.h[1-6]$/.test(s)) { return true; }          // .h1-.h6 heading class
                if (/[.#\[]/.test(s)) { return false; }             // any other class/id/attr → scoped
                return /^(body|html|h[1-6]|p|li|blockquote|dd|dt|figcaption|a)$/i.test(s);
            };
            const isBareBaseSelector = function (selector) {
                const parts = String(selector).split(',');
                for (let i = 0; i < parts.length; i++) { if (!isBareBasePart(parts[i])) { return false; } }
                return true;
            };
            const splitTokenDecls = function (body) {
                const root = [], rest = [];
                String(body).split(';').forEach(function (decl) {
                    const d = decl.trim();
                    if (!d) { return; }
                    const idx = d.indexOf(':');
                    if (idx > 0 && d.slice(0, idx).trim().indexOf('--') === 0) { root.push(d); }
                    else { rest.push(d); }
                });
                return { root: root.join('; '), rest: rest.join('; ') };
            };
            const self = this;
            let out = '';
            this.splitTopLevelCss(css || '').forEach(function (b) {
                if (b.type !== 'rule') { out += b.text.trim() + '\n'; return; } // at-rules verbatim
                const map = MAPS[kindOfSelector(b.selector)];
                if (!map) { out += b.selector + ' {' + b.body + '}\n'; return; }
                const body = rewriteBody(b.body, map);
                if (isBareBaseSelector(b.selector)) {
                    const parts = splitTokenDecls(body);
                    if (parts.root) { out += ':root { ' + parts.root + '; }\n'; }
                    out += b.selector + ' {' + (parts.rest ? ' ' + parts.rest + '; ' : '') + '}\n';
                } else {
                    out += b.selector + ' {' + body + '}\n';
                }
            });
            return out.trim() + '\n';
        },

        // Force `!important` on every declaration so AI design CSS reliably WINS the
        // cascade over the template's own rules (user request — the footer/header/
        // menu etc. otherwise kept the template colour). Brace-aware: recurses into
        // @media / @supports, but leaves @keyframes / @font-face / @import verbatim
        // (where !important is invalid). Declarations that already have !important
        // are left as-is (idempotent, so re-merged CSS doesn't stack it).
        forceImportant(css) {
            const self = this;
            const bumpDecls = function (body) {
                return String(body).split(';').map(function (decl) {
                    const d = decl.trim();
                    if (!d) { return ''; }
                    if (/!important\s*$/i.test(d)) { return d; }
                    const idx = d.indexOf(':');
                    if (idx < 0) { return d; }
                    // Leave CLEAN both (a) a --mw-* token ASSIGNMENT and (b) a
                    // declaration that CONSUMES one (value has var(--mw-...)). Both are
                    // the token channel; keeping them !important-free lets the panel /
                    // a later token write retune them (they still win by SOURCE ORDER —
                    // the AI block loads after the template base). Forcing !important
                    // here is what locked the design against the Template editor.
                    if (d.slice(0, idx).trim().indexOf('--') === 0) { return d; }
                    if (/var\(\s*--mw-/i.test(d.slice(idx + 1))) { return d; }
                    return d + ' !important';
                }).filter(Boolean).join('; ');
            };
            let out = '';
            this.splitTopLevelCss(css || '').forEach(function (b) {
                if (b.type === 'rule') {
                    const body = bumpDecls(b.body);
                    if (body) { out += b.selector + ' { ' + body + '; }\n'; }
                    return;
                }
                // at-rule
                const m = b.text.match(/^\s*([^{]+?)\s*\{([\s\S]*)\}\s*$/);
                const header = m ? m[1].trim() : '';
                if (m && /^@(media|supports)\b/i.test(header)) {
                    out += header + ' {\n' + self.forceImportant(m[2]) + '}\n'; // recurse into nested rules
                } else {
                    out += b.text.trim() + '\n'; // @keyframes/@font-face/@import — verbatim
                }
            });
            return out.trim() + '\n';
        },

        // Persist the accumulated global AI CSS to the template's custom CSS file
        // so the design is global and survives SAVE. Reads the current file,
        // replaces any previous AI block (sentinel-marked) and appends the fresh
        // one after the template's own rules. Debounced + best-effort.
        persistGlobalCss() {
            const self = this;
            clearTimeout(self._persistCssTimer);
            self._persistCssTimer = setTimeout(function () { self._doPersistGlobalCss(); }, 800);
        },

        // Persist the AI CSS RIGHT NOW, cancelling any pending debounce. Called
        // from the save paths so clicking Save (or a turn ending) writes the
        // global design immediately instead of waiting on the 800ms debounce —
        // which a quick refresh could otherwise beat, losing the CSS. Returns the
        // persist promise so callers can await it.
        flushGlobalCss() {
            clearTimeout(this._persistCssTimer);
            try { return this._doPersistGlobalCss(); } catch (e) { return Promise.resolve(); }
        },

        // Snapshot the AI CSS style elements (#mw-ai-global-css / #mw-ai-page-css)
        // BEFORE a turn runs, so a FAILED turn can be rolled back to the last
        // known-good design instead of leaving (and saving) a half-applied / broken
        // state. WHY: apply_css mutates #mw-ai-global-css live AND schedules an
        // 800ms debounced persist to the template's live_edit.css. If the turn then
        // errors, that debounce would still fire and OVERWRITE the previously-saved
        // good CSS with the partial one — the "my old CSS is gone after a failed
        // edit" bug. We capture existence + content + the seeded flag so restore is
        // exact (an element the turn CREATED is removed again, not left empty).
        snapshotAiCss() {
            const snap = { ids: {} };
            try {
                const doc = this.canvasDocument();
                ['mw-ai-global-css', 'mw-ai-page-css'].forEach(function (id) {
                    const el = doc.getElementById(id);
                    snap.ids[id] = el
                        ? { existed: true, text: el.textContent || '', seeded: el.dataset ? el.dataset.seeded : undefined }
                        : { existed: false };
                });
            } catch (e) {}
            return snap;
        },

        // The CURRENT AI-authored CSS on the canvas (#mw-ai-global-css +
        // #mw-ai-page-css), so the agent can SEE the existing design and extend /
        // fix it instead of writing apply_css blind (which stacks duplicate or
        // contradictory rules). Capped so a huge accumulated layer can't blow the
        // prompt; the merge dedupes by selector so this stays bounded in practice.
        // scope: 'global' (#mw-ai-global-css, the shared/template layer), 'page'
        // (#mw-ai-page-css, this page only), or 'all' (both, labelled). Default 'all'.
        getAiCssText(scope = 'all', maxLen = 24000) {
            var ids = scope === 'global' ? ['mw-ai-global-css']
                : scope === 'page' ? ['mw-ai-page-css']
                : ['mw-ai-global-css', 'mw-ai-page-css'];
            var css = '';
            try {
                var doc = this.canvasDocument();
                ids.forEach(function (id) {
                    var el = doc.getElementById(id);
                    var t = el && el.textContent ? el.textContent.trim() : '';
                    if (!t) { return; }
                    css += (css ? '\n\n' : '') + (scope === 'all' ? '/* ' + id + ' */\n' : '') + t;
                });
            } catch (e) {}
            css = css.trim();
            if (css.length > maxLen) { css = css.slice(0, maxLen) + '\n/* …(truncated; use change_css to edit a specific rule)… */'; }
            return css;
        },

        // Restore the AI CSS to a snapshot and CANCEL any pending persist, so a
        // failed turn neither shows nor saves a broken design. Re-asserts the style
        // elements last in <head> so the restored CSS keeps winning by source order.
        rollbackAiCss(snap) {
            if (!snap || !snap.ids) { return; }
            // Kill the queued debounced save first — the whole point is to stop the
            // failed turn's CSS from being persisted over the good one.
            try { clearTimeout(this._persistCssTimer); } catch (e) {}
            try {
                const doc = this.canvasDocument();
                Object.keys(snap.ids).forEach(function (id) {
                    const prior = snap.ids[id];
                    const el = doc.getElementById(id);
                    if (!prior.existed) {
                        // The turn created this element — remove it to revert fully.
                        if (el && el.parentNode) { el.parentNode.removeChild(el); }
                        return;
                    }
                    if (el) {
                        el.textContent = prior.text;
                        if (el.dataset) {
                            if (typeof prior.seeded === 'undefined') { delete el.dataset.seeded; }
                            else { el.dataset.seeded = prior.seeded; }
                        }
                        doc.head.appendChild(el); // keep last so it still wins
                    }
                });
            } catch (e) {
                try { console.error('[mw-ai] rollbackAiCss error:', e && (e.message || e)); } catch (_) {}
            }
        },

        // Mark the design as having unsaved changes so leaving/refreshing the page
        // trips Live Edit's "Leave site? Changes may not be saved" prompt. Global
        // CSS / CSS-var edits aren't tied to an `.edit.changed` region (which is
        // what registerChangedState flags for content), so they need this explicit
        // dirty signal — otherwise a refresh silently discarded the AI CSS design.
        markDesignDirty() {
            try { mw.top().app.registerAskUserToStay(true); } catch (e) {}
        },

        async _doPersistGlobalCss() {
            try {
                const doc = this.canvasDocument();
                const el = doc.getElementById('mw-ai-global-css');
                if (!el || !el.textContent.trim()) { return; }

                const editor = mw.top().app && mw.top().app.cssEditor;
                const settings = (editor && editor.settings) ? editor.settings : {};
                const saveUrl = settings.saveUrl || (mw.settings.api_url + 'current_template_save_custom_css');
                const cssUrl = settings.cssUrl;

                let base = '';
                if (cssUrl) {
                    try { base = await fetch(cssUrl, { cache: 'no-store' }).then(function (r) { return r.text(); }); } catch (e) {}
                }
                // The AI block is CUMULATIVE across pages. On the first persist of
                // this page load, seed the (freshly-created) style element with the
                // block already saved by earlier pages/turns, so styling this page
                // ADDS to the site design instead of replacing it. After seeding,
                // the element is the single source of truth and we just re-save it.
                const prev = (base.match(/\/\* MW-AI-CSS-START \*\/([\s\S]*?)\/\* MW-AI-CSS-END \*\//) || [null, ''])[1].trim();
                if (el.dataset.seeded !== '1') {
                    if (prev) { el.textContent = prev + '\n' + el.textContent; }
                    el.dataset.seeded = '1';
                }
                const aiCss = el.textContent.trim();
                if (!aiCss) { return; }

                base = base.replace(/\/\* MW-AI-CSS-START \*\/[\s\S]*?\/\* MW-AI-CSS-END \*\//g, '').trim();
                const combined = base + '\n\n/* MW-AI-CSS-START */\n' + aiCss + '\n/* MW-AI-CSS-END */\n';

                const data = { css_file_content: combined };
                try {
                    const led = mw.top().app.canvas.getLiveEditData();
                    if (led && led.template_name) { data.active_site_template = led.template_name; }
                    if (led && led.content) { data.content_id = led.content.id; }
                } catch (e) {}

                const ajax = { url: saveUrl, type: 'POST', data: data };
                const csrf = $('meta[name="csrf-token"]');
                if (csrf.length) { ajax.headers = { 'X-CSRF-TOKEN': csrf.attr('content') }; }
                // Await + verify. If the save fails (validation, auth, network) do NOT
                // swallow it silently — the design would be lost with no sign. Retry
                // once, then surface a clear error so the user knows to re-save.
                try {
                    const res = await $.ajax(ajax);
                    // The endpoint echoes back {url, content}; treat a missing/blank
                    // content as a failure worth retrying.
                    const okContent = res && (typeof res.content === 'string');
                    if (!okContent) { throw new Error('save response had no content'); }
                    return res;
                } catch (firstErr) {
                    try {
                        const res2 = await $.ajax(ajax);
                        return res2;
                    } catch (secondErr) {
                        const msg = (secondErr && (secondErr.responseText || secondErr.statusText || secondErr.message)) || 'unknown error';
                        try { console.error('[mw-ai] global CSS save failed:', msg); } catch (e) {}
                        try { mw.top().notification && mw.top().notification.error(mw.lang('The design CSS could not be saved. Please try Save again.'), 6000); } catch (e) {}
                        throw secondErr;
                    }
                }
            } catch (e) {
                try { console.error('[mw-ai] persistGlobalCss error:', e && (e.message || e)); } catch (_) {}
            }
        },

        // Very small flat-CSS parser: "sel { a:1; b:2 } sel2 { c:3 }" ->
        // [{selector, props:{a:'1', b:'2'}}, ...]. Rules containing nested "{"
        // (e.g. @media) are returned raw so applyCss can inject them verbatim.
        parseCss(css) {
            const rules = [];
            const raw = [];
            const re = /([^{}]+)\{([^{}]*)\}/g;
            let m;
            let matchedTo = 0;
            while ((m = re.exec(css)) !== null) {
                const selector = m[1].trim();
                const body = m[2].trim();
                if (!selector) { continue; }
                if (/@/.test(selector) || selector.indexOf('{') !== -1) {
                    raw.push(m[0]);
                    matchedTo = re.lastIndex;
                    continue;
                }
                const props = {};
                body.split(';').forEach(function(decl) {
                    const idx = decl.indexOf(':');
                    if (idx > 0) {
                        const prop = decl.slice(0, idx).trim();
                        const val = decl.slice(idx + 1).trim();
                        if (prop && val) { props[prop] = val; }
                    }
                });
                if (Object.keys(props).length) {
                    rules.push({ selector: selector, props: props });
                }
                matchedTo = re.lastIndex;
            }
            // Anything the rule regex could not structure (at-rules etc.) keeps
            // its visual effect via a raw injected block.
            if (matchedTo < css.length && /@/.test(css.slice(matchedTo))) {
                raw.push(css.slice(matchedTo));
            }
            return { rules: rules, raw: raw };
        },

        // The frontend tool implementations. Keyed by the backend tool name.
        frontendTools: {
            // task-2026-09-07-choices — the model offers the user options; the
            // conversation panel (mw-ai-conversation.js onTool) renders them as
            // clickable pills. No canvas mutation here — just acknowledge so
            // applyEdit doesn't flag it as an unknown tool.
            offer_choices: function(args, api) {
                return { ok: true, message: 'offered choices' };
            },

            apply_css: function(args, api) {
                const css = (args && args.css) ? String(args.css) : '';
                if (!css.trim()) { return { ok: false, message: 'empty css' }; }

                // Full-scope design: write to the GLOBAL Live-Edit custom CSS, not
                // the per-region temp style. Inject it into a single global <style>
                // appended LAST in the canvas <head> — so at equal specificity it
                // already wins by SOURCE ORDER — and persist it to the template's
                // custom CSS file so it is global and survives SAVE.
                // task-2026-09-24: FORCE !important (user request). Source-order
                // precedence was not enough — the template's own header/footer/menu
                // rules (often more specific or body-scoped) outranked AI CSS, so
                // "make the footer green" appeared to do nothing. Forcing !important
                // makes AI design CSS win the cascade. Trade-off: the ESE can no
                // longer override these rules; re-styling is done by the AI itself
                // (apply_css again). @keyframes/@font-face are left untouched.
                // tokenizeDesignCss first: literal, token-backed declarations on base
                // elements (h1/p/a/body…) become var(--mw-token, literal) so a later
                // Customize-Styles / layout-token edit can still override them despite
                // the forced !important (otherwise the panel edit appears dead).
                api.injectGlobalCss(api.forceImportant(api.tokenizeDesignCss(css)));
                api.persistGlobalCss();
                api.markDesignDirty();
                return { ok: true, message: 'Applied global CSS. VERIFY NOW: call '
                    + 'get_computed_styles on the element(s) you just styled and '
                    + 'confirm EACH property actually changed to the value you set. '
                    + 'If a value did NOT change, another rule overlaps/outranks '
                    + 'yours — escalate: raise specificity (prefix a real ancestor '
                    + 'id/class the element has, or target the exact child that '
                    + 'paints it), or set the matching theme token with set_css_var. '
                    + '(This CSS is already emitted with !important, so when it still '
                    + 'does not take, the cause is specificity/selector, not a missing '
                    + '!important.) Do not report "done" until the computed style '
                    + 'matches what you intended.' };
            },

            // Per-PAGE CSS: like apply_css but scoped to the CURRENT page by content
            // id. Previews in the canvas (a block kept after the global one so it
            // wins) and persists immediately to the page-scoped file — no SAVE needed.
            apply_page_css: function(args, api) {
                const css = (args && args.css) ? String(args.css) : '';
                if (!css.trim()) { return { ok: false, message: 'empty css' }; }
                const id = api.currentPageContentId();
                if (!id) { return { ok: false, message: 'No current page content id — open a page in Live Edit first.' }; }
                const full = api.injectPageCss(api.forceImportant(api.tokenizeDesignCss(css)));
                api.savePageCssToServer(full);
                return { ok: true, message: 'Applied + saved CSS for THIS page only '
                    + '(content ' + id + '). VERIFY NOW: call get_computed_styles on '
                    + 'the element(s) you styled and confirm each property changed. If '
                    + 'not, another rule overlaps yours — raise specificity or target '
                    + 'the exact painting element (the CSS already carries !important). '
                    + 'Do not report "done" until the computed style matches.' };
            },

            // Per-PAGE JS: scoped to the current page by content id. Overwrite
            // semantics (the model sends the full script). Runs on the published
            // page only, so nothing executes in the editor.
            apply_page_js: function(args, api) {
                const js = (args && args.js) ? String(args.js) : '';
                if (!js.trim()) { return { ok: false, message: 'empty js' }; }
                const id = api.currentPageContentId();
                if (!id) { return { ok: false, message: 'No current page content id — open a page in Live Edit first.' }; }
                api.savePageJsToServer(js);
                return { ok: true, message: 'saved JS for THIS page only (content ' + id + '); runs on the published page' };
            },

            // apply_js / replace_js do their REAL work server-side: custom JS must
            // never run inside the editor canvas (a looping/broken script would break
            // editing), so the backend persists it to the site custom-JS layer and
            // LiveEditJsFooterTags serves it on the PUBLISHED page only. There is no
            // canvas echo — acknowledge success here so the tool chip reflects that
            // the server saved it. Without these, applyEdit reports "unknown tool"
            // and shows a ✕ on a call that actually succeeded.
            apply_js: function() {
                return { ok: true, message: 'Custom JavaScript saved to the site (server-side). It runs on the PUBLISHED page, not in the editor — reload the live page to see it.' };
            },
            replace_js: function() {
                return { ok: true, message: 'Custom JavaScript updated (server-side). It runs on the PUBLISHED page, not in the editor — reload the live page to see it.' };
            },

            // Set (override) one or more template CSS custom properties globally,
            // e.g. retint the brand colour: {"vars": {"--mw-primary-color": "#0d6efd"}}
            // or a single {"name": "--mw-btn-background-color", "value": "#111"}.
            // Writes a `:root { … }` rule through the same global-CSS path as
            // apply_css so it wins by source order and persists on SAVE.
            set_css_var: function(args, api) {
                let vars = null;
                if (args && args.vars) {
                    if (typeof args.vars === 'object') { vars = args.vars; }
                    else if (typeof args.vars === 'string') { try { vars = JSON.parse(args.vars); } catch (e) { vars = null; } }
                }
                if (!vars && args && args.name) { vars = {}; vars[String(args.name)] = String(args.value != null ? args.value : ''); }
                if (!vars || !Object.keys(vars).length) { return { ok: false, message: 'no css vars given (pass {vars:{"--x":"y"}} or {name,value})' }; }
                const decls = [];
                Object.keys(vars).forEach(function (k) {
                    let name = String(k).trim();
                    if (!name) { return; }
                    if (name.indexOf('--') !== 0) { name = '--' + name.replace(/^-+/, ''); } // tolerate a bare token
                    const val = String(vars[k] != null ? vars[k] : '').trim();
                    if (val) { decls.push('  ' + name + ': ' + val + ';'); }
                });
                if (!decls.length) { return { ok: false, message: 'no valid css var declarations' }; }
                const css = ':root {\n' + decls.join('\n') + '\n}';
                api.injectGlobalCss(css);
                api.persistGlobalCss();
                api.markDesignDirty();
                return { ok: true, message: 'set ' + decls.length + ' css var(s)' };
            },

            set_text: function(args, api) {
                const selector = (args && args.selector) ? String(args.selector) : '';
                const text = (args && typeof args.text !== 'undefined') ? String(args.text) : '';
                if (!selector) { return { ok: false, message: 'no selector' }; }
                const doc = api.canvasDocument();
                let el = doc.querySelector(selector);
                let relaxed = false;
                if (!el && selector.indexOf('>') !== -1) {
                    // The model frequently emits an over-strict direct-child chain
                    // (e.g. ".row.text-center > p") when the target is nested one
                    // level deeper than it guessed — the exact selector then misses.
                    // Relax every ">" to a descendant combinator, but accept the
                    // match ONLY when it resolves to exactly one element, so a loose
                    // selector can never silently edit the WRONG node.
                    const loose = selector.replace(/\s*>\s*/g, ' ');
                    let cand = null;
                    try { cand = doc.querySelectorAll(loose); } catch (e) { cand = null; }
                    if (cand && cand.length === 1) { el = cand[0]; relaxed = true; }
                }
                if (!el) { return { ok: false, message: 'no element for ' + selector + ' (a descendant-combinator relax was tried too and did not resolve to a single element). Call get_dom to re-read the module\'s CURRENT structure and copy a selector that exists.' }; }
                // A navigation menu is a DB-backed module — a DOM text edit is thrown
                // away on the next render. Redirect to edit_menu_item so it persists.
                const menu = api.menuTargetInfo(el);
                if (menu) {
                    return { ok: false, message: 'That is a NAVIGATION MENU item' + (menu.itemId ? (' (id ' + menu.itemId + ')') : '')
                        + '. Menu items are a database-backed module, so set_text on the DOM will NOT persist. Use edit_menu_item(id=' + (menu.itemId || '<get it from get_menu>') + ', title="' + text + '") to rename it (or url / content_id to change where it points). Call get_menu first if you need the id.' };
                }
                // set_text is for TEXT — never an <img> (or a logo image). Setting
                // textContent on an image does nothing useful; use set_image.
                if (el.tagName === 'IMG') {
                    return { ok: false, message: 'That is an <img>, which has no text. Use set_image(selector, url) to change the picture/logo — set_text does nothing on an image.' };
                }
                // No-op guard: the element already shows this exact text. Skip so the
                // model does not "update" the same element over and over (looping).
                if (String(el.textContent).trim() === text.trim()) {
                    return { ok: true, message: 'text already set (no change)' };
                }
                el.textContent = text;
                try { mw.top().app.registerChangedState(el); } catch (e) {}
                return { ok: true, message: relaxed ? 'text updated (matched via relaxed selector)' : 'text updated' };
            },

            set_image: function(args, api) {
                const selector = (args && args.selector) ? String(args.selector) : '';
                const url = (args && args.url) ? String(args.url) : '';
                if (!selector || !url) { return { ok: false, message: 'selector+url required' }; }
                const doc = api.canvasDocument();
                let el = doc.querySelector(selector);
                if (!el) { return { ok: false, message: 'no element for ' + selector }; }
                if (el.tagName !== 'IMG') {
                    const inner = el.querySelector('img');
                    if (inner) { el = inner; }
                }
                if (el.tagName === 'IMG') {
                    el.src = url;
                    el.removeAttribute('srcset');
                } else {
                    el.style.backgroundImage = 'url("' + url + '")';
                }
                try { mw.top().app.registerChangedState(el); } catch (e) {}
                return { ok: true, message: 'image updated' };
            },

            // Surgical HTML edit (str_replace style) — change PART of an element's
            // inner HTML without re-emitting the whole block. The model reads the
            // current HTML with get_dom, copies the EXACT snippet to change, and
            // passes find + replace. Saves tokens on edits and avoids clobbering
            // siblings. find must match the live HTML verbatim (whitespace + attrs).
            edit_html: function(args, api) {
                const selector = (args && args.selector) ? String(args.selector) : '';
                const find = (args && args.find) ? String(args.find) : '';
                // Never write a <script> into content HTML (backend routes inline JS to apply_js); strip it here.
                const replace = api.stripScripts((args && typeof args.replace !== 'undefined') ? String(args.replace) : '');
                if (!selector) { return { ok: false, message: 'no selector' }; }
                if (!find) { return { ok: false, message: 'no "find" snippet — pass the exact current HTML to replace' }; }
                const doc = api.canvasDocument();
                const el = doc.querySelector(selector);
                if (!el) { return { ok: false, message: 'no element for ' + selector }; }
                const menu = api.menuTargetInfo(el);
                if (menu) { return { ok: false, message: 'That is a navigation MENU (DB-backed) — a DOM edit will not persist. Use edit_menu_item, not edit_html.' }; }
                const cur = String(el.innerHTML);
                if (cur.indexOf(find) !== -1) {
                    el.innerHTML = cur.split(find).join(replace);
                    try { mw.top().app.registerChangedState(el); } catch (e) {}
                    return { ok: true, message: 'edited html in ' + selector };
                }
                // Whitespace-tolerant fallback. The #1 false "not found" is a `find`
                // that differs from the live innerHTML ONLY in insignificant
                // whitespace — the browser serialises indentation/newlines/attribute
                // spacing differently from what get_dom returned, so a verbatim copy
                // still fails an exact substring match. Retry with each run of
                // whitespace in `find` allowed to match any whitespace run; the
                // non-whitespace parts stay escaped and exact, so this never matches
                // structurally different HTML. Only applied when the match is
                // UNAMBIGUOUS (exactly one occurrence) to avoid editing the wrong spot.
                var flexSrc = find.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s+');
                var flexRe = null;
                try { flexRe = new RegExp(flexSrc, 'g'); } catch (e) { flexRe = null; }
                var matches = flexRe ? cur.match(flexRe) : null;
                if (matches && matches.length >= 1) {
                    // Replace every occurrence of the (first) matched text, mirroring
                    // the exact-match path's replace-all behaviour.
                    el.innerHTML = cur.split(matches[0]).join(replace);
                    try { mw.top().app.registerChangedState(el); } catch (e) {}
                    return { ok: true, message: 'edited html in ' + selector + ' (whitespace-tolerant match)' };
                }
                // Own-tag fallback. The model frequently passes the element's OWN
                // opening tag in `find` — e.g. to add a marker class:
                //   find:    <section class="text-center py-5">
                //   replace: <section class="text-center py-5 hero-pizza">
                // That tag is NOT part of innerHTML, so every check above misses it
                // and the edit fails ("was not found inside"). Retry against the
                // element's OUTER HTML (which includes its own tag). Exact then
                // whitespace-tolerant, UNAMBIGUOUS matches only; refuse the page
                // content region / document root so a bad outer edit can't blow the
                // page away. Replacing outerHTML detaches `el`, so mark the parent.
                var isRegion = el.matches && el.matches('.edit[rel][field]');
                var tagU = (el.tagName || '').toUpperCase();
                var parentRef = el.parentNode;
                if (parentRef && !isRegion && tagU !== 'BODY' && tagU !== 'HTML' && tagU !== 'HEAD') {
                    var outer = String(el.outerHTML);
                    if (outer.indexOf(find) !== -1 && outer.split(find).length === 2) {
                        el.outerHTML = outer.split(find).join(replace);
                        try { mw.top().app.registerChangedState(parentRef); } catch (e) {}
                        return { ok: true, message: 'edited html in ' + selector + ' (matched the element\'s own tag)' };
                    }
                    var outMatches = flexRe ? outer.match(flexRe) : null;
                    if (outMatches && outMatches.length === 1) {
                        el.outerHTML = outer.split(outMatches[0]).join(replace);
                        try { mw.top().app.registerChangedState(parentRef); } catch (e) {}
                        return { ok: true, message: 'edited html in ' + selector + ' (own tag, whitespace-tolerant)' };
                    }
                }
                return { ok: false, message: 'the "find" HTML was not found inside ' + selector + '. It may have ALREADY been changed by an earlier edit this turn — call get_dom to re-read the CURRENT HTML of ' + selector + ' and copy the snippet verbatim (do not paraphrase). To add a class/attribute to THIS element\'s own tag, pass its exact opening tag as find; for a visible-text change prefer set_text; for styling prefer apply_css.' };
            },

            // Surgical CSS edit — find/replace within the accumulated AI design CSS,
            // to CHANGE or REMOVE a rule you already wrote without re-sending it all.
            // To ADD a new rule, prefer apply_css (it merges by selector). Read the
            // current CSS with get_css and copy the exact snippet to change.
            replace_css: function(args, api) {
                const find = (args && args.find) ? String(args.find) : '';
                const replace = (args && typeof args.replace !== 'undefined') ? String(args.replace) : '';
                if (!find) { return { ok: false, message: 'no "find" snippet' }; }
                const doc = api.canvasDocument();
                const el = doc.getElementById('mw-ai-global-css');
                const cur = el ? String(el.textContent || '') : '';
                if (!cur) { return { ok: false, message: 'no AI CSS yet — use apply_css to add rules first' }; }
                if (cur.indexOf(find) === -1) {
                    return { ok: false, message: 'the "find" CSS was not found. The stored AI CSS carries !important on each declaration; read it with get_css and copy the exact snippet, or use apply_css to add/override a rule (it merges by selector).' };
                }
                el.textContent = cur.split(find).join(replace);
                doc.head.appendChild(el);
                api.persistGlobalCss();
                api.markDesignDirty();
                return { ok: true, message: 'replaced css snippet' };
            },

            // Delete an element/section/module. Reuses the canonical
            // elementActions.deleteElement with skipConfirm=true (no modal for the
            // AI); falls back to a direct remove + changed-state registration.
            delete_element: function(args, api) {
                const selector = (args && args.selector) ? String(args.selector) : '';
                if (!selector) { return { ok: false, message: 'no selector' }; }
                const doc = api.canvasDocument();
                const el = doc.querySelector(selector);
                if (!el) { return { ok: false, message: 'no element for ' + selector }; }
                // Safety guards — delete_element is for a single duplicate/unwanted
                // element, NOT for wiping the page. Refuse structural containers so a
                // bad selector can't blank the whole content.
                const tag = (el.tagName || '').toUpperCase();
                if (tag === 'BODY' || tag === 'HTML' || tag === 'HEAD') {
                    return { ok: false, message: 'refused: cannot delete <' + tag.toLowerCase() + '>.' };
                }
                if (el.matches && el.matches('.edit[rel][field]')) {
                    return { ok: false, message: 'refused: "' + selector + '" is the page CONTENT REGION, not a section. Delete a specific section/element inside it, or hide something with apply_css. Deleting the region would wipe the whole page.' };
                }
                // Deleting the content region's ONLY / outermost content wrapper would
                // empty the page — make the model target the actual sub-section.
                const region = api.contentRegion();
                if (region && (el === region || el.contains(region))) {
                    return { ok: false, message: 'refused: "' + selector + '" contains the whole page content. Target a specific section inside it instead.' };
                }
                // Menu = DB-backed module; a DOM removal won't persist.
                const menuD = api.menuTargetInfo(el);
                if (menuD && menuD.itemId) {
                    return { ok: false, message: 'That is a NAVIGATION MENU item (id ' + menuD.itemId + '). Use edit_menu_item(id=' + menuD.itemId + ', remove=true) to delete it so it persists.' };
                }
                // Per-turn delete cap. The model sometimes deletes many elements to
                // "redo" a design and wipes the page. Allow a few genuine duplicate
                // removals, then refuse — restyle instead of deleting. Reset each turn
                // (a fresh MwAi instance per stream => _turnDeletes starts undefined).
                api._turnDeletes = (api._turnDeletes || 0) + 1;
                if (api._turnDeletes > 3) {
                    return { ok: false, message: 'refused: you have already deleted 3 elements this turn. Deleting more risks wiping the page. Do NOT delete content to redo a design — RESTYLE it in place with apply_css / set_css_var instead. Only delete a genuine duplicate the user explicitly asked to remove.' };
                }
                try {
                    const editParent = mw.top().tools.firstParentOrCurrentWithClass(el, 'edit');
                    const ea = api.elementActions();
                    if (ea && ea.deleteElement) {
                        ea.deleteElement(el, true);
                    } else {
                        if (editParent) { mw.top().app.registerChangedState(editParent, true); }
                        el.remove();
                    }
                    if (editParent) { try { mw.top().app.registerChangedState(editParent, true); } catch (e) {} }
                    return { ok: true, message: 'deleted ' + selector };
                } catch (e) { return { ok: false, message: String(e && e.message || e) }; }
            },

            // Reorder an element among its siblings (up/down/top/bottom).
            move_element: function(args, api) {
                const selector = (args && args.selector) ? String(args.selector) : '';
                const dir = (args && args.direction) ? String(args.direction).toLowerCase() : 'up';
                if (!selector) { return { ok: false, message: 'no selector' }; }
                const doc = api.canvasDocument();
                const el = doc.querySelector(selector);
                if (!el) { return { ok: false, message: 'no element for ' + selector }; }
                const parent = el.parentElement;
                if (!parent) { return { ok: false, message: 'element has no parent' }; }
                try {
                    if (dir === 'top') {
                        parent.insertBefore(el, parent.firstElementChild);
                    } else if (dir === 'bottom') {
                        parent.appendChild(el);
                    } else if (dir === 'down') {
                        const n = el.nextElementSibling;
                        if (n) { parent.insertBefore(n, el); }
                    } else { // up
                        const p = el.previousElementSibling;
                        if (p) { parent.insertBefore(el, p); }
                    }
                    const editParent = mw.top().tools.firstParentOrCurrentWithClass(el, 'edit') || parent;
                    try { mw.top().app.registerChangedState(editParent, true); } catch (e) {}
                    return { ok: true, message: 'moved ' + selector + ' ' + dir };
                } catch (e) { return { ok: false, message: String(e && e.message || e) }; }
            },

            // Duplicate (clone) an element/section — copy inserted right after it.
            duplicate_element: function(args, api) {
                const selector = (args && args.selector) ? String(args.selector) : '';
                if (!selector) { return { ok: false, message: 'no selector' }; }
                const doc = api.canvasDocument();
                const el = doc.querySelector(selector);
                if (!el) { return { ok: false, message: 'no element for ' + selector }; }
                try {
                    const ea = api.elementActions();
                    if (ea && ea.cloneElement) {
                        ea.cloneElement(el);
                    } else {
                        const clone = el.cloneNode(true);
                        if (clone.id) { clone.id = 'mw-ai-dup-' + Math.floor(Math.random() * 1e9).toString(36); }
                        el.after(clone);
                    }
                    const editParent = mw.top().tools.firstParentOrCurrentWithClass(el, 'edit');
                    if (editParent) { try { mw.top().app.registerChangedState(editParent, true); } catch (e) {} }
                    return { ok: true, message: 'duplicated ' + selector };
                } catch (e) { return { ok: false, message: String(e && e.message || e) }; }
            },

            // Set (or clear) the href of a link/button.
            set_link: function(args, api) {
                const selector = (args && args.selector) ? String(args.selector) : '';
                const url = (args && typeof args.url !== 'undefined') ? String(args.url) : '';
                if (!selector) { return { ok: false, message: 'no selector' }; }
                const doc = api.canvasDocument();
                let el = doc.querySelector(selector);
                if (!el) { return { ok: false, message: 'no element for ' + selector }; }
                // Menu links live in a DB-backed module — set the target via the menu
                // tool so it persists instead of a throwaway DOM href.
                const menuL = api.menuTargetInfo(el);
                if (menuL) {
                    return { ok: false, message: 'That is a NAVIGATION MENU item' + (menuL.itemId ? (' (id ' + menuL.itemId + ')') : '')
                        + '. Use edit_menu_item(id=' + (menuL.itemId || '<get it from get_menu>') + ', url="' + url + '") (or content_id for an internal page) so the link persists — a DOM href on a menu item is not saved.' };
                }
                if (el.tagName !== 'A') {
                    // Prefer an <a> INSIDE the target (e.g. a wrapper div), then an
                    // <a> AROUND it (the common "button label span inside an anchor"
                    // shape — without this, header/CTA buttons reported "no anchor").
                    const inner = el.querySelector('a');
                    const outer = inner ? null : (el.closest ? el.closest('a') : null);
                    if (inner) { el = inner; }
                    else if (outer) { el = outer; }
                }
                if (el.tagName !== 'A') {
                    return { ok: false, message: 'no <a> at, inside or around ' + selector
                        + '. If this is a button MODULE, its link is a module setting — read it with get_module_settings and set the link there; otherwise target the <a> element directly (e.g. "' + selector + ' a" or the anchor\'s own selector).' };
                }
                const href = url.trim();
                if (href) {
                    // A javascript:/vbscript:/data: href persists on Save and runs
                    // as a script when a visitor clicks the published link (stored
                    // XSS). Refuse it — the model can be steered here by page text
                    // it reads, so this is the authoritative guard, not advice.
                    const bad = api.isUnsafeUrl(href, false);
                    if (bad) {
                        return { ok: false, message: 'Refused to set an unsafe "' + bad + ':" link — it would run as a script on the published page. Use an http(s):, mailto:, tel: or relative (/path) URL.' };
                    }
                    el.setAttribute('href', href);
                } else {
                    el.removeAttribute('href');
                }
                try { mw.top().app.registerChangedState(el); } catch (e) {}
                return { ok: true, message: href ? ('linked ' + selector) : ('unlinked ' + selector) };
            },

            // Set / change / recolour an element's Font Awesome icon. Swaps the
            // glyph on an existing <i> matched by selector (or inserts one if the
            // element has none), keeping FA size/style/utility classes, and
            // optionally sets its colour and size. Mirrors how the visual icon
            // picker edits an icon (base `fa` + a single fa-<glyph> class).
            set_icon: function(args, api) {
                const selector = (args && args.selector) ? String(args.selector) : '';
                if (!selector) { return { ok: false, message: 'no selector' }; }
                let name = (args && args.icon) ? String(args.icon) : '';
                if (!name) { return { ok: false, message: 'no icon name' }; }
                const doc = api.canvasDocument();
                const host = doc.querySelector(selector);
                if (!host) { return { ok: false, message: 'no element for ' + selector }; }

                // "fa fa-rocket" / "fas fa-rocket" / "fa-rocket" / "rocket" -> "rocket"
                name = name.trim().toLowerCase()
                    .replace(/^fa[sbrl]?[\s-]+/, '').replace(/^fa-/, '').replace(/\s+/g, '-');
                if (!name) { return { ok: false, message: 'empty icon name' }; }

                // Locate the <i> to style: the host itself if it is an icon, else an
                // existing FA icon inside it, else create one at the host's start.
                const hostIsIcon = host.tagName === 'I'
                    || /(^|\s)fa[sbrl]?(\s|$)/.test(host.className || '')
                    || /(^|\s)fa-/.test(host.className || '');
                let icon = hostIsIcon ? host
                    : host.querySelector('i.fa, i.fas, i.fab, i.far, i[class*="fa-"], .fa, [class*="fa-"]');
                let created = false;
                if (!icon) {
                    icon = doc.createElement('i');
                    icon.className = 'fa';
                    host.insertBefore(doc.createTextNode(' '), host.firstChild);
                    host.insertBefore(icon, host.firstChild);
                    created = true;
                }

                // Drop the existing glyph class(es) but keep FA base/size/style and
                // any non-fa utility classes, then add the new fa-<glyph>.
                const KEEP = /^fa-(2xs|xs|sm|lg|xl|2xl|[1-9]0?x|fw|spin|pulse|border|pull-left|pull-right|rotate-\d+|flip-\w+|stack\w*|inverse|solid|regular|brands|sharp|beat|fade|bounce|shake|beat-fade|spin-pulse)$/;
                const kept = (icon.getAttribute('class') || '').split(/\s+/).filter(Boolean).filter(function (c) {
                    if (c === 'fa' || c === 'fas' || c === 'far' || c === 'fab') { return true; }
                    if (KEEP.test(c)) { return true; }
                    return !/^fa-/.test(c); // keep non-glyph utility classes
                });
                if (!kept.some(function (c) { return c === 'fa' || c === 'fas' || c === 'far' || c === 'fab'; })) {
                    kept.unshift('fa');
                }
                kept.push('fa-' + name);
                icon.setAttribute('class', kept.join(' '));

                // Colour: accept hex/rgb/named or a CSS variable ("--x" or "var(--x)").
                const color = (args && typeof args.color !== 'undefined') ? String(args.color).trim() : '';
                if (color) {
                    icon.style.color = (color.indexOf('--') === 0) ? ('var(' + color + ')') : color;
                }

                // Size: FA keyword -> fa-<kw> class; CSS length -> inline font-size.
                const size = (args && typeof args.size !== 'undefined') ? String(args.size).trim().toLowerCase() : '';
                if (size) {
                    if (/^(2xs|xs|sm|lg|xl|2xl|[1-9]0?x)$/.test(size)) {
                        icon.setAttribute('class', icon.getAttribute('class').split(/\s+/)
                            .filter(function (c) { return !/^fa-(2xs|xs|sm|lg|xl|2xl|[1-9]0?x)$/.test(c); }).join(' '));
                        icon.classList.add('fa-' + size);
                    } else if (/^[\d.]+(px|rem|em|%|pt)$/.test(size)) {
                        icon.style.fontSize = size;
                    }
                }

                try { mw.top().app.registerChangedState(icon); } catch (e) {}
                try { mw.top().app.registerChangedState(host, true); } catch (e) {}
                return { ok: true, message: (created ? 'added icon fa-' : 'set icon fa-') + name + ' on ' + selector };
            },

            // search_icons runs server-side (reads the picker's icon list) and its
            // result goes to the model; nothing for the canvas to apply.
            search_icons: function() { return { ok: true, message: 'icons searched' }; },

            // Set the site design font: load the webfont into the canvas for an
            // immediate preview, and set the design font-family CSS vars (global +
            // persisted, via the same path as set_css_var). The backend set_font
            // tool enables the font so it ships with the published site.
            set_font: function(args, api) {
                const family = (args && args.family) ? String(args.family).trim() : '';
                if (!family) { return { ok: false, message: 'no font family' }; }
                let scope = (args && args.scope) ? String(args.scope).toLowerCase() : 'all';
                if (scope !== 'headings' && scope !== 'body') { scope = 'all'; }
                let fallback = (args && args.fallback) ? String(args.fallback).trim().toLowerCase() : 'sans-serif';
                if (!/^(sans-serif|serif|monospace|cursive|system-ui)$/.test(fallback)) { fallback = 'sans-serif'; }

                // 1. Load the Google webfont into the canvas so the preview updates
                //    immediately (the backend tool persists the enable).
                try {
                    const doc = api.canvasDocument();
                    const id = 'mw-ai-font-' + family.toLowerCase().replace(/[^a-z0-9]+/g, '-');
                    if (doc && !doc.getElementById(id)) {
                        const link = doc.createElement('link');
                        link.id = id;
                        link.rel = 'stylesheet';
                        link.href = 'https://fonts.googleapis.com/css2?family='
                            + family.replace(/\s+/g, '+') + ':wght@300;400;500;600;700&display=swap';
                        (doc.head || doc.documentElement).appendChild(link);
                    }
                } catch (e) {}

                // 2. Apply as the design font variable(s), persisted globally.
                const value = "'" + family.replace(/'/g, '') + "', " + fallback;
                const vars = {};
                if (scope === 'headings' || scope === 'all') { vars['--mw-heading-font-family'] = value; }
                if (scope === 'body' || scope === 'all') { vars['--mw-body-font-family'] = value; }
                const r = api.frontendTools.set_css_var({ vars: vars }, api);
                return { ok: !!(r && r.ok), message: 'font "' + family + '" applied to ' + scope };
            },

            // These run server-side (search/list/enable/disable fonts via the font
            // manager); nothing for the canvas to apply.
            search_fonts: function() { return { ok: true, message: 'fonts searched' }; },
            list_fonts: function() { return { ok: true, message: 'fonts listed' }; },
            enable_font: function() { return { ok: true, message: 'font enabled' }; },
            disable_font: function() { return { ok: true, message: 'font updated' }; },

            add_section: function(args, api) {
                // A <script> never belongs in a content section (the backend routes any
                // inline JS to the apply_js file); strip it on the canvas side too.
                const html = api.stripScripts((args && args.html) ? String(args.html) : '');
                if (!html.trim()) { return { ok: false, message: 'no html' }; }
                const doc = api.canvasDocument();
                const region = api.contentRegion();
                if (!region) { return { ok: false, message: 'no editable content region on this page' }; }

                // Dedup guard: small local models sometimes call add_section twice
                // for the same section. Skip if a section with the same text is
                // already on the page so duplicates never reach the canvas.
                const norm = function (s) { return String(s || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().toLowerCase().slice(0, 240); };
                const incomingText = norm(html);
                if (incomingText.length > 20) {
                    const dup = Array.from(region.querySelectorAll('.mw-ai-built-section'))
                        .some(function (s) { return norm(s.textContent) === incomingText; });
                    if (dup) { return { ok: true, message: 'duplicate section skipped' }; }
                }
                // Stronger dedup: small models rebuild the WHOLE page several times
                // with lightly reworded copy (e.g. four heroes all titled "SOFT CLUB"),
                // which the full-text match above misses. Also skip when the section's
                // PRIMARY HEADING (its first h1/h2/h3) already appears on a built
                // section — a page has one hero, one benefits block, one FAQ, etc.
                const headOf = function (container) {
                    try { var h = container.querySelector('h1, h2, h3'); return h ? norm(h.textContent) : ''; } catch (e) { return ''; }
                };
                const probe = doc.createElement('div'); probe.innerHTML = html;
                const incHead = headOf(probe);
                if (incHead && incHead.length > 3) {
                    const dupHead = Array.from(region.querySelectorAll('.mw-ai-built-section'))
                        .some(function (s) { return headOf(s) === incHead; });
                    if (dupHead) { return { ok: true, message: 'duplicate section (same heading) skipped' }; }
                }

                // Parse the AI HTML into its top-level block(s) and tag each as a
                // draggable Live-Edit `.element`, then append straight into the content
                // region. This is deliberately SYNCHRONOUS — no server round-trip, no
                // layout-module wrapping. An earlier version wrapped every section in a
                // real "clean" layout module (editor.insertLayout); that added an async
                // module load per section which, when the streaming model fires several
                // add_section calls back-to-back, RACED — two late callbacks resolved to
                // the same freshly-inserted field and one overwrote the other, so a new
                // section "deleted" the previous one. Just tagging the classes here is
                // race-free and persists via the content field's own innerHTML on SAVE.
                const tmp = doc.createElement('div');
                tmp.innerHTML = api.sanitizeSectionHtml(html);
                let blocks = Array.from(tmp.children).filter(function (n) { return n.nodeType === 1; });
                if (!blocks.length) {
                    // AI returned bare inline/text — wrap it so there is a block to tag.
                    const s = doc.createElement('section');
                    while (tmp.firstChild) { s.appendChild(tmp.firstChild); }
                    blocks = [s];
                }
                const secMark = 'mw-ai-sec-' + Math.floor(Math.random() * 1e9).toString(36);
                // Tag the top-level block (draggable/selectable/deletable as a unit) and
                // the common content leaves inside it (so headings, text, buttons and
                // images are individually draggable/editable too). Only safe leaf types
                // are tagged — never generic wrappers/containers — so grids and rows the
                // AI designed keep their structure.
                const INNER = 'h1,h2,h3,h4,h5,h6,p,img,blockquote,figure,ul,ol,button,a.btn,.btn';
                blocks.forEach(function (b) {
                    b.classList.add('element');            // standard Live-Edit handle
                    b.classList.add('mw-ai-built-section'); // marker for dedup + self-check
                    b.setAttribute('data-mw-ai-sec', secMark);
                    try {
                        b.querySelectorAll(INNER).forEach(function (leaf) { leaf.classList.add('element'); });
                    } catch (e) {}
                });

                const css = (args && args.css && String(args.css).trim()) ? String(args.css) : '';
                const position = (args && args.position === 'prepend') ? 'top' : 'bottom';

                const frag = doc.createDocumentFragment();
                blocks.forEach(function (b) { frag.appendChild(b); });
                if (position === 'top' && region.firstChild) {
                    region.insertBefore(frag, region.firstChild);
                } else {
                    region.appendChild(frag);
                }
                try { mw.top().app.registerChangedState(region, true); } catch (e) {}

                // Atomic build+style: if the model passed css with the section, apply it
                // now (via the same merge-by-selector path) so the section looks right
                // even if the model never makes a separate apply_css call.
                let styled = '';
                if (css) {
                    const r = api.frontendTools.apply_css({ css: css }, api);
                    if (r && r.ok) { styled = ' + styled'; }
                }
                return { ok: true, message: 'section added (' + blocks.length + ' block' + (blocks.length === 1 ? '' : 's') + ')' + styled };
            },

            insert_module: function(args, api) {
                const type = (args && args.type) ? String(args.type).trim() : '';
                if (!type) { return { ok: false, message: 'no module type' }; }
                const region = api.contentRegion();
                if (!region) { return { ok: false, message: 'no editable content region' }; }
                const position = (args && args.position === 'top') ? 'top' : 'bottom';
                try {
                    const app = mw.top().app;
                    const edit = mw.top().tools.firstParentOrCurrentWithClass(region, 'edit') || region;
                    app.registerChangedState(edit, true);
                    // insertModule may be async; apply optimistically and finalise on resolve.
                    const p = app.editor.insertModule(type, {}, position, region);
                    Promise.resolve(p).then(function (itm) {
                        try {
                            if (itm) {
                                if (!itm.id) { itm.id = 'mw-ai-mod-' + Math.floor(Math.random() * 1e9).toString(36); }
                                mw.top().app._mwAiLastModule = { id: itm.id, type: type };
                            }
                            app.registerChangedState(edit, true);
                        } catch (e) {}
                    });
                    return { ok: true, message: 'inserting module "' + type + '"' };
                } catch (e) {
                    return { ok: false, message: String(e && e.message || e) };
                }
            },

            // Insert a ready-made TEMPLATE layout using the same editor call the
            // "Insert layout" modal uses (ListLayouts.vue -> insertLayout):
            // mw.app.editor.insertLayout({template}, location, target). The layout
            // list is NOT hardcoded — the model discovers it via get_layouts.
            insert_layout: function(args, api) {
                const template = (args && args.template) ? String(args.template).trim() : '';
                if (!template) { return { ok: false, message: 'no layout template (call get_layouts first)' }; }
                const region = api.contentRegion();
                if (!region) { return { ok: false, message: 'no editable content region' }; }
                try {
                    const app = mw.top().app;
                    const edit = mw.top().tools.firstParentOrCurrentWithClass(region, 'edit') || region;
                    app.registerChangedState(edit, true);
                    const location = (args && args.position === 'top') ? 'top' : 'bottom';
                    // target: the current layout container if one is known, else the
                    // content region — the same target the modal passes.
                    const target = (app.liveEdit && app.liveEdit.layoutHandle && app.liveEdit.layoutHandle.getTarget())
                        || edit;
                    const p = app.editor.insertLayout({ template: template }, location, target);
                    Promise.resolve(p).then(function () {
                        try { app.registerChangedState(edit, true); } catch (e) {}
                    });
                    return { ok: true, message: 'inserting layout "' + template + '"' };
                } catch (e) {
                    return { ok: false, message: String(e && e.message || e) };
                }
            },

            // Server-side read tools. Nothing for the canvas to apply — the
            // returned JSON is shown as a chip / used by the model.
            get_module_settings: function() { return { ok: true, message: 'module settings read' }; },
            get_modules: function() { return { ok: true, message: 'modules listed' }; },
            get_layouts: function() { return { ok: true, message: 'layouts listed' }; },
            get_dom: function() { return { ok: true, message: 'dom read' }; },
            get_edit_fields: function() { return { ok: true, message: 'edit fields read' }; },
            get_computed_styles: function() { return { ok: true, message: 'computed styles read' }; },
            get_css_vars: function() { return { ok: true, message: 'css vars read' }; },
            // Read-only: the server-side get_css tool returns the current AI CSS
            // (global/page/all) to the model. No canvas effect — ack as a clean chip
            // so it doesn't render as "unknown tool get_css". task-2026-12-31.
            get_css: function() { return { ok: true, message: 'css read' }; },
            get_selected_element: function() { return { ok: true, message: 'selection read' }; },
            get_selected_layout: function() { return { ok: true, message: 'selection read' }; },

            // Server-side: add_form_field writes a CustomField definition on the
            // module. Reload the affected module on the canvas so the new field
            // renders in the form without a full page refresh.
            add_form_field: function(args, api) {
                const id = (args && args.module_id) ? String(args.module_id) : '';
                setTimeout(function () {
                    try {
                        api.reloadCanvasModule(id
                            ? ('#' + id + ', [id="' + id + '"]')
                            : '.module[data-type="contact_form"]');
                    } catch (e) {}
                }, 300);
                return { ok: true, message: 'form field added (reloading form)' };
            },

            // Server-side: add_list_item writes a row to a list module's table
            // (faq/tabs/accordion/teamcard/testimonials) keyed to the module id.
            // Reload that module on the canvas so the new item shows immediately.
            add_list_item: function(args, api) {
                const id = (args && args.module_id) ? String(args.module_id)
                    : ((mw.top().app._mwAiLastModule || {}).id || '');
                const type = (args && args.module_type) ? String(args.module_type) : '';
                setTimeout(function () {
                    try {
                        api.reloadCanvasModule(id
                            ? ('#' + id + ', [id="' + id + '"]')
                            : ('.module[data-type="' + type + '"]'));
                    } catch (e) {}
                }, 350);
                return { ok: true, message: 'list item added (reloading ' + (type || 'module') + ')' };
            },

            set_module_option: function(args, api) {
                const key = (args && args.key) ? String(args.key) : '';
                const value = (args && typeof args.value !== 'undefined') ? args.value : '';
                if (!key) { return { ok: false, message: 'no option key' }; }
                const last = mw.top().app._mwAiLastModule || {};
                let group = (args && args.module_id) ? String(args.module_id) : (last.id || '');
                let type = (args && args.module_type) ? String(args.module_type) : (last.type || '');
                // Resolve `group` to a module that ACTUALLY exists on the canvas. A
                // module reads its options from the option group whose name equals
                // its own id, so an option saved under an id that is not on the page
                // (a stale/invented id, or a just-inserted module that was not kept)
                // is silently ignored — the #1 reason "edit this module" did nothing.
                // If the given id is not on the canvas, fall back to a module of the
                // same type so the edit lands on the real module the user sees.
                try {
                    const doc = api.canvasDocument();
                    let el = group ? doc.querySelector('[id="' + group + '"]') : null;
                    if (!el && type) {
                        el = doc.querySelector('.module[data-type="' + type + '"], .module[type="' + type + '"]');
                    }
                    if (el && el.id) {
                        group = el.id;
                        if (!type) { type = el.getAttribute('data-type') || el.getAttribute('type') || ''; }
                    }
                } catch (e) {}
                if (!group) { return { ok: false, message: 'no module to configure — read the module id from get_dom and pass it as module_id' }; }
                try {
                    const opt = { group: group, key: key, value: value };
                    if (type) { opt.module = type; }
                    mw.top().options.saveOption(opt);
                    // Reload the module on the canvas so the new setting shows.
                    setTimeout(function () { try { api.reloadCanvasModule(group); } catch (e) {} }, 250);
                    return { ok: true, message: 'set ' + key + ' on module ' + group + ' (reloading)' };
                } catch (e) {
                    return { ok: false, message: String(e && e.message || e) };
                }
            },

            // set_custom_field runs server-side (writes content-data). Reload the
            // product/shop modules on the canvas so the new value shows.
            set_custom_field: function(args, api) {
                setTimeout(function () {
                    try {
                        api.reloadCanvasModule('.module[data-type="shop"], .module[data-type="products"], .module[data-type="shop/products"]');
                    } catch (e) {}
                }, 300);
                return { ok: true, message: 'custom field saved (reloading modules)' };
            },

            save_page: function(args, api) {
                const ok = api.saveCanvas();
                return { ok: ok, message: ok ? 'saved' : 'save unavailable' };
            },

            navigate_to_page: function(args, api) {
                const raw = (args && args.url) ? String(args.url).trim() : '';
                if (!raw) { return { ok: false, message: 'no url' }; }
                let full = raw;
                if (!/^https?:/i.test(raw)) {
                    const base = String(mw.settings.site_url || '').replace(/\/+$/, '');
                    full = (raw === '/' || raw === '') ? base + '/' : base + '/' + raw.replace(/^\/+/, '');
                }
                // Autosave, WAIT for it to finish, then clear the canvas dirty
                // flag so the iframe's beforeunload guard can't pop the native
                // "Leave site? Changes you made may not be saved" dialog, and
                // only THEN load the page. Previously saveCanvas() fired async
                // and setUrl() ran immediately, so navigation raced the save and
                // hit the block. task-2026-09-06-aisave.
                api.saveCanvasAsync().then(function () {
                    try {
                        const cwin = mw.top().app.canvas.getWindow && mw.top().app.canvas.getWindow();
                        if (cwin && cwin.mw) { cwin.mw.askusertostay = false; }
                    } catch (e) {}
                    try { mw.top().app.canvas.setUrl(full); } catch (e) {}
                });
                return { ok: true, message: 'saving, then navigating to ' + raw };
            },

            // These run server-side (create_content/create_post/add_menu_item do
            // real DB work; generate_image needs a provider). Nothing for the
            // canvas to apply — the SSE frame is just shown as a chip.
            create_content: function() { return { ok: true, message: 'page created' }; },
            create_post: function() { return { ok: true, message: 'post created' }; },
            add_menu_item: function() { return { ok: true, message: 'menu updated' }; },
            get_menu: function() { return { ok: true, message: 'menu read' }; },
            edit_menu_item: function() { return { ok: true, message: 'menu item edited' }; },
            generate_image: function() {
                return { ok: true, message: 'image generated (model will place it)' };
            },

            get_page_context: function() {
                return { ok: true, message: 'context read' };
            }
        },

        // Apply one streamed tool call to the live canvas.
        applyEdit(edit) {
            if (!edit || !edit.tool) { return { ok: false, message: 'no tool' }; }
            // Capture which canvas module(s) this edit affects so we can reload
            // them when the turn ends (menus, products, forms, posts…).
            try { this.queueModuleReload(edit.tool, edit.args || {}); } catch (e) {}
            const impl = this.frontendTools[edit.tool];
            if (!impl) { return { ok: false, message: 'unknown tool ' + edit.tool }; }
            try {
                return impl(edit.args || {}, this);
            } catch (e) {
                return { ok: false, message: String(e && e.message || e) };
            }
        },

        // Streaming Live-Edit chat. Opens the SSE endpoint, applies each tool
        // call to the canvas as it arrives, and calls the provided handlers.
        //
        //   handlers = {
        //     onStart(data), onTool(edit, result), onError(msg), onDone(data)
        //   }
        async agentChatStream(message, options = {}, handlers = {}) {
            const self = this;
            // Snapshot the AI CSS before the turn so a FAILED turn can roll back to
            // the last known-good design instead of leaving/saving a broken one.
            const cssSnapshot = self.snapshotAiCss();
            const body = {
                message: message,
                agent_type: options.agent_type || 'liveedit',
                content_id: (typeof options.content_id !== 'undefined')
                    ? options.content_id : self.canvasContentId(),
                canvas_html: (typeof options.canvas_html !== 'undefined')
                    ? options.canvas_html : self.collectCanvas()
            };
            if (options.chat_id) { body.chat_id = options.chat_id; }
            if (options.chat_title) { body.chat_title = options.chat_title; }
            // Surface the last module inserted this session so the backend can tell
            // the model which module id to target with get_module_settings /
            // set_module_option / add_form_field (the SSE stream is one-way).
            try {
                const lm = mw.top().app._mwAiLastModule;
                if (lm && lm.id) { body.last_module = { id: lm.id, type: lm.type || '' }; }
            } catch (e) {}
            // The editable regions/modules on the canvas, so the get_edit_fields
            // tool can tell the model exactly where it can act.
            try {
                const ef = self.collectEditFields();
                if (ef && ef.length) { body.edit_fields = ef; }
            } catch (e) {}
            // Rendered computed styles of key elements, so the get_computed_styles
            // tool can let the model see actual CSS and catch unstyled areas.
            try {
                const cstyles = self.collectComputedStyles();
                if (cstyles && cstyles.length) { body.computed_styles = cstyles; }
            } catch (e) {}
            // The CURRENT AI-authored CSS, split by layer, so the model can read its
            // own existing design (get_css / get_css_file) and extend/fix it instead
            // of writing apply_css blind. global = shared/template CSS (apply_css →
            // live_edit.css); page = THIS page only (apply_page_css → page custom CSS).
            try {
                const gCss = self.getAiCssText('global');
                if (gCss) { body.current_ai_css = gCss; }
                const pCss = self.getAiCssText('page');
                if (pCss) { body.current_ai_page_css = pCss; }
            } catch (e) {}
            // The template's CSS custom properties (design tokens) so the
            // get_css_vars tool can show the model the theme palette — brand colour,
            // button/link colours, text/background tokens — and it can match them or
            // override them (avoids e.g. an orange button on an orange section).
            try {
                const cvars = self.collectCssVars();
                if (cvars && Object.keys(cvars).length) { body.css_vars = cvars; }
            } catch (e) {}
            // Which JS libraries are loaded on the page (gsap, ScrollTrigger,
            // jQuery, …) so the model uses them in apply_js (get_loaded_libraries).
            try {
                const libs = self.collectLibraries();
                if (libs && libs.length) { body.libraries = libs; }
            } catch (e) {}
            // The element/layout the user has selected in the editor, so "this"/"that"
            // resolves (get_selected_element / get_selected_layout).
            try {
                const sel = self.capturedSelection();
                if (sel && sel.element) { body.selected_element = sel.element; }
                if (sel && sel.layout) { body.selected_layout = sel.layout; }
            } catch (e) {}
            // Optional canvas screenshot so the backend vision model can describe
            // the current design to the (text-only) editing model.
            if (options.screenshot) { body.screenshot = options.screenshot; }
            // Optional reference images (pasted/attached design screenshots) the
            // user wants the AI to recreate. The backend reads them with the
            // vision model into a build spec for the editing model.
            if (options.reference_images && options.reference_images.length) {
                body.reference_images = options.reference_images;
            }

            const headers = { 'Content-Type': 'application/json', 'Accept': 'text/event-stream' };
            const csrf = $('meta[name="csrf-token"]');
            if (csrf.length) { headers['X-CSRF-TOKEN'] = csrf.attr('content'); }

            const res = await fetch(mw.settings.site_url + 'api/ai/agent-chat-stream', {
                method: 'POST',
                headers: headers,
                body: JSON.stringify(body),
                credentials: 'same-origin'
            });

            if (!res.ok || !res.body) {
                const msg = 'AI stream failed (' + res.status + ')';
                try { self.rollbackAiCss(cssSnapshot); } catch (e) {}
                if (handlers.onError) { handlers.onError(msg); }
                throw new Error(msg);
            }

            const reader = res.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            let done = null;
            // Tracks whether a terminal frame (done OR error) was received, so the
            // post-loop backstop can tell a clean finish/explicit-error from a
            // stream that was cut off mid-flight. task-2026-12-26-aicss-backstop.
            let terminalSeen = false;

            const dispatch = function(eventName, dataStr) {
                let data = {};
                try { data = dataStr ? JSON.parse(dataStr) : {}; } catch (e) { data = { raw: dataStr }; }
                if (eventName === 'start') {
                    if (handlers.onStart) { handlers.onStart(data); }
                } else if (eventName === 'vision') {
                    if (handlers.onVision) { handlers.onVision(data); }
                } else if (eventName === 'reference') {
                    if (handlers.onReference) { handlers.onReference(data); }
                } else if (eventName === 'tool') {
                    const result = self.applyEdit(data);
                    if (handlers.onTool) { handlers.onTool(data, result); }
                } else if (eventName === 'error') {
                    terminalSeen = true;
                    // Roll the AI CSS back to the pre-turn snapshot and cancel the
                    // pending persist so a failed turn can't overwrite the saved,
                    // good design with its half-applied state.
                    try { self.rollbackAiCss(cssSnapshot); } catch (e) {}
                    if (handlers.onError) { handlers.onError(data.message || 'error'); }
                } else if (eventName === 'done') {
                    terminalSeen = true;
                    done = data;
                    // Reload the modules edited this turn so the changes (new menu
                    // items, product fields, form fields…) show on the canvas.
                    try { self.flushModuleReloads(); } catch (e) {}
                    // Persist the edits this turn made so they aren't lost and the
                    // page isn't left "dirty but unsaved" (which pops the browser's
                    // "Leave site?" prompt on the next navigation). Fire-and-forget
                    // — the save round-trips in the background. task-2026-09-06-aisave.
                    try { self.saveCanvasAsync(); } catch (e) {}
                    if (handlers.onDone) { handlers.onDone(data); }
                }
            };

            // Parse the SSE stream frame by frame ("event:"/"data:" blocks).
            for (;;) {
                const chunk = await reader.read();
                if (chunk.done) { break; }
                buffer += decoder.decode(chunk.value, { stream: true });

                let sep;
                while ((sep = buffer.indexOf('\n\n')) !== -1) {
                    const frame = buffer.slice(0, sep);
                    buffer = buffer.slice(sep + 2);
                    let eventName = 'message';
                    const dataLines = [];
                    frame.split('\n').forEach(function(line) {
                        if (line.indexOf('event:') === 0) {
                            eventName = line.slice(6).trim();
                        } else if (line.indexOf('data:') === 0) {
                            dataLines.push(line.slice(5).trim());
                        }
                    });
                    dispatch(eventName, dataLines.join('\n'));
                }
            }

            // Backstop: the stream closed WITHOUT a terminal `done`/`error` frame
            // (PHP/fcgid proxy timeout mid-build, dropped connection, …). The HTML
            // this turn built survives via Live-Edit draft-autosave, but the AI CSS
            // lives only in the ephemeral #mw-ai-global-css element and is otherwise
            // persisted ONLY on the `done` flush — so a truncated stream left built
            // sections referencing classes with NO rules in live_edit.css (the
            // "unstyled block / giant black star" symptom). Since no `error` frame
            // arrived we did NOT roll back, so the applied CSS is the latest good
            // state: flush it to live_edit.css and save the canvas so HTML + CSS
            // land together. task-2026-12-26-aicss-backstop.
            if (!terminalSeen) {
                try { self.flushGlobalCss(); } catch (e) {}
                try { self.saveCanvasAsync(); } catch (e) {}
            }

            return done || { response: '', edits: [] };
        }
    }
}
