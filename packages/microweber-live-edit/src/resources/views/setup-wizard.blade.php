<!DOCTYPE html>
<html <?php print lang_attributes(); ?>>
<head>
    <title><?php _e('Setup Wizard'); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="robots" content="noindex">
    <?php get_favicon_tag(); ?>

    <?php print mw_admin_header_scripts() ?>

    <link type="text/css" rel="stylesheet" media="all"
          href="<?php print asset('vendor/microweber-packages/microweber-filament-theme/build/microweber-filament-theme.css'); ?>"/>
    <link type="text/css" rel="stylesheet" media="all"
          href="<?php print asset('vendor/microweber-packages/frontend-assets/build/install.css'); ?>"/>

</head>

<body class="bg-gray-50 sw-body">

<main class="sw-page w-full min-h-screen">
    <link href="//fonts.googleapis.com/css?family=Inter:200,300,400,500,600,700,800,900" rel="stylesheet"/>
    @php
        $swLogo = '';
        try {
            $swLogo = (string) app()->ui->admin_logo();
        } catch (\Throwable $e) {
            $swLogo = '';
        }
        $swTemplateCount = is_array($templates) ? count($templates) : 0;
        $swCategoryCount = is_array($categories) ? count($categories) : 0;
    @endphp
    <div class="templates-wrapper relative">
        <!-- Loading Overlay (id + .hidden toggle are used by installTemplate()) -->
        <div id="form-loading-overlay" class="hidden sw-overlay" role="status" aria-live="polite">
            <div class="sw-overlay-card">
                <div class="sw-spinner" aria-hidden="true"></div>
                <h2 class="sw-overlay-title">Setting up your website</h2>
                <p class="sw-overlay-status" id="installing_template_text">Installing template...</p>
                <div class="sw-progress" aria-hidden="true"><span></span></div>
                <p class="sw-overlay-note">This usually takes less than a minute. Please keep this tab open.</p>
            </div>
        </div>

        <!-- Hero -->
        <header class="sw-hero">
            @if(!empty($swLogo))
                <img class="sw-hero-logo" src="{{ $swLogo }}" alt="{{ app()->ui->brand_name() }}">
            @endif
            <span class="sw-eyebrow">
                <span class="sw-eyebrow-dot" aria-hidden="true"></span>
                Your website is ready to design
            </span>
            <h1 class="sw-title">Choose a template to get started</h1>
            <p class="sw-subtitle">
                Pick a starting point you like. Every template is fully editable, so you can
                change the text, images, colors and layout to fit your style and ideas.
            </p>
            @if($swTemplateCount > 0)
                <p class="sw-meta">
                    <strong>{{ $swTemplateCount }}</strong> templates
                    @if($swCategoryCount > 0)
                        <span aria-hidden="true">&middot;</span>
                        <strong>{{ $swCategoryCount }}</strong> categories
                    @endif
                </p>
            @endif
        </header>

        <!-- Category pills -->
        <nav class="sw-filters" aria-label="Template categories">
            <div class="sw-pills" id="sw-pills">
                <button type="button" onclick="filterTemplates('')"
                        class="category-filter active"
                        data-category="">
                    All categories
                </button>
                @foreach($categories as $category)
                    <button type="button" onclick="filterTemplates('{{ $category }}')"
                            class="category-filter"
                            data-category="{{ $category }}">
                        {{ $category }}
                    </button>
                @endforeach
            </div>
            <button type="button" class="sw-pills-toggle" id="sw-pills-toggle" aria-expanded="false"
                    aria-controls="sw-pills" style="display:none">
                <span class="sw-pills-toggle-label">Show all categories</span>
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24"
                     stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>
        </nav>

        <!-- Templates Grid -->
        <div class="templates-container">
            @foreach($templates as $template)
                @php
                    $displayName = $template['name'] ?? 'Untitled Template';

                    //remove numbers from the end
                    $displayName = preg_replace('/\s*\d+$/', '', $displayName);

                    $remove = ['cms', 'template', 'templates', 'default', 'website', 'default-template'];
                    $filteredCategories = [];
                    if (!empty($template['categories'])) {
                        foreach ($template['categories'] as $category) {
                            if (!in_array(strtolower($category), $remove) && !in_array($category, $filteredCategories)) {
                                $filteredCategories[] = $category;
                            }
                        }
                    }
                    $swVisibleCategories = array_slice($filteredCategories, 0, 3);
                    $swMoreCategories = count($filteredCategories) - count($swVisibleCategories);

                    // Stable per-template hue for the no-screenshot placeholder.
                    $swHue = abs(crc32((string) $template['dir_name'])) % 360;
                    $swInitial = strtoupper(substr(trim($displayName) !== '' ? trim($displayName) : 'T', 0, 1));
                @endphp
                <div class="template-item group"
                     data-categories="{{ json_encode($template['categories']) }}">
                    <div class="sw-card">
                        {{-- Fixed-height preview box so every card is uniform: a tall
                             screenshot (e.g. Big's full-page capture) is cropped to the
                             top and pans down on hover; a template with no screenshot
                             shows a tinted monogram placeholder. --}}
                        <div class="template-preview {{ empty($template['screenshot']) ? 'is-placeholder' : '' }}"
                             onclick="installTemplate('{{ $template['dir_name'] }}')"
                             title="Use {{ $displayName }}"
                             style="--sw-hue: {{ $swHue }};">
                            @if(!empty($template['screenshot']))
                                <img src="{{ $template['screenshot'] }}"
                                     alt="{{ $template['name'] ?? 'Template' }}"
                                     loading="lazy"
                                     decoding="async">
                            @else
                                <span class="sw-placeholder" aria-hidden="true">
                                    <span class="sw-placeholder-bar"><i></i><i></i><i></i></span>
                                    <span class="sw-placeholder-mark">{{ $swInitial }}</span>
                                    <span class="sw-placeholder-name">{{ $displayName }}</span>
                                </span>
                            @endif
                        </div>
                        <div class="template-info">
                            <h3 class="sw-card-title">{{ $displayName }}</h3>

                            @if(!empty($swVisibleCategories))
                                <div class="template-categories">
                                    @foreach($swVisibleCategories as $category)
                                        <span class="sw-chip">{{ $category }}</span>
                                    @endforeach
                                    @if($swMoreCategories > 0)
                                        <span class="sw-chip sw-chip-more">+{{ $swMoreCategories }}</span>
                                    @endif
                                </div>
                            @endif

                            <button
                                type="button"
                                class="use-template-btn"
                                data-mw-action="install-template"
                                data-mw-template="{{ $template['dir_name'] }}">
                                <span>Use this template</span>
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <script>
        function filterTemplates(category) {
            // Track category filter usage
            if (typeof posthog !== "undefined") {
                posthog.capture('template_category_filtered', {
                    category: category || 'all',
                    page: 'setup_wizard'
                });
            }

            if (typeof clarity !== "undefined") {
                clarity('set', 'template_category_filtered', category || 'all');
            }

            // Update active category in sidebar
            document.querySelectorAll('.category-filter').forEach(button => {
                if (button.dataset.category === category) {
                    button.classList.add('bg-gray-100', 'text-gray-900');
                    button.classList.add('active');
                } else {
                    button.classList.remove('bg-gray-100', 'text-gray-900');
                    button.classList.remove('active');
                }
            });

            // Filter templates with fade effect
            const items = document.querySelectorAll('.template-item');
            items.forEach(item => {
                const categories = JSON.parse(item.dataset.categories);
                const shouldShow = !category || categories.includes(category);

                if (shouldShow) {
                    item.classList.remove('opacity-0', 'scale-95');
                    item.classList.add('opacity-100', 'scale-100');
                    setTimeout(() => {
                        item.style.display = 'block';
                    }, 50);
                } else {
                    item.classList.remove('opacity-100', 'scale-100');
                    item.classList.add('opacity-0', 'scale-95');
                    setTimeout(() => {
                        item.style.display = 'none';
                    }, 300);
                }
            });
        }

        function installTemplate(template) {
            // Track template selection
            if (typeof posthog !== "undefined") {
                posthog.capture('template_selected', {
                    template: template,
                    page: 'setup_wizard'
                });
            }

            if (typeof clarity !== "undefined") {
                clarity('set', 'template_selected', template);
            }

            // Show loading overlay
            const loadingOverlay = document.getElementById('form-loading-overlay');
            const loadingText = document.getElementById('installing_template_text');
            loadingOverlay.classList.remove('hidden');

            // Rotating text messages
            const messages = [
                'Installing template...',
                'Please wait...',
                'Will be ready shortly...',
                'Setting up your website...',
                'Almost done...'
            ];

            let messageIndex = 0;
            loadingText.textContent = messages[messageIndex];

            // Start rotating messages
            const messageInterval = setInterval(() => {
                messageIndex = (messageIndex + 1) % messages.length;
                loadingText.textContent = messages[messageIndex];
            }, 5000); // Change message every 5 seconds

            // Disable all buttons
            const allButtons = document.querySelectorAll('.use-template-btn');
            allButtons.forEach(btn => {
                btn.disabled = true;
                btn.classList.add('opacity-50', 'cursor-not-allowed');
            });

            fetch("{{ route('admin.setup-wizard.install-template') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({template: template})
            })
                .then(response => response.json())
                .then(data => {
                    clearInterval(messageInterval); // Stop rotating messages
                    loadingOverlay.classList.add('hidden');

                    if (data.error) {
                        // Track template installation error
                        if (typeof posthog !== "undefined") {
                            posthog.capture('template_installation_error', {
                                template: template,
                                error: data.error,
                                page: 'setup_wizard'
                            });
                        }

                        // Re-enable buttons on error
                        allButtons.forEach(btn => {
                            btn.disabled = false;
                            btn.classList.remove('opacity-50', 'cursor-not-allowed');
                        });

                        mw.notification.error(data.error);
                    } else if (data.success) {
                        // Track successful template installation
                        if (typeof posthog !== "undefined") {
                            posthog.capture('template_installed', {
                                template: template,
                                page: 'setup_wizard'
                            });
                        }

                        if (typeof clarity !== "undefined") {
                            clarity('set', 'template_installed', template);
                        }

                        mw.notification.success(data.success);

                        const wrapperMakeHiddern = document.querySelector('.templates-wrapper');

                        if (wrapperMakeHiddern) {
                            wrapperMakeHiddern.classList.add('hidden');
                        }

                        @php
                            $promptParams='';
                            if(request()->has('prompt')) {
                                $promptParams = '&prompt=' . urlencode(request()->get('prompt'));
                            }

                        @endphp

                            window.location.href = "{{ admin_url('live-edit') }}?setup_wizard=true&url=" + encodeURIComponent('{{ site_url() }}') + "&template=" + encodeURIComponent(template) + "{!! $promptParams !!}";
                    }
                })
                .catch(error => {
                    clearInterval(messageInterval); // Stop rotating messages
                    loadingOverlay.classList.add('hidden');

                    // Track template installation error
                    if (typeof posthog !== "undefined") {
                        posthog.capture('template_installation_error', {
                            template: template,
                            error: error.toString(),
                            page: 'setup_wizard'
                        });
                    }

                    // Re-enable buttons on error
                    allButtons.forEach(btn => {
                        btn.disabled = false;
                        btn.classList.remove('opacity-50', 'cursor-not-allowed');
                    });

                    mw.notification.error('Error installing template');
                });
        }

        // Initialize first category as active
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelector('.category-filter').classList.add('bg-gray-100', 'text-gray-900');

            // Category pills: collapse to a few rows and offer a "show all"
            // toggle only when the list actually overflows.
            var swPills = document.getElementById('sw-pills');
            var swPillsToggle = document.getElementById('sw-pills-toggle');
            if (swPills && swPillsToggle) {
                var swSyncPillsToggle = function () {
                    var expanded = swPills.classList.contains('is-expanded');
                    var overflows = swPills.scrollHeight > swPills.clientHeight + 4;
                    swPillsToggle.style.display = (expanded || overflows) ? '' : 'none';
                    swPills.classList.toggle('has-overflow', !expanded && overflows);
                };
                swPillsToggle.addEventListener('click', function () {
                    var expanded = swPills.classList.toggle('is-expanded');
                    swPillsToggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                    swPillsToggle.classList.toggle('is-expanded', expanded);
                    swPillsToggle.querySelector('.sw-pills-toggle-label').textContent =
                        expanded ? 'Show fewer categories' : 'Show all categories';
                    swSyncPillsToggle();
                });
                window.addEventListener('resize', swSyncPillsToggle);
                swSyncPillsToggle();
            }

            // Wire the primary "Use this template" CTA. It was refactored to a
            // data-mw-action + delegated listener that was supposed to live in a
            // setup-wizard.js — but that file is not loaded here, so the button was
            // dead (only the preview image's inline onclick ran the installer).
            // Delegate from the document so a click on the button (or any element
            // inside it) triggers the same install flow.
            document.addEventListener('click', function (event) {
                if (!event.target || typeof event.target.closest !== 'function') {
                    return;
                }
                var installBtn = event.target.closest('[data-mw-action="install-template"]');
                if (installBtn) {
                    event.preventDefault();
                    installTemplate(installBtn.getAttribute('data-mw-template'));
                }
            });
        });

        @if(isset($_GET['template']) && !empty($_GET['template']))

        var existingTemplates = [];
        @if(isset($templates) && is_array($templates))
        @foreach($templates as $template)
        existingTemplates.push('{{ $template['dir_name'] }}');
        @endforeach
        @endif

        // install if in existingTemplates
        document.addEventListener('DOMContentLoaded', function () {
            const templateToInstall = '{{ $_GET['template'] }}';
            if (existingTemplates.includes(templateToInstall)) {
                installTemplate(templateToInstall);
            }

        });
        @endif

        //NotaryServices2

    </script>

    <style>
        /* Setup wizard - page-scoped styles. Everything is written here (not as
           utility classes) because the pre-built install.css bundle only ships
           the utilities that existed at build time. */
        .sw-body {
            margin: 0;
            background: #f5f7fb;
        }

        .sw-page {
            --sw-primary: #0d6efd;
            --sw-primary-dark: #0b5ed7;
            --sw-primary-soft: #e7f0ff;
            --sw-ink: #182433;
            --sw-muted: #5b6676;
            --sw-line: #e3e8ef;
            --sw-surface: #ffffff;
            display: block;
            min-height: 100vh;
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            color: var(--sw-ink);
            background:
                radial-gradient(900px 420px at 50% -120px, rgba(13, 110, 253, 0.13), rgba(13, 110, 253, 0) 70%),
                #f5f7fb;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        .sw-page *,
        .sw-page *::before,
        .sw-page *::after {
            box-sizing: border-box;
        }

        .sw-page .templates-wrapper {
            max-width: 1400px;
            margin: 0 auto;
            padding: 56px 32px 96px;
        }

        .hidden {
            display: none !important;
        }

        /* ---------- Hero ---------- */
        .sw-hero {
            max-width: 720px;
            margin: 0 auto 36px;
            text-align: center;
        }

        .sw-hero-logo {
            display: block;
            height: 34px;
            width: auto;
            max-width: 200px;
            margin: 0 auto 28px;
            object-fit: contain;
        }

        .sw-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            background: var(--sw-primary-soft);
            color: var(--sw-primary-dark);
            font-size: 13px;
            font-weight: 600;
            line-height: 1.4;
            letter-spacing: .01em;
        }

        .sw-eyebrow-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #2fb344;
            box-shadow: 0 0 0 3px rgba(47, 179, 68, 0.2);
        }

        .sw-page .sw-title {
            margin: 20px 0 14px;
            font-size: 44px;
            line-height: 1.12;
            font-weight: 800;
            letter-spacing: -0.025em;
            color: var(--sw-ink);
        }

        .sw-page .sw-subtitle {
            margin: 0 auto;
            max-width: 600px;
            font-size: 18px;
            line-height: 1.6;
            color: var(--sw-muted);
        }

        .sw-page .sw-meta {
            margin: 18px 0 0;
            display: inline-flex;
            gap: 8px;
            align-items: center;
            font-size: 14px;
            color: var(--sw-muted);
        }

        .sw-page .sw-meta strong {
            color: var(--sw-ink);
            font-weight: 700;
        }

        /* ---------- Category pills ---------- */
        .sw-filters {
            max-width: 1120px;
            margin: 0 auto 40px;
            text-align: center;
        }

        .sw-pills {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
            max-height: 88px; /* two rows of 40px pills + gap */
            overflow: hidden;
            position: relative;
        }

        .sw-pills.is-expanded {
            max-height: none;
        }

        .sw-page .category-filter {
            appearance: none;
            -webkit-appearance: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            margin: 0;
            padding: 0 16px;
            border: 1px solid var(--sw-line);
            border-radius: 999px !important; /* admin theme forces a button radius */
            background: var(--sw-surface);
            color: #3b4656;
            font-family: inherit;
            font-size: 14px;
            font-weight: 500;
            line-height: 1;
            letter-spacing: 0;
            text-transform: none;
            white-space: nowrap;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(24, 36, 51, 0.04);
            transform: none;
            transition: background-color .15s ease, border-color .15s ease, color .15s ease, box-shadow .15s ease;
        }

        .sw-page .category-filter:hover {
            border-color: #b9d3fe;
            background: #f3f8ff;
            color: var(--sw-primary-dark);
            transform: none;
        }

        .sw-page .category-filter:focus-visible,
        .sw-page .sw-pills-toggle:focus-visible,
        .sw-page .use-template-btn:focus-visible {
            outline: 3px solid rgba(13, 110, 253, 0.35);
            outline-offset: 2px;
        }

        .sw-page .category-filter.active,
        .sw-page .category-filter.active:hover {
            background: var(--sw-primary);
            border-color: var(--sw-primary);
            color: #ffffff;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(13, 110, 253, 0.28);
        }

        .sw-page .sw-pills-toggle {
            appearance: none;
            -webkit-appearance: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 44px;
            margin: 10px 0 0;
            padding: 0 14px;
            border: 0;
            border-radius: 999px !important;
            background: transparent;
            color: var(--sw-primary);
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .sw-page .sw-pills-toggle:hover {
            background: var(--sw-primary-soft);
        }

        .sw-page .sw-pills-toggle.is-expanded svg {
            transform: rotate(180deg);
        }

        /* ---------- Grid ---------- */
        .sw-page .templates-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 28px;
        }

        /* .template-item keeps display:block - filterTemplates() sets it inline. */
        .sw-page .template-item {
            display: block;
            min-width: 0;
            margin: 0;
            opacity: 1;
            transform: scale(1);
            transition: opacity .25s ease, transform .25s ease;
        }

        .sw-page .template-item.opacity-0 {
            opacity: 0;
        }

        .sw-page .template-item.scale-95 {
            transform: scale(.95);
        }

        .sw-card {
            display: flex;
            flex-direction: column;
            height: 100%;
            background: var(--sw-surface);
            border: 1px solid var(--sw-line);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 1px 2px rgba(24, 36, 51, 0.04), 0 2px 8px rgba(24, 36, 51, 0.04);
            transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
        }

        .template-item:hover .sw-card,
        .template-item:focus-within .sw-card {
            transform: translateY(-4px);
            border-color: #b9d3fe;
            box-shadow: 0 2px 4px rgba(24, 36, 51, 0.04), 0 18px 40px rgba(24, 36, 51, 0.12);
        }

        .sw-page .template-preview {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 220px;
            flex: 0 0 auto;
            overflow: hidden;
            cursor: pointer;
            background: #eef2f7;
            border-bottom: 1px solid var(--sw-line);
        }

        .sw-page .template-preview img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: top center;
            transition: object-position 3s ease-in-out;
        }

        /* Tall full-page screenshots pan down on hover for a quick look. */
        .template-item:hover .template-preview img {
            object-position: bottom center;
        }

        /* No-screenshot placeholder: a tinted "mini browser" tile. */
        .sw-page .template-preview.is-placeholder {
            background: linear-gradient(135deg,
                hsl(var(--sw-hue, 215) 80% 96%) 0%,
                hsl(calc(var(--sw-hue, 215) + 30) 75% 90%) 100%);
        }

        .sw-placeholder {
            position: absolute;
            inset: 22px 28px 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding-top: 22px;
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid rgba(255, 255, 255, 0.9);
            border-bottom: 0;
            border-radius: 12px 12px 0 0;
            box-shadow: 0 10px 30px hsl(var(--sw-hue, 215) 45% 40% / 0.14);
        }

        .sw-placeholder-bar {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 22px;
            display: flex;
            align-items: center;
            gap: 5px;
            padding: 0 10px;
            border-bottom: 1px solid hsl(var(--sw-hue, 215) 40% 90%);
        }

        .sw-placeholder-bar i {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: hsl(var(--sw-hue, 215) 45% 80%);
        }

        .sw-placeholder-mark {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 52px;
            height: 52px;
            border-radius: 14px;
            background: hsl(var(--sw-hue, 215) 65% 48%);
            color: #ffffff;
            font-size: 24px;
            font-weight: 700;
            line-height: 1;
            box-shadow: 0 6px 14px hsl(var(--sw-hue, 215) 65% 48% / 0.3);
        }

        .sw-placeholder-name {
            max-width: 90%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: hsl(var(--sw-hue, 215) 30% 30%);
            font-size: 14px;
            font-weight: 600;
            letter-spacing: .01em;
        }

        .sw-page .template-info {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            gap: 12px;
            padding: 20px;
            border-top: 0;
        }

        .sw-page .sw-card-title {
            margin: 0;
            font-size: 18px;
            line-height: 1.3;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: var(--sw-ink);
            overflow-wrap: anywhere;
        }

        .sw-page .template-categories {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin: 0;
        }

        .sw-chip {
            display: inline-flex;
            align-items: center;
            max-width: 100%;
            padding: 4px 10px;
            border-radius: 999px;
            background: #f1f4f8;
            color: #4a5567;
            font-size: 12px;
            font-weight: 500;
            line-height: 1.4;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sw-chip-more {
            background: transparent;
            border: 1px solid var(--sw-line);
            color: var(--sw-muted);
        }

        .sw-page .use-template-btn {
            appearance: none;
            -webkit-appearance: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: 46px;
            margin: auto 0 0; /* pin to the card bottom so rows line up */
            padding: 0 16px;
            border: 1px solid transparent;
            border-radius: 10px !important;
            background: var(--sw-primary-soft);
            color: var(--sw-primary-dark);
            font-family: inherit;
            font-size: 15px;
            font-weight: 600;
            line-height: 1;
            cursor: pointer;
            transition: background-color .18s ease, color .18s ease, box-shadow .18s ease;
        }

        .sw-page .use-template-btn svg {
            flex: 0 0 auto;
            transition: transform .18s ease;
        }

        .template-item:hover .use-template-btn:not(:disabled),
        .sw-page .use-template-btn:hover:not(:disabled),
        .sw-page .use-template-btn:focus-visible:not(:disabled) {
            background: var(--sw-primary);
            color: #ffffff;
            box-shadow: 0 6px 16px rgba(13, 110, 253, 0.3);
        }

        .sw-page .use-template-btn:hover:not(:disabled) {
            background: var(--sw-primary-dark);
        }

        .template-item:hover .use-template-btn:not(:disabled) svg {
            transform: translateX(3px);
        }

        .sw-page .use-template-btn:disabled,
        .sw-page .use-template-btn.cursor-not-allowed {
            cursor: not-allowed;
            opacity: .5;
            box-shadow: none;
        }

        /* Touch devices have no hover: show the solid primary CTA up front. */
        @media (hover: none) {
            .sw-page .use-template-btn {
                background: var(--sw-primary);
                color: #ffffff;
            }
        }

        /* ---------- Installing overlay ---------- */
        .sw-overlay {
            position: fixed;
            inset: 0;
            z-index: 1000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(240, 245, 252, 0.82);
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
        }

        .sw-overlay-card {
            width: 100%;
            max-width: 420px;
            padding: 40px 32px 32px;
            border: 1px solid var(--sw-line);
            border-radius: 20px;
            background: #ffffff;
            text-align: center;
            box-shadow: 0 30px 80px rgba(24, 36, 51, 0.18), 0 4px 12px rgba(24, 36, 51, 0.06);
            animation: sw-pop .25s ease-out;
        }

        .sw-spinner {
            width: 56px;
            height: 56px;
            margin: 0 auto 24px;
            border-radius: 50%;
            border: 5px solid var(--sw-primary-soft);
            border-top-color: var(--sw-primary);
            animation: spin .9s linear infinite;
        }

        .sw-page .sw-overlay-title {
            margin: 0 0 8px;
            font-size: 22px;
            line-height: 1.3;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: var(--sw-ink);
        }

        .sw-page .sw-overlay-status {
            margin: 0;
            min-height: 24px;
            font-size: 16px;
            line-height: 1.5;
            font-weight: 500;
            color: var(--sw-primary-dark);
        }

        .sw-progress {
            position: relative;
            height: 6px;
            margin: 24px 0 18px;
            border-radius: 999px;
            background: var(--sw-primary-soft);
            overflow: hidden;
        }

        .sw-progress span {
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            width: 40%;
            border-radius: 999px;
            background: var(--sw-primary);
            animation: sw-progress 1.6s ease-in-out infinite;
        }

        .sw-page .sw-overlay-note {
            margin: 0;
            font-size: 14px;
            line-height: 1.5;
            color: var(--sw-muted);
        }

        .animate-spin {
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from {
                transform: rotate(0deg);
            }
            to {
                transform: rotate(360deg);
            }
        }

        @keyframes sw-progress {
            0% {
                transform: translateX(-100%);
            }
            100% {
                transform: translateX(250%);
            }
        }

        @keyframes sw-pop {
            from {
                transform: translateY(8px) scale(.98);
            }
            to {
                transform: none;
            }
        }

        /* ---------- Responsive ---------- */
        @media (max-width: 1024px) {
            .sw-page .templates-wrapper {
                padding: 44px 24px 72px;
            }

            .sw-page .sw-title {
                font-size: 36px;
            }
        }

        @media (max-width: 640px) {
            .sw-page .templates-wrapper {
                padding: 32px 16px 56px;
            }

            .sw-hero {
                margin-bottom: 28px;
            }

            .sw-hero-logo {
                height: 28px;
                margin-bottom: 20px;
            }

            .sw-page .sw-title {
                margin-top: 16px;
                font-size: 30px;
                letter-spacing: -0.02em;
            }

            .sw-page .sw-subtitle {
                font-size: 16px;
            }

            .sw-filters {
                margin-bottom: 28px;
            }

            /* 44px tap targets; three rows visible before "show all". */
            .sw-page .category-filter {
                min-height: 44px;
            }

            .sw-pills {
                max-height: 148px;
            }

            .sw-page .templates-container {
                grid-template-columns: minmax(0, 1fr);
                gap: 20px;
            }

            .sw-page .use-template-btn {
                min-height: 48px;
            }

            .sw-overlay-card {
                padding: 32px 22px 26px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .sw-page .template-preview img,
            .sw-card,
            .sw-page .template-item {
                transition: none;
            }

            .template-item:hover .sw-card {
                transform: none;
            }

            .sw-progress span {
                animation-duration: 3s;
            }
        }
    </style>
</main>

<?php print mw_admin_footer_scripts() ?>

</body>
</html>
