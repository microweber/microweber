{{--
type: layout

    name: Content 82 - Mirror

    position: 82

    categories: Content
--}}

<style>
    @media (min-width: 1000px) {
        .content-82-mirror-white-box {
            position: absolute;
            top: 50%;
            transform: translate(300px, -50%);
            z-index: 9;
            background: #fff;
            max-width: 900px !important;
            border: 1px solid rgba(33, 33, 33, 0.3);
        }
    }
    .content-82-mirror-white-box {
        padding: 50px 70px;
    }
</style>



<x-layout-section
    :params="$params"
    :classes="$classes"
    :layout-classes="$layout_classes ?? ''"
    section-class="section section-content-80 pb-0"
    field-name="layout-content-skin-82-mirror"
    container-class="mw-layout-container safe-mode no-element edit"
>
    <x-row>
                <div class="col-lg-6 col-xl-7 position-relative order-lg-1 order-2">
                    <div class="content-82-mirror-white-box shadow-sm background-color-element element">
                        <h4 data-mwplaceholder="{{ _e('Enter title here') }}" class="mb-3">Your awesome title</h4>
                        <p data-mwplaceholder="{{ _e('Enter text here') }}">Update your audience on new developments and how you're overcoming challenges.</p>
                        <p data-mwplaceholder="{{ _e('Enter text here') }}">Great results start with really understanding what you need. Our team pairs years of hands-on experience with a sharp eye for detail and a real commitment to getting things right the first time. From the first conversation to the final handover we keep you informed, listen closely to your feedback, and make sure every step moves you closer to the outcome you want.</p>
                        <p></p>
                        <module type="btn" button_style="btn-primary" button_size="btn-md" text="Learn more"/>
                    </div>
                </div>

                <div class="col-lg-6 col-xl-5 background-image-holder mh-700 order-lg-2 order-1" style="background-image: url('{{ template_asset('img/layouts/gallery-1-5.jpg') }}');">
                </div>
            </x-row>
</x-layout-section>
