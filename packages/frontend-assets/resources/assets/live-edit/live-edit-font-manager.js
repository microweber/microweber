import BaseComponent from "../../containers/base-class.js";

export class LiveEditFontManager extends BaseComponent {

    constructor() {
        super();

        this.selectedFont = 'Arial';
        this.applyToSelectedElement = null;

        this.fonts = [
            'Arial',
            'Tahoma',
            'Verdana',
            'Times New Roman',
            'Georgia',
        ];

        mw.app.on('onLiveEditReady', event => {
            this.init();
        });

        mw.app.on('liveEditCanvasLoaded', event => {
            this.init();
        });
    }

    init() {

        var liveEditIframeData = mw.top().app.canvas.getLiveEditData();
        if (liveEditIframeData
            && liveEditIframeData.template_config
            && liveEditIframeData.template_config.fonts

        ) {
            var template_config = liveEditIframeData.template_config;
            if (template_config.fonts && template_config.fonts.length > 0) {
                //merge fonts
                this.fonts = [...this.fonts, ...template_config.fonts];
            }
        }

    }

    selectFont(font) {
        this.selectedFont = font;
        if (!this.fonts.includes(font)) {
            this.fonts.push(font);
            this._fireFontsManagerChange();
        }
        mw.top().app.dispatch('fontsManagerSelectedFont', {
            fontFamily: this.selectedFont,
            applyToSelectedElement: this.applyToSelectedElement
        });
        this.reloadLiveEdit();
    }

    removeSelectedFont() {
        this.selectedFont = null;
    }

    reloadLiveEdit() {

        mw.top().app.canvas.dispatch('reloadCustomCss');


    }

    subscribeToSelectedFont(callback) {
        if (typeof callback === 'function') {
            mw.top().app.on('fontsManagerSelectedFont', (e) => {
                if (typeof e.fontFamily !== 'undefined') {
                    callback({
                        fontFamily: e.fontFamily,
                        applyToSelectedElement: e.applyToSelectedElement
                    });
                }
            });
        }
        return {
            fontFamily: this.selectedFont,
            applyToSelectedElement: this.applyToSelectedElement
        };
    }

    addFont(font) {

        if (!this.fonts.includes(font)) {
            this.fonts.push(font);
            this._fireFontsManagerChange();
        }

        return this.getFonts();
    }

    addFonts(fonts) {
        if (fonts) {
            fonts.forEach(font => {
                if (!this.fonts.includes(font)) {
                    this.fonts.push(font);
                }
            });
            this._fireFontsManagerChange();
        }
        return this.getFonts();
    }

    _fireFontsManagerChange() {
        mw.top().app.dispatch('fontsManagerChange', this.getFonts());
    }

    removeFont(font) {

        this.fonts = this.fonts.filter(item => item !== font);
        this._fireFontsManagerChange();

        return this.getFonts();
    }

    getFonts() {
        return this.fonts;
    }

    subscribe(callback) {
        if (typeof callback === 'function') {
            mw.top().app.on('fontsManagerChange', (e) => {
                callback(this.getFonts());
            });
        }
        return this.getFonts();
    }

    manageFonts(params) {
        if (params && params.applySelectionToElement) {
            this.applyToSelectedElement = params.applySelectionToElement;
        }

        // Open the Vue FontsManager (ui/App.vue → FontsManager.vue), which
        // manages Google/custom fonts and applies the picked font back to the
        // selection via params.applySelectionToElement.
        //
        // The previous implementation opened a Filament module-settings iframe
        // (live_edit.module_settings?type=editor/fonts/font-manager-modal). That
        // route's controller is deprecated and now only returns the
        // "This file is deprecated … please migrate this module to filament" stub
        // — an EMPTY modal, so with autoHeight the dialog had ~no size and clicks
        // fell THROUGH it onto the canvas picture behind. Dispatch the event the
        // mounted Vue FontsManager already listens for instead.
        mw.top().app.dispatch('showFontsManager', params);
    }
}

export default LiveEditFontManager;
