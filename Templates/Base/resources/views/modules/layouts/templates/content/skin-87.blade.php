{{--
type: layout

    name: Content 87

    position: 87

    categories: Content
--}}

<style>
    .content-87-wrapper {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        justify-content: stretch;
        padding-inline: 0 !important;
    }

    .content-87-wrapper img {
        height: 100% !important;
        object-fit: cover;
    }

    .content-87-text-wrapper {
        position: absolute;
        background-color: rgb(var(--mw-primary-color) / .7);
        display: flex;
        justify-content: center;
        align-items: center;
        left: 0;
        right: 0;
        bottom: 0;
        height: 100px;
    }

    .content-87-wrapper p {
        padding: 20px;
    }

    @media (min-width: 768px) {
        .content-87-text-wrapper-bottom {
            top: 0;
            bottom: unset;
        }
    }

    .content-87-content-wrapper, .content-87-p-wrapper {
        position: relative;
        min-height: 350px !important;
    }
</style>



<x-layout-section
    :params="$params"
    :classes="$classes"
    :layout-classes="$layout_classes ?? ''"
    section-class="section section-content-87"
    field-name="layout-content-skin-87"
    container-class="mw-layout-container safe-mode no-element edit"
>
    <x-row class="cloneable element">
                <div class="col-lg-3 col-md-6 col-12 content-87-wrapper">
                    <div class="content-87-content-wrapper safe-mode">
                        <img loading="lazy" src="{{ template_asset('img/layouts/gallery-1-9.jpg') }}" alt="" />
                        <div class="content-87-text-wrapper background-color-element element">
                            <div class="mw-layout-dark-background p-2">
                                <h4 class="mb-0 font-weight-bold">Web Design</h4>
                            </div>
                        </div>
                    </div>
                    <p class="mb-0 p-xl-4 p-3">
                        We keep things simple and do them well. That means clear communication at every stage, dependable quality you can count on, and a friendly team that treats your project as if it were our own. Whatever you are planning, we will help you shape it, refine it and see it through with confidence.
                        <br><br>
                        We keep things simple and do them well. That means clear communication at every stage, dependable quality you can count on, and a friendly team that treats your project as if it were our own. Whatever you are planning, we will help you shape it, refine it and see it through with confidence.
                    </p>
                </div>

                <div class="col-lg-3 col-md-6 col-12 content-87-wrapper">
                    <div class="content-87-content-wrapper safe-mode order-sm-2 order-1">
                        <img loading="lazy" src="{{ template_asset('img/layouts/gallery-1-8.jpg') }}" alt="" />
                        <div class="content-87-text-wrapper content-87-text-wrapper-bottom background-color-element element" style="background-color: rgb(var(--mw-primary-color) / .7);">
                            <div class="mw-layout-dark-background p-2">
                                <h4 class="mb-0 font-weight-bold">Marketing</h4>
                            </div>
                        </div>
                    </div>
                    <div class="content-87-p-wrapper order-sm-1 order-2">
                        <p class="mb-0 p-xl-4 p-3">
                            Great results start with really understanding what you need. Our team pairs years of hands-on experience with a sharp eye for detail and a real commitment to getting things right the first time. From the first conversation to the final handover we keep you informed, listen closely to your feedback, and make sure every step moves you closer to the outcome you want.
                            <br><br>
                            Great results start with really understanding what you need. Our team pairs years of hands-on experience with a sharp eye for detail and a real commitment to getting things right the first time. From the first conversation to the final handover we keep you informed, listen closely to your feedback, and make sure every step moves you closer to the outcome you want.
                        </p>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6 col-12 content-87-wrapper">
                    <div class="content-87-content-wrapper safe-mode">
                        <img loading="lazy" src="{{ template_asset('img/layouts/gallery-1-10.jpg') }}" alt="" />
                        <div class="content-87-text-wrapper background-color-element element">
                            <div class="mw-layout-dark-background p-2">
                                <h4 class="mb-0 font-weight-bold">Web Development</h4>
                            </div>
                        </div>
                    </div>
                    <p class="mb-0 p-xl-4 p-3">
                        We keep things simple and do them well. That means clear communication at every stage, dependable quality you can count on, and a friendly team that treats your project as if it were our own. Whatever you are planning, we will help you shape it, refine it and see it through with confidence.
                        <br><br>
                        We keep things simple and do them well. That means clear communication at every stage, dependable quality you can count on, and a friendly team that treats your project as if it were our own. Whatever you are planning, we will help you shape it, refine it and see it through with confidence.
                    </p>
                </div>

                <div class="col-lg-3 col-md-6 col-12 content-87-wrapper">
                    <div class="content-87-content-wrapper safe-mode order-sm-2 order-1">
                        <img loading="lazy" src="{{ template_asset('img/layouts/gallery-1-6.jpg') }}" alt="" />
                        <div class="content-87-text-wrapper content-87-text-wrapper-bottom background-color-element element" style="background-color: rgb(var(--mw-primary-color) / .6);">
                            <div class="mw-layout-dark-background p-2">
                                <h4 class="mb-0 font-weight-bold">Branding</h4>
                            </div>
                        </div>
                    </div>
                    <div class="content-87-p-wrapper order-sm-1 order-2">
                        <p class="mb-0 p-xl-4 p-3">
                            Great results start with really understanding what you need. Our team pairs years of hands-on experience with a sharp eye for detail and a real commitment to getting things right the first time. From the first conversation to the final handover we keep you informed, listen closely to your feedback, and make sure every step moves you closer to the outcome you want.
                            <br><br>
                            Great results start with really understanding what you need. Our team pairs years of hands-on experience with a sharp eye for detail and a real commitment to getting things right the first time. From the first conversation to the final handover we keep you informed, listen closely to your feedback, and make sure every step moves you closer to the outcome you want.
                        </p>
                    </div>
                </div>
            </x-row>
</x-layout-section>
