{{--
type: layout
name: Text block 13
position: 13
categories: Text block
--}}

<x-layout-section
    :params="$params"
    :classes="$classes"
    :layout-classes="$layout_classes ?? ''"
    section-class="section mw-layout-dark-background py-0"
    default-padding-top="pt-5"
    default-padding-bottom="pb-5"
    container-class="mh-100vh d-flex align-items-center"
>
    <div class="mw-layout-container no-element container safe-mode {{ $layout_classes ?? '' }} edit" field="layout-text-block-skin-13-{{ $params['id'] }}" rel="module">
                <x-row class="text-center">
                    <div class="col-12 regular-mode col-lg-10 mx-auto">
                        <p data-mwplaceholder="<?php _e('Enter text here'); ?>">Quality work, delivered with care.</p>
                        <br>
                        <p data-mwplaceholder="<?php _e('Enter text here'); ?>">Great results start with really understanding what you need. Our team pairs years of hands-on experience with a sharp eye for detail and a real commitment to getting things right the first time. From the first conversation to the final handover we keep you informed, listen closely to your feedback, and make sure every step moves you closer to the outcome you want.</p>
                    </div>
                </x-row>
            </div>
</x-layout-section>
