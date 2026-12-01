<div class="space-y-6" x-data="{ showAddForm: false }">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h3 class="text-base font-bold text-slate-800">{{ __('Monetization Options & Rules') }}</h3>
            <p class="text-[11px] text-slate-500">{{ __('Each monetization option has its own formula, eligibility rules, active status, and archive action. Set any threshold to 0 for no limit.') }}</p>
        </div>
        <button
            type="button"
            @click="showAddForm = !showAddForm"
            class="inline-flex items-center gap-1.5 self-start rounded-lg bg-[#0038a8] px-3.5 py-1.5 text-[11px] font-black uppercase tracking-widest text-white hover:bg-[#002f8f]"
        >
            <span x-text="showAddForm ? 'Cancel' : '+ Add Option'"></span>
        </button>
    </div>

    {{-- Add New Monetization Option (1 action: name + formula + custom rules) --}}
    <form
        method="POST"
        action="{{ route('utilities.options.store') }}"
        x-show="showAddForm"
        x-cloak
        class="space-y-4 rounded-xl border border-blue-200 bg-blue-50/40 p-4"
    >
        @csrf
        <input type="hidden" name="group_key" value="monetization_bases">
        <input type="hidden" name="value" value="">

        <div class="flex items-center justify-between">
            <h4 class="text-xs font-black uppercase tracking-widest text-[#0038a8]">{{ __('New Monetization Option') }}</h4>
            <label class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700">
                <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-[#0038a8]">
                {{ __('Active') }}
            </label>
        </div>

        <div class="grid gap-3 md:grid-cols-3">
            <div class="md:col-span-2">
                <label class="mb-1 block text-[11px] font-black uppercase tracking-widest text-slate-500">{{ __('Option Name') }}</label>
                <input type="text" name="label" placeholder="e.g., Special Leave Monetization" class="w-full rounded-lg border-slate-300 bg-white text-xs font-semibold" required>
            </div>
            <div>
                <label class="mb-1 block text-[11px] font-black uppercase tracking-widest text-slate-500">{{ __('Allowed Leave Credits') }}</label>
                <select name="allowed_leave" class="w-full rounded-lg border-slate-300 bg-white text-xs font-semibold">
                    <option value="vl_only">{{ __('Vacation Leave Only') }}</option>
                    <option value="vl_sl_exhaust_vl">{{ __('VL or SL (Exhaust VL First)') }}</option>
                    <option value="vl_or_sl">{{ __('Vacation or Sick Leave') }}</option>
                </select>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="block text-xs font-bold text-slate-700">{{ __('Conversion Factor') }}</label>
                <input type="number" name="factor" step="0.0000001" min="0.0000001" max="10" value="{{ \App\Services\LeaveMonetizationService::FACTOR }}" required class="mt-1 block w-full rounded-lg border-slate-300 bg-white font-mono text-xs">
                <p class="mt-1 text-[11px] text-slate-500">{{ __('Salary × Days × Factor (CSC: 0.0481927)') }}</p>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700">{{ __('Min Available Credits') }}</label>
                <input type="number" name="min_balance" step="0.5" min="0" value="0" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700">{{ __('Min Days Requested') }}</label>
                <input type="number" name="min_days" step="0.5" min="0" value="1" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700">{{ __('Min Days Retained') }}</label>
                <input type="number" name="min_retained" step="0.5" min="0" value="0" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700">{{ __('Max Days Per Year (0 = No Limit)') }}</label>
                <input type="number" name="max_annual" step="0.5" min="0" value="0" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700">{{ __('Min % of Combined VL + SL') }}</label>
                <input type="number" name="min_percent" step="1" min="0" max="100" value="0" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
            </div>
            <div class="flex items-end pb-1 sm:col-span-2">
                <label class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-700">
                    <input type="checkbox" name="requires_attachment" value="1" class="rounded border-slate-300 text-[#0038a8]">
                    {{ __('Require Supporting Letter (PDF)') }}
                </label>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-[#0038a8] px-4 py-2 text-xs font-black uppercase tracking-widest text-white hover:bg-[#002f8f]">
                <span>+ {{ __('Save New Option') }}</span>
            </button>
        </div>
    </form>

    {{-- Per-Option Cards (Locked until Edit is clicked; Save appears once changes are made) --}}
    <div class="space-y-4">
        @forelse($monetizationOptions as $option)
            @php($rules = $option->resolved_rules ?? app(\App\Services\LeaveMonetizationService::class)->rulesForBasis($option->value))
            <div
                x-data="{ editing: false, dirty: false }"
                class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <form
                    id="monetization-option-{{ $option->id }}"
                    method="POST"
                    action="{{ route('utilities.options.update', $option) }}"
                    @input="if (editing) dirty = true"
                    @change="if (editing) dirty = true"
                    class="space-y-4"
                >
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="value" value="{{ $option->value }}">

                    <div class="flex flex-col gap-3 border-b border-slate-100 pb-3 lg:flex-row lg:items-end lg:justify-between">
                        <div class="grid flex-1 gap-3 md:grid-cols-3">
                            <div class="md:col-span-2">
                                <label class="mb-1 block text-[11px] font-black uppercase tracking-widest text-slate-400">{{ __('Option Name') }}</label>
                                <input type="text" name="label" value="{{ $option->label }}" required :disabled="!editing" class="w-full rounded-lg border-slate-300 text-xs font-semibold text-slate-800 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-black uppercase tracking-widest text-slate-400">{{ __('Allowed Leave Credits') }}</label>
                                <select name="allowed_leave" :disabled="!editing" class="w-full rounded-lg border-slate-300 text-xs font-semibold text-slate-700 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                                    <option value="vl_only" {{ ($rules['allowed_leave'] ?? 'vl_only') === 'vl_only' ? 'selected' : '' }}>{{ __('Vacation Leave Only') }}</option>
                                    <option value="vl_sl_exhaust_vl" {{ ($rules['allowed_leave'] ?? '') === 'vl_sl_exhaust_vl' ? 'selected' : '' }}>{{ __('VL or SL (Exhaust VL First)') }}</option>
                                    <option value="vl_or_sl" {{ ($rules['allowed_leave'] ?? '') === 'vl_or_sl' ? 'selected' : '' }}>{{ __('Vacation or Sick Leave') }}</option>
                                </select>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <label class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700" :class="!editing ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : ''">
                                <input type="checkbox" name="is_active" value="1" :disabled="!editing" class="rounded border-slate-300 text-[#0038a8] disabled:cursor-not-allowed" {{ $option->is_active ? 'checked' : '' }}>
                                {{ __('Active') }}
                            </label>

                            <button
                                type="button"
                                x-show="!editing"
                                @click="editing = true; dirty = false"
                                class="rounded-lg bg-slate-100 px-4 py-2 text-xs font-black uppercase tracking-widest text-[#0038a8] hover:bg-slate-200"
                            >
                                {{ __('Edit') }}
                            </button>

                            <button
                                type="button"
                                x-show="editing"
                                x-cloak
                                @click="$el.closest('form').reset(); editing = false; dirty = false"
                                class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-black uppercase tracking-widest text-slate-600 hover:bg-slate-50"
                            >
                                {{ __('Cancel') }}
                            </button>

                            <button
                                type="submit"
                                form="archive-monetization-option-{{ $option->id }}"
                                class="rounded-lg bg-red-50 px-4 py-2 text-xs font-black uppercase tracking-widest text-red-600 hover:bg-red-100"
                            >
                                {{ __('Archive') }}
                            </button>
                        </div>
                    </div>

                    <div class="grid gap-3 rounded-lg bg-slate-50/80 p-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700">{{ __('Conversion Factor') }}</label>
                            <input type="number" name="factor" step="0.0000001" min="0.0000001" max="10" value="{{ $rules['factor'] ?? \App\Services\LeaveMonetizationService::FACTOR }}" required :disabled="!editing" class="mt-1 block w-full rounded-lg border-slate-300 bg-white font-mono text-xs disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                            <p class="mt-1 text-[11px] text-slate-500">{{ __('Salary × Days × Factor (CSC: 0.0481927)') }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700">{{ __('Min Available Credits') }}</label>
                            <input type="number" name="min_balance" step="0.5" min="0" value="{{ $rules['min_balance'] ?? 0 }}" :disabled="!editing" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700">{{ __('Min Days Requested') }}</label>
                            <input type="number" name="min_days" step="0.5" min="0" value="{{ $rules['min_days'] ?? 0 }}" :disabled="!editing" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700">{{ __('Min Days Retained') }}</label>
                            <input type="number" name="min_retained" step="0.5" min="0" value="{{ $rules['min_retained'] ?? 0 }}" :disabled="!editing" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700">{{ __('Max Days Per Year (0 = No Limit)') }}</label>
                            <input type="number" name="max_annual" step="0.5" min="0" value="{{ $rules['max_annual'] ?? 0 }}" :disabled="!editing" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700">{{ __('Min % of Combined VL + SL') }}</label>
                            <input type="number" name="min_percent" step="1" min="0" max="100" value="{{ $rules['min_percent'] ?? 0 }}" :disabled="!editing" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                        </div>
                        <div class="flex items-end pb-1 sm:col-span-2">
                            <label class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-700" :class="!editing ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : ''">
                                <input type="checkbox" name="requires_attachment" value="1" :disabled="!editing" class="rounded border-slate-300 text-[#0038a8] disabled:cursor-not-allowed" {{ ($rules['requires_attachment'] ?? false) ? 'checked' : '' }}>
                                {{ __('Require Supporting Letter (PDF)') }}
                            </label>
                        </div>
                    </div>

                    <div x-show="editing && dirty" x-cloak class="flex justify-end pt-1">
                        <button
                            type="submit"
                            class="rounded-lg bg-[#0038a8] px-4 py-2 text-xs font-black uppercase tracking-widest text-white hover:bg-[#002f8f]"
                        >
                            {{ __('Save') }}
                        </button>
                    </div>
                </form>

                <form id="archive-monetization-option-{{ $option->id }}" method="POST" action="{{ route('utilities.options.destroy', $option) }}" data-archive-question="Archive this monetization option?" class="hidden">
                    @csrf
                    @method('DELETE')
                </form>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">{{ __('No monetization options yet.') }}</div>
        @endforelse
    </div>
</div>
