{{--
type: layout

name: Titles 3

position: 3

categories: Titles
--}}

<x-layout-section
    :params="$params"
    :classes="$classes"
    :layout-classes="$layout_classes ?? ''"
    section-class="section"
    field-name="layout-titles-skin-3"
    container-class="mw-layout-container no-element container safe-mode edit"
>
    <x-row class="text-center mb-5">
                <div class="col-lg-8 mx-auto regular-mode">
                    <h3 data-mwplaceholder="{{ __('Enter title here') }}">The future is here and belongs to you. Every dreamer is important for the universe</h3>
                    <p data-mwplaceholder="{{ __('Enter text here') }}">We focus on what makes a real difference: clear communication, dependable quality, and a team that genuinely cares about getting it right for you.</p>
                </div>
            </x-row>
</x-layout-section>
