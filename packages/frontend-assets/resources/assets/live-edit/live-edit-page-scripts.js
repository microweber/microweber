import Moveable from "moveable";


window.Moveable = Moveable;


if(window.self !== window.top) {

   // mw.require('liveedit.css');

   // TinyMCE removed (task-2026-09-27).

    // --- {SITE_URL} placeholder resolver scheduler (task-2026-12-24-siteurl) ---
    // Registered at the TOP of the canvas block (guaranteed to execute) because
    // the file tail does not reliably run in this context. The runner guards on
    // mw.liveEditSaveService existing, so it is safe to register before the
    // service literal below is assigned. Live Edit serves content with the raw
    // {SITE_URL} placeholder in the canvas (the parser only resolves it for
    // public render), so testimonial/template images 404 in the editor. We
    // resolve them in-place (stashing the original in data-mwsu-* so save
    // restores the placeholder via parseContent). Self-terminating interval +
    // observer backstop handle late re-injection and DOM churn.
    (function () {
        var SEL = '[src*="{SITE_URL}"],[srcset*="{SITE_URL}"],[style*="{SITE_URL}"],[href*="{SITE_URL}"]';
        var run = function () {
            try {
                if (window.mw && mw.liveEditSaveService && mw.liveEditSaveService.resolveSiteUrlPlaceholders) {
                    mw.liveEditSaveService.resolveSiteUrlPlaceholders();
                }
            } catch (e) {}
        };
        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
        try { window.addEventListener('load', run); } catch (e) {}
        var passes = 0, cleanStreak = 0, everSaw = false;
        var iv = setInterval(function () {
            run();
            passes++;
            if (document.querySelectorAll(SEL).length > 0) { everSaw = true; cleanStreak = 0; }
            else { cleanStreak++; }
            if ((everSaw && cleanStreak >= 3) || passes >= 75) { clearInterval(iv); }
        }, 400);
        try {
            var t = null;
            var deb = function () { if (t) { clearTimeout(t); } t = setTimeout(run, 250); };
            new MutationObserver(deb).observe(document.documentElement, { childList: true, subtree: true });
        } catch (e) {}
    })();

    mw.liveEditSaveService = {
        grammarlyFix: function (data) {

            mw.$("grammarly-btn", data).remove();
            mw.$("grammarly-card", data).remove();
            mw.$("g.gr_", data).each(function () {
                mw.$(this).replaceWith(this.innerHTML);
            });
            mw.$("[data-gramm_id]", data).removeAttr('data-gramm_id');
            mw.$("[data-gramm]", data).removeAttr('data-gramm');
            mw.$("[data-gramm_id]", data).removeAttr('data-gramm_id');
            mw.$("grammarly-card", data).remove();
            mw.$("grammarly-inline-cards", data).remove();
            mw.$("grammarly-popups", data).remove();
            mw.$("grammarly-extension", data).remove();
            return data;
        },
        saving: false,
        coreSave: function (data) {
            if (!data) return false;
            $.each(data, function () {
                var body = mw.tools.parseHtml(this.html).body;
                mw.liveEditSaveService.grammarlyFix(body);
                mw.liveEditSaveService.animationsClearFix(body);
                body.querySelectorAll('[data-href]').forEach(function (el) {
                    el.href = el.dataset.href;
                })
                this.html = body.innerHTML;
            });
            mw.liveEditSaveService.saving = true;

            /************  START base64  ************/
            data.from_url = window.location.href;


            if(typeof mw.liveEditIframeData !== 'undefined'){
                //sometimes the url can be modified by pop state, so we use iframedata original url
                if(typeof mw.liveEditIframeData.content_link !== 'undefined'){
                    data.from_url =  mw.liveEditIframeData.content_link;
                }

                //sometimes the lang can be modified from another tab, so we use iframedata original lang
                if(typeof mw.liveEditIframeData.multiLanguageCurrentLanguage !== 'undefined'){
                    data.lang = mw.liveEditIframeData.multiLanguageCurrentLanguage;
                 }
            }


            data = JSON.stringify(data);
            data = btoa(encodeURIComponent(data).replace(/%([0-9A-F]{2})/g,
                function toSolidBytes(match, p1) {
                    return String.fromCharCode('0x' + p1);
                }));
            data = {data_base64: data};
            /************  END base64  ************/

            var xhr = $.ajax({
                type: 'POST',
                url: mw.settings.api_url + 'save_edit',
                data: data,
                dataType: "json",
                success: function (saved_data) {
                    if (saved_data && saved_data.new_page_url && !mw.liveEditSaveService.DraftSaving) {
                        window.mw.parent().askusertostay = false;
                        window.mw.askusertostay = false;
                        window.location.href = saved_data.new_page_url;

                    }
                }
            });

            xhr.always(function () {
                mw.liveEditSaveService.saving = false;
            });
            return xhr;
        },
        parseContent: function (root) {
            root = root || document.body;
            var doc = mw.tools.parseHtml(root.innerHTML);
            mw.$('.element-current', doc).removeClass('element-current');
            mw.$('.mce-content-body', doc).removeClass('mce-content-body');
            mw.$('.mce-content-focus', doc).removeClass('mce-content-focus');
            mw.$('.element-active', doc).removeClass('element-active');
            mw.$('.disable-resize', doc).removeClass('disable-resize');
            mw.$('.mw-module-drag-clone', doc).removeClass('mw-module-drag-clone');
            mw.$('.ui-draggable', doc).removeClass('ui-draggable');
            mw.$('.ui-draggable-handle', doc).removeClass('ui-draggable-handle');
            mw.$('.mt-ready', doc).removeClass('mt-ready');
            mw.$('.mw-webkit-drag-hover-binded', doc).removeClass('mw-webkit-drag-hover-binded');
            mw.$('.module-cat-toggle-Modules', doc).removeClass('module-cat-toggle-Modules');
            mw.$('.mw-module-drag-clone', doc).removeClass('mw-module-drag-clone');
            mw.$('.mce-edit-focus', doc).removeClass('mce-edit-focus');
            mw.$('.mce-edit-body', doc).removeClass('mce-edit-body');
            mw.$('[data-mce-style]', doc).removeAttr('data-mce-style');
            mw.$('[mce-content-body]', doc).removeAttr('mce-content-body');
            mw.$('[data-mce-style]', doc).removeAttr('data-mce-style');
            mw.$('[data-mce-selected]', doc).removeAttr('data-mce-selected');
            mw.$('[data-mce-href]', doc).removeAttr('data-mce-href');
            mw.$('-module', doc).removeClass('-module');
            mw.$('.empty-element', doc).remove();
            mw.$('.empty-element', doc).remove();
            mw.$('[data-mce-bogus]', doc).remove();
            mw.$('.edit .ui-resizable-handle', doc).remove();
            mw.$('script', doc).remove();
            mw.$('.moveable-control-box', doc).remove();


            //var doc = mw.$(doc).find('script').remove();

            mw.tools.classNamespaceDelete('all', 'ui-', doc, 'starts');
            mw.$("[contenteditable]", doc).removeAttr("contenteditable");
            var all = doc.querySelectorAll('[contenteditable]'),
                l = all.length,
                i = 0;
            for (; i < l; i++) {
                all[i].removeAttribute('contenteditable');
            }
            var all = doc.querySelectorAll('.module'),
                l = all.length,
                i = 0;
            for (; i < l; i++) {
                if (all[i].querySelector('.edit') === null) {
                    all[i].innerHTML = '';
                }
            }
            // Restore the {SITE_URL} placeholders that resolveSiteUrlPlaceholders()
            // resolved to absolute URLs for DISPLAY in the editor. We stashed the
            // original placeholder form in data-mwsu-<attr>; put it back and drop the
            // marker so SAVED content keeps the portable {SITE_URL} placeholder (the
            // parser resolves it on the public page) rather than a domain-locked
            // absolute URL. Scoped to only the elements we touched. task-2026-12-24-siteurl.
            try {
                var mwsuEls = doc.querySelectorAll('[data-mwsu-src],[data-mwsu-srcset],[data-mwsu-style],[data-mwsu-href]');
                var mwsuAttrs = ['src', 'srcset', 'style', 'href'];
                for (var mi = 0; mi < mwsuEls.length; mi++) {
                    var mel = mwsuEls[mi];
                    for (var ma = 0; ma < mwsuAttrs.length; ma++) {
                        var dkey = 'data-mwsu-' + mwsuAttrs[ma];
                        if (mel.hasAttribute(dkey)) {
                            mel.setAttribute(mwsuAttrs[ma], mel.getAttribute(dkey));
                            mel.removeAttribute(dkey);
                        }
                    }
                }
            } catch (e) {}
            return doc;
        },
        // Resolve {SITE_URL} placeholders in the live-edit canvas for DISPLAY only.
        // The public page runs content through the parser (which replaces {SITE_URL}
        // with the site URL), but the editable regions in live-edit keep the raw
        // placeholder so edits re-save it — which left demo images with a literal
        // "{SITE_URL}templates/…" src that 404s in the editor. Resolve it in place for
        // viewing, stashing the original in data-mwsu-<attr> so parseContent() can put
        // the placeholder back at save time. Idempotent. task-2026-12-24-siteurl.
        resolveSiteUrlPlaceholders: function () {
            try {
                var surl = (window.mw && mw.settings && mw.settings.site_url) ? mw.settings.site_url : (location.protocol + '//' + location.host + '/');
                surl = surl.replace(/\/+$/, '') + '/';
                var attrs = ['src', 'srcset', 'style', 'href'];
                var els = document.querySelectorAll('[src*="{SITE_URL}"],[srcset*="{SITE_URL}"],[style*="{SITE_URL}"],[href*="{SITE_URL}"]');
                for (var i = 0; i < els.length; i++) {
                    var el = els[i];
                    for (var j = 0; j < attrs.length; j++) {
                        var a = attrs[j];
                        var v = el.getAttribute(a);
                        if (v && v.indexOf('{SITE_URL}') !== -1) {
                            if (!el.hasAttribute('data-mwsu-' + a)) { el.setAttribute('data-mwsu-' + a, v); }
                            el.setAttribute(a, v.split('{SITE_URL}').join(surl));
                        }
                    }
                }
            } catch (e) {}
        },
        htmlAttrValidate: function (edits) {
            var final = [];
            $.each(edits, function () {
                var html = this.outerHTML;
                html = html.replace(/url\(&quot;/g, "url('");
                html = html.replace(/jpg&quot;/g, "jpg'");
                html = html.replace(/jpeg&quot;/g, "jpeg'");
                html = html.replace(/png&quot;/g, "png'");
                html = html.replace(/gif&quot;/g, "gif'");
                final.push($(html)[0]);
            })
            return final;
        },
        cleanUnwantedTags: function (body) {


            mw.$('.mw-skip-and-remove,script', body).remove();
            // Transient Live-Edit chrome must never be persisted. `.mw-spinner` is
            // the decorate-spinner shown during a module/layout insert (insert-
            // module.js); if an insert failed/hung it can linger in the edit region
            // and would otherwise be saved into the content and reappear on reload.
            mw.$('.mw-spinner', body).remove();
            // NOTE: we intentionally do NOT drop empty `#mw-module-*` nodes here.
            // Real modules (btn, background, …) carry their config in an inner
            // `<script type="application/json">` which the `script` removal above
            // strips — leaving the module wrapper "empty" though it is a live,
            // attribute-driven self-closing shortcode. Deleting those empty
            // wrappers silently dropped edited sub-modules (e.g. a jumbotron CTA
            // button) from the save payload, so the edit never persisted.
            return body;
        },
        animationsClearFix: function (body) {
            mw.$('[class*="animate__"]').each(function () {
                mw.tools.classNamespaceDelete(this, 'animate__');
            });
            return body;
        },
        collectData: function (edits) {
            mw.$(edits).each(function () {
                mw.$('meta', this).remove();
                $('.mw-le-spacer', this).empty().removeAttr('data-resizable').removeAttr('style')
            });

            edits = this.htmlAttrValidate(edits);
            var l = edits.length,
                i = 0,
                helper = {},
                master = {};
            if (l > 0) {
                for (; i < l; i++) {
                    helper.item = edits[i];
                    var rel = mw.tools.mwattr(helper.item, 'rel');
                    if (!rel) {
                        mw.$(helper.item).removeClass('changed');
                        mw.tools.foreachParents(helper.item, function (loop) {
                            var cls = this.className;
                            var rel = mw.tools.mwattr(this, 'rel');
                            if (mw.tools.hasClass(cls, 'edit') && mw.tools.hasClass(cls, 'changed') && (!!rel)) {
                                helper.item = this;

                            }
                        });
                    }
                    var rel = mw.tools.mwattr(helper.item, 'rel');
                    if (!rel) {
                        var field = !!helper.item.id ? '#' + helper.item.id : '';
                        console.warn('Skipped save: .edit' + field + ' element does not have rel attribute.');
                        continue;
                    }
                    mw.$(helper.item).removeClass('changed orig_changed');
                    mw.$(helper.item).removeClass('module-over');
                    mw.$('.mw-le-ghost-layout', helper.item).remove();
                    mw.$('#mw-non-existing-temp-element-holder', helper.item).remove();

                    mw.$('.module-over', helper.item).each(function () {
                        mw.$(this).removeClass('module-over');
                    });


                    mw.$('.element[data-mwplaceholder]', helper.item).each(function () {
                        var isEmpty = !this.innerHTML.trim();
                        if (!isEmpty) {
                            mw.$(this).removeAttr('data-mwplaceholder');
                        }

                    });
                    mw.$('.element.lipsum', helper.item).each(function () {
                        mw.$(this).removeClass('lipsum');
                    });

                    mw.$('[data-mw-live-edithover]', helper.item).each(function () {
                        mw.$(this).removeAttr('data-mw-live-edithover');
                    });

                    mw.$('[data-mw-temp-option-save]', helper.item).each(function () {
                        mw.$(this).removeAttr('data-mw-temp-option-save');
                    });
                    mw.$('[class]', helper.item).each(function () {
                        var cls = this.getAttribute("class");
                        if (typeof cls === 'string') {
                            cls = cls.trim();
                        }
                        if (!cls) {
                            this.removeAttribute("class");
                        }
                    });
                    var content = mw.liveEditSaveService.cleanUnwantedTags(helper.item).innerHTML;
                    var attr_obj = {};
                    var attrs = helper.item.attributes;
                    if (attrs.length > 0) {
                        var ai = 0,
                            al = attrs.length;
                        for (; ai < al; ai++) {
                            attr_obj[attrs[ai].nodeName] = attrs[ai].nodeValue;
                        }
                    }
                    var obj = {
                        attributes: attr_obj,
                        html: content
                    };
                    var objdata = "field_data_" + i;
                    master[objdata] = obj;
                }
            }
            return master;
        },
        getData: function (root) {
            var body = mw.liveEditSaveService.parseContent(root).body,
                edits = body.querySelectorAll('.edit.changed');
            return mw.liveEditSaveService.collectData(edits);
        },

        saveDisabled: false,
        draftDisabled: false,
        save: function (data, success, fail) {
            mw.trigger('beforeSaveStart', data);
            // todo:

            if (mw.top().win && mw.top().win.mw && mw.top().win.mw.uploadGlobalSettings && mw.top().win.mw.uploadGlobalSettings.on) {

                //refresh the csrf token before save with this method
                mw.top().win.mw.uploadGlobalSettings.on.beforeFileUpload()
            }
            if (mw.top().app) {
                if (mw.top().app && mw.top().app.cssEditor) {

                    mw.top().app.cssEditor.publishIfChanged();
                }

                if (mw.top() && mw.top().app && mw.top().app.fontManager && mw.top().app.fontManager) {

                    mw.top().app.fontManager.saveNewLoadedTempFontsUsedOnPage();
                }
            }

            if (mw.top().app) {
                if (mw.top().app && mw.top().options) {

                    mw.top().options.publishTempOptions(document);
                }
            }
            if (mw.liveEditSaveService.saveDisabled) {
                return false;
            }
            if (!data) {
                var body = mw.liveEditSaveService.parseContent().body,
                    edits = body.querySelectorAll('.edit.changed');
                data = mw.liveEditSaveService.collectData(edits);
            }

            var animations = (mw.__pageAnimations || []).filter(function (item) {
                return item.animation !== 'none';
            });

            if (animations && animations.length > 0) {
                var options = {
                    group: 'template',
                    key: 'animations-global',
                    value: JSON.stringify(animations)
                };

                mw.top().options.saveOption(options);
                // await new Promise(resolve =>  {
                //     mw.options.saveOption(options, function(){
                //         resolve();
                //     });
                // });
            }


            if (mw.tools.isEmptyObject(data)) {
                if (success) {
                    success.call({})
                }
                return false;
            }




            mw.trigger('saveStart', data);

            var xhr = mw.liveEditSaveService.coreSave(data);

            if (!xhr) {
                return false;
            }
            xhr.fail(function (sdata) {

                if (xhr.status == 403) {
                    var modal = mw.dialog({
                        id: 'save_content_error_iframe_modal',
                        html: "<iframe id='save_content_error_iframe' style='overflow-x:hidden;overflow-y:auto;' class='mw-modal-frame' ></iframe>",
                        width: $(window).width() - 90,
                        height: $(window).height() - 90
                    });

                    mw.askusertostay = false;

                    mw.$("#save_content_error_iframe").ready(function () {
                        var doc = document.getElementById('save_content_error_iframe').contentWindow.document;
                        doc.open();
                        doc.write(xhr.responseText);
                        doc.close();
                        var save_content_error_iframe_reloads = 0;
                        doc = document.getElementById('save_content_error_iframe').contentWindow.document;

                        mw.$("#save_content_error_iframe").on('load', function () {

                            var is_cf = mw.$('.challenge-form', doc).length;
                            save_content_error_iframe_reloads++;

                            if (is_cf && save_content_error_iframe_reloads == 2) {
                                setTimeout(function () {
                                    mw.askusertostay = false;
                                    mw.$('#save_content_error_iframe_modal').remove();
                                }, 150);

                            }
                        });

                    });
                }
                if (fail) {
                    fail.call(sdata)
                }
            });
            xhr.done(function (sdata) {
                mw.$('.edit.changed').removeClass('changed');
                mw.$('.orig_changed').removeClass('orig_changed');
                if (document.querySelector('.edit.changed') !== null) {
                    mw.liveEditSaveService.save();
                } else {
                    mw.askusertostay = false;
                    mw.trigger('saveEnd', sdata);
                }
                if (success) {
                    success.call(sdata)
                }

            });
            xhr.fail(function (jqXHR, textStatus, errorThrown) {
                mw.trigger('saveFailed', textStatus, errorThrown);
                if (fail) {
                    fail.call(sdata)
                }
            });
            return xhr;
        },

    };

    mw.saveLiveEdit = async () => {
        return new Promise((resolve) => {
            mw.liveEditSaveService.save(undefined, () => resolve(true), () => resolve(false));
        })
    };

    mw.top().app.save = async () => {

        return await mw.saveLiveEdit()
    };


    addEventListener('load', () => {

        window.addEventListener('keydown', function (event) {
            mw.top().app.canvas.dispatch('iframeKeyDown', {event})
        });

        // Edit the "Powered by" / white-label footer by double-clicking it in
        // Live Edit — parity with every other editable module. The old handler
        // called the deprecated live_edit.module_settings iframe route with a
        // bogus "white_label/admin" type (dead since the Filament settings
        // migration), so clicking did nothing. Route through the SAME modern
        // openModuleSettingsAction flow the module-settings service uses:
        // resolve the registered white_label settings component and dispatch
        // the event on the TOP window (this script runs in the canvas iframe),
        // where AdminLiveEditPage mounts it as a slide-over.
        var _openWhiteLabelSettings = function () {
            try {
                // The settings-component map lives on the TOP admin window
                // (iframe-page.blade.php), not in the canvas — resolve it there.
                var topMw = (typeof mw.top === 'function' && mw.top()) || (window.top && window.top.mw) || null;
                var components = (topMw && topMw.settings && topMw.settings.liveEditModuleSettingsComponents) || {};
                var component = components['white_label'];
                if (!component) { return; }
                var detail = {
                    moduleType: 'white_label',
                    moduleId: 'white_label',
                    moduleSettingsComponent: component,
                    params: {}
                };
                try {
                    var leData = mw.top().app.canvas.getLiveEditData();
                    if (typeof leData !== 'undefined') { detail.liveEditIframeData = leData; }
                } catch (e) { /* non-fatal */ }
                var topWin = window.top;
                topWin.dispatchEvent(new topWin.CustomEvent('openModuleSettingsAction', { detail: detail }));
            } catch (e) {
                if (mw.log) { mw.log('powered-by settings open failed: ' + e); }
            }
        };

        // Swallow single clicks so the inner <a> never navigates mid double-click,
        // and give an editor-only affordance (pointer cursor + hint).
        mw.$(document).on('click', '.mw-powered-by, .mw-powered-by a', function (e) {
            e.preventDefault();
            e.stopPropagation();
            return false;
        });
        mw.$(document).on('dblclick', '.mw-powered-by, .mw-powered-by a', function (e) {
            e.preventDefault();
            e.stopPropagation();
            _openWhiteLabelSettings();
            return false;
        });
        mw.$(document).on('mouseenter', '.mw-powered-by', function () {
            try {
                this.style.cursor = 'pointer';
                if (!this.getAttribute('title')) {
                    this.setAttribute('title', mw.lang ? mw.lang('Double-click to edit the White Label footer') : 'Double-click to edit the White Label footer');
                }
            } catch (e) { /* non-fatal */ }
        });

        const _handleEmptyEditFields = function () {

            function manageNode(node) {
                const isEmptyLike = !node.innerHTML.trim();

                if (isEmptyLike && node.innerHTML.trim() === node.textContent.trim()) {
                    // mw.element(node).append(`<p class="element" data-mwplaceholder="${mw.lang(`This is sample text for your page`)}"></p>`);
                } else {
                    node.classList[isEmptyLike ? 'add' : 'remove']('mw-le-empty-element');
                }
            }

            document.querySelectorAll('.edit').forEach(function (node) {
                if (!node.__$$_handleEmptyEditFields) {
                    node.__$$_handleEmptyEditFields = true;
                    manageNode(node);
                    node.addEventListener('input', function () {
                        manageNode(this);
                    });
                }
            });

            mw.top().app.on('editChanged', edit => {
                setTimeout(() => manageNode(edit));
            })
        };

        _handleEmptyEditFields()


    });

    // Scrub any transient insert artifacts a previous session may have persisted
    // into the saved content — a lingering decorate-spinner (insert-module.js) or
    // an empty `#mw-module-*` insert placeholder (see cleanUnwantedTags). Runs
    // independently of the `load` event (which may already have fired by the time
    // this script evaluates) and repeats on a short backstop for content the
    // editor injects after boot. Only touches nodes INSIDE editable regions, so
    // real content is never removed.
    function _scrubPersistedInsertArtifacts() {
        try {
            document.querySelectorAll('.edit .mw-spinner').forEach(function (n) { n.remove(); });
            document.querySelectorAll('.edit [id^="mw-module-"]').forEach(function (n) {
                if (!n.innerHTML.trim()) { n.remove(); }
            });
        } catch (e) {}
    }
    _scrubPersistedInsertArtifacts();
    if (document.readyState !== 'complete') { window.addEventListener('load', _scrubPersistedInsertArtifacts); }
    setTimeout(_scrubPersistedInsertArtifacts, 1500);


    let _beforeUnload = null;

    mw.top().app.isNavigating = () => {
        return !!_beforeUnload && _beforeUnload.returnValue && _beforeUnload.defaultPrevented === true
    };


    self.onbeforeunload = function (event) {
        _beforeUnload = event;

        // prevent user from leaving if there are unsaved changes
         var liveEditIframe = self;

       // var liveEditIframe = mw.top().app.canvas.getWindow();

        liveEditIframe.mw.isNavigating = true;
        if( typeof(mw.top) === 'function' && mw.top().app.canvas) {
            mw.top().app.canvas.dispatch('liveEditCanvasBeforeUnload');
        }

        setTimeout(function (liveEditIframe) {
            if (liveEditIframe) {
                if (liveEditIframe && liveEditIframe.mw) {
                    liveEditIframe.mw.isNavigating = false;
                }
            }
        }, 1, liveEditIframe);


        if (liveEditIframe
            && liveEditIframe.mw && liveEditIframe.mw.askusertostay) {
            return true;
        } else {
            if( typeof(mw.top) === 'function' && mw.top().app.canvas) {
                var frame = mw.top().app.canvas.getFrame();
                if (frame && frame.parentElement) {
                    mw.top().spinner({element: frame.parentElement, decorate: true, size: 52}).show()
                }
            }
        }
    };


    mw.drag = mw.drag || {};
    mw.drag.save = function () {
        return mw.liveEditSaveService.save();
    };
    mw.drag.fix_placeholders = function (isHard, selector) {
        selector = selector || '.edit .row';

        var more_selectors2 = 'div.col-md';
        var a = mw.top().app.templateSettings.helperClasses.external_grids_col_classes;
        var index;
        for (index = a.length - 1; index >= 0; --index) {
            more_selectors2 += ',div.' + a[index];
        }
        mw.$(selector).each(function () {
            var el = mw.$(this);
            el.children(more_selectors2).each(function () {
                var empty_child = mw.$(this).children('*');
                if (empty_child.length == 0) {
                    mw.$(this).append('<div class="element" id="mw-element-' + mw.random() + '">' + '</div>');
                    var empty_child = mw.$(this).children("div.element");
                }
            });
        });

    };

    mw.drag.module_settings = function () {
        var target = mw.top().app.liveEdit.moduleHandle.getTarget();
        return mw.top().app.editor.dispatch('onModuleSettingsRequest', target);
    };


    document.documentElement.addEventListener('click', function (event) {

        var target = event.target;
        var link = mw.tools.firstParentOrCurrentWithTag(target, 'a');

        if (link && link.href.indexOf('javascript:') !== 0 && !link.isContentEditable) {
            const tmp = document.createElement('a');
            tmp.href = link.href;
            if (tmp.host !== location.host && (!link.target || link.target === '_self')) {
                event.preventDefault();
                open(link.href);
            }
        }

    })
    document.addEventListener('keydown', function (event) {
        if (event.ctrlKey && event.keyCode === 83) {
            return mw.top().app.editor.dispatch('Ctrl+S', event);
        }
    });


    document.body.addEventListener('mouseenter', function (event) {
        $('body').removeClass('mw-live-body-mouse-moved-outside');

    });


    document.body.addEventListener('mouseleave', function (event) {
        $('body').addClass('mw-live-body-mouse-moved-outside');
    });

}
if (self === top) {
    window.addEventListener("load", (event) => {
        if (window.mwLiveEditIframeBackUrl) {
            // Create the <a> element (button)
            var stickyButton = document.createElement('a');
            stickyButton.id = 'back-to-live-sticky-button';
            stickyButton.href = window.mwLiveEditIframeBackUrl;
            stickyButton.classList.add('sticky');

            // Add SVG icon and text (icon on right, arrow points right)
            stickyButton.innerHTML = `
                <span class="back-to-live-text">Go Live Edit</span>
                <span class="back-to-live-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 22 22" fill="none">
                        <circle cx="11" cy="11" r="10" stroke="#fff" stroke-width="2" fill="#2980b9"/>
                        <path d="M11 7l4 4-4 4M7 11h8" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
            `;

            // Append the button to the document body
            document.body.appendChild(stickyButton);

            // Apply sticky behavior
            stickyButton.classList.add('sticky');

            // Create and apply the CSS style dynamically
            var style = document.createElement('style');
            style.textContent = `
                #back-to-live-sticky-button {
                    position: fixed;
                    left: 50%;
                    transform: translateX(-50%);
                    z-index: 1001;
                    top: -60px;
                    background: linear-gradient(90deg, #3498db 0%, #2980b9 100%);
                    color: #fff !important;
                    padding: 12px 20px 12px 28px;
                    border-radius: 0 0 16px 16px;
                    font-family: Arial, sans-serif;
                    border: none;
                    box-shadow: 0 8px 24px rgba(41, 128, 185, 0.18) !important;
                    outline: none !important;
                    cursor: pointer;
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    font-size: 1.08rem;
                    font-weight: 600;
                    letter-spacing: 0.02em;
                    opacity: 0.98;
                    text-decoration: none !important;
                    transition:
                        top 0.5s cubic-bezier(.68,-0.55,.27,1.55),
                        box-shadow 0.25s,
                        background 0.25s;
                    animation: back-to-live-slide-down 0.7s cubic-bezier(.68,-0.55,.27,1.55) 0.2s forwards;
                }
                #back-to-live-sticky-button *,
                #back-to-live-sticky-button:visited,
                #back-to-live-sticky-button:active {
                    text-decoration: none !important;
                    color: inherit;
                }
                /* Explicit focus ring — a clean white outline, NOT the browser's
                   OS-accent :focus-visible glow (which renders as a big purple
                   halo on some systems) nor a template .btn focus box-shadow.
                   !important so no page/Bootstrap rule can bleed onto it. */
                #back-to-live-sticky-button:focus,
                #back-to-live-sticky-button:focus-visible {
                    outline: 2px solid rgba(255, 255, 255, 0.95) !important;
                    outline-offset: 2px !important;
                    box-shadow: 0 8px 24px rgba(41, 128, 185, 0.28) !important;
                }
                @keyframes back-to-live-slide-down {
                    from { top: -60px; }
                    to { top: 0; }
                }
                #back-to-live-sticky-button .back-to-live-icon {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    transition: transform 0.3s cubic-bezier(.68,-0.55,.27,1.55), filter 0.3s;
                    margin-left: 8px;
                }
                #back-to-live-sticky-button .back-to-live-text {
                    transition: color 0.2s;
                    margin-right: 0;
                }
                #back-to-live-sticky-button:hover {
                    background: linear-gradient(90deg, #2980b9 0%, #3498db 100%);
                    box-shadow: 0 12px 32px 0 rgba(41,128,185,0.28), 0 2px 8px rgba(0,0,0,0.08);
                    text-decoration: none !important;
                }
                #back-to-live-sticky-button:hover .back-to-live-icon {
                    transform: scale(1.18) translateX(4px) rotate(12deg);
                    filter: drop-shadow(0 0 6px #fff8);
                }
                #back-to-live-sticky-button:hover .back-to-live-text {
                    color: #eaf6fb;
                }
                #back-to-live-sticky-button.sticky {
                    /* top is animated via keyframes */
                }
                @media screen and (max-width: 576px) {
                    #back-to-live-sticky-button {
                        font-size: 0.85rem;
                        padding: 8px 14px 8px 18px;
                        gap: 6px;
                        border-radius: 0 0 12px 12px;
                        /* Stay horizontally centered on mobile too (match desktop).
                           The pill is compact, so centering never overflows a narrow
                           viewport, and left:50% + translateX(-50%) reads cleaner than
                           a left-tucked button. */
                        left: 50%;
                        transform: translateX(-50%);
                    }
                    @keyframes back-to-live-slide-down {
                        from { top: -50px; }
                        to { top: 0; }
                    }
                }
            `;
            document.head.appendChild(style);
        }

        // todo: remove
        document.querySelectorAll('.no-select [class*="col"]').forEach(function(node){
            if(Array.from(node.children).filter(c => c.classList.contains('element')).length) {
                node.classList.add('allow-select')
            }
        });

    });

    // Resolve {SITE_URL} placeholders in the canvas for DISPLAY. The live-edit
    // framework RE-INJECTS the editable content (with the raw placeholder) after
    // load — editor wrapping, drag clones, re-renders — so a one-shot pass isn't
    // enough. Run on load + a few timed passes + a debounced MutationObserver that
    // re-resolves whenever placeholder-bearing content is (re)added. Resolving is
    // idempotent and self-terminating (once resolved, src no longer matches
    // {SITE_URL}, so it won't re-fire). parseContent() restores the placeholder at
    // save time. task-2026-12-24-siteurl.
    // ({SITE_URL} resolver scheduler moved to the top of this block — see above.)
}
