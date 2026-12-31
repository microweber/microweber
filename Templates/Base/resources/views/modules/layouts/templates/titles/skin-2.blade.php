{{--
type: layout

name: Titles 2

position: 2

categories: Titles
--}}

<style>
    /* section.section paints this band white at (0,1,1). Saved element
       colors and inline spans can still be white, and an id rule beats a
       class, so the heading color has to win here. */
    section.section[field^="layout-titles-skin-2"] :is(h1, h2, h3, h4, h5, h6, p, span, font) {
        color: var(--mw-heading-color, #000000) !important;
    }
</style>

<x-layout-section
    :params="$params"
    :classes="$classes"
    :layout-classes="$layout_classes ?? ''"
    section-class="section"
    field-name="layout-titles-skin-2"
    container-class="mw-layout-container no-element container safe-mode edit safe-mode"
>
    <x-row class="text-center mb-5">
                <div class="col-lg-12 mx-auto regular-mode">
                    <h2 data-mwplaceholder="{{ __('Enter title here') }}" class="mb-3">Jump to the Top</h2>
                    <p data-mwplaceholder="{{ __('Enter text here') }}">We focus on what makes a real difference: clear communication, dependable quality, and a team that genuinely cares about getting it right for you.</p>
                </div>
            </x-row>
</x-layout-section>
