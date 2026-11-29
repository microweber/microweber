<template>

    <div class="d-flex">
        <svg fill="currentColor" height="24" width="24" xmlns="http://www.w3.org/2000/svg"
             xmlns:xlink="http://www.w3.org/1999/xlink" version="1.1" x="0px" y="0px" viewBox="0 0 24 24"
             style="enable-background:new 0 0 24 24;" xml:space="preserve" aria-hidden="true">
            <path
                d="M21,7V3h-4v1H7V3H3v4h1v10H3v4h4v-1h10v1h4v-4h-1V7H21 M18,4h2v2h-2V4 M4,4h2v2H4V4 M6,20H4v-2h2V20 M20,20h-2v-2h2V20   M18,17h-1v1H7v-1H6V7h1V6h10v1h1V17 M16,8v2h-3v6h-2v-6H8V8H16z"></path>
        </svg>

        <span class="mw-admin-action-links mw-adm-liveedit-tabs ms-3" :class="{'active': showTypography }">
            Typography
        </span>
    </div>
    <!-- task-2026-05-16-ea56d3: @click.stop prevents inner-control
         clicks (Align icons, sliders, color picker, etc.) from
         bubbling up to the wrapper's @click="toggleTypography" in
         ElementStyleEditorApp.vue and inadvertently closing this
         accordion when the user interacts with a field. -->
    <div v-if="showTypography" @click.stop>
        <div>

            <!-- LE redesign (frame 1c) — curated primary controls in order:
                 Level (headings) · Size · Align · Color · Space around.
                 Everything else moves under "More options". -->

            <!-- Level (H1-H4) — headings only; changes the element tag. -->
            <div v-if="isHeading" class="form-control-live-edit-label-wrapper">
                <label class="live-edit-label">Level</label>
                <div class="mw-segmented mw-ese-seg">
                    <span v-for="lv in ['h1','h2','h3','h4']" :key="lv"
                          class="mw-segmented__cell"
                          :class="{ 'active': currentTag === lv, 'is-active': currentTag === lv }"
                          role="button" tabindex="0"
                          :aria-label="'Level ' + lv.toUpperCase()"
                          :aria-pressed="currentTag === lv ? 'true' : 'false'"
                          @click="setLevel(lv)"
                          @keydown.enter.prevent="setLevel(lv)" @keydown.space.prevent="setLevel(lv)">
                        {{ lv.toUpperCase() }}
                    </span>
                </div>
            </div>

            <!-- Size S/M/L/XL segmented (exact px under More options). -->
            <div class="form-control-live-edit-label-wrapper mw-ese-size">
                <label class="live-edit-label">Size</label>
                <div class="mw-segmented mw-ese-size__seg">
                    <span v-for="s in sizePresets" :key="s.key"
                          class="mw-segmented__cell mw-ese-size__cell"
                          :class="{ 'active': isSizeActive(s.px), 'is-active': isSizeActive(s.px) }"
                          role="button" tabindex="0"
                          :aria-label="'Size ' + s.label"
                          :aria-pressed="isSizeActive(s.px) ? 'true' : 'false'"
                          @click="setSizePreset(s.px)"
                          @keydown.enter.prevent="setSizePreset(s.px)"
                          @keydown.space.prevent="setSizePreset(s.px)">
                        {{ s.label }}
                    </span>
                </div>
            </div>

            <!-- Font family — a primary typography decision, so it lives in the
                 main curated controls (not hidden under "More options"). -->
            <div class="mw-ese-font-row">
                <FontPicker v-model="fontFamily" v-bind:value="fontFamily" @change="handleFontChange" :label="'Font'"/>
            </div>

            <!-- Align -->
            <Align :textAlign="textAlign" @update:textAlign="setTextAlignment"/>

            <!-- Color — preset swatch row + Custom (native picker). -->
            <div class="form-control-live-edit-label-wrapper">
                <label class="live-edit-label">Color</label>
                <div class="mw-ese-swatches">
                    <button v-for="sw in colorSwatches" :key="sw" type="button"
                            class="mw-ese-swatch"
                            :class="{ 'is-active': isColorActive(sw) }"
                            :style="{ backgroundColor: sw }"
                            :aria-label="'Color ' + sw"
                            :title="sw"
                            @click="color = sw"></button>
                    <span class="mw-ese-swatches__spacer"></span>
                    <!-- Custom text colour: swatch that previews the current colour
                         when it isn't a preset (so the panel reflects the element). -->
                    <button type="button"
                            class="mw-ese-swatch mw-ese-swatch--custom"
                            :class="{ 'is-active': isCustomActive }"
                            :style="isCustomActive ? { backgroundColor: color } : null"
                            aria-label="Custom text color" title="Custom color"
                            @click="openCustomColor($event)">
                        <svg class="mw-ese-swatch--custom-ico" xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                    </button>
                </div>
            </div>

            <!-- Space around — reusable component with a Padding/Margin dropdown. -->
            <SpaceAround :value="spaceAround" :mode="spaceMode" :presets="spacePresets"
                         @update="onSpaceUpdate" @update:mode="onSpaceModeChange"/>


            <details class="mw-typography-advanced">
                <summary class="cursor-pointer text-xs opacity-70 hover:opacity-100 py-2">
                    More options
                </summary>

                <SliderSmall
                    label="Exact size (px)"
                    v-model="fontSize"
                    :min="0"
                    :max="100"
                    :step="1"
                ></SliderSmall>

                <DropdownSmall v-model="fontWeight" :options="fontWeightOptions" :label="'Boldness'"/>
                <DropdownSmall v-model="textTransform" :options="textTransformOptions" :label="'Letter case'"/>
                <!--
                  task-2026-05-05-854d66 (QW3) — Italic toggle (binary state as a
                  toggle button, not a select). task-2026-05-16-f69d54 migrated it
                  to the MwToolButton toggle primitive; .mw-italic-toggle kept for
                  back-compat. Moved under "More options" for the frame-1c curation.
                -->
                <div class="form-control-live-edit-label-wrapper my-4 d-flex justify-content-between align-items-center">
                    <label class="live-edit-label">Italic</label>
                    <button
                        type="button"
                        class="mw-italic-toggle mw-tool-btn mw-tool-btn--toggle"
                        :class="{ 'active': fontStyle === 'italic', 'is-active': fontStyle === 'italic' }"
                        :aria-pressed="fontStyle === 'italic'"
                        title="Italic"
                        @click="fontStyle = (fontStyle === 'italic' ? 'normal' : 'italic')">
                        <em>I</em>
                    </button>
                </div>

                <SliderSmall
                    label="Line height"
                    v-model="lineHeight"
                    :min="0"
                    :max="100"
                    :step="1"
                ></SliderSmall>

                <SliderSmall
                    label="Space between letters"
                    v-model="letterSpacing"
                    :min="1"
                    :max="100"
                    :step="1"
                ></SliderSmall>

                <SliderSmall
                    label="Space between words"
                    v-model="wordSpacing"
                    :min="1"
                    :max="100"
                    :step="1"
                ></SliderSmall>

                <DropdownSmall v-model="textWritingMode" :options="textWritingModeOptions" :label="'Writing direction'"/>

                <div v-if="textWritingMode !== 'horizontal-tb' && textWritingMode !== ''">
                    <DropdownSmall v-model="textOrientation" :options="textOrientationOptions" :label="'Text orientation'"/>
                </div>
            </details>



        </div>
    </div>

</template>


<script>
import Input from '../../components/Form/Input.vue';
import Align from './components/Align.vue';
import DropdownSmall from './components/DropdownSmall.vue';
import Dropdown from '../../components/Form/Dropdown.vue';
import FontPicker from "./components/FontPicker.vue";
import ColorPicker from "./components/ColorPicker.vue";
import SliderSmall from "./components/SliderSmall.vue";
import SpaceAround from "./components/SpaceAround.vue";
import Slider from '@vueform/slider';

export default {
    components: {ColorPicker, FontPicker, Dropdown, Input, Slider, Align, DropdownSmall, SliderSmall, SpaceAround},
    computed: {
        // Custom text-colour swatch is active when a colour is set that doesn't
        // match a preset — so the panel previews the element's actual colour.
        isCustomActive: function () {
            if (!this.color) { return false; }
            var self = this;
            var matchesPreset = this.colorSwatches.some(function (sw) { return self.isColorActive(sw); });
            return !matchesPreset;
        },
        // LE redesign (frame 1c) — Level control visibility + active tag.
        isHeading: function () {
            return this.activeNode ? /^h[1-6]$/i.test(this.activeNode.tagName || '') : false;
        },
        currentTag: function () {
            return this.activeNode ? (this.activeNode.tagName || '').toLowerCase() : '';
        },
        // LE redesign — recommended color swatches from the SAME service the MW
        // color picker uses (site colors + palette memory). Depends on activeNode
        // so it refreshes per selection. Falls back to a neutral set.
        colorSwatches: function () {
            // eslint-disable-next-line no-unused-vars
            var _dep = this.activeNode;
            try {
                var mgr = mw.top().app.templateSettings
                    && mw.top().app.templateSettings.colorPaletteManager;
                if (mgr && mgr.getColors) {
                    var colors = mgr.getColors() || [];
                    var seen = {};
                    var filtered = colors.filter(function (c) {
                        if (!c || typeof c !== 'string') return false;
                        // Accept hex AND rgb()/rgba()/hsl()/hsla(): a custom
                        // colour picked via the MW picker is often stored in an
                        // rgb() form, and a hex-only test silently dropped it so
                        // the picked colour never appeared as a suggestion swatch.
                        if (!/^#([0-9a-fA-F]{3,8})$/.test(c)
                            && !/^rgba?\(/i.test(c)
                            && !/^hsla?\(/i.test(c)) return false;
                        var low = c.replace(/\s+/g, '').toLowerCase();
                        if (low === '#00000000' || low === '#000000ff' && false) return false;
                        if (seen[low]) return false;
                        seen[low] = true;
                        return true;
                    });
                    if (filtered.length) return filtered.slice(0, 6);
                }
            } catch (e) { /* fall through */ }
            return ['#182433', '#6b6b64', '#f0a06a', '#d98c4a', '#ffffff'];
        },
    },
    data() {
        return {
            'showTypography': false,
            'activeNode': null,
            'isReady': false,
            // LE redesign (frame 1c) — Size preset scale (px).
            'sizePresets': [
                {"key": "s", "label": "S", "px": 20},
                {"key": "m", "label": "M", "px": 28},
                {"key": "l", "label": "L", "px": 40},
                {"key": "xl", "label": "XL", "px": 56},
            ],
            // colorSwatches is a computed sourced from the MW color-palette
            // service (same colors as the mw color picker).
            // px values align to the Bootstrap spacing scale so the None/S/M/L
            // presets map cleanly to p-0/p-2/p-3/p-5 (or m-*) utility classes.
            'spacePresets': [
                {"key": "none", "label": "None", "px": 0},
                {"key": "s", "label": "S", "px": 8},
                {"key": "m", "label": "M", "px": 16},
                {"key": "l", "label": "L", "px": 48},
            ],
            'spaceAround': null,
            'spaceMode': 'padding',
            'textTransformOptions': [
                {"key": 'none', "value": "None"},
                {"key": "capitalize", "value": "Capitalize"},
                {"key": "uppercase", "value": "Uppercase"},
                {"key": "lowercase", "value": "Lowercase"}
            ],
            'fontWeightOptions': [
                {"key": "normal", "value": "Normal"},
                {"key": "bold", "value": "Bold"},
                {"key": "bolder", "value": "Bolder"},
                {"key": "lighter", "value": "Lighter"},
                {"key": "100", "value": "100"},
                {"key": "200", "value": "200"},
                {"key": "300", "value": "300"},
                {"key": "400", "value": "400"},
                {"key": "500", "value": "500"},
                {"key": "600", "value": "600"},
                {"key": "700", "value": "700"},
                {"key": "800", "value": "800"},
                {"key": "900", "value": "900"}
            ],
            "fontStylesOptions": [
                {"key": "normal", "value": "Normal"},
                {"key": "italic", "value": "Italic"},

            ],

            "textOrientationOptions": [
                {"key": "normal", "value": ""},
                {"key": "initial", "value": "Initial"},
                {"key": "inherit", "value": "Inherit"},
                {"key": "mixed", "value": "Mixed"},
                {"key": "upright", "value": "Upright"},
                {"key": "sideways", "value": "Sideways"},
                {"key": "sideways-right", "value": "Sideways Right"}

            ],
            "textWritingModeOptions": [
                {"key": "normal", "value": ""},
                {"key": "horizontal-tb", "value": "Horizontal"},
                {"key": "vertical-rl", "value": "Vertical"},
                // {"key": "vertical-lr", "value": "Vertical Reversed"},
                // {"key": "sideways-rl", "value": "Sideways"},
                // {"key": "sideways-lr", "value": "Sideways Reversed"},

            ],
            'textAlign': null,
            'fontSize': null,
            'fontWeight': 'normal',
            'fontStyle': 'normal',
            'lineHeight': null,
            'fontFamily': null,
            'letterSpacing': null,
            'wordSpacing': null,

            'color': null,
            'textTransform': 'none',
            'textOrientation': null,
            'textWritingMode': null,
            'textDecorationIsBold': null,
            'textDecorationIsItalic': null,
            'textDecorationIsUnderline': null,
            'textDecorationIsStrikethrough': null,
        };
    },

    methods: {
        toggleTypography() {
            this.showTypography = !this.showTypography;
            this.emitter.emit('element-style-editor-show', 'typography');
        },
        resetAllProperties: function () {
            this.fontSize = null;
            this.fontWeight = 'normal';
            this.fontStyle = 'normal';
            this.lineHeight = null;
            this.fontFamily = null;
            this.color = null;
            this.textTransform = 'none';
            this.textDecorationIsBold = null;
            this.textDecorationIsItalic = null;
            this.textDecorationIsUnderline = null;
            this.textDecorationIsStrikethrough = null;
            this.textOrientation = null;
            this.letterSpacing = null;
            this.wordSpacing = null;
        },

        populateStyleEditor: function (node) {
            if (node && node && node.nodeType === 1) {

                mw.top().app.dispatch('mw.elementStyleEditor.closeAllOpenedMenus');
                var css = mw.CSSParser(node);
                this.isReady = false;
                this.resetAllProperties();
                this.activeNode = node;

                // LE redesign — reflect the element's current padding/margin in
                // the Space-around control for the active mode.
                this.spaceAround = this.readSpace(node, this.spaceMode);

                this.populateCssTextAlign(css);
                this.populateCssTextDecoration(css);
                this.populateCssFont(css);
                this.populateCssTextTransform(css);
                this.populateLetterSpacing(css);
                this.populateWordSpacing(css);
                this.populateTextOrientation(css);
                this.populateTextWritingMode(css)


                setTimeout(() => {
                    this.isReady = true;
                }, 100);
            }
        },

        populateLetterSpacing: function (css) {
            if (!css || !css.get) return;

            var letterSpacing = css.get.letterSpacing();
            this.letterSpacing = letterSpacing;
        },
        populateTextOrientation: function (css) {
            if (!css || !css.get) return;
            var orientation = css.get.textOrientation();
            this.textOrientation = orientation;
        },

        populateWordSpacing: function (css) {
            if (!css || !css.get) return;

            var letterSpacing = css.get.wordSpacing();
            this.wordSpacing = letterSpacing;
        },
        populateTextWritingMode: function (css) {
            if (!css || !css.get) return;
            var writingMode = css.get.textWritingMode();
            this.textWritingMode = writingMode;
        },

        populateCssTextAlign: function (css) {
            if (!css || !css.get) return;
            var align = css.get.alignNormalize();
            this.textAlign = align;
        },
        populateCssTextDecoration: function (css) {
            if (!css || !css.get) return;
            var is = css.get.is();

            this.textDecorationIsBold = is.bold;
            this.textDecorationIsItalic = is.italic;
            this.textDecorationIsUnderline = is.underlined;
            this.textDecorationIsStrikethrough = is.striked;

        },

        setTextAlignment: function (alignment) {
            this.textAlign = alignment;

        },
        // LE redesign (frame 1c) — Size segmented presets.
        setSizePreset: function (px) {
            this.fontSize = px;
        },
        isSizeActive: function (px) {
            return parseInt(this.fontSize, 10) === px;
        },
        // LE redesign (frame 1c) — Level (heading tag swap).
        setLevel: function (tag) {
            const el = this.activeNode;
            if (!el || !/^h[1-6]$/i.test(el.tagName) || el.tagName.toLowerCase() === tag) return;
            const doc = el.ownerDocument;
            const newEl = doc.createElement(tag);
            Array.from(el.attributes).forEach((a) => {
                try { newEl.setAttribute(a.name, a.value); } catch (e) { /* noop */ }
            });
            newEl.innerHTML = el.innerHTML;
            el.replaceWith(newEl);
            this.activeNode = newEl;
            try { mw.top().app.registerChange(newEl); } catch (e) { /* noop */ }
            try { mw.top().app.dispatch('mw.elementStyleEditor.selectNode', newEl); } catch (e) { /* noop */ }
        },
        // LE redesign (frame 1c) — Color swatches + Custom.
        // RGB compare with tolerance so a swatch highlights across formats
        // (computed rgb() vs hex) and for near-identical shades.
        isColorActive: function (sw) {
            if (!this.color) return false;
            return this.colorsMatch(this.color, sw);
        },
        colorsMatch: function (a, b) {
            var ca = this._toRgb(a), cb = this._toRgb(b);
            if (!ca || !cb) { return false; }
            var tol = 6;
            return Math.abs(ca.r - cb.r) <= tol && Math.abs(ca.g - cb.g) <= tol && Math.abs(ca.b - cb.b) <= tol;
        },
        _toRgb: function (str) {
            if (str == null) { return null; }
            str = String(str).trim();
            var parse = function (s) {
                var m = s.match(/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i);
                if (m) { return { r: +m[1], g: +m[2], b: +m[3] }; }
                var h = s.replace(/^#/, '');
                if (/^[0-9a-f]{3}$/i.test(h)) { return { r: parseInt(h[0] + h[0], 16), g: parseInt(h[1] + h[1], 16), b: parseInt(h[2] + h[2], 16) }; }
                if (/^[0-9a-f]{6,8}$/i.test(h)) { return { r: parseInt(h.slice(0, 2), 16), g: parseInt(h.slice(2, 4), 16), b: parseInt(h.slice(4, 6), 16) }; }
                return null;
            };
            var direct = parse(str);
            if (direct) { return direct; }
            try {
                if (!this._eseColorCtx) { this._eseColorCtx = document.createElement('canvas').getContext('2d'); }
                var ctx = this._eseColorCtx;
                ctx.fillStyle = '#010203';
                ctx.fillStyle = str;
                if (ctx.fillStyle.toLowerCase() === '#010203' && str.toLowerCase() !== '#010203') { return null; }
                return parse(ctx.fillStyle);
            } catch (e) { return null; }
        },
        // Open the Microweber color picker (same as the other ESE sections)
        // anchored to the Custom button; the callback applies via the `color`
        // model watcher.
        openCustomColor: function (event) {
            var el = event && event.currentTarget ? event.currentTarget : null;
            var current = this.color || '#ffffff';
            var self = this;
            var picker = (typeof mw !== 'undefined' && mw.app && mw.app.colorPicker)
                ? mw.app.colorPicker
                : ((typeof mw !== 'undefined' && mw.top && mw.top().app && mw.top().app.colorPicker)
                    ? mw.top().app.colorPicker : null);
            if (picker && picker.openColorPicker) {
                picker.openColorPicker(current, function (color) { self.color = color; }, el);
            }
        },
        // LE redesign (frame 1c) — Space around applies a Bootstrap spacing
        // utility CLASS (p-*/m-*) for the chosen mode, so it persists with the
        // element + works on the live site (Bootstrap is loaded).
        // px <-> Bootstrap step: 0->0, 8->2, 16->3, 48->5.
        _pxToStep: function (px) {
            var map = {0: '0', 8: '2', 16: '3', 48: '5', 4: '1', 24: '4'};
            return map[px] != null ? map[px] : '3';
        },
        _stepToPx: function (step) {
            var map = {'0': 0, '1': 4, '2': 8, '3': 16, '4': 24, '5': 48};
            return map[step] != null ? map[step] : null;
        },
        onSpaceUpdate: function (payload) {
            var px = payload && typeof payload === 'object' ? payload.px : payload;
            var mode = payload && payload.mode ? payload.mode : this.spaceMode;
            this.spaceMode = mode;
            this.spaceAround = px;
            var node = this.activeNode;
            if (!node) return;
            var prefix = mode === 'margin' ? 'm' : 'p';
            // strip existing same-prefix spacing classes (p-0..p-5 / m-0..m-5)
            var re = new RegExp('^' + prefix + '-[0-5]$');
            Array.from(node.classList).forEach(function (c) {
                if (re.test(c)) node.classList.remove(c);
            });
            node.classList.add(prefix + '-' + this._pxToStep(px));
            try { mw.top().app.registerChange(node); } catch (e) { /* noop */ }
        },
        onSpaceModeChange: function (mode) {
            this.spaceMode = mode;
            this.spaceAround = this.readSpace(this.activeNode, mode);
        },
        readSpace: function (node, mode) {
            if (!node) return null;
            var prefix = mode === 'margin' ? 'm' : 'p';
            var re = new RegExp('^' + prefix + '-([0-5])$');
            var self = this;
            var found = null;
            try {
                Array.from(node.classList).forEach(function (c) {
                    var m = re.exec(c);
                    if (m) found = self._stepToPx(m[1]);
                });
            } catch (e) { /* noop */ }
            return found;
        },
        handleFontChange: function (fontFamily) {
            this.fontFamily = fontFamily;
        },

        handleFontColorChange: function (color) {
            if (typeof (color) != 'string') {
                return;
            }

            this.color = color;
        },

        populateCssFont: function (css) {
            if (!css || !css.get) return;
            var font = css.get.font();


            //repalce px
            if (font.size) {
                font.size = font.size.replace('px', '');
            }
            if (font.lineHeight) {
                font.lineHeight = font.lineHeight.replace('px', '');
            }


            this.fontSize = font.size;
            this.fontWeight = font.weight;
            this.fontStyle = font.style;
            this.lineHeight = font.lineHeight;
            this.fontFamily = font.family;
            this.color = font.color;
        },
        populateCssTextTransform: function (css) {
            if (!css || !css.get) return;
            var textTransform = css.get.textTransform();

            this.textTransform = textTransform;
        },

        applyPropertyToActiveNode: function (prop, val) {
            if (!this.isReady) {
                return;
            }

            if (this.activeNode) {

                this.$root.applyPropertyToActiveNode(this.activeNode, prop, val);
            }
        },

    },

    mounted() {
        this.emitter.on("element-style-editor-show", elementStyleEditorShow => {
            if (this.$root.selectedElement) {
                this.populateStyleEditor(this.$root.selectedElement);
            }
        });
        this.emitter.on("element-style-editor-show", elementStyleEditorShow => {
            if (elementStyleEditorShow !== 'typography') {
                this.showTypography = false;
            }
        });

        // mw.top().app.on('mw.elementStyleEditor.selectNode', (element) => {
        //     this.populateStyleEditor(element)
        // });
    },

    watch: {
        '$root.selectedElement': {
            handler: function (element) {
                if (element) {
                    this.populateStyleEditor(element);
                }
            },
            deep: true
        },
        fontFamily: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('fontFamily', newValue);
        },
        fontSize: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('fontSize', newValue + 'px');
        },
        fontWeight: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('fontWeight', newValue);
        },
        fontStyle: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('fontStyle', newValue);
        },
        textAlign: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('textAlign', newValue);
        },
        lineHeight: function (newValue, oldValue) {
            var setAuto = false;
            if (typeof (newValue) === 'undefined') {
                setAuto = true;
            }
            if (newValue == null) {
                setAuto = true;
            }
            if (setAuto) {
                this.applyPropertyToActiveNode('lineHeight', 'auto');
                return;
            }
            this.applyPropertyToActiveNode('lineHeight', newValue + 'px');
        },
        color: function (newValue, oldValue) {
            // The ESE stylesheet writer now emits #id-scoped rules with
            // !important (stylesheet-editor.service.js), so colour beats template
            // !important via the normal path — responsive + re-editable. No inline
            // override needed here anymore.
            this.applyPropertyToActiveNode('color', newValue);
        },
        textTransform: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('textTransform', newValue);
        },


        letterSpacing: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('letterSpacing', newValue + 'px');
        },

        wordSpacing: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('wordSpacing', newValue + 'px');
        },

        textOrientation: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('textOrientation', newValue);
        },

        textWritingMode: function (newValue, oldValue) {
            this.applyPropertyToActiveNode('writingMode', newValue);
        },
    },


}
</script>


