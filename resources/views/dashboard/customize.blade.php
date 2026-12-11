{{-- Customize dashboard page composition --}}
<x-layouts.dashboard title="Customize Dashboard">
    <div class="mx-auto max-w-5xl">
        @include('dashboard.partials.customize-header')
        @include('dashboard.partials.customize-feedback')

        <form method="POST" action="{{ route('dashboard.customize.save') }}" class="space-y-5">
            @csrf
            @include('dashboard.partials.customize-fields')
            @include('dashboard.partials.customize-actions')
        </form>
    </div>
</x-layouts.dashboard>