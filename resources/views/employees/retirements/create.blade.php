<x-app-layout>
    <x-slot name="title">{{ __('Record Retirement') }}</x-slot>

    @php
        $pickerEmployees = $employees->map(fn ($emp) => [
            'id' => (int) $emp->id,
            'name' => trim($emp->lastname.', '.$emp->firstname.($emp->middlename ? ' '.$emp->middlename : '')),
            'division' => (string) ($emp->division ?? ''),
            'position' => (string) ($emp->position ?? ''),
        ])->values();
        $oldSelectedIds = collect(old('employee_ids', []))->map(fn ($id) => (int) $id)->values()->all();
    @endphp

    <div class="py-2">
        <div class="mx-auto w-full px-1 sm:px-2">
            <div class="mb-3">
                <x-page-action :href="route('employees.index', ['tab' => 'retirement'])" />
            </div>

            @if(! $retirementTableReady)
                <div class="mb-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-semibold text-amber-800">
                    {{ __('Run php artisan migrate to enable Retirement Records.') }}
                </div>
            @endif

            @if($errors->any())
                <div role="alert" class="mb-3 rounded-xl border-l-4 border-red-500 bg-red-50 px-4 py-3 text-xs text-red-700">
                    <ul class="list-disc pl-4 space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-gray-100 bg-white shadow-sm">
                <form method="POST"
                      action="{{ route('employees.retirements.store') }}"
                      class="space-y-5 p-4 sm:p-5"
                      x-data="{
                          empSearch: '',
                          selectedIds: @js($oldSelectedIds),
                          employees: @js($pickerEmployees),
                          get filteredEmployees() {
                              const q = this.empSearch.trim().toLowerCase();
                              if (!q) return this.employees;
                              return this.employees.filter(e =>
                                  String(e.id).includes(q)
                                  || e.name.toLowerCase().includes(q)
                                  || e.division.toLowerCase().includes(q)
                                  || e.position.toLowerCase().includes(q)
                              );
                          },
                          toggle(id) {
                              if (this.selectedIds.includes(id)) {
                                  this.selectedIds = this.selectedIds.filter(i => i !== id);
                              } else {
                                  this.selectedIds = [...this.selectedIds, id];
                              }
                          },
                          get allVisibleSelected() {
                              return this.filteredEmployees.length > 0
                                  && this.filteredEmployees.every(e => this.selectedIds.includes(e.id));
                          },
                          toggleAllVisible() {
                              const visibleIds = this.filteredEmployees.map(e => e.id);
                              if (this.allVisibleSelected) {
                                  this.selectedIds = this.selectedIds.filter(id => !visibleIds.includes(id));
                              } else {
                                  const ids = new Set(this.selectedIds);
                                  visibleIds.forEach(id => ids.add(id));
                                  this.selectedIds = Array.from(ids);
                              }
                          }
                      }">
                    @csrf

                    <template x-for="id in selectedIds" :key="id">
                        <input type="hidden" name="employee_ids[]" :value="id">
                    </template>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-12 md:items-end">
                        <div class="md:col-span-5">
                            <label for="retirement_type" class="mb-1 block text-xs font-black uppercase tracking-wider text-slate-600">{{ __('Retirement Type') }}</label>
                            <select id="retirement_type" name="retirement_type" required class="h-10 w-full rounded-xl border-gray-300 text-sm font-semibold text-slate-700 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                @foreach(['Compulsory (65)', 'Optional (60)', 'Disability', 'Other'] as $typeOption)
                                    <option value="{{ $typeOption }}" @selected(old('retirement_type', 'Compulsory (65)') === $typeOption)>{{ __($typeOption) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="md:col-span-5">
                            <label for="retirement_date" class="mb-1 block text-xs font-black uppercase tracking-wider text-slate-600">{{ __('Retirement Date') }}</label>
                            <x-text-input id="retirement_date" type="date" name="retirement_date" :value="old('retirement_date', now('Asia/Manila')->toDateString())" class="block h-10 w-full text-sm font-bold border-gray-100" required />
                        </div>

                        <div class="md:col-span-2">
                            <button type="submit"
                                    :disabled="selectedIds.length === 0 || ! @json($retirementTableReady)"
                                    class="inline-flex h-10 w-full items-center justify-center rounded-xl bg-[#0038a8] px-5 text-xs font-black uppercase tracking-wider text-white shadow-sm transition hover:bg-[#002f8f] disabled:cursor-not-allowed disabled:opacity-50">
                                {{ __('Record') }}
                            </button>
                        </div>
                    </div>

                    <div>
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <label class="text-xs font-black uppercase tracking-wider text-slate-600">
                                {{ __('Select Employee(s)') }}
                                <span class="ml-1.5 rounded-full bg-indigo-100 px-2 py-0.5 text-[11px] font-bold text-indigo-700" x-text="selectedIds.length + ' selected'"></span>
                            </label>
                            <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-700 select-none">
                                <input type="checkbox"
                                       :checked="allVisibleSelected"
                                       @change="toggleAllVisible()"
                                       class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span>{{ __('Select All') }}</span>
                            </label>
                        </div>

                        <input type="search"
                               x-model="empSearch"
                               placeholder="{{ __('Search by Employee ID, name, division, or position...') }}"
                               class="mb-2 h-9 w-full rounded-lg border-gray-300 px-3 text-sm text-slate-700 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">

                        <div class="max-h-72 overflow-y-auto rounded-xl border border-gray-200 divide-y divide-gray-100">
                            <template x-for="emp in filteredEmployees" :key="emp.id">
                                <label class="flex cursor-pointer items-center gap-3 px-3 py-2.5 text-sm transition hover:bg-slate-50">
                                    <input type="checkbox"
                                           :checked="selectedIds.includes(emp.id)"
                                           @change="toggle(emp.id)"
                                           class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    <span class="w-16 shrink-0 font-mono text-xs font-semibold text-slate-500" x-text="emp.id"></span>
                                    <span class="min-w-0 flex-1 truncate font-semibold text-slate-800" x-text="emp.name"></span>
                                    <span class="hidden shrink-0 text-xs text-slate-500 sm:inline" x-text="emp.division || '—'"></span>
                                    <span class="hidden shrink-0 text-xs text-slate-400 md:inline" x-text="emp.position || '—'"></span>
                                </label>
                            </template>
                            <div x-show="filteredEmployees.length === 0" class="px-4 py-6 text-center text-xs text-slate-400">
                                {{ __('No matching active employees found.') }}
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
