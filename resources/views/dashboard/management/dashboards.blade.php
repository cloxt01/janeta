{{-- Dashboard management page composition --}}
<x-layouts.dashboard title="Dashboard Management">
    <div class="mx-auto max-w-6xl">
        @include('dashboard.partials.management-header')
        @include('dashboard.partials.management-feedback')

        <div class="space-y-4">
            @foreach($roles as $role)
                @include('dashboard.partials.management-role-card')
            @endforeach
        </div>
    </div>
</x-layouts.dashboard>