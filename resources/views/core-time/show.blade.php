<x-app-layout>
    <x-slot name="title">{{ $canReview ? 'Review Core Time' : 'Core-Time Request' }}</x-slot>
    <div class="space-y-4 px-2 py-3">
        <x-page-action href="{{ $canReview ? route('hr.core-time.index') : route('core-time.index') }}" />
        @if(session('success'))<p role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-800">{{ session('success') }}</p>@endif
        @if($errors->any())<div role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        @include('core-time.partials.request-preview')
    </div>
</x-app-layout>
