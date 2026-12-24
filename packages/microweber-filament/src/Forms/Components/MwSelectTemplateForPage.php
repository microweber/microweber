<?php

namespace MicroweberPackages\Filament\Forms\Components;

use Closure;
use Filament\Schemas\Components\Group;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as SchemaView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Component;
use MicroweberPackages\Filament\Forms\Fields\MwSlugInput;
use Filament\Forms;

use Filament\Forms\Form;

class MwSelectTemplateForPage
{
    /**
     * Master layout source. Every template's Layout picker is merged with THIS
     * template's page layouts so a layout-poor marketing template (Pricing,
     * Office, …) that ships only "Clean page" still offers the full library.
     *
     * Single named source of truth — change it here (or override globally via
     * the `microweber.install_default_template` config, which wins when set) to
     * swap the master template later. Kept in step with
     * MicroweberTemplate::getFallbackTemplateFolderName() so the render-time
     * resolver falls back to the same template that the picker merged from.
     */
    const MASTER_LAYOUT_TEMPLATE = 'Bootstrap';

    protected static function masterLayoutTemplate(): string
    {
        $configured = config('microweber.install_default_template');

        return (is_string($configured) && $configured !== '') ? $configured : self::MASTER_LAYOUT_TEMPLATE;
    }

    /**
     * Build the merged [layout_file => name] option map for the Layout select:
     * the active template's own layouts first, then the master (Bootstrap)
     * template's layouts the active template does NOT already provide (deduped
     * by the layout_file key — own template wins on collision, e.g. both ship
     * clean.blade.php). Each master-sourced entry is labelled " (Bootstrap)" so
     * operators can tell them apart. "Clean page" stays first because the own
     * template's layouts are listed first.
     *
     * Master layouts are merged ONLY for PAGE layout pickers (the Template
     * select is shown, or content_type is 'page'); single post/product skin
     * lists ($showTemplateSelect === false, content_type post|product) are left
     * untouched so page layouts never pollute them.
     */
    protected static function mergedLayoutOptions(string $activeSiteTemplate, ?string $contentType, bool $showTemplateSelect): array
    {
        $ownOptions = [
            'site_template' => $activeSiteTemplate,
            'no_cache' => true,
            'no_folder_sort' => true,
        ];
        if ($contentType) {
            $ownOptions['content_type'] = $contentType;
        }

        $ownLayouts = app()->layouts_manager->get_all($ownOptions);
        $ownLayouts = is_array($ownLayouts) ? $ownLayouts : [];

        $options = [];
        foreach ($ownLayouts as $layout) {
            if (isset($layout['layout_file'])) {
                $options[$layout['layout_file']] = $layout['name'] ?? $layout['layout_file'];
            }
        }

        $isSingleItem = in_array((string) $contentType, ['post', 'product'], true);
        $allowMasterMerge = ($showTemplateSelect || (string) $contentType === 'page') && !$isSingleItem;

        $master = static::masterLayoutTemplate();
        if ($allowMasterMerge && strcasecmp($activeSiteTemplate, $master) !== 0) {
            $masterOptions = [
                'site_template' => $master,
                'no_cache' => true,
                'no_folder_sort' => true,
            ];
            if ($contentType) {
                $masterOptions['content_type'] = $contentType;
            }

            $masterLayouts = app()->layouts_manager->get_all($masterOptions);
            $masterLayouts = is_array($masterLayouts) ? $masterLayouts : [];

            foreach ($masterLayouts as $layout) {
                if (!isset($layout['layout_file'])) {
                    continue;
                }
                $key = $layout['layout_file'];
                // Own template already provides this layout_file — own wins.
                if (array_key_exists($key, $options)) {
                    continue;
                }
                $name = $layout['name'] ?? $key;
                $options[$key] = $name . ' (' . $master . ')';
            }
        }

        return $options;
    }

    public static function make(

        // Models fields
        string $activeSiteTemplateInputName = null,
        string $layoutFileInputName = null,

                // PREVIEW iframe block is omitted and the reactive selects stop
        // dispatching `dynamicPreviewLayoutChange`. The preview machinery
        // (mw.templatePreview.rend() → /api/module/layout-preview) is the
        // engine of a client-side render cascade that tears the host modal
        // out of the DOM when this field lives inside a Filament mounted-
        // action modal (the live-edit "Create page" compact form). The
        // full template-customizer + admin create/edit pages keep the
        // preview (default true); only the compact live-edit modal opts out.
        bool $withPreview = true,

                // selects are NOT `->reactive()`. Inside a Filament mounted-action
        // modal a reactive commit re-renders the `action-modals.0` partial;
        // morphing it re-initialises the modal's Alpine `x-data` so `isOpen`
        // resets to false and the modal vanishes (Filament opens modals via a
        // one-shot `open-modal` event that is never re-fired after the morph).
        // Non-reactive selects submit their value on Save with no round-trip,
        // so the modal can't be torn down. is_shop / subtype are derived from
        // the chosen layout at save time by the caller instead of via the
        // (now non-firing) afterStateUpdated hook. Full pages keep reactive.
        bool $reactive = true,

        // Pages choose BOTH a template and a layout. Single post/product skins,
        // on the other hand, are picked within the content's existing template,
        // so their edit form passes false here to drop the Template <select>
        // (and leave active_site_template untouched) and expose only the Layout
        // list of that content type's skins.
        bool $showTemplateSelect = true,

    ): Group
    {
        $activeSiteTemplateInputName = $activeSiteTemplateInputName ?? 'active_site_template';
        $layoutFileInputName = $layoutFileInputName ?? 'layout_file';

        $templates = site_templates();
        $active_site_template_default = template_name();
        // Ensure the default template matches an actual installed template dir_name.
        // template_name() can return "default" which is not a valid dir_name.
        if ($templates) {
            $templateDirNames = array_column($templates, 'dir_name');
            if (!in_array($active_site_template_default, $templateDirNames) && !empty($templateDirNames)) {
                $active_site_template_default = $templateDirNames[0];
            }
        }

        $selectTemplateInput = Forms\Components\Select::make($activeSiteTemplateInputName)
            ->label('Template')
                        // in; the compact live-edit modal disables it to avoid the
            // partial-morph that closes the modal (see make() docblock).
            ->live(condition: $reactive)
             ->afterStateHydrated(
                function (Get $get, Set $set) use ($activeSiteTemplateInputName, $layoutFileInputName, $active_site_template_default) {
                    $activeSiteTemplate = $get($activeSiteTemplateInputName);

                    if (!$activeSiteTemplate || $activeSiteTemplate === 'default') {
                        $activeSiteTemplate = $active_site_template_default;
                        if ($activeSiteTemplate) {
                            $set($activeSiteTemplateInputName, $activeSiteTemplate);
                        }

                    }

                    $layoutFile = $get($layoutFileInputName);
                    if (!$layoutFile) {
                        $layoutFile = 'clean.blade.php';
                        $set($layoutFileInputName, $layoutFile);
                    }

                }
            )
            ->default(function (Get $get) use ($activeSiteTemplateInputName, $active_site_template_default) {

                $activeSiteTemplate = $get($activeSiteTemplateInputName);

                if (!$activeSiteTemplate || $activeSiteTemplate === 'default') {
                    $activeSiteTemplate = $active_site_template_default;
                }

                if ($activeSiteTemplate) {
                    return $activeSiteTemplate;
                }

            })
            ->options(function (Get $get, Set $set) use ($templates) {
                return collect($templates)->mapWithKeys(function ($template) {
                    return [$template['dir_name'] => $template['name']];
                });
            })
            ->afterStateUpdated(function (Get $get, Set $set, ?string $old, ?string $state, Component $livewire) use ($layoutFileInputName, $activeSiteTemplateInputName, $withPreview) {

                // Only trigger preview update when template changes
                $activeSiteTemplate = $state;
                $layoutFile = $get($layoutFileInputName);

                if ($withPreview && $activeSiteTemplate && $layoutFile) {
                    $layoutOptions = array();
                    $layoutOptions['layout_file'] = $layoutFile;
                    $layoutOptions['no_cache'] = true;
                    $layoutOptions['no_folder_sort'] = true;
                    $layoutOptions['active_site_template'] = $activeSiteTemplate;

                    $layout = app()->layouts_manager->get_layout_details($layoutOptions);
                    $url = '';

                    if (isset($layout['layout_file_preview_url'])) {
                        $url = $layout['layout_file_preview_url'];
                    }

                    $livewire->dispatch('dynamicPreviewLayoutChange', data: $livewire->data ?? [], iframePreviewUrl: $url);
                }
            })
            ->columnSpanFull();

        $selectLayoutInputInput = Forms\Components\Select::make($layoutFileInputName)
            ->label('Layout')
            ->default(function (Get $get) use ($activeSiteTemplateInputName, $active_site_template_default, $showTemplateSelect) {

                $activeSiteTemplate = $get($activeSiteTemplateInputName);

                if (!$activeSiteTemplate || $activeSiteTemplate === 'default') {
                    $activeSiteTemplate = $active_site_template_default;
                }

                if (!$activeSiteTemplate) {
                    return [];
                }

                // Default to the first available layout from the SAME merged
                // (own + master) list the options() closure builds, so the
                // default resolves to a real option. The own template's layouts
                // are listed first, so this stays the own "Clean page".
                $options = self::mergedLayoutOptions($activeSiteTemplate, $get('content_type'), $showTemplateSelect);
                if (!empty($options)) {
                    return array_key_first($options);
                }

            })
                        ->live(condition: $reactive)
             ->options(function (Get $get, Set $set) use ($activeSiteTemplateInputName, $active_site_template_default, $showTemplateSelect) {
                $activeSiteTemplate = $get($activeSiteTemplateInputName);

                if (!$activeSiteTemplate || $activeSiteTemplate === 'default') {
                    $activeSiteTemplate = $active_site_template_default;
                }

                if (!$activeSiteTemplate) {
                    return [];
                }

                // The active template's own layouts PLUS the master (Bootstrap)
                // template's layouts merged in — so layout-poor templates still
                // get the full library. content_type scoping and the page vs
                // post/product gating live in mergedLayoutOptions(): a page sees
                // page layouts (single skins filtered out) merged with master,
                // a post/product sees only its own single-item skins (no merge).
                return self::mergedLayoutOptions($activeSiteTemplate, $get('content_type'), $showTemplateSelect);

            })
            ->afterStateUpdated(function (Get $get, Set $set, ?string $old, ?string $state, Component $livewire) use ($layoutFileInputName, $activeSiteTemplateInputName, $active_site_template_default, $withPreview) {

                $data = $livewire->data ?? [];

                $activeSiteTemplate = $get($activeSiteTemplateInputName);
                if (!$activeSiteTemplate || $activeSiteTemplate === 'default') {
                    $activeSiteTemplate = isset($data['active_site_template']) && $data['active_site_template'] !== 'default'
                        ? $data['active_site_template']
                        : $active_site_template_default;
                }

                // $layout_options['active_site_template'] = $active_site_template;

                //$layout_file_from_data = isset($data['layout_file']) ? $data['layout_file'] : 'clean.php';
                // $layout_file = isset($state) ? $state : $layout_file_from_data;
                $layoutFile = $get($layoutFileInputName);

                $layoutOptions = array();
                $layoutOptions['layout_file'] = $layoutFile;
                $layoutOptions['no_cache'] = true;
                $layoutOptions['no_folder_sort'] = true;
                $layoutOptions['active_site_template'] = $activeSiteTemplate;

                $layout = app()->layouts_manager->get_layout_details($layoutOptions);
                $url = '';

                if (isset($layout['layout_file_preview_url'])) {
                    $url = $layout['layout_file_preview_url'];
                }

                if (isset($layout['content_type']) and $layout['content_type']) {
                    if (array_key_exists('subtype', $data)) {
                        $set('subtype', $layout['content_type']);
                    }
                }
                if (isset($layout['is_shop']) and $layout['is_shop'] == 1) {
                    if (array_key_exists('is_shop', $data)) {
                        $set('is_shop', 1);
                    }
                } else if (array_key_exists('is_shop', $data)) {
                    $set('is_shop', 0);
                }

                                // when the host has opted out of the preview iframe. The
                // dispatch drives mw.templatePreview.rend() which, inside a
                // Filament mounted-action modal, kicks off a render cascade
                // that closes the modal. Selecting a layout still updates
                // subtype/is_shop above; only the visual preview is dropped.
                if ($withPreview) {
                    $livewire->dispatch('dynamicPreviewLayoutChange', data: $data, iframePreviewUrl: $url);
                }

            })
            ->key('dynamicSelectLayout')
            ->columnSpanFull();

        $templatePreviewBlock = SchemaView::make('mw-filament::components.mw-render-template-preview-iframe')
            ->viewData([
                'url' => '',
                'layoutFileInputName' => $layoutFileInputName,
                'activeSiteTemplateInputName' => $activeSiteTemplateInputName
            ])

            ->key('dynamicPreviewLayout')
            ->columnSpanFull();

                // the compact live-edit "Create page" modal can drop it (its render
        // cascade closes the modal). Template + Layout selects stay intact.
        $schema = $showTemplateSelect
            ? [$selectTemplateInput, $selectLayoutInputInput]
            : [$selectLayoutInputInput];
        if ($withPreview) {
            $schema[] = $templatePreviewBlock;
        }

        return Group::make()->schema($schema);

    }

}
