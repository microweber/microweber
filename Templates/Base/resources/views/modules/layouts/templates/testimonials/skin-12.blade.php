{{--
type: layout
name: Testimonial 12
position: 12
categories: Testimonials
--}}

<x-layout-section
    :params="$params"
    :classes="$classes"
    :layout-classes="$layout_classes ?? ''"
    section-class="section"
    field-name="layout-testimonials-skin-12"
    container-class="mw-layout-container no-element container edit"
>
    <x-row class="text-center">
                <div class="col-12 col-lg-8 col-lg-6 mx-auto">
                    <h3>Testimonials</h3>
                    <p>Every detail matters to us. We take the time to understand your goals and deliver work that is thoughtful, reliable and built to last.</p>
                    <br /><br /><br />
                </div>
            </x-row>
            <div></div>
            <module type="testimonials" template="skin-9" project_name="Testimonials 1"/>
</x-layout-section>
