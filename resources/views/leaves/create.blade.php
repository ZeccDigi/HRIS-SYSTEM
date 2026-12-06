<x-app-layout>
    @if(request()->boolean('modal'))
        <style>
            html,
            body {
                margin: 0 !important;
                min-height: 100% !important;
                background: #ffffff !important;
            }

            body > .flex.h-screen.overflow-hidden > aside,
            body > .flex.h-screen.overflow-hidden header {
                display: none !important;
            }

            body > .flex.h-screen.overflow-hidden,
            body > .flex.h-screen.overflow-hidden > .flex,
            body > .flex.h-screen.overflow-hidden main {
                width: 100% !important;
                height: auto !important;
                min-height: 100vh !important;
                overflow: visible !important;
                background: #ffffff !important;
            }

            body > .flex.h-screen.overflow-hidden main {
                padding: 0 !important;
            }

            body > .flex.h-screen.overflow-hidden main > div,
            body > .flex.h-screen.overflow-hidden main > div > div {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }

            .modal-form-shell {
                width: 100% !important;
                padding: 0 !important;
                background: #ffffff !important;
            }

            .modal-form-shell > div {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .modal-form-shell .modal-page-back,
            .modal-form-shell .modal-form-title {
                display: none !important;
            }

            .modal-form-shell .modal-form-card {
                width: 100% !important;
                overflow: visible !important;
                border: 0 !important;
                border-radius: 0 !important;
                background: transparent !important;
                box-shadow: none !important;
            }

            .modal-form-shell .modal-form-card > div {
                padding: 1rem 1.1rem 1.25rem !important;
            }

            @media (min-width: 640px) {
                .modal-form-shell .modal-form-card > div {
                    padding: 1.25rem 1.5rem 1.5rem !important;
                }
            }


            .modal-form-shell form {
                max-width: 100% !important;
            }

            .modal-form-shell input,
            .modal-form-shell textarea,
            .modal-form-shell button,
            .modal-form-shell label {
                font-size: 0.875rem;
            }

            @media (min-width: 768px) {
                .modal-form-shell .modal-form-card > div {
                    padding: 1.25rem 1.75rem 1.5rem !important;
                }
            }

            /*
             * Fixed modal layout:
             * - the iframe/page itself does not scroll
             * - only .leave-form-body scrolls
             * - .leave-form-footer stays fixed at the bottom
             */
            html,
            body {
                height: 100% !important;
                overflow: hidden !important;
            }

            body > .flex.h-screen.overflow-hidden,
            body > .flex.h-screen.overflow-hidden > .flex,
            body > .flex.h-screen.overflow-hidden main,
            body > .flex.h-screen.overflow-hidden main > div,
            body > .flex.h-screen.overflow-hidden main > div > div,
            .modal-form-shell,
            .modal-form-shell > div,
            .modal-form-shell .modal-form-card,
            .modal-form-shell .modal-form-card > div {
                height: 100% !important;
                min-height: 0 !important;
            }

            body > .flex.h-screen.overflow-hidden,
            body > .flex.h-screen.overflow-hidden > .flex,
            body > .flex.h-screen.overflow-hidden main {
                overflow: hidden !important;
            }

            .modal-form-shell {
                height: 100vh !important;
                height: 100dvh !important;
                overflow: hidden !important;
            }

            .modal-form-shell .modal-form-card {
                display: flex !important;
                flex-direction: column !important;
                overflow: hidden !important;
            }

            .modal-form-shell .modal-form-card > div {
                display: flex !important;
                flex: 1 1 auto !important;
                flex-direction: column !important;
                overflow: hidden !important;
                padding: 0 !important;
            }

            .leave-modal-form {
                display: flex;
                flex: 1 1 auto;
                flex-direction: column;
                width: 100%;
                height: 100%;
                min-height: 0;
                max-width: 100% !important;
                overflow: hidden;
            }

            .leave-form-body {
                flex: 1 1 auto;
                min-height: 0;
                overflow-y: auto;
                overscroll-behavior: contain;
                padding: 1.25rem 1.75rem;
                -webkit-overflow-scrolling: touch;
            }

            .leave-form-footer {
                position: relative;
                z-index: 20;
                flex: 0 0 auto;
            }

            @media (max-width: 639px) {
                .leave-form-body {
                    padding: 1rem 1.1rem;
                }

                .leave-form-footer {
                    padding-left: 1rem;
                    padding-right: 1rem;
                }
            }

            body::-webkit-scrollbar {
                width: 8px;
            }

            body::-webkit-scrollbar-track {
                background: #f1f5f9;
            }

            body::-webkit-scrollbar-thumb {
                border: 2px solid #f1f5f9;
                border-radius: 999px;
                background: #cbd5e1;
            }
        </style>
    @endif
    <x-slot name="title">{{ __('File New Leave Request') }}</x-slot>

    <div class="modal-form-shell">
        <div class="mx-auto w-full max-w-5xl">
            <div class="bg-white overflow-hidden shadow-2xl sm:rounded-2xl border border-gray-100 ring-1 ring-black/5 modal-form-card">
                <div>
                    <form method="POST" action="{{ route('leaves.store', request()->boolean('modal') ? ['modal' => 1] : []) }}" class="leave-modal-form" enctype="multipart/form-data" x-data="leaveDateForm('{{ old('start_date') }}', '{{ old('end_date') }}', '{{ now()->toDateString() }}', {{ Js::from($holidayDates) }})" @submit="submitting = true">
                        @csrf
                        @if(request()->boolean('modal'))
                            <input type="hidden" name="modal" value="1">
                        @endif

                        {{-- Only this section scrolls inside the modal --}}
                        <div class="leave-form-body space-y-5">

                        <!-- Leave Type -->
                        @php
                            $leaveGroups = [
                                'Regular Leave' => ['Vacation Leave', 'Mandatory/Force Leave', 'Sick Leave'],
                                'Parental / Family Leave' => ['Maternity Leave', 'Paternity Leave', 'Solo Parent Leave', 'Adoption Leave'],
                                'Special Privilege / Study Leave' => ['Special Privilege Leave', 'Study Leave'],
                                'Women\'s / Gender-Related Leave' => ['VAWC Leave', 'Special Leave Benefits for Women'],
                                'Emergency / Rehabilitation Leave' => ['Rehabilitation Leave', 'Special Emergency (Calamity) Leave'],
                            ];
                            $groupedLeaveNames = collect($leaveGroups)->flatten()->all();
                            $customLeaveTypes = $leaveTypes->reject(fn($type) => in_array($type->name, $groupedLeaveNames, true));
                        @endphp
                        <div x-data="{
                            open: false,
                            query: '',
                            selectedId: '{{ old('leave_type_id', '') }}',
                            selectedName: '',
                            detailType: {{ Js::from(old('leave_detail_type', '')) }},
                            types: {{ Js::from($leaveTypePicker) }},
                            get info() { return this.types[this.selectedId] || null; },
                            get normalizedName() { return (this.info?.name || '').toLowerCase(); },
                            get isVacationLeave() { return this.normalizedName.includes('vacation'); },
                            get isVacationLike() { return this.normalizedName.includes('vacation') || this.normalizedName.includes('special privilege'); },
                            get isSickLeave() { return this.normalizedName.includes('sick'); },
                            get supportsMonetization() { return this.isVacationLeave || this.isSickLeave; },
                            get monetizationOptionsMap() { return this.info?.monetization?.options || {}; },
                            basisAvailable(key) { return !!(this.monetizationOptionsMap[key]?.enabled ?? this.info?.monetization?.[key]?.enabled); },
                            get regularAvailable() { return this.basisAvailable('regular'); },
                            get exceptionalAvailable() { return this.basisAvailable('exceptional'); },
                            get canMonetize() {
                                const entries = Object.values(this.monetizationOptionsMap);
                                return entries.length ? entries.some(o => !!o?.enabled) : (this.regularAvailable || this.exceptionalAvailable);
                            },
                            get monetizationUnavailableReason() {
                                const entries = Object.values(this.monetizationOptionsMap);
                                const firstReason = entries.find(o => o?.reason)?.reason;
                                return firstReason || this.info?.monetization?.regular?.reason || this.info?.monetization?.exceptional?.reason || '';
                            },
                            syncMonetizationBasis() {
                                if (!this.canMonetize) { this.monetization = false; return; }
                                if (this.basisAvailable(this.monetizationBasis)) return;
                                const firstEnabled = Object.entries(this.monetizationOptionsMap).find(([, o]) => !!o?.enabled)?.[0];
                                if (firstEnabled) { this.monetizationBasis = firstEnabled; return; }
                                if (this.monetizationBasis === 'regular' && !this.regularAvailable) this.monetizationBasis = 'exceptional';
                                if (this.monetizationBasis === 'exceptional' && !this.exceptionalAvailable) this.monetizationBasis = 'regular';
                            },
                            get isWomenLeave() { return this.normalizedName.includes('women'); },
                            get isStudyLeave() { return this.normalizedName.includes('study'); },
                            defaultDetailType() {
                                if (this.isVacationLike) return 'within_philippines';
                                if (this.isSickLeave) return 'out_patient';
                                if (this.isWomenLeave) return 'women_illness';
                                if (this.isStudyLeave) return 'masters_degree';
                                return '';
                            },
                            ensureDetailType() {
                                const allowed = this.isVacationLike ? ['within_philippines', 'abroad']
                                    : this.isSickLeave ? ['in_hospital', 'out_patient']
                                    : this.isWomenLeave ? ['women_illness']
                                    : this.isStudyLeave ? ['masters_degree', 'board_review'] : [];
                                if (!allowed.includes(this.detailType)) this.detailType = this.defaultDetailType();
                            },
                            matchesType(id) {
                                const info = this.types[id];
                                if (!info) return false;
                                const term = this.query.trim().toLowerCase();
                                if (!term || (this.selectedId && term === this.selectedName.trim().toLowerCase())) return true;
                                return [info.name, info.description, info.legal_basis].filter(Boolean).join(' ').toLowerCase().includes(term);
                            },
                            groupHasMatches(ids) { return ids.some((id) => this.matchesType(String(id))); },
                            applySelectedPolicy() {
                                if (this.info && typeof setDatePolicy === 'function') {
                                    setDatePolicy(this.info.date_policy, this.info.date_help);
                                }
                            },
                            pick(id) {
                                this.selectedId = String(id);
                                this.selectedName = this.types[this.selectedId]?.name || '';
                                this.query = this.selectedName;
                                this.open = false;
                                this.applySelectedPolicy();
                                this.ensureDetailType();
                                if (!this.canMonetize) this.monetization = false;
                                this.syncMonetizationBasis();
                            },
                            clearSelectionIfSearching() {
                                if (this.query !== this.selectedName) {
                                    this.selectedId = '';
                                    this.selectedName = '';
                                }
                            },
                            init() {
                                if (this.selectedId && this.types[this.selectedId]) {
                                    this.selectedName = this.types[this.selectedId].name;
                                    this.query = this.selectedName;
                                }
                                this.$nextTick(() => {
                                    this.applySelectedPolicy();
                                    this.ensureDetailType();
                                    this.syncMonetizationBasis();
                                });
                            }
                        }" @click.outside="open = false" class="relative">
                            <x-input-label for="leave_type_id" :value="__('Type of Leave')" class="mb-1.5 text-[11px] font-bold uppercase tracking-[0.08em] text-slate-600" />
                            <input type="hidden" name="leave_type_id" :value="selectedId" required>

                            {{-- Searchable Leave Type field --}}
<div class="relative mt-1">
    <input
        type="search"
        x-model="query"
        @focus="open = true; $event.target.select()"
        @input="open = true; clearSelectionIfSearching()"
        @keydown.escape.prevent="open = false"
        placeholder="{{ __('Select or search leave type') }}"
        class="block h-11 w-full appearance-none rounded-xl border border-slate-200 bg-white py-2.5 pl-3.5 pr-12 text-sm font-semibold text-slate-800 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
        :class="open ? 'border-indigo-500 ring-2 ring-indigo-100' : ''"
    >

    <span
        class="pointer-events-none absolute inset-y-0 right-0 flex w-11 items-center justify-center"
    >
        <svg
            class="h-4 w-4 text-slate-400 transition-transform duration-200"
            :class="open ? 'rotate-180 text-indigo-600' : ''"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
            aria-hidden="true"
        >
            <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2.25"
                d="m7 10 5 5 5-5"
            />
        </svg>
    </span>
</div>
                            <x-input-error class="mt-2" :messages="$errors->get('leave_type_id')" />

                            <!-- Dropdown List -->
                            <div x-show="open" x-transition.opacity.duration.150ms x-cloak class="absolute z-50 mt-1 w-full bg-white rounded-xl shadow-lg border border-gray-200 max-h-64 overflow-y-auto">
                                @foreach($leaveGroups as $group => $names)
                                    @php $groupTypes = $leaveTypes->filter(fn($t) => in_array($t->name, $names)); @endphp
                                    @if($groupTypes->isNotEmpty())
                                        {{-- Section Header --}}
                                        <div x-show="groupHasMatches({{ Js::from($groupTypes->pluck('id')->map(fn($id) => (string) $id)->values()) }})" class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                                            <span class="text-[10px] font-black uppercase tracking-widest text-gray-500">{{ $group }}</span>
                                        </div>
                                        {{-- Items --}}
                                        @foreach($groupTypes as $type)
                                            <button type="button"
                                                x-show="matchesType('{{ $type->id }}')"
                                                @click="pick('{{ $type->id }}')"
                                                class="w-full text-left px-4 py-3 border-b border-gray-100 hover:bg-indigo-50 transition-colors"
                                                :class="selectedId == '{{ $type->id }}' && 'bg-indigo-50'">
                                                <div class="flex items-center justify-between">
                                                    <div class="min-w-0">
                                                        <div class="text-sm font-bold text-gray-800" :class="selectedId == '{{ $type->id }}' && 'text-indigo-700'">
                                                            {{ $type->name }}
                                                        </div>
                                                        @if($type->legal_basis)
                                                            <div class="text-[11px] text-gray-400 italic mt-0.5">{{ $type->legal_basis }}</div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </button>
                                        @endforeach
                                    @endif
                                @endforeach
                                @if($customLeaveTypes->isNotEmpty())
                                    <div x-show="groupHasMatches({{ Js::from($customLeaveTypes->pluck('id')->map(fn($id) => (string) $id)->values()) }})" class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-500">{{ __('Other Leave Types') }}</span>
                                    </div>
                                    @foreach($customLeaveTypes as $type)
                                        <button type="button"
                                            x-show="matchesType('{{ $type->id }}')"
                                            @click="pick('{{ $type->id }}')"
                                            class="w-full text-left px-4 py-3 border-b border-gray-100 hover:bg-indigo-50 transition-colors"
                                            :class="selectedId == '{{ $type->id }}' && 'bg-indigo-50'">
                                            <div class="flex items-center justify-between">
                                                <div class="min-w-0">
                                                    <div class="text-sm font-bold text-gray-800" :class="selectedId == '{{ $type->id }}' && 'text-indigo-700'">
                                                        {{ $type->name }}
                                                    </div>
                                                    @if($type->legal_basis)
                                                        <div class="text-[11px] text-gray-400 italic mt-0.5">{{ $type->legal_basis }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </button>
                                    @endforeach
                                @endif
                                <p x-show="!Object.keys(types).some((id) => matchesType(id))" class="px-4 py-5 text-center text-xs font-bold text-gray-400">
                                    {{ __('No leave type found.') }}
                                </p>
                            </div>

                            <div x-show="info" x-cloak data-selected-leave-credits class="mb-4 mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-blue-100 bg-blue-50 px-4 py-3">
                                <span class="text-xs font-semibold text-blue-900">Available Credits</span>
                                <span class="text-sm font-bold text-blue-900" x-text="Number(info?.balance ?? 0).toLocaleString('en-PH', { maximumFractionDigits: 3 }) + ' days'"></span>
                            </div>

                            <div x-show="isVacationLike || isSickLeave || isWomenLeave || isStudyLeave" x-cloak class="mt-4 rounded-xl border border-blue-100 bg-blue-50/50 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-[0.08em] text-blue-800">{{ __('Details of Leave') }}</p>
                                <input type="hidden" name="leave_detail_type" :value="detailType" :disabled="monetization || !(isVacationLike || isSickLeave || isWomenLeave || isStudyLeave)">

                                <div x-show="isVacationLike && !monetization" class="mt-3 space-y-3">
                                    <p class="text-xs font-semibold text-slate-600">{{ __('In case of Vacation/Special Privilege Leave') }}</p>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700">
                                            <input type="radio" value="within_philippines" x-model="detailType" :disabled="monetization || !isVacationLike">
                                            {{ __('Within the Philippines') }}
                                        </label>
                                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700">
                                            <input type="radio" value="abroad" x-model="detailType" :disabled="monetization || !isVacationLike">
                                            {{ __('Abroad') }}
                                        </label>
                                    </div>
                                    <input type="text" name="leave_detail" value="{{ old('leave_detail') }}" :disabled="monetization || !isVacationLike" class="block w-full rounded-lg border-slate-200 bg-white text-sm focus:border-blue-500 focus:ring-blue-100" placeholder="{{ __('Specify location') }}">
                                </div>

                                <div x-show="isSickLeave && !monetization" class="mt-3 space-y-3">
                                    <p class="text-xs font-semibold text-slate-600">{{ __('In case of Sick Leave') }}</p>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700">
                                            <input type="radio" value="in_hospital" x-model="detailType" :disabled="monetization || !isSickLeave">
                                            {{ __('In Hospital') }}
                                        </label>
                                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700">
                                            <input type="radio" value="out_patient" x-model="detailType" :disabled="monetization || !isSickLeave">
                                            {{ __('Out Patient') }}
                                        </label>
                                    </div>
                                    <input type="text" name="leave_detail" value="{{ old('leave_detail') }}" :disabled="monetization || !isSickLeave" class="block w-full rounded-lg border-slate-200 bg-white text-sm focus:border-blue-500 focus:ring-blue-100" placeholder="{{ __('Specify illness') }}">
                                </div>

                                <div x-show="isWomenLeave && !monetization" class="mt-3 space-y-3">
                                    <p class="text-xs font-semibold text-slate-600">{{ __('In case of Special Leave Benefits for Women') }}</p>
                                    <input type="text" name="leave_detail" value="{{ old('leave_detail') }}" :disabled="monetization || !isWomenLeave" class="block w-full rounded-lg border-slate-200 bg-white text-sm focus:border-blue-500 focus:ring-blue-100" placeholder="{{ __('Specify illness') }}">
                                </div>

                                <div x-show="isStudyLeave && !monetization" class="mt-3 space-y-3">
                                    <p class="text-xs font-semibold text-slate-600">{{ __('In case of Study Leave') }}</p>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700">
                                            <input type="radio" value="masters_degree" x-model="detailType" :disabled="monetization || !isStudyLeave">
                                            {{ __("Completion of Master's Degree") }}
                                        </label>
                                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700">
                                            <input type="radio" value="board_review" x-model="detailType" :disabled="monetization || !isStudyLeave">
                                            {{ __('BAR/Board Examination Review') }}
                                        </label>
                                    </div>
                                </div>

                                <div x-show="supportsMonetization" class="mt-4 border-t border-blue-100 pt-3">
                                    <p class="text-xs font-semibold text-slate-600">{{ __('Other Purpose') }}</p>
                                    <label class="mt-2 flex items-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold transition"
                                           :class="!canMonetize ? 'cursor-not-allowed border-slate-200 bg-slate-100 text-slate-400 opacity-60 pointer-events-none select-none' : 'cursor-pointer border-slate-200 bg-white text-slate-700 hover:bg-slate-50'">
                                        <input type="checkbox" name="monetization_requested" value="1" x-model="monetization" @change="syncMonetizationBasis()" :disabled="!canMonetize"
                                               :class="!canMonetize ? 'cursor-not-allowed border-slate-300 bg-slate-200 text-slate-400' : 'cursor-pointer'">
                                        {{ __('Monetization of Leave Credits') }}
                                    </label>
                                    <x-input-error class="mt-2" :messages="$errors->get('monetization_requested')" />
                                    @include('leaves._monetization-fields')
                                </div>

                                <x-input-error class="mt-2" :messages="$errors->get('leave_detail_type')" />
                                <x-input-error class="mt-2" :messages="$errors->get('leave_detail')" />
                            </div>

                        </div>

                        <fieldset x-show="!monetization" :disabled="monetization" class="space-y-4">
                        <!-- Date Range -->
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-weekday-date-picker field="start_date" :label="__('Start Date')" model="startDate" />
                            <x-weekday-date-picker field="end_date" :label="__('End Date')" model="endDate" />
                        </div>
                        <div class="rounded-xl border border-blue-100 bg-blue-50/70 px-4 py-3 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-[0.08em] text-blue-700">{{ __('Leave Days') }}</p>
                                    <p class="mt-0.5 text-sm font-semibold text-slate-700">
                                        <span x-text="leaveDays"></span>
                                        <span x-text="leaveDays === 0.5 ? 'day counted (Half-Day ' + halfDayPeriod.toUpperCase() + ')' : (leaveDays === 1 ? 'weekday counted' : 'weekdays counted')"></span>
                                    </p>
                                </div>
                                <div x-show="canHalfDay" x-cloak class="flex items-center gap-2">
                                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-blue-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700">
                                        <input type="checkbox" name="is_half_day" value="1" x-model="isHalfDay" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                        <span>{{ __('Half-Day (0.5)') }}</span>
                                    </label>
                                    <select x-show="isHalfDay" name="half_day_period" x-model="halfDayPeriod" :disabled="!isHalfDay" class="h-8 rounded-lg border-slate-300 bg-white text-xs font-semibold text-slate-700">
                                        <option value="am">{{ __('Morning (AM)') }}</option>
                                        <option value="pm">{{ __('Afternoon (PM)') }}</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Pay Option -->
                        <div>
                            <span class="block text-[11px] font-bold uppercase tracking-[0.08em] text-slate-600">{{ __('Pay Option') }}</span>
                            @php($payOption = old('is_paid', '1'))
                            <div class="mt-2 grid grid-cols-2 gap-3">
                                <label class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-blue-300 hover:bg-blue-50/40">
                                    <input type="radio" name="is_paid" value="1" class="border-gray-300 text-indigo-600 focus:ring-indigo-500" {{ (string) $payOption === '1' ? 'checked' : '' }}>
                                    {{ __('With Pay') }}
                                </label>
                                <label class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-blue-300 hover:bg-blue-50/40">
                                    <input type="radio" name="is_paid" value="0" class="border-gray-300 text-indigo-600 focus:ring-indigo-500" {{ (string) $payOption === '0' ? 'checked' : '' }}>
                                    {{ __('Without Pay') }}
                                </label>
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('is_paid')" />
                        </div>

                        <!-- Commutation -->
                        <div>
                            <span class="block text-[11px] font-bold uppercase tracking-[0.08em] text-slate-600">{{ __('Commutation') }}</span>
                            @php($commutation = old('commutation_requested', '0'))
                            <div class="mt-2 grid grid-cols-2 gap-3">
                                <label class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700">
                                    <input type="radio" name="commutation_requested" value="0" {{ (string) $commutation === '0' ? 'checked' : '' }}>
                                    {{ __('Not Requested') }}
                                </label>
                                <label class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700">
                                    <input type="radio" name="commutation_requested" value="1" {{ (string) $commutation === '1' ? 'checked' : '' }}>
                                    {{ __('Requested') }}
                                </label>
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('commutation_requested')" />
                        </div>

                        </fieldset>
                        <div x-data="{
                            files: [],
                            fileError: '',
                            isPdf(file) {
                                const nameOk = /\.pdf$/i.test(file.name || '');
                                const typeOk = !file.type || file.type === 'application/pdf';
                                return nameOk && typeOk;
                            },
                            addFiles(event) {
                                this.fileError = '';
                                const incoming = Array.from(event.target.files || []);
                                const rejected = [];
                                for (const file of incoming) {
                                    if (!this.isPdf(file)) {
                                        rejected.push(file.name);
                                        continue;
                                    }
                                    const duplicate = this.files.some(f => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified);
                                    if (!duplicate && this.files.length < 5) {
                                        this.files.push(file);
                                    } else if (!duplicate && this.files.length >= 5) {
                                        this.fileError = 'Maximum of 5 PDF files allowed.';
                                    }
                                }
                                if (rejected.length > 0) {
                                    this.fileError = `Only PDF files are allowed. Ignored: ${rejected.join(', ')}`;
                                }
                                this.syncInput();
                            },
                            removeFile(index) {
                                this.files.splice(index, 1);
                                this.fileError = '';
                                this.syncInput();
                            },
                            syncInput() {
                                const dt = new DataTransfer();
                                this.files.forEach(file => dt.items.add(file));
                                this.$refs.attachments.files = dt.files;
                            }
                        }">
                            <x-input-label for="attachments" :value="__('Supporting Documents (Optional)')" class="mb-1.5 text-[11px] font-bold uppercase tracking-[0.08em] text-slate-600" />

                            <div class="relative group">
                                <input type="file"
                                    name="attachments[]"
                                    id="attachments"
                                    x-ref="attachments"
                                    multiple
                                    class="hidden"
                                    @change="addFiles($event)"
                                    accept=".pdf,application/pdf">

                                <label for="attachments"
                                    class="flex w-full cursor-pointer items-center justify-between rounded-xl border-2 border-dashed border-slate-200 bg-slate-50/70 p-3.5 transition-all duration-200 group-hover:border-blue-400 group-hover:bg-blue-50/40">
                                    <div class="flex items-center gap-3">
                                        <div class="rounded-lg bg-indigo-100 p-2 text-indigo-600 transition-colors group-hover:bg-indigo-600 group-hover:text-white">
                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path>
                                            </svg>
                                        </div>
                                        <div>
                                            <span class="text-sm font-bold uppercase tracking-tight text-gray-600" x-text="files.length ? `${files.length} PDF file${files.length > 1 ? 's' : ''} attached — click to add more` : '{{ __('Attach PDF Files') }}'"></span>
                                            <p class="text-[10px] text-gray-400">{{ __('PDF files only (Max 20MB each, up to 5 files)') }}</p>
                                        </div>
                                    </div>

                                    <span class="rounded-full bg-indigo-50 px-3 py-1 text-[10px] font-black text-indigo-600 transition-colors group-hover:bg-indigo-600 group-hover:text-white" x-text="files.length ? '+ ADD MORE' : 'BROWSE'"></span>
                                </label>
                            </div>

                            <div x-show="files.length > 0" x-cloak class="mt-2 space-y-1.5">
                                <template x-for="(file, index) in files" :key="`${file.name}-${file.size}-${index}`">
                                    <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs">
                                        <div class="flex min-w-0 items-center gap-2">
                                            <svg class="h-4 w-4 shrink-0 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path>
                                            </svg>
                                            <span x-text="file.name" class="truncate font-semibold text-indigo-700"></span>
                                            <span class="shrink-0 text-[10px] text-slate-400" x-text="`(${(file.size / 1024 / 1024).toFixed(2)} MB)`"></span>
                                        </div>
                                        <button type="button" @click="removeFile(index)" class="shrink-0 text-red-500 hover:text-red-700" title="Remove file">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                        </button>
                                    </div>
                                </template>
                            </div>

                            <p x-show="fileError" x-cloak x-text="fileError" class="mt-2 text-xs font-semibold text-red-600"></p>
                            <x-input-error class="mt-2" :messages="$errors->get('attachment')" />
                            <x-input-error class="mt-2" :messages="$errors->get('attachments')" />
                            <x-input-error class="mt-2" :messages="$errors->get('attachments.*')" />
                        </div>

                        </div>

                        {{-- Fixed footer: remains visible while the form body scrolls --}}
                        <div class="leave-form-footer flex shrink-0 items-center justify-end gap-3 border-t border-slate-200 bg-white px-5 py-3 shadow-[0_-8px_24px_rgba(15,23,42,0.06)]">
                        @if(request()->boolean('modal'))
    <button
        type="button"
        onclick="window.parent.postMessage('close-create-request-modal', '*')"
        class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
    >
        {{ __('Cancel') }}
    </button>
@else
    <a
        href="{{ route('leaves.index') }}"
        class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
    >
        {{ __('Cancel') }}
    </a>
@endif
                            <x-primary-button
                                class="h-10 rounded-xl border-none bg-blue-800 px-6 text-sm font-semibold shadow-lg shadow-blue-900/15 transition hover:bg-blue-900 active:bg-blue-950 disabled:cursor-not-allowed disabled:opacity-70"
                                x-bind:disabled="submitting"
                            >
                                <span x-show="!submitting">{{ __('Submit Request') }}</span>
                                <span x-show="submitting" x-cloak>{{ __('Submitting...') }}</span>
                            </x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script>
        function leaveDateForm(initialStart, initialEnd, minDate, holidayDates = []) {
            return {
                monetization: {{ Js::from((bool) old('monetization_requested', request()->boolean('monetization'))) }},
                monetizationBasis: {{ Js::from(old('monetization_basis', 'regular')) }},
                monetizationDays: {{ Js::from(old('monetization_days', '')) }},
                monetizationSalary: {{ Js::from($monetizationSalarySource['amount'] ?? '') }},
                startDate: initialStart || '',
                endDate: initialEnd || '',
                isHalfDay: {{ Js::from((bool) old('is_half_day', false)) }},
                halfDayPeriod: {{ Js::from(old('half_day_period', 'am')) }},
                minDate,
                holidayDates: new Set(holidayDates),
                datePolicy: 'today_or_future',
                dateHelp: '',
                submitting: false,
                activePicker: null,
                currentMonth: new Date((initialStart || minDate) + 'T00:00:00'),
                setDatePolicy(policy, help) {
                    this.datePolicy = policy || 'today_or_future';
                    this.dateHelp = help || '';
                    if (this.startDate && this.isDisabled(this.startDate, 'start_date')) this.startDate = '';
                    if (this.endDate && this.isDisabled(this.endDate, 'end_date')) this.endDate = '';
                },
                openPicker(field) {
                    this.activePicker = field;
                    const seed = field === 'end_date'
                        ? (this.endDate || this.startDate || this.minDate)
                        : (this.startDate || this.minDate);
                    this.currentMonth = new Date(seed + 'T00:00:00');
                    this.currentMonth.setDate(1);
                },
                get monthLabel() {
                    return this.currentMonth.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
                },
                moveMonth(amount) {
                    this.currentMonth = new Date(this.currentMonth.getFullYear(), this.currentMonth.getMonth() + amount, 1);
                },
                toIso(date) {
                    return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
                },
                formatDate(value) {
                    if (!value) return '';
                    const date = new Date(value + 'T00:00:00');
                    return date.toLocaleDateString('en-GB');
                },
                isDisabled(value, field) {
                    const date = new Date(value + 'T00:00:00');
                    const today = new Date(this.minDate + 'T00:00:00');
                    const day = date.getDay();
                    if (this.holidayDates.has(value)) return true;
                    if (day === 0 || day === 6) return true;
                    if (this.datePolicy === 'past_or_today' && date > today) return true;
                    if (this.datePolicy === 'today_or_future' && date < today) return true;
                    if (field === 'end_date' && this.startDate) {
                        return date < new Date(this.startDate + 'T00:00:00');
                    }
                    if (field === 'start_date' && this.endDate) {
                        return date > new Date(this.endDate + 'T00:00:00');
                    }
                    return false;
                },
                calendarDays(field) {
                    const year = this.currentMonth.getFullYear();
                    const month = this.currentMonth.getMonth();
                    const first = new Date(year, month, 1);
                    const last = new Date(year, month + 1, 0);
                    const days = [];

                    for (let i = 0; i < first.getDay(); i++) {
                        days.push({ key: 'blank-' + i, blank: true });
                    }

                    for (let day = 1; day <= last.getDate(); day++) {
                        const date = new Date(year, month, day);
                        const value = this.toIso(date);
                        days.push({
                            key: value,
                            blank: false,
                            day,
                            value,
                            disabled: this.isDisabled(value, field),
                            selected: field === 'start_date' ? value === this.startDate : value === this.endDate,
                        });
                    }

                    return days;
                },
                selectDate(field, value) {
                    if (this.isDisabled(value, field)) return;
                    if (field === 'start_date') {
                        this.startDate = value;
                        if (this.endDate && new Date(this.endDate + 'T00:00:00') < new Date(value + 'T00:00:00')) {
                            this.endDate = '';
                        }
                    } else {
                        this.endDate = value;
                    }
                    this.activePicker = null;
                },
                get countedWeekdays() {
                    if (!this.startDate || !this.endDate) return 0;
                    const start = new Date(this.startDate + 'T00:00:00');
                    const end = new Date(this.endDate + 'T00:00:00');
                    if (start > end) return 0;

                    let days = 0;
                    for (let date = new Date(start); date <= end; date.setDate(date.getDate() + 1)) {
                        const value = this.toIso(date);
                        if (![0, 6].includes(date.getDay()) && !this.holidayDates.has(value)) days++;
                    }
                    return days;
                },
                get canHalfDay() {
                    return Boolean(this.startDate && this.endDate && this.startDate === this.endDate && this.countedWeekdays === 1);
                },
                get leaveDays() {
                    const days = this.countedWeekdays;
                    if (this.canHalfDay && this.isHalfDay) return 0.5;
                    return days;
                },
            };
        }
    </script>
</x-app-layout>`
