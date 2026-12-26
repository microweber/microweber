<script>

    // `wroot` points at the Live-Edit canvas window. It MUST be resolved lazily:
    // this settings panel now renders inside a Filament iframe where the
    // microweber `mw` library (and `mw.top`) load asynchronously, so calling
    // `mw.top()` at parse time threw "mw.top is not a function", aborted this
    // whole script, and left `mw.html_editor` undefined — which is why the
    // Reset button did nothing. Resolve it only once mw is ready (see the
    // readiness gate in the $(document).ready block below).
    var wroot;
    function __resetResolveWroot() {
        wroot = window.opener || mw.top().win;
        if (mw.top().app && mw.top().app.canvas) {
            wroot = mw.top().app.canvas.getWindow();
        }
        return wroot;
    }


    (function () {
        if (mw.html_editor) {
            return;
        }
        var htmlEditor = {};
        htmlEditor.map = {};
        htmlEditor.init = function () {

            var fields = htmlEditor.get_edit_fields(true);


            htmlEditor.build_dropdown(fields);

            htmlEditor.populate_editor();
            htmlEditor.set_height();

        };


        htmlEditor.set_height = function () {

        }
        htmlEditor.get_edit_fields = function (also_in_modules, root_element_selector) {

            also_in_modules = typeof also_in_modules === 'undefined' ? false : also_in_modules;


            var fields_arr = [];


            var get_edit_fields = wroot.$('.edit');

            if (typeof (root_element_selector) != 'undefined') {
                get_edit_fields = wroot.$('.edit', root_element_selector);
            }


            get_edit_fields.each(function () {
                var is_in_module = wroot.mw.tools.firstParentWithClass(this, 'module');
                if (!is_in_module || also_in_modules) {
                    fields_arr.push(this);
                }
            });


            return fields_arr;
        };

        htmlEditor.createItemContent = function (option) {
            var method = 'frame';
            var text = option.el.textContent.trim();

            if (option.method) {
                method = option.method;
            }

            if (method === 'text') {
                return text.substring(0, 45) + '...';
            } else {
                var framehold = document.createElement('div');
                framehold.className = 'htmleditliframe'
                var frame = document.createElement('iframe');
                framehold.appendChild(frame)
                frame.src = 'about:blank'
                frame.frameBorder = 0;
                frame.scrolling = 'no';
                setTimeout(function () {
                    frame.contentDocument.body.innerHTML = option.el.innerHTML;
                    var root = mw.top().win.opener ? mw.top().win.opener.document.documentElement : mw.top().win.document.documentElement;
                    $('link', root).each(function () {
                        $(this).clone(true).appendTo(frame.contentDocument.body);
                    });
                }, 78)
                return framehold;
            }
        }
        htmlEditor.build_dropdown = function (fields_array, screenShot) {
            screenShot = typeof screenShot === 'undefined' ? true : screenShot
            var html_dd = {};
            $(fields_array).each(function () {
                var dd_grp = $(this).attr('rel');
                var dd_field = $(this).attr('field');

                if (dd_grp) {
                    if (typeof (html_dd[dd_grp]) == 'undefined') {
                        html_dd[dd_grp] = [];
                    }
                    var temp = {};
                    temp.field = dd_field;
                    temp.rel = dd_grp;
                    temp.el = this;

                    htmlEditor.map[dd_grp + '/' + dd_field] = temp;
                    html_dd[dd_grp].push(temp);
                }

            });


            var $select = $("<ul>");
            // $select.addClass('dropdown-menu');
            $select.attr('id', 'select_edit_field');
            //$select.attr('class', 'mw-ui-field');

            if (mw.tools.hasParentsWithClass($("#select_edit_field_wrap")[0], 'dropdown')) {
                $select.addClass('dropdown-menu');
            }


            var has_selected = false;

            $select.appendTo("#select_edit_field_wrap");


            $.each(html_dd, function (groupName, options) {
                var $optgroup = $("<li>", {label: groupName, rel: groupName});
                $optgroup.appendTo($select);
                $optgroup.html(groupName);
                var $optgroupul = $("<ul>", {label: groupName, rel: groupName});
                //  $optgroupul.addClass('dropdown-menu');
                $optgroupul.appendTo($optgroup);
                $.each(options, function (j, option) {

                    if (!option.field) {
                        mw.log('Warning: Your editable region does not have a "field" attribute');
                        mw.log(option);

                    } else {
                        option.method = 'text';

                        var $option = $("<li>", {

                            value: option.rel,
                            rel: option.rel,
                            field: option.field
                        }).append(screenShot ? htmlEditor.createItemContent(option) : option.field);

                        //  $option.addClass('dropdown-item');

                        if (!has_selected && option.rel == 'content') {
                            has_selected = true;
                            $($option).attr('selected', 'selected');
                        }


                        $option.appendTo($optgroupul);
                    }

                });
            });


            $('li li', $select).on('click', function (e) {
                e.stopPropagation()
                $('li', $select).removeClass('selected');
                $(this).addClass('selected');
                htmlEditor.populate_editor();

                if (mw.tools.hasParentsWithClass(this, 'dropdown')) {
                    $(mw.tools.firstParentWithClass(this, 'dropdown')).dropdown("toggle");
                }

            });

        };


        htmlEditor.populate_editor = function () {
            var value = $('#select_edit_field li.selected');

            if (!value.length) {
                value = $('select#select_edit_field li li').eq(0);
            }
            if (!value.length) {
                return;
            }

            $('#fragment-holder').remove();
            var ed_val = '';
            var dd_grp = value.attr('rel');
            var dd_field = value.attr('field');


            if (typeof (htmlEditor.map[dd_grp + '/' + dd_field]) != 'undefined') {


                ed_val = $(htmlEditor.map[dd_grp + '/' + dd_field].el).html();

                if (typeof (mw.top().app) !== 'undefined' && typeof mw.top().app.canvas === 'object') {
                    wroot.mw.tools.scrollTo('[field="' + dd_field + '"][rel="' + dd_grp + '"]')

                }

                wroot.$('.html-editor-selcted').removeClass('html-editor-selcted');
                wroot.$('[field="' + dd_field + '"][rel="' + dd_grp + '"]').addClass('html-editor-selcted');

                var frag = document.createDocumentFragment();
                var html = ed_val;
                var holder = document.createElement("div")
                holder.id = 'fragment-holder'
                holder.innerHTML = window.html_beautify ? html_beautify(html) : html;
                frag.appendChild(holder)
                //var s = $('.module', $(frag)).html('[module]');
                var s = $('.module', $(frag)).html('[module]');

                // $('#divHtml').find("*").removeClass();


                var ed_val = $(holder).html();
                //    d(ed_val);
            } else {
                var ed_val = 'Select element to edit';
            }

            if (typeof html_code_area_editor != 'undefined') {

                if (typeof html_beautify != 'undefined') {
                    //var formattedXML = js_beautify.beautify_html(ed_val, { indent_size: 2 });
                    var formattedXML = (html_beautify(ed_val, {
                        "indent_size": 4,
                        "indent_char": "",
                        "indent_with_tabs": false,
                        "eol": "\n",
                        "end_with_newline": true,
                        "indent_level": 100,
                        "preserve_newlines": false,
                        "max_preserve_newlines": 100,
                        "space_in_paren": false,
                        "space_in_empty_paren": false,
                        "jslint_happy": false,
                        "space_after_anon_function": false,
                        "brace_style": "none",
                        "unindent_chained_methods": true,
                        "break_chained_methods": false,
                        "keep_array_indentation": false,
                        "unescape_strings": true,
                        "wrap_line_length": 111110,
                        "wrap_attributes": 'none',
                        "e4x": false,
                        "comma_first": false,
                        "operator_position": "before-newline"
                    }));
                    ed_val = formattedXML;
                    //     d(formattedXML);
                }


                //  d(ed_val);

                html_code_area_editor.setValue(ed_val);
                html_code_area_editor.refresh();
            }

            $('#custom_html_code_mirror').val(ed_val);
            $('#custom_html_code_mirror').attr('current', dd_grp + '/' + dd_field);


        };


        htmlEditor.apply_and_save = function () {


            htmlEditor.apply();
            if (wroot.mw.drag.save) {
                mw.tools.loading('#module-id-mw_global_html_editor', true);
                wroot.mw.drag.save(undefined, function () {
                    mw.tools.loading('#module-id-mw_global_html_editor', false);
                    mw.notification.success(mw.msg.saved)
                })
            }
            var form = wroot.mw.top().$('#quickform-edit-content');
            if (form.length) {
                form.submit()
            }

        }
        htmlEditor.apply = function () {
            var cur = $('#custom_html_code_mirror').attr('current');
            var html = $('#custom_html_code_mirror').val();
            if (typeof (htmlEditor.map[cur]) != 'undefined') {


                var el = htmlEditor.map[cur].el;
                $(el).html(html);

                if ($(el).hasClass('edit')) {
                    var master_edit_field_holder = el;

                } else {
                    var master_edit_field_holder = wroot.mw.tools.firstParentWithClass(el, 'edit');

                }

                var selected_el = $(el);
                var modules_ids = {};
                var modules_list = $('.module', selected_el);


                $(modules_list).each(function () {
                    var id = $(this).attr('id');
                    if (id) {
                        id = '#' + id;
                    } else {
                        id = $(this).attr('data-type');
                    }
                    if (!id) {
                        id = $(this).attr('type');
                    }
                    modules_ids[id] = true;
                });


                $.each(modules_ids, function (index, value) {
                    wroot.mw.reload_module(index);
                });


                if (master_edit_field_holder) {
                    $(master_edit_field_holder).addClass("changed");
                    setTimeout(function () {
                        if (typeof wroot.mw.drag !== 'undefined') {
                            wroot.mw.drag.fix_placeholders(true);
                            wroot.mw.on.DOMChangePause = false;
                        }

                        mw.notification.success('HTML is updated', 7000, 'mw-global-html-editor');

                    }, 200);
                }

                htmlEditor.populate_editor();
            }

        }


        htmlEditor.reset_content = function (also_reset_modules) {

            var value = $('#select_edit_field li.selected');

            if (value.length == 0) {
                value = $('#select_edit_field li li').eq(0);
            }
            if (value.length == 0) {
                return;
            }
            var field = value.attr('field');
            var rel = value.attr('rel');
            var cur = rel + '/' + field;


            var html = '';


            if (typeof (htmlEditor.map[cur]) != 'undefined') {


                var el = htmlEditor.map[cur].el;
                var mod_ids = [];

                var mod_ids_inside_el = htmlEditor.find_all_module_ids_in_element(el);
                if (mod_ids_inside_el) {
                    mod_ids = mod_ids.concat(mod_ids_inside_el);
                }

                // if we are in layout, we will also reset layout settings
                var is_inside_layout = mw.tools.firstParentWithClass(el, 'module');
                if (is_inside_layout) {
                    var is_inside_layout_attr = $(is_inside_layout).attr('type');
                    if (typeof is_inside_layout_attr === 'undefined') {
                        is_inside_layout_attr = $(is_inside_layout).attr('data-type');
                    }
                    if (typeof is_inside_layout_attr !== 'undefined' && is_inside_layout_attr === 'layouts') {
                        var is_inside_layout_attr_id = $(is_inside_layout).attr('id');
                        if (is_inside_layout_attr_id) {
                            mod_ids = mod_ids.concat([is_inside_layout_attr_id]);
                        }
                    }
                }


                var mod_ids_with_presets = htmlEditor.find_all_module_ids_in_element(el, true);


                if (also_reset_modules) {
                    var data = {};
                    data.modules_ids = mod_ids;
                    if (mod_ids) {
                        $.post(mw.settings.api_url + "content/reset_modules_settings", data);
                    }
                }


                $.each(mod_ids_with_presets, function () {
                    var el_with_preset_id = mw.top().$('#' + this).attr('data-module-original-id');
                    if (el_with_preset_id) {
                        mw.top().$('#' + this).attr('id', el_with_preset_id);
                        mw.top().$('#' + this).removeAttr('data-module-original-id');
                        mw.top().$('#' + this).removeAttr('data-module-original-attrs');
                    }
                });


                if (field == 'title') {
                    var html = 'Untitled content';
                }


                var childs_arr = {};

                $(el).find('.edit').addBack().each(function (i) {
                    var some_child = {};
                    some_child.rel = $(this).attr('rel');
                    some_child.field = $(this).attr('field');

                    var relId = null;
                    if ($(this).attr('rel_id')) {
                        relId = $(this).attr('rel_id');
                    } else if ($(this).attr('rel-id')) {
                        relId = $(this).attr('rel-id');
                    } else if ($(this).attr('data- rel-id')) {
                        relId = $(this).attr('rel-id');
                    }
                    if (relId) {
                        some_child.rel_id = relId;
                    } else if (some_child.rel == 'content') {
                        // we will need to get the content id

                        var liveEditIframeData = mw.top().app.canvas.getLiveEditData();
                        if (liveEditIframeData
                            && liveEditIframeData.content
                            && liveEditIframeData.content.id

                        ) {
                            relId = liveEditIframeData.content.id;
                            some_child.rel_id = relId;
                        }

                    }


                    if (some_child.rel && some_child.field) {
                        childs_arr[i] = some_child;
                    }
                });


                var childs_arr_data = {'reset': childs_arr};


                //if (childs_arr.length) {

                $.post(mw.settings.api_url + "content/reset_edit", childs_arr_data);

                //}

                $(el).html(html);

                if ($(el).hasClass('edit')) {
                    var master_edit_field_holder = el;

                } else {
                    var master_edit_field_holder = wroot.mw.tools.firstParentWithClass(el, 'edit');

                }


                mw.tools.addClass(el, 'changed is-reset')
                // mw.tools.removeClass(el, 'changed')
                mw.tools.foreachParents(el, function () {
                    if (mw.tools.hasClass(this, 'edit')) {
                        mw.tools.addClass(this, 'changed')
                    }
                });
                var all = el.querySelectorAll('.edit'), i = 0;
                for (var i = 0; i < all.length; i++) {
                    mw.tools.addClass(all[i], 'changed')
                }


                if (master_edit_field_holder) {


                    wroot.mw.on.DOMChangePause = true;
                    setTimeout(function () {
                        wroot.mw.drag.fix_placeholders(true);
                        wroot.mw.on.DOMChangePause = false;
                        var saved = wroot.mw.drag.save();


                        if (saved && saved.done) {
                            saved.done(function (saved_data) {

                                if (typeof saved_data[0] == 'undefined') {
                                    return;
                                }
                                saved_data = saved_data[0];


                                setTimeout(function () {
                                    wroot.window.location.reload()

                                }, 1000);

                            })
                        }


                    }, 200);
                }
            }


        }


        htmlEditor.find_all_module_ids_in_element = function (element, only_with_presets) {

            var mod_ids = [];

            var mod_in_mods_html_btn = '';
            //  var mods_in_mod = wroot.$(element).find('.module');
            var mods_in_mod = wroot.$(element).find('.module');

            if (mods_in_mod) {


                $(mods_in_mod).each(function () {

                    var inner_mod_type = $(this).attr("type");
                    var inner_mod_id = $(this).attr("id");
                    var preset_id = $(this).attr("data-module-original-id");

                    if (typeof only_with_presets != 'undefined' && only_with_presets) {

                        if (preset_id) {
                            mod_ids.push(inner_mod_id);
                        }
                    } else {
                        if (!preset_id) {
                            mod_ids.push(inner_mod_id);
                        }
                    }


                });
                return mod_ids;
            }
        }
        mw.html_editor = htmlEditor;
    })();


</script>
<script>
    // NOTE: this must NOT be named `reset`. This panel now renders inside a
    // Filament `<form class="fi-sc-form">`, and an inline `onclick="reset()"`
    // resolves `reset` against the form's scope FIRST — hitting the native
    // HTMLFormElement.reset() method instead of this global function. The
    // button then just cleared form fields and never ran the reset logic,
    // so the content never reset. Use a uniquely-named global instead.
    function mwResetContentAction() {
        var also = $('#also_reset_modules').is(':checked');
        // This panel already IS the confirmation: it shows a Warning header,
        // "This will reset the content of the selected element!", and a red
        // danger button opened deliberately from the dropdown. The previous
        // extra mw.confirm() rendered its dialog in mw.top() BEHIND this
        // editor's own dialog iframe (z-index 1200), so clicking "Reset
        // content" produced no visible prompt and nothing happened — the
        // "clicked a few times but the text does not reset" bug. Reset
        // directly from the explicit danger button instead.
        mw.html_editor.reset_content(also);
    }

    $(document).ready(function () {
        // Readiness gate: inside the Filament iframe `mw` (and `mw.top`) load
        // asynchronously. Running the init before mw.top() is callable threw
        // "mw.top is not a function" and "Cannot read properties of undefined
        // (reading 'get_edit_fields')", which is why Reset never cleared the
        // text. Poll until mw + mw.top() + the canvas are ready, resolve wroot,
        // then build the editor.
        var __resetTries = 0;
        (function __resetInit() {
            var ready = (typeof mw !== 'undefined')
                && (typeof mw.top === 'function')
                && mw.top()
                && mw.top().app
                && (typeof mw.html_editor !== 'undefined');
            if (!ready) {
                if (++__resetTries > 200) { return; } // ~20s safety cap
                return setTimeout(__resetInit, 100);
            }

            __resetResolveWroot();

            var fields = mw.html_editor.get_edit_fields(true);
            @isset($params['root_element_id'])
                fields = mw.html_editor.get_edit_fields(true, '#{{ $params['root_element_id'] }}');
            @endisset

            mw.html_editor.build_dropdown(fields, false);
            mw.html_editor.populate_editor();
        })();
    });


</script>

<style>
    #select_edit_field {
        padding: 0;
        margin: 0;
    }

    #select_edit_field ul,
    #select_edit_field li {
        margin: 0;
        padding: 0;
        list-style: none;
        width: 100%;
    }

    #select_edit_field li {
        padding: 5px 10px 5px 0;
        list-style: none;
        word-break: break-all;
    }

    #select_edit_field > li {
        font-weight: bold;
        cursor: default;
        pointer-events: none;
    }

    #select_edit_field > li li {
        font-weight: normal;
        cursor: pointer;
        pointer-events: all;
        padding-left: 10px;
    }

    #select_edit_field > li li:hover,
    #select_edit_field > li li.selected {
        border: 1px solid #0084d8;
    }

    .selector-box {
        overflow: auto;
    }

    .mw-html-editor-option-item {
        display: block;
        height: 100px;
        background-size: 100% auto;
        background-repeat: no-repeat;
        background-position: center top;
    }

    .mw-reset-content-content-box {
        max-height: 400px;
        overflow: auto;
        margin-bottom: 40px;
        padding-bottom: 68px;
    }

</style>

<div class="mw-reest-content-wrapper position-relative">

    <div class="d-flex align-items-center gap-4 mb-4">
        <div class="d-flex align-items-center gap-4 mb-4">
            <div>
                <svg xmlns="http://www.w3.org/2000/svg" height="45px" viewBox="0 -960 960 960" width="45px"
                     fill="#F12B1C">
                    <path
                        d="m40-120 440-760 440 760H40Zm138-80h604L480-720 178-200Zm302-40q17 0 28.5-11.5T520-280q0-17-11.5-28.5T480-320q-17 0-28.5 11.5T440-280q0 17 11.5 28.5T480-240Zm-40-120h80v-200h-80v200Zm40-100Z"/>
                </svg>
            </div>

            <div>
                <h3 class="mb-1">@lang('Warning')</h3>
                <p class="mb-0">@lang('This will reset the content of the selected element!')</p>
            </div>
        </div>
    </div>

    <div class="card p-3 border mw-reset-content-content-box">
        <div class="card-header p-3">
            <label class="mw-ui-check">
                <input type="checkbox" id="also_reset_modules" name="also_reset_modules" value="1" checked>
                <span></span>
                <span>@lang('Also reset modules inside the selected edit field')</span>
            </label>
        </div>

        <div class="card-body p-3">
            <div id="select_edit_field_container">
                <div id="select_edit_field_wrap"></div>
            </div>
        </div>
    </div>

    <div id="save-toolbar">
        <button type="button" onclick="mwResetContentAction();" class="btn btn-danger">@lang('Reset content')</button>
    </div>


</div>



