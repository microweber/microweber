{{--
 type: layout
 name: Feature 2
 position: 2
 categories: Features
--}}

<x-layout-section
    :params="$params"
    :classes="$classes"
    :layout-classes="$layout_classes ?? ''"
    section-class="section features-skin-2"
    field-name="layout-feature-skin-2"
>
    <x-row class="text-center safe-mode">
        <x-col size="12" size-lg="8" class="mx-auto">
            <div class="regular-mode">
                <x-section-heading tag="h4">Clear, dependable and built around what you need.</x-section-heading>
            </div>
        </x-col>
    </x-row>

    <x-row class="text-center mt-7">
        <x-feature-item icon="mw-micon-Add-User" text="We focus on what makes a real difference: clear communication, dependable quality, and a team that cares about getting it right for you." class="mx-auto">
            <module class="mt-md-4 mt-3" type="btn" button_style="btn-outline-primary" button_size="btn-md" text="Learn More"/>
        </x-feature-item>

        <x-feature-item icon="mw-micon-Add-UserStar" text="We focus on what makes a real difference: clear communication, dependable quality, and a team that cares about getting it right for you." class="mx-auto">
            <module class="mt-md-4 mt-3" type="btn" button_style="btn-outline-primary" button_size="btn-md" text="Learn More"/>
        </x-feature-item>

        <x-feature-item icon="mw-micon-Administrator" text="We focus on what makes a real difference: clear communication, dependable quality, and a team that cares about getting it right for you." class="mx-auto">
            <module class="mt-md-4 mt-3" type="btn" button_style="btn-outline-primary" button_size="btn-md" text="Learn More"/>
        </x-feature-item>
    </x-row>
</x-layout-section>
