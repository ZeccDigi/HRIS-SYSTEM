@props(['category', 'record'])
@if(isset(app(\App\Services\PersonalArchiveService::class)->categories(auth()->user())[$category]))
    <form action="{{ route('personal-archive.store', ['category' => $category, 'record' => $record->id]) }}" method="POST" class="inline-block" data-archive-question="Archive this record from your view only?">
        @csrf
        <button type="submit" title="Archive from my view" aria-label="Archive from my view" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-red-600 transition hover:bg-red-50"><i class="fa-solid fa-box-archive text-sm" aria-hidden="true"></i></button>
    </form>
@endif
