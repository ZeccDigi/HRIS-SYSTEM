<x-app-layout>
    <x-slot name="title">{{ __('Edit Leave Request') }}</x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-2xl sm:rounded-2xl border border-gray-100 ring-1 ring-black/5">
                <div class="p-8">
                    <form method="POST" enctype="multipart/form-data" action="{{ route('leaves.update', $leaf) }}" class="space-y-8" x-data="leaveDateForm('{{ old('start_date', $leaf->start_date?->format('Y-m-d')) }}', '{{ old('end_date', $leaf->end_date?->format('Y-m-d')) }}', '{{ now()->toDateString() }}', {{ Js::from($holidayDates) }})">
                        @csrf
                        @method('PUT')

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
                            selectedId: '{{ old('leave_type_id', $leaf->leave_type_id) }}',
                            selectedName: '',
                            detailType: {{ Js::from(old('leave_detail_type', $leaf->leave_detail_type ?? '')) }},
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
                            <x-input-label for="leave_type_id" :value="__('Type of Leave')" class="text-[10px] font-black uppercase text-indigo-600 tracking-[0.2em] mb-2" />
                            <input type="hidden" name="leave_type_id" :value="selectedId" required>

                            <!-- Searchable Field -->
                            <div class="relative">
                                <input type="search"
                                    x-model="query"
                                    @focus="open = true; $event.target.select()"
                                    @input="open = true; clearSelectionIfSearching()"
                                    @keydown.escape.prevent="open = false"
                                    placeholder="{{ __('Select or search leave type') }}"
                                    class="mt-1 w-full rounded-xl border border-gray-200 bg-gray-50/50 px-4 py-3 pr-11 text-sm font-bold text-gray-900 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                    :class="open && 'border-indigo-500 ring-2 ring-indigo-500'">
                                <svg class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 transition-transform" :class="open && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('leave_type_id')" />

                            <!-- Dropdown List -->
                            <div x-show="open" x-transition.opacity.duration.150ms x-cloak class="absolute z-50 mt-1 w-full bg-white rounded-xl shadow-lg border border-gray-200 max-h-[400px] overflow-y-auto">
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

                            @php($savedDetail = old('leave_detail', $leaf->leave_detail))
                            <div x-show="info" x-cloak data-selected-leave-credits class="mb-4 mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-blue-100 bg-blue-50 px-4 py-3">
                                <span class="text-xs font-semibold text-blue-900">Available Credits</span>
                                <span class="text-sm font-bold text-blue-900" x-text="Number(info?.balance ?? 0).toLocaleString('en-PH', { maximumFractionDigits: 3 }) + ' days'"></span>
                            </div>

                            <div x-show="isVacationLike || isSickLeave || isWomenLeave || isStudyLeave" x-cloak class="mt-4 rounded-xl border border-indigo-100 bg-indigo-50/50 p-4">
                                <p class="text-[10px] font-black uppercase tracking-[0.2em] text-indigo-600">{{ __('Details of Leave') }}</p>
                                <input type="hidden" name="leave_detail_type" :value="detailType" :disabled="monetization || !(isVacationLike || isSickLeave || isWomenLeave || isStudyLeave)">

                                <div x-show="isVacationLike && !monetization" class="mt-3 space-y-3">
                                    <p class="text-xs font-semibold text-gray-600">{{ __('In case of Vacation/Special Privilege Leave') }}</p>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm font-semibold"><input type="radio" value="within_philippines" x-model="detailType" :disabled="monetization || !isVacationLike"> {{ __('Within the Philippines') }}</label>
                                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm font-semibold"><input type="radio" value="abroad" x-model="detailType" :disabled="monetization || !isVacationLike"> {{ __('Abroad') }}</label>
                                    </div>
                                    <input type="text" name="leave_detail" value="{{ $savedDetail }}" :disabled="monetization || !isVacationLike" class="block w-full rounded-lg border-gray-200 bg-white text-sm" placeholder="{{ __('Specify location') }}">
                                </div>

                                <div x-show="isSickLeave && !monetization" class="mt-3 space-y-3">
                                    <p class="text-xs font-semibold text-gray-600">{{ __('In case of Sick Leave') }}</p>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm font-semibold"><input type="radio" value="in_hospital" x-model="detailType" :disabled="monetization || !isSickLeave"> {{ __('In Hospital') }}</label>
                                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm font-semibold"><input type="radio" value="out_patient" x-model="detailType" :disabled="monetization || !isSickLeave"> {{ __('Out Patient') }}</label>
                                    </div>
                                    <input type="text" name="leave_detail" value="{{ $savedDetail }}" :disabled="monetization || !isSickLeave" class="block w-full rounded-lg border-gray-200 bg-white text-sm" placeholder="{{ __('Specify illness') }}">
                                </div>

                                <div x-show="isWomenLeave && !monetization" class="mt-3 space-y-3">
                                    <p class="text-xs font-semibold text-gray-600">{{ __('In case of Special Leave Benefits for Women') }}</p>
                                    <input type="text" name="leave_detail" value="{{ $savedDetail }}" :disabled="monetization || !isWomenLeave" class="block w-full rounded-lg border-gray-200 bg-white text-sm" placeholder="{{ __('Specify illness') }}">
                                </div>

                                <div x-show="isStudyLeave && !monetization" class="mt-3 space-y-3">
                                    <p class="text-xs font-semibold text-gray-600">{{ __('In case of Study Leave') }}</p>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm font-semibold"><input type="radio" value="masters_degree" x-model="detailType" :disabled="monetization || !isStudyLeave"> {{ __("Completion of Master's Degree") }}</label>
                                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm font-semibold"><input type="radio" value="board_review" x-model="detailType" :disabled="monetization || !isStudyLeave"> {{ __('BAR/Board Examination Review') }}</label>
                                    </div>
                                </div>

                                <div x-show="supportsMonetization" class="mt-4 border-t border-indigo-100 pt-3">
                                    <p class="text-xs font-semibold text-gray-600">{{ __('Other Purpose') }}</p>
                                    <label class="mt-2 flex items-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold transition"
                                           :class="!canMonetize ? 'cursor-not-allowed border-gray-200 bg-slate-100 text-slate-400 opacity-60 pointer-events-none select-none' : 'cursor-pointer border-gray-200 bg-white text-slate-700 hover:bg-slate-50'">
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
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <x-weekday-date-picker field="start_date" :label="__('Start Date')" model="startDate" />
                            <x-weekday-date-picker field="end_date" :label="__('End Date')" model="endDate" />
                        </div>
                        <div class="rounded-xl border border-indigo-100 bg-indigo-50/60 px-4 py-3 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-[0.2em] text-indigo-600">{{ __('Leave Days') }}</p>
                                    <p class="mt-0.5 text-sm font-bold text-gray-700">
                                        <span x-text="leaveDays"></span>
                                        <span x-text="leaveDays === 0.5 ? 'day counted (Half-Day ' + halfDayPeriod.toUpperCase() + ')' : (leaveDays === 1 ? 'weekday counted' : 'weekdays counted')"></span>
                                    </p>
                                </div>
                                <div x-show="canHalfDay" x-cloak class="flex items-center gap-2">
                                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-indigo-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700">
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
                            <span class="block text-sm font-medium text-gray-700">{{ __('Pay Option') }}</span>
                            @php($payOption = old('is_paid', $leaf->is_paid === false ? '0' : '1'))
                            <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-semibold text-gray-700 transition hover:border-indigo-300">
                                    <input type="radio" name="is_paid" value="1" class="border-gray-300 text-indigo-600 focus:ring-indigo-500" {{ (string) $payOption === '1' ? 'checked' : '' }}>
                                    {{ __('With Pay') }}
                                </label>
                                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-semibold text-gray-700 transition hover:border-indigo-300">
                                    <input type="radio" name="is_paid" value="0" class="border-gray-300 text-indigo-600 focus:ring-indigo-500" {{ (string) $payOption === '0' ? 'checked' : '' }}>
                                    {{ __('Without Pay') }}
                                </label>
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('is_paid')" />
                        </div>

                        <!-- Commutation -->
                        <div>
                            <span class="block text-sm font-medium text-gray-700">{{ __('Commutation') }}</span>
                            @php($commutation = old('commutation_requested', $leaf->commutation_requested === null ? '1' : ($leaf->commutation_requested ? '1' : '0')))
                            <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-semibold"><input type="radio" name="commutation_requested" value="0" {{ (string) $commutation === '0' ? 'checked' : '' }}> {{ __('Not Requested') }}</label>
                                <label class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-semibold"><input type="radio" name="commutation_requested" value="1" {{ (string) $commutation === '1' ? 'checked' : '' }}> {{ __('Requested') }}</label>
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('commutation_requested')" />
                        </div>

                        </fieldset>
                        @php($existingLeaveAttachments = $leaf->allAttachments())
                        <div x-data="{
                            existing: {{ Js::from($existingLeaveAttachments) }},
                            removed: [],
                            files: [],
                            fileError: '',
                            isPdf(file) {
                                const nameOk = /\.pdf$/i.test(file.name || '');
                                const typeOk = !file.type || file.type === 'application/pdf';
                                return nameOk && typeOk;
                            },
                            toggleRemove(path) {
                                if (this.removed.includes(path)) {
                                    this.removed = this.removed.filter(p => p !== path);
                                } else {
                                    this.removed.push(path);
                                }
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
                        }" class="space-y-2">
                            <label class="block text-sm font-semibold text-gray-700" for="edit_attachments">{{ __('Supporting Documents (PDF)') }}</label>

                            <template x-for="path in removed" :key="path">
                                <input type="hidden" name="remove_attachments[]" :value="path">
                            </template>

                            @if(count($existingLeaveAttachments) > 0)
                                <div class="space-y-1.5">
                                    @foreach($existingLeaveAttachments as $att)
                                        <div
                                            class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-xs transition"
                                            :class="removed.includes({{ Js::from($att['path']) }}) ? 'border-red-200 bg-red-50/60 line-through opacity-70' : 'border-slate-200 bg-slate-50'"
                                        >
                                            <a href="{{ route('supporting-documents.open', ['path' => $att['path']]) }}" target="_blank" rel="noopener" class="truncate font-semibold text-indigo-700 hover:underline">
                                                {{ $att['name'] }}
                                            </a>
                                            <button
                                                type="button"
                                                @click="toggleRemove({{ Js::from($att['path']) }})"
                                                class="shrink-0 text-[11px] font-bold uppercase tracking-wider"
                                                :class="removed.includes({{ Js::from($att['path']) }}) ? 'text-slate-600 hover:text-slate-800' : 'text-red-600 hover:text-red-700'"
                                                x-text="removed.includes({{ Js::from($att['path']) }}) ? 'Keep' : 'Remove'"
                                            ></button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            <div class="relative group">
                                <input type="file"
                                    name="attachments[]"
                                    id="edit_attachments"
                                    x-ref="attachments"
                                    multiple
                                    class="hidden"
                                    @change="addFiles($event)"
                                    accept=".pdf,application/pdf">

                                <label for="edit_attachments"
                                    class="flex w-full cursor-pointer items-center justify-between rounded-xl border-2 border-dashed border-slate-200 bg-slate-50/70 p-3.5 transition-all duration-200 group-hover:border-blue-400 group-hover:bg-blue-50/40">
                                    <div class="flex items-center gap-3">
                                        <div class="rounded-lg bg-indigo-100 p-2 text-indigo-600 transition-colors group-hover:bg-indigo-600 group-hover:text-white">
                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path>
                                            </svg>
                                        </div>
                                        <div>
                                            <span class="text-sm font-bold uppercase tracking-tight text-gray-600" x-text="files.length ? `${files.length} new PDF file${files.length > 1 ? 's' : ''} selected — click to add more` : '{{ __('Attach PDF Files') }}'"></span>
                                            <p class="text-[10px] text-gray-400">{{ __('PDF files only (Max 20MB each, up to 5 files)') }}</p>
                                        </div>
                                    </div>
                                    <span class="rounded-full bg-indigo-50 px-3 py-1 text-[10px] font-black text-indigo-600 transition-colors group-hover:bg-indigo-600 group-hover:text-white" x-text="files.length ? '+ ADD MORE' : 'BROWSE'"></span>
                                </label>
                            </div>

                            <div x-show="files.length > 0" x-cloak class="space-y-1.5">
                                <template x-for="(file, index) in files" :key="`${file.name}-${file.size}-${index}`">
                                    <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs">
                                        <div class="flex min-w-0 items-center gap-2">
                                            <span x-text="file.name" class="truncate font-semibold text-indigo-700"></span>
                                            <span class="shrink-0 text-[10px] text-slate-400" x-text="`(${(file.size / 1024 / 1024).toFixed(2)} MB)`"></span>
                                        </div>
                                        <button type="button" @click="removeFile(index)" class="shrink-0 text-red-500 hover:text-red-700" title="Remove file">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                        </button>
                                    </div>
                                </template>
                            </div>

                            <p x-show="fileError" x-cloak x-text="fileError" class="text-xs font-semibold text-red-600"></p>
                            <x-input-error :messages="$errors->get('attachment')" />
                            <x-input-error :messages="$errors->get('attachments')" />
                            <x-input-error :messages="$errors->get('attachments.*')" />
                        </div>
                        <div class="flex items-center justify-end gap-6 pt-6 border-t border-gray-50">
                            <a href="{{ route('leaves.index') }}" class="text-sm font-black text-gray-400 hover:text-indigo-600 transition-colors duration-300 uppercase tracking-widest">
                                {{ __('Cancel') }}
                            </a>
                            <x-primary-button class="bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-900 border-none shadow-xl shadow-indigo-200/50 px-8 py-3 rounded-xl transition-all duration-300 transform hover:-translate-y-1">
                                {{ __('Update Request') }}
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
                monetization: {{ Js::from((bool) old('monetization_requested', $leaf->is_monetization)) }},
                monetizationBasis: {{ Js::from(old('monetization_basis', $leaf->monetization_basis ?? 'regular')) }},
                monetizationDays: {{ Js::from(old('monetization_days', $leaf->monetization_days ?? '')) }},
                monetizationSalary: {{ Js::from($monetizationSalarySource['amount'] ?? '') }},
                startDate: initialStart || '',
                endDate: initialEnd || '',
                isHalfDay: {{ Js::from((bool) old('is_half_day', $leaf->is_half_day ?? false)) }},
                halfDayPeriod: {{ Js::from(old('half_day_period', $leaf->half_day_period ?? 'am')) }},
                minDate,
                holidayDates: new Set(holidayDates),
                datePolicy: 'today_or_future',
                dateHelp: '',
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
</x-app-layout>
