{{--
type: layout
name: Default
description: Default
--}}
<div class="newsletter-module-wrapper">

    @if($title)
        <h3 class="newsletter-module-title">{{ $title }}</h3>
    @endif

    @if($description)
        <p class="newsletter-module-description">{{ $description }}</p>
    @endif

    {{--
        The whole form is ONE constrained, centred column so the inputs and
        the submit button share the same width. The previous layout put the
        inputs in a col-6 but the submit in a full-width d-grid OUTSIDE it, so
        a narrow pair of fields sat above an edge-to-edge button. Keeping both
        inside .newsletter-module-form (max-width + mx-auto) aligns them, and
        the max-width still collapses gracefully inside a narrow footer column.
    --}}
    <form method="post" id="newsletters-form-{{ $params['id'] }}" class="newsletter-module-form mx-auto">
        {!! csrf_field() !!}

        <div class="form-group hide-on-success text-start mb-3">
            <label class="control-label requiredField" for="name1">
                {{ __('Name') }}
                <span class="asteriskField">*</span>
            </label>
            <input class="form-control" required="true" name="name" placeholder="Your Name" type="text"/>
        </div>

        <div class="form-group hide-on-success text-start mb-3">
            <label class="control-label requiredField" for="email1">
                {{ __('Email') }}
                <span class="asteriskField">*</span>
            </label>
            <input class="form-control" required="true" name="email" placeholder="name@email.com" type="text"/>
        </div>

        @if($list_id)
            <input type="hidden" name="list_id" value="{{ $list_id }}"/>
        @endif
        @if($require_terms)
            <div class="form-group hide-on-success text-start mb-3">
                <label class="control-label requiredField" for="terms">
                    <input type="checkbox" required="true" name="terms" value="1"/>
                    {{ __('I agree to the terms and conditions') }}
                </label>
            </div>
        @endif

        {{-- Submit sits in the SAME constrained column, so d-grid makes it the
             exact width of the inputs above it rather than the whole section. --}}
        <div class="form-group hide-on-success mt-2 d-grid">
            <button class="btn btn-primary" name="submit" type="submit">
                {{ __('Submit') }}
            </button>
        </div>
    </form>
</div>

<style>
    .newsletter-module-wrapper .newsletter-module-form {
        max-width: 480px;
        width: 100%;
    }
    .newsletter-module-wrapper .newsletter-module-form .form-control {
        height: auto;
        padding: .625rem .875rem;
    }
    .newsletter-module-wrapper .newsletter-module-form .btn {
        padding: .625rem 1rem;
    }
    .newsletter-module-wrapper .newsletter-module-title {
        margin-bottom: .5rem;
    }
    .newsletter-module-wrapper .newsletter-module-description {
        margin-bottom: 1.25rem;
    }
</style>
@include('modules.newsletter::partials.newsletter-subscribe-script', ['params' => $params])
