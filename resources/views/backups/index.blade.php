<x-app-layout>
    <x-slot name="title">{{ __('System Backups') }}</x-slot>

    <div class="space-y-4 px-1 py-3 sm:px-2 lg:px-3">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-xl font-bold text-slate-800 sm:text-2xl">{{ __('System Backups') }}</h2>
            <span class="inline-flex items-center gap-1.5 self-start rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-bold text-emerald-700">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                {{ __('Auto-backup: Daily 2:00 AM') }}
            </span>
        </div>

        @if(session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-semibold text-emerald-700">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-xs font-semibold text-red-700">
                {{ session('error') }}
            </div>
        @endif

        @if(! $tableReady)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-semibold text-amber-800">
                {{ __('Run php artisan migrate to enable System Backups.') }}
            </div>
        @endif

        {{-- Compact Summary Bar --}}
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">{{ __('Last Backup') }}</p>
                <p class="mt-1 text-sm font-bold text-slate-800">
                    {{ $stats['last_backup'] ? $stats['last_backup']->created_at->timezone('Asia/Manila')->format('M d, Y h:i A') : __('None yet') }}
                </p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">{{ __('Total Backups') }}</p>
                <p class="mt-1 text-lg font-black text-[#0038a8]">{{ $stats['total_completed'] }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">{{ __('Storage Used') }}</p>
                <p class="mt-1 text-lg font-black text-slate-800">{{ $stats['total_size'] }}</p>
            </div>
        </div>

        {{-- Create Backup Toolbar --}}
        <form
            method="POST"
            action="{{ route('backups.store') }}"
            x-data="{ submitting: false }"
            @submit="submitting = true"
            class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2.5 sm:flex-row sm:items-center"
        >
            @csrf
            <select name="type" aria-label="{{ __('Backup Scope') }}" class="h-9 rounded-lg border-slate-300 bg-white text-xs font-semibold text-slate-700 sm:w-52">
                <option value="full">{{ __('Full (DB + Files)') }}</option>
                <option value="database">{{ __('Database Only') }}</option>
            </select>

            <input
                type="text"
                name="notes"
                maxlength="500"
                placeholder="{{ __('Optional note...') }}"
                class="h-9 min-w-0 flex-1 rounded-lg border-slate-300 bg-white text-xs text-slate-700"
            >

            <button
                type="submit"
                :disabled="submitting || {{ $tableReady ? 'false' : 'true' }}"
                class="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-[#0038a8] px-4 text-xs font-black uppercase tracking-widest text-white transition hover:bg-[#002f8f] disabled:cursor-not-allowed disabled:opacity-60"
            >
                <i class="fa-solid fa-database text-[11px]" aria-hidden="true"></i>
                <span x-text="submitting ? 'Creating...' : 'Create Backup'"></span>
            </button>
        </form>

        {{-- Backup History Table --}}
        <section class="overflow-hidden rounded-2xl border border-slate-300 bg-white shadow-sm">
            <div class="w-full min-w-0 overflow-x-auto">
                <table class="w-full divide-y divide-slate-200 text-left">
                    <thead class="border-b border-slate-300 bg-slate-50">
                        <tr>
                            @foreach(['Date', 'Backup File', 'Scope', 'Size', 'Status', 'Actions'] as $heading)
                                <th scope="col" class="whitespace-nowrap px-3 py-3 text-center text-[10px] font-black uppercase tracking-wider text-gray-500">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($backups as $backup)
                            <tr class="transition-colors hover:bg-slate-50">
                                <td class="whitespace-nowrap px-3 py-2.5 text-center text-xs text-slate-600">
                                    {{ $backup->created_at?->timezone('Asia/Manila')->format('M d, Y h:i A') }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-left text-xs">
                                    <span class="font-mono font-semibold text-slate-800">{{ $backup->filename }}</span>
                                    @if($backup->notes)
                                        <span class="ml-2 text-[11px] text-slate-400">— {{ $backup->notes }}</span>
                                    @endif
                                    @if($backup->error_message)
                                        <p class="text-[11px] text-red-600">{{ $backup->error_message }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center text-xs font-semibold text-slate-700">
                                    {{ $backup->type === 'full' ? 'Full' : 'Database' }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center font-mono text-xs text-slate-700">
                                    {{ $backup->humanSize() }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center">
                                    @if($backup->status === 'completed')
                                        <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold uppercase text-emerald-700">{{ __('Completed') }}</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-red-50 px-2.5 py-0.5 text-[10px] font-bold uppercase text-red-700">{{ __('Failed') }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center">
                                    <div class="inline-flex items-center gap-1.5">
                                        @if($backup->status === 'completed')
                                            <form method="POST" action="{{ route('backups.verify', $backup) }}">
                                                @csrf
                                                <button type="submit" title="{{ __('Verify integrity') }}" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-slate-700 hover:bg-slate-50">
                                                    {{ __('Verify') }}
                                                </button>
                                            </form>
                                            <a href="{{ route('backups.download', $backup) }}" data-no-transition class="rounded-lg bg-blue-50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-[#0038a8] hover:bg-blue-100">
                                                {{ __('Download') }}
                                            </a>
                                        @endif
                                        <form method="POST" action="{{ route('backups.destroy', $backup) }}" data-archive-question="Archive this backup?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg bg-red-50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-red-600 hover:bg-red-100">
                                                {{ __('Archive') }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-xs text-slate-500">
                                    {{ __('No backups yet.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @include('partials.table-pagination', [
                'paginator' => $backups,
                'label' => __('backups'),
                'perPageOptions' => [5, 10, 20, 50],
                'perPageSelectId' => 'backups_per_page',
                'perPage' => $perPage,
            ])
        </section>
    </div>
</x-app-layout>
