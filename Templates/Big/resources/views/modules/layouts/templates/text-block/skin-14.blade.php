{{--
type: layout
name: Text block 14
position: 14
categories: Text block
--}}

<x-layout-section
    :has-background="false"
    :params="$params"
    :classes="$classes"
    :layout-classes="$layout_classes ?? ''"
    section-class="section py-0 mw-layout-dark-background"
    default-padding-top="pt-5"
    default-padding-bottom="pb-5"
    container-class="mw-layout-container no-element"
>
    <module type="background" data-background-color="#00000060" data-background-image="{{ template_asset('img/layouts/text-blocks-1.jpg') }}" id="background-layout--{{ $params['id'] }}" />
    <div class="mh-100vh d-flex align-items-center">
            <div class="mw-layout-container no-element container safe-mode {{ $layout_classes ?? '' }} edit" field="layout-text-block-skin-14-{{ $params['id'] }}" rel="module">
                <x-row class="text-center">
                    <div class="col-12 regular-mode col-lg-10 mx-auto">
                        <p data-mwplaceholder="<?php _e('Enter text here'); ?>">Quality work, delivered with care.</p>
                        <br>
                        <p data-mwplaceholder="<?php _e('Enter text here'); ?>">Great results start with really understanding what you need. Our team pairs years of hands-on experience with a sharp eye for detail and a real commitment to getting things right the first time. From the first conversation to the final handover we keep you informed, listen closely to your feedback, and make sure every step moves you closer to the outcome you want.</p>
                    </div>
                </x-row>
            </div>
        </div>
</x-layout-section>
