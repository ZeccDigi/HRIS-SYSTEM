<x-app-layout>
        @if(request()->boolean('modal'))
        <style>
            body > .flex.h-screen.overflow-hidden > aside,
            body > .flex.h-screen.overflow-hidden header {
                display: none !important;
            }
            body > .flex.h-screen.overflow-hidden,
            body > .flex.h-screen.overflow-hidden > .flex,
            body > .flex.h-screen.overflow-hidden main {
                height: auto !important;
                min-height: 100vh !important;
                overflow: visible !important;
            }
            body > .flex.h-screen.overflow-hidden main {
                padding: 0 !important;
                background: #fff !important;
            }
            body > .flex.h-screen.overflow-hidden main > div {
                max-width: none !important;
                padding: 0 !important;
            }
            body > .flex.h-screen.overflow-hidden main > div > div {
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                overflow: visible !important;
            }
            .modal-form-shell {
                padding: 0 !important;
            }
            .modal-form-shell > div {
                max-width: none !important;
                padding: 0 !important;
            }
            .modal-form-shell .modal-page-back {
                display: none !important;
            }
            .modal-form-shell .modal-form-card {
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                padding: 1.5rem !important;
            }
            .modal-form-shell .modal-form-title {
                display: none !important;
            }
        </style>
    @endif
    <x-slot name="title">{{ isset($ctoRequest) ? __('Edit CTO Request') : __('File CTO Request') }}</x-slot>

    <div class="py-12 modal-form-shell">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white/80 backdrop-blur-xl rounded-2xl shadow-lg p-8 border border-gray-100 modal-form-card">
                <h2 class="text-2xl font-black text-gray-900 mb-2 modal-form-title">{{ __('File CTO Request') }}</h2>
                <p class="text-sm text-gray-500 mb-8">Available balance: <span class="font-bold text-indigo-600">{{ number_format($employee->cto_balance, 1) }} hour(s)</span></p>

                <form
                    action="{{ isset($ctoRequest) ? route('my-cto.update', $ctoRequest) : (route('my-cto.store', request()->boolean('modal') ? ['modal' => 1] : [])) }}"
                    method="POST"
                    enctype="multipart/form-data"
                    class="space-y-6"
                    x-data="ctoRequestForm('{{ old('type', ($ctoRequest ?? null)?->type ?? 'use') }}', '{{ old('date_start', ($ctoRequest ?? null)?->date_start?->toDateString()) }}', '{{ old('date_end', ($ctoRequest ?? null)?->date_end?->toDateString()) }}', '{{ now()->toDateString() }}')"
                    x-init="init()"
                    @submit="submitting = true"
                >
                    @csrf
                    @isset($ctoRequest) @method('PUT') @endisset
                    @if(request()->boolean('modal'))
                        <input type="hidden" name="modal" value="1">
                    @endif

                    {{-- Request Type --}}
                    <div>
                        <label for="type" class="block text-sm font-bold text-gray-700 mb-1">{{ __('Request Type') }} <span class="text-red-500">*</span></label>
                        <select id="type" name="type" x-model="type" class="mt-1 block w-full rounded-xl border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm" required>
                            <option value="use" @selected(old('type', ($ctoRequest ?? null)?->type ?? 'use') === 'use')>Use CTO - Apply Time Off</option>
                            <option value="earn" @selected(old('type', ($ctoRequest ?? null)?->type) === 'earn')>Earn COC - Overtime / Extra Work</option>
                        </select>
                        @error('type') <span class="text-red-500 text-xs mt-1">{{ $message }}</span> @enderror
                    </div>

                    {{-- Dates --}}
                    <div class="grid grid-cols-1 items-end gap-4" :class="type === 'earn' ? 'sm:grid-cols-3' : ''">
                    <template x-if="type === 'earn'">
                    <div>
                        <x-weekday-date-picker field="date_start" :label="__('Authorized Overtime Date')" model="dateStart" :plain-label="true" />
                        <input type="hidden" name="date_end" :value="dateStart">
                    </div>
                    </template>

                    <template x-if="type === 'use'">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <x-weekday-date-picker field="date_start" :label="__('Date From')" model="dateStart" />
                        <x-weekday-date-picker field="date_end" :label="__('Date To')" model="dateEnd" />
                    </div>
                    </template>

                    <div>
                        <label for="hours" class="block text-sm font-bold text-gray-700 mb-1">
                            <span x-show="type === 'earn'">Hours Rendered</span>
                            <span x-show="type === 'use'">Hours to Use</span>
                            <span class="text-red-500">*</span>
                        </label>
                        <input type="number" id="hours" name="hours" value="{{ old('hours', ($ctoRequest ?? null)?->rendered_hours ?? ($ctoRequest ?? null)?->hours) }}" step="0.5" :min="type === 'earn' ? 2 : 0.5" required class="mt-1 block w-full rounded-xl border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm" x-bind:placeholder="type === 'earn' ? 'Minimum 2 hours' : 'e.g. 8'">
                        @error('hours') <span class="text-red-500 text-xs mt-1">{{ $message }}</span> @enderror
                    </div>

                    <div x-show="type === 'earn'" x-cloak class="contents"><x-coc-calculation /></div>
                    </div>

                    {{-- Purpose --}}
                    <div x-show="type === 'use'" x-cloak>
                        <label for="purpose" class="block text-sm font-bold text-gray-700 mb-1">
                            <span x-show="type === 'use'">Purpose / Reason</span>
                        </label>
                        <textarea id="purpose" name="purpose" rows="3" maxlength="2000" class="mt-1 block w-full rounded-xl border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm" :disabled="type === 'earn'">{{ old('purpose', ($ctoRequest ?? null)?->purpose) }}</textarea>
                        @error('purpose') <span class="text-red-500 text-xs mt-1">{{ $message }}</span> @enderror
                    </div>

                    {{-- Attach Files (PDF only, max 5) --}}
                    @php($existingCtoAttachments = isset($ctoRequest) && $ctoRequest ? $ctoRequest->allAttachments() : [])
                    <div x-data="{
                        existing: {{ Js::from($existingCtoAttachments) }},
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
                            const activeExistingCount = this.existing.length - this.removed.length;
                            for (const file of incoming) {
                                if (!this.isPdf(file)) {
                                    rejected.push(file.name);
                                    continue;
                                }
                                const duplicate = this.files.some(f => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified);
                                if (!duplicate && (activeExistingCount + this.files.length) < 5) {
                                    this.files.push(file);
                                } else if (!duplicate && (activeExistingCount + this.files.length) >= 5) {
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
                        <label for="cto_attachments" class="mb-1.5 block text-[11px] font-bold uppercase tracking-[0.08em] text-slate-600">{{ __('Supporting documents') }} <span x-show="type === 'earn'" class="text-red-500">*</span></label>

                        <template x-for="path in removed" :key="path">
                            <input type="hidden" name="remove_attachments[]" :value="path">
                        </template>

                        @if(count($existingCtoAttachments) > 0)
                            <div class="space-y-1.5">
                                @foreach($existingCtoAttachments as $att)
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
                                id="cto_attachments"
                                x-ref="attachments"
                                multiple
                                :required="type === 'earn' && (existing.length - removed.length) <= 0 && files.length <= 0"
                                class="sr-only"
                                @change="addFiles($event)"
                                accept=".pdf,application/pdf">

                            <label for="cto_attachments"
                                class="flex w-full cursor-pointer items-center justify-between rounded-xl border-2 border-dashed border-slate-200 bg-slate-50/70 p-3.5 transition-all duration-200 group-hover:border-blue-400 group-hover:bg-blue-50/40">
                                <div class="flex items-center gap-3">
                                    <div class="p-2 bg-indigo-100 rounded-lg text-indigo-600 group-hover:bg-indigo-600 group-hover:text-white transition-colors">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path>
                                        </svg>
                                    </div>
                                    <div>
                                        <span class="text-sm font-bold uppercase tracking-tight text-gray-600" x-text="files.length ? `${files.length} PDF file${files.length > 1 ? 's' : ''} attached — click to add more` : '{{ __('Attach PDF Files') }}'"></span>
                                        <p class="text-[10px] text-gray-400">{{ __('PDF files only (Max 20MB each, up to 5 files)') }}</p>
                                    </div>
                                </div>

                                <span class="text-[10px] font-black text-indigo-600 bg-indigo-50 px-3 py-1 rounded-full group-hover:bg-indigo-600 group-hover:text-white transition-colors" x-text="files.length ? '+ ADD MORE' : 'BROWSE'"></span>
                            </label>
                        </div>

                        <div x-show="files.length > 0" x-cloak class="space-y-1.5">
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

                        <p x-show="fileError" x-cloak x-text="fileError" class="text-xs font-semibold text-red-600"></p>
                        @error('attachment') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        @error('attachments') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        @error('attachments.*') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-4 border-t border-gray-100 pt-4">
    @if(request()->boolean('modal'))
        <button
            type="button"
            onclick="window.parent.postMessage('close-cto-request-modal', '*')"
            class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
        >
            {{ __('Cancel') }}
        </button>
    @else
        <a
            href="{{ route('my-cto.index') }}"
            class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
        >
            {{ __('Cancel') }}
        </a>
    @endif

    <button
        type="submit"
        x-bind:disabled="submitting"
        class="rounded-xl bg-indigo-600 px-8 py-3 text-xs font-black uppercase tracking-widest text-white shadow-lg shadow-indigo-200 transition-all hover:-translate-y-0.5 hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-70 disabled:hover:translate-y-0"
    >
        <span x-show="!submitting">{{ isset($ctoRequest) ? __('Save Changes') : __('Submit Request') }}</span>
        <span x-show="submitting" x-cloak>{{ __('Submitting...') }}</span>
    </button>
</div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function ctoRequestForm(type, oldStart, oldEnd, minDate) {
            return {
                type,
                dateStart: oldStart || '',
                dateEnd: oldEnd || '',
                minDate,
                submitting: false,
                activePicker: null,
                currentMonth: null,
                init() {
                    this.currentMonth = this.toDate(this.dateStart || this.minDate);
                },
                openPicker(field) {
                    this.activePicker = field;
                    const selected = field === 'date_start' ? this.dateStart : this.dateEnd;
                    this.currentMonth = this.toDate(selected || this.dateStart || this.minDate);
                },
                selectDate(field, value) {
                    if (this.isDisabled(value, field)) return;

                    if (field === 'date_start') {
                        this.dateStart = value;

                        if (!this.dateEnd || this.toDate(this.dateEnd) < this.toDate(value)) {
                            this.dateEnd = value;
                        }
                    } else {
                        this.dateEnd = value;
                    }

                    this.activePicker = null;
                },
                calendarDays(field) {
                    const year = this.currentMonth.getFullYear();
                    const month = this.currentMonth.getMonth();
                    const firstDay = new Date(year, month, 1);
                    const lastDay = new Date(year, month + 1, 0);
                    const days = [];

                    for (let i = 0; i < firstDay.getDay(); i++) {
                        days.push({ key: `blank-${field}-${i}`, blank: true });
                    }

                    for (let day = 1; day <= lastDay.getDate(); day++) {
                        const date = new Date(year, month, day);
                        const value = this.toDateString(date);
                        const selected = field === 'date_start' ? value === this.dateStart : value === this.dateEnd;

                        days.push({
                            key: `${field}-${value}`,
                            blank: false,
                            day,
                            value,
                            selected,
                            disabled: this.isDisabled(value, field),
                        });
                    }

                    return days;
                },
                isDisabled(value, field) {
                    const date = this.toDate(value);
                    const day = date.getDay();

                    if (this.type === 'earn') {
                        return value > this.minDate;
                    }

                    if (value < this.minDate || day === 0 || day === 6) return true;

                    return field === 'date_end'
                        && this.dateStart
                        && date < this.toDate(this.dateStart);
                },
                moveMonth(direction) {
                    this.currentMonth = new Date(this.currentMonth.getFullYear(), this.currentMonth.getMonth() + direction, 1);
                },
                get monthLabel() {
                    return this.currentMonth.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
                },
                formatDate(value) {
                    if (!value) return '';

                    return this.toDate(value).toLocaleDateString('en-US', {
                        month: 'short',
                        day: 'numeric',
                        year: 'numeric',
                    });
                },
                toDate(value) {
                    return new Date(`${value}T00:00:00`);
                },
                toDateString(date) {
                    const year = date.getFullYear();
                    const month = String(date.getMonth() + 1).padStart(2, '0');
                    const day = String(date.getDate()).padStart(2, '0');

                    return `${year}-${month}-${day}`;
                },
            };
        }
    </script>
</x-app-layout>
