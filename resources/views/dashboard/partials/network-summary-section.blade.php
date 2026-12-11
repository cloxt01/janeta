{{-- Network summary section --}}
@if($showMetrics)
            <section class="mb-5" aria-label="Network summary">
                @include('dashboard.partials.network-metrics')
            </section>
        @endif