<x-app-layout>
    <x-slot name="title">Review Salary Rates</x-slot>
    <div class="space-y-4 px-2 py-3" x-data="{ rows: {{ Js::from($draft['rows']) }}, dirty: false }">
        <div class="flex flex-wrap items-center justify-between gap-3"><x-page-action href="{{ route('utilities.index', ['tab' => 'salary-schedule']) }}" /></div>
        @if(session('success'))<p role="status" class="rounded-lg border border-blue-100 bg-blue-50 p-3 text-sm text-blue-800">{{ session('success') }}</p>@endif
        @if($errors->any())<div role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm"><p class="break-all font-semibold text-slate-700">{{ $draft['filename'] }}</p><span class="text-slate-500" x-text="rows.length + ' rates'"></span></div>
        <form method="POST" action="{{ route('utilities.salary-rates.import.review') }}" id="salary-import-review" @input="dirty = true" @change="dirty = true" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $draft['token'] }}"><input type="hidden" name="rows_payload" :value="JSON.stringify(rows)">
            <div class="max-h-[60dvh] overflow-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                <table class="w-full min-w-[760px] text-left text-sm"><thead class="sticky top-0 z-10 bg-slate-50 text-[10px] font-bold uppercase tracking-wider text-slate-500"><tr><th class="p-3">Row</th><th class="p-3">Year</th><th class="p-3">Salary Grade</th><th class="p-3">Step</th><th class="p-3">Monthly Salary (₱)</th><th class="p-3">Check</th><th class="p-3 text-center">Action</th></tr></thead>
                    <tbody class="divide-y divide-slate-100"><template x-for="(row, index) in rows" :key="index"><tr :class="row.errors.length ? 'bg-red-50/60' : ''">
                        <td class="p-3 text-slate-500" :title="row.source" x-text="index + 1"></td>
                        <td class="p-2"><input type="number" min="2000" max="{{ now()->year + 10 }}" x-model="row.year" :aria-label="'Year for row ' + (index + 1)" class="h-9 w-24 rounded-lg border-slate-300 text-sm"></td>
                        <td class="p-2"><select x-model="row.salary_grade" :aria-label="'Grade for row ' + (index + 1)" class="h-9 min-w-28 rounded-lg border-slate-300 text-sm"><option value="">Select grade</option>@foreach($grades as $grade)<option value="{{ $grade->value }}">{{ $grade->label }}</option>@endforeach</select><span x-show="row.salary_grade && !{{ Js::from($grades->pluck('value')->all()) }}.includes(row.salary_grade)" class="mt-1 block text-xs text-red-700" x-text="row.salary_grade"></span></td>
                        <td class="p-2"><select x-model="row.salary_step" :aria-label="'Step for row ' + (index + 1)" class="h-9 min-w-28 rounded-lg border-slate-300 text-sm"><option value="">Select step</option>@foreach($steps as $step)<option value="{{ $step->value }}">{{ $step->label }}</option>@endforeach</select></td>
                        <td class="p-2"><input type="text" inputmode="decimal" x-model="row.monthly_salary" :aria-label="'Monthly salary for row ' + (index + 1)" class="h-9 w-36 rounded-lg border-slate-300 text-right text-sm"></td>
                        <td class="max-w-xs p-3"><span x-show="!row.errors.length" class="text-xs font-semibold text-green-700">Ready</span><template x-for="error in row.errors"><p class="text-xs text-red-700" x-text="error"></p></template></td>
                        <td class="p-3 text-center"><button type="button" @click="rows.splice(index, 1); dirty = true" :aria-label="'Remove row ' + (index + 1)" class="rounded-lg p-2 text-red-600 hover:bg-red-50"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button></td>
                    </tr></template><tr x-show="!rows.length"><td colspan="7" class="p-8 text-center text-slate-500">No rates to import.</td></tr></tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3"><p class="text-xs text-slate-500" x-text="dirty ? 'Check records after editing.' : 'Existing rates stay unchanged. New rates become active after saving.'"></p><div class="flex gap-2">
                <button type="submit" name="intent" value="check" :disabled="!rows.length" class="rounded-lg border border-slate-300 px-4 py-2.5 text-xs font-bold text-blue-900 disabled:opacity-50">Check Records</button>
                <button type="submit" name="intent" value="save" @disabled($hasErrors) :disabled="dirty || !rows.length || rows.some(row => row.errors.length)" class="rounded-lg bg-blue-900 px-4 py-2.5 text-xs font-bold text-white disabled:cursor-not-allowed disabled:opacity-50">Save Salary Rates</button>
            </div></div>
        </form>
        <form method="POST" action="{{ route('utilities.salary-rates.import.cancel') }}">@csrf @method('DELETE')<button class="text-sm font-semibold text-slate-500 hover:text-red-600">Cancel Import</button></form>
    </div>
</x-app-layout>
