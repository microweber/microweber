/**
 * mw-ai-swarm-cursors — live per-agent cursors on the Live-Edit canvas.
 *
 * During a swarm build the board (mw-ai-swarm-board) shows each lane's progress,
 * but nothing showed WHERE each agent was working on the page. This draws one
 * labelled cursor per lane, in the lane's colour, floating over the canvas and
 * hopping to the element each tool frame touches — so the canvas visibly comes
 * alive with "agents" editing it.
 *
 * It is a pure overlay: a fixed layer in the TOP (Live-Edit) window, over the
 * canvas iframe, with pointer-events:none. It resolves an edit's target element
 * the same way the tools do (args.selector / args.target / id) and maps the
 * element's rect — which is relative to the iframe viewport — into top-window
 * coordinates via the iframe's own rect. Everything is best-effort and wrapped
 * in try/catch: if there is no canvas (e.g. the admin-panel chat) or an element
 * can't be found, the cursor simply idles or is skipped — it must NEVER break a
 * build. Honours prefers-reduced-motion.
 *
 * Singleton across bundles on window.mwAiSwarmCursors, mirroring the board.
 */

const CURSOR_SVG =
    '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">' +
    '<path d="M5 3l14 7-6 2-2 6-6-15z" fill="currentColor" stroke="#fff" stroke-width="1.2" stroke-linejoin="round"/>' +
    '</svg>';

class MwAiSwarmCursors {
    constructor() {
        this.layer = null;
        this.cursors = {};   // agentId -> { el, label, color, title, x, y, done }
        this.idx = 0;
        this.reduce = false;
        try {
            this.reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        } catch (e) { /* no-op */ }
    }

    // ── canvas plumbing ───────────────────────────────────────────────────────

    _topDoc() {
        try { return (window.mw && mw.top) ? mw.top().doc : document; } catch (e) { return document; }
    }

    _canvasIframe() {
        try {
            const holder = this._topDoc().getElementById("live-edit-frame-holder");
            return holder ? holder.querySelector("iframe") : null;
        } catch (e) { return null; }
    }

    _canvasDoc() {
        try {
            if (window.mw && mw.top && mw.top().app && mw.top().app.canvas) {
                return mw.top().app.canvas.getDocument();
            }
        } catch (e) { /* fall through */ }
        const f = this._canvasIframe();
        try { return f ? (f.contentDocument || f.contentWindow.document) : null; } catch (e) { return null; }
    }

    _hasCanvas() {
        return !!(this._canvasIframe() && this._canvasDoc());
    }

    _ensureLayer() {
        if (this.layer && this.layer.isConnected) { return this.layer; }
        const doc = this._topDoc();
        if (doc.getElementById("mw-ai-swarm-cursor-layer")) {
            this.layer = doc.getElementById("mw-ai-swarm-cursor-layer");
            return this.layer;
        }
        if (!doc.getElementById("mw-ai-swarm-cursor-styles")) {
            const s = doc.createElement("style");
            s.id = "mw-ai-swarm-cursor-styles";
            s.textContent = `
#mw-ai-swarm-cursor-layer{ position:fixed; inset:0; z-index:2147483100; pointer-events:none; overflow:hidden; }
.mw-ai-swarm-cur{ position:absolute; top:0; left:0; transform:translate(-9999px,-9999px); will-change:transform; transition:transform .5s cubic-bezier(.22,1,.36,1), opacity .3s ease; opacity:0; }
.mw-ai-swarm-cur.is-live{ opacity:1; }
.mw-ai-swarm-cur-ptr{ color:var(--c,#0d6efd); filter:drop-shadow(0 2px 4px rgba(0,0,0,.3)); display:block; }
.mw-ai-swarm-cur-tag{ position:absolute; left:16px; top:16px; white-space:nowrap; max-width:220px; overflow:hidden; text-overflow:ellipsis; font:600 11px/1.4 system-ui,-apple-system,sans-serif; color:#fff; background:var(--c,#0d6efd); padding:2px 8px; border-radius:7px; box-shadow:0 2px 8px rgba(0,0,0,.22); }
.mw-ai-swarm-cur-tag b{ font-weight:700; }
.mw-ai-swarm-cur-tag .act{ font-weight:500; opacity:.92; }
.mw-ai-swarm-cur.is-click .mw-ai-swarm-cur-ptr{ animation:mwSwarmCurClick .35s ease; }
@keyframes mwSwarmCurClick{ 0%{ transform:scale(1);} 40%{ transform:scale(.72);} 100%{ transform:scale(1);} }
/* The element an agent is editing: a coloured ring drawn over the canvas rect,
   in the lane's colour, so you can SEE which element each agent is working on. */
.mw-ai-swarm-hl{ position:absolute; top:0; left:0; width:0; height:0; border:3px solid var(--c,#0d6efd); border-radius:6px; box-shadow:0 0 0 2px rgba(255,255,255,.55), 0 0 18px -2px var(--c,#0d6efd), 0 6px 20px rgba(0,0,0,.22); background:color-mix(in srgb, var(--c,#0d6efd) 14%, transparent); pointer-events:none; opacity:0; transition:transform .45s cubic-bezier(.22,1,.36,1), width .45s ease, height .45s ease, opacity .25s ease; will-change:transform,width,height; }
.mw-ai-swarm-hl.is-on{ opacity:1; animation:mwSwarmHlPulse 1.1s ease-in-out infinite; }
@keyframes mwSwarmHlPulse{ 0%,100%{ box-shadow:0 0 0 2px rgba(255,255,255,.55), 0 0 18px -2px var(--c,#0d6efd), 0 6px 20px rgba(0,0,0,.22); } 50%{ box-shadow:0 0 0 3px rgba(255,255,255,.7), 0 0 26px 0 var(--c,#0d6efd), 0 6px 20px rgba(0,0,0,.22); } }
@media (prefers-reduced-motion: reduce){ .mw-ai-swarm-cur{ transition:opacity .2s ease; } .mw-ai-swarm-cur.is-click .mw-ai-swarm-cur-ptr{ animation:none; } .mw-ai-swarm-hl{ transition:opacity .2s ease; } .mw-ai-swarm-hl.is-on{ animation:none; } }
`;
            (doc.head || doc.documentElement).appendChild(s);
        }
        const layer = doc.createElement("div");
        layer.id = "mw-ai-swarm-cursor-layer";
        doc.body.appendChild(layer);
        this.layer = layer;
        return layer;
    }

    // ── public API ────────────────────────────────────────────────────────────

    /** Create a cursor per planned lane. Safe to call without a canvas (no-op). */
    start(plan) {
        try {
            if (!this._hasCanvas()) { return this; }
            this.destroy();
            const layer = this._ensureLayer();
            let lanes = (plan && (plan.lanes || (Array.isArray(plan) ? plan : []))) || [];
            const iframe = this._canvasIframe();
            const r = iframe ? iframe.getBoundingClientRect() : { left: 0, top: 0, width: 800, height: 600 };
            lanes.forEach((lane, i) => {
                const agentId = (lane && lane.agent_id != null) ? String(lane.agent_id) : ("lane-" + i);
                const title = (lane && lane.title) || ("Agent " + (i + 1));
                this._make(agentId, title, i, lanes.length, r);
            });
        } catch (e) { /* never break the build */ }
        return this;
    }

    _make(agentId, title, i, total, r) {
        const doc = this._topDoc();
        const color = this._color(i);
        const el = doc.createElement("div");
        el.className = "mw-ai-swarm-cur";
        el.style.setProperty("--c", color);
        el.innerHTML = '<span class="mw-ai-swarm-cur-ptr">' + CURSOR_SVG + "</span>" +
            '<span class="mw-ai-swarm-cur-tag"><b></b><span class="act"></span></span>';
        const tag = el.querySelector(".mw-ai-swarm-cur-tag");
        tag.querySelector("b").textContent = title;
        this.layer.appendChild(el);
        // The element-highlight ring for this lane (drawn over the edited element).
        const hl = doc.createElement("div");
        hl.className = "mw-ai-swarm-hl";
        hl.style.setProperty("--c", color);
        this.layer.appendChild(hl);
        // Park cursors spread across the top of the canvas.
        const span = Math.max(1, total);
        const x = r.left + (r.width * (i + 0.5)) / span;
        const y = r.top + 48;
        const vm = { el, hl, tag, color, title, x, y, done: false, _actTimer: null };
        this.cursors[agentId] = vm;
        this._place(vm, x, y);
        // Fade in on the next frame.
        try { requestAnimationFrame(() => el.classList.add("is-live")); } catch (e) { el.classList.add("is-live"); }
    }

    /** A tool frame fired for this agent — hop the cursor to the edited element,
     *  ring that element, and show what the agent is doing on the cursor tag. */
    tool(agentId, edit) {
        try {
            const vm = this.cursors[agentId] || this._lazy(agentId, edit);
            if (!vm || vm.done) { return; }
            const target = this._resolveTarget(edit);
            if (target) {
                const p = this._pointFor(target);
                if (p) { this._place(vm, p.x, p.y); }
                this._ring(vm, target);          // show WHICH element is being edited
            } else {
                this._hideRing(vm);              // off-canvas work: no element to ring
            }
            this._setAction(vm, this._actionLabel(edit));
            // Click pulse regardless (shows activity even for off-canvas work).
            vm.el.classList.remove("is-click");
            // Force reflow so the animation restarts.
            void vm.el.offsetWidth;
            vm.el.classList.add("is-click");
        } catch (e) { /* no-op */ }
    }

    /** Draw the lane's highlight ring over the element the agent is editing. */
    _ring(vm, el) {
        try {
            const iframe = this._canvasIframe();
            if (!iframe || !vm.hl) { return; }
            const ir = iframe.getBoundingClientRect();
            const er = el.getBoundingClientRect();
            // Element rect in top-window coords, clamped to the visible canvas.
            let left = ir.left + er.left;
            let top = ir.top + er.top;
            let w = er.width;
            let h = er.height;
            const minX = ir.left, minY = ir.top, maxX = ir.right, maxY = ir.bottom;
            if (left < minX) { w -= (minX - left); left = minX; }
            if (top < minY) { h -= (minY - top); top = minY; }
            if (left + w > maxX) { w = maxX - left; }
            if (top + h > maxY) { h = maxY - top; }
            if (w <= 0 || h <= 0) { this._hideRing(vm); return; }
            vm.hl.style.width = Math.round(w) + "px";
            vm.hl.style.height = Math.round(h) + "px";
            vm.hl.style.transform = "translate(" + Math.round(left) + "px," + Math.round(top) + "px)";
            vm.hl.classList.add("is-on");
            // Fade the ring out shortly after the last touch so it tracks the
            // agent's current focus rather than leaving a trail of old rings.
            clearTimeout(vm._ringTimer);
            vm._ringTimer = setTimeout(() => { this._hideRing(vm); }, 1400);
        } catch (e) { /* no-op */ }
    }

    _hideRing(vm) {
        try { if (vm && vm.hl) { vm.hl.classList.remove("is-on"); } } catch (e) {}
    }

    /** Update the cursor tag's action line ("· Styling .hero"), auto-clearing. */
    _setAction(vm, label) {
        try {
            const act = vm.tag && vm.tag.querySelector(".act");
            if (!act) { return; }
            act.textContent = label ? (" · " + label) : "";
            clearTimeout(vm._actTimer);
            if (label) {
                vm._actTimer = setTimeout(() => { try { act.textContent = ""; } catch (e) {} }, 2200);
            }
        } catch (e) { /* no-op */ }
    }

    /** A short, human verb for what a tool frame is doing (for the cursor tag). */
    _actionLabel(edit) {
        if (!edit) { return ""; }
        const tool = String(edit.tool || "");
        const a = edit.args || {};
        const sel = (a.selector || a.target || a.id || "").toString().slice(0, 28);
        switch (tool) {
            case "apply_css": return sel ? ("Styling " + sel) : "Styling";
            case "set_css_var": return "Theming";
            case "set_text": return sel ? ("Editing " + sel) : "Editing text";
            case "set_image": case "generate_image": return "Adding image";
            case "set_link": return "Linking";
            case "add_section": return "Adding section";
            case "insert_module": return a.module ? ("Inserting " + String(a.module).slice(0, 20)) : "Inserting module";
            case "insert_layout": return "Inserting layout";
            case "delete_element": return "Removing element";
            case "move_element": return "Moving element";
            case "duplicate_element": return "Duplicating";
            case "set_module_option": return "Configuring";
            case "add_menu_item": case "edit_menu_item": return "Updating menu";
            case "create_content": case "create_post":
                return a.title ? ("Building " + String(a.title).slice(0, 24)) : "Building page";
            default: return tool ? tool.replace(/_/g, " ") : "";
        }
    }

    /** Lane finished — fade its cursor out. */
    finishLane(agentId) {
        try {
            const vm = this.cursors[agentId];
            if (!vm) { return; }
            vm.done = true;
            vm.el.classList.remove("is-live");
            this._hideRing(vm);
            setTimeout(() => { try { vm.el.remove(); } catch (e) {} try { vm.hl && vm.hl.remove(); } catch (e) {} }, 400);
        } catch (e) { /* no-op */ }
    }

    /** Whole build finished — fade everything out. */
    finishAll() {
        try {
            Object.keys(this.cursors).forEach((id) => this.finishLane(id));
            setTimeout(() => this.destroy(), 600);
        } catch (e) { /* no-op */ }
    }

    destroy() {
        try {
            Object.values(this.cursors).forEach((vm) => { try { vm.el.remove(); } catch (e) {} try { vm.hl && vm.hl.remove(); } catch (e) {} });
        } catch (e) { /* no-op */ }
        this.cursors = {};
        if (this.layer) { this.layer.innerHTML = ""; }
    }

    // ── internals ─────────────────────────────────────────────────────────────

    _lazy(agentId, edit) {
        // A frame arrived for an agent we have no cursor for (e.g. the nav
        // subagent): make one on the fly if a canvas exists.
        if (!this._hasCanvas()) { return null; }
        try {
            this._ensureLayer();
            const iframe = this._canvasIframe();
            const r = iframe ? iframe.getBoundingClientRect() : { left: 0, top: 0, width: 800, height: 600 };
            const i = Object.keys(this.cursors).length;
            const title = (edit && edit.args && (edit.args.title || edit.args.url)) || agentId;
            this._make(String(agentId), String(title), i, i + 1, r);
            return this.cursors[String(agentId)];
        } catch (e) { return null; }
    }

    _color(i) {
        const palette = ["#0d6efd", "#12b886", "#7048e8", "#f76707", "#e64980",
            "#2f9e44", "#1098ad", "#f08c00", "#4263eb", "#ae3ec9", "#0ca678", "#fa5252"];
        return palette[i % palette.length];
    }

    _place(vm, x, y) {
        vm.x = x; vm.y = y;
        vm.el.style.transform = "translate(" + Math.round(x) + "px," + Math.round(y) + "px)";
    }

    /** Resolve the canvas element an edit targets (best-effort). */
    _resolveTarget(edit) {
        const doc = this._canvasDoc();
        if (!doc || !edit) { return null; }
        const a = edit.args || {};
        // Selector-based tools (set_text, set_image, set_link, …).
        if (a.selector && typeof a.selector === "string") {
            try { const el = doc.querySelector(a.selector); if (el) { return el; } } catch (e) { /* bad selector */ }
        }
        // apply_css carries the selector INSIDE the css string, not as an arg —
        // pull the first rule's selector out and resolve it on the canvas.
        if ((edit.tool === "apply_css" || a.css) && typeof a.css === "string") {
            const el = this._elForCss(doc, a.css);
            if (el) { return el; }
        }
        // Id/target based tools (set_module_option, delete_element, …).
        const id = a.target || a.id || a.element_id || a.module_id;
        if (id) {
            try { const el = doc.getElementById(String(id).replace(/^#/, "")); if (el) { return el; } } catch (e) { /* no-op */ }
        }
        // add_section / add_module: aim at the last element in the content region.
        if (edit.tool === "add_section" || edit.tool === "insert_module" || edit.tool === "insert_layout") {
            try {
                const region = doc.querySelector(".edit, .mw-content-region, [field=content], body");
                const kids = region ? region.querySelectorAll(".element, .module, section") : null;
                if (kids && kids.length) { return kids[kids.length - 1]; }
            } catch (e) { /* no-op */ }
        }
        return null;
    }

    /** Resolve the first CSS rule's selector in a css string to a canvas element.
     *  Skips at-rules (@media/@keyframes/…) and tries each leading selector until
     *  one matches a real element. */
    _elForCss(doc, css) {
        try {
            // Strip comments, then walk top-level rule heads (text before each "{").
            const clean = String(css).replace(/\/\*[\s\S]*?\*\//g, "");
            const heads = clean.split("{");
            for (let i = 0; i < heads.length - 1 && i < 6; i++) {
                let head = heads[i];
                // The head may trail a previous rule's "}" — keep only after it.
                const lastClose = head.lastIndexOf("}");
                if (lastClose !== -1) { head = head.slice(lastClose + 1); }
                head = head.trim();
                if (!head || head.charAt(0) === "@") { continue; } // at-rule / nested block
                // Try each comma-group selector, de-scoped to its last simple part
                // if the whole thing doesn't match (e.g. "#mod .hero h1" → "h1").
                const groups = head.split(",");
                for (let g = 0; g < groups.length; g++) {
                    const selRaw = groups[g].trim();
                    if (!selRaw) { continue; }
                    const candidates = [selRaw];
                    const parts = selRaw.split(/\s+/);
                    if (parts.length > 1) { candidates.push(parts[parts.length - 1]); }
                    for (let c = 0; c < candidates.length; c++) {
                        try { const el = doc.querySelector(candidates[c]); if (el) { return el; } } catch (e) { /* bad */ }
                    }
                }
            }
        } catch (e) { /* no-op */ }
        return null;
    }

    /** Map a canvas element's rect into top-window coordinates, clamped to the iframe. */
    _pointFor(el) {
        try {
            const iframe = this._canvasIframe();
            if (!iframe) { return null; }
            const ir = iframe.getBoundingClientRect();
            const er = el.getBoundingClientRect();
            // Aim a little inside the element's top-left (where a cursor would click).
            let x = ir.left + er.left + Math.min(Math.max(er.width * 0.4, 12), 60);
            let y = ir.top + er.top + Math.min(Math.max(er.height * 0.4, 10), 40);
            // Keep the cursor within the visible canvas region.
            x = Math.min(Math.max(x, ir.left + 8), ir.right - 8);
            y = Math.min(Math.max(y, ir.top + 8), ir.bottom - 8);
            return { x, y };
        } catch (e) { return null; }
    }
}

// Singleton across bundles (same pattern as mw-ai-swarm-board).
let mwAiSwarmCursors;
if (typeof window !== "undefined" && window.mwAiSwarmCursors && typeof window.mwAiSwarmCursors.start === "function") {
    mwAiSwarmCursors = window.mwAiSwarmCursors;
} else {
    const instance = new MwAiSwarmCursors();
    mwAiSwarmCursors = {
        _instance: instance,
        start:      (plan) => instance.start(plan),
        tool:       (agentId, edit) => instance.tool(agentId, edit),
        finishLane: (agentId) => instance.finishLane(agentId),
        finishAll:  () => instance.finishAll(),
        destroy:    () => instance.destroy(),
    };
    if (typeof window !== "undefined") { window.mwAiSwarmCursors = mwAiSwarmCursors; }
}

export { MwAiSwarmCursors };
export default mwAiSwarmCursors;
