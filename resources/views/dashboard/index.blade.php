{{-- Dashboard page composition: all sections are maintained as partials. --}}
<x-layouts.dashboard title="Network Intelligence">
    <div class="mx-auto max-w-[1600px]">
        @include('dashboard.partials.widget-registry')
        @include('dashboard.partials.page-header')
        @include('dashboard.partials.flash-messages')
        @include('dashboard.partials.network-summary-section')
        @include('dashboard.partials.widget-list')
        @include('dashboard.partials.page-footer')
    </div>
</x-layouts.dashboard>