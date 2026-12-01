@php($monetizationService = app(\App\Services\LeaveMonetizationService::class))
@php($monetizationConfig = $monetizationService->settings())
@php($monetizationBasisOptions = $monetizationService->options(true))
@php($monetizationRulesByBasis = $monetizationBasisOptions->mapWithKeys(fn ($opt) => [$opt->value => $opt->resolved_rules])->all())
@if(empty($monetizationRulesByBasis))
    @php($monetizationRulesByBasis = [
        'regular' => $monetizationService->rulesForBasis('regular'),
        'exceptional' => $monetizationService->rulesForBasis('exceptional'),
    ])
@endif
<fieldset
    x-show="monetization"
    :disabled="!monetization"
    x-cloak
    x-data="{
        rulesByBasis: {{ Js::from($monetizationRulesByBasis) }},
        get activeRule() {
            return this.rulesByBasis[this.monetizationBasis] || Object.values(this.rulesByBasis)[0] || { allowed_leave: 'vl_only', factor: '{{ \App\Services\LeaveMonetizationService::FACTOR }}', min_balance: 15, min_days: 10, min_retained: 5, max_annual: 30, min_percent: 0, requires_attachment: false };
        },
        get activeFactor() {
            return Number(this.activeRule?.factor || {{ (float) $monetizationConfig['factor'] }});
        },
        get ruleSummary() {
            const r = this.activeRule || {};
            const parts = [];
            if (r.allowed_leave === 'vl_only') parts.push('Vacation Leave only');
            else if (r.allowed_leave === 'vl_sl_exhaust_vl') parts.push('VL or SL (VL must be exhausted before SL)');
            else parts.push('Vacation or Sick Leave');
            if (Number(r.min_balance) > 0) parts.push(`min ${r.min_balance} available credits`);
            if (Number(r.min_days) > 0) parts.push(`min ${r.min_days} days requested`);
            if (Number(r.min_retained) > 0) parts.push(`${r.min_retained} days retained`);
            if (Number(r.max_annual) > 0) parts.push(`up to ${r.max_annual} days/year`);
            if (Number(r.min_percent) > 0) parts.push(`at least ${r.min_percent}% of combined VL + SL`);
            if (r.requires_attachment) parts.push('supporting letter PDF required');
            return parts.join(' · ') + '.';
        }
    }"
    class="mt-4 space-y-4 rounded-xl border border-blue-100 bg-blue-50/60 p-4"
>
    <legend class="px-1 text-sm font-bold text-blue-900">Monetization of Leave Credits</legend>
    <p class="text-sm text-slate-700">Current credits: <strong x-text="Number(info?.monetization?.balance ?? info?.balance ?? 0).toFixed(3) + ' days'"></strong></p>
    <div>
        <label class="mb-1 block text-sm font-semibold" for="monetization_basis">Monetization basis</label>
        <select id="monetization_basis" name="monetization_basis" x-model="monetizationBasis" class="w-full rounded-lg border-slate-300 text-sm">
            @forelse($monetizationBasisOptions as $basisOption)
                <option value="{{ $basisOption->value }}" :disabled="!basisAvailable({{ Js::from($basisOption->value) }})">{{ $basisOption->label }}</option>
            @empty
                <option value="regular" :disabled="!basisAvailable('regular')">{{ $monetizationConfig['regular_label'] }}</option>
                <option value="exceptional" :disabled="!basisAvailable('exceptional')">{{ $monetizationConfig['exceptional_label'] }}</option>
            @endforelse
        </select>
        <p class="mt-1 text-xs text-slate-600" x-text="ruleSummary"></p>
        <x-input-error :messages="$errors->get('monetization_basis')" />
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm font-semibold" for="monetization_days">Days to monetize</label>
            <input id="monetization_days" name="monetization_days" type="number" min="0.001" step="0.001" x-model="monetizationDays" :required="monetization" class="w-full rounded-lg border-slate-300 text-sm">
            <x-input-error :messages="$errors->get('monetization_days')" />
        </div>
        <div>
            <label class="mb-1 block text-sm font-semibold" for="monetization_salary">Highest monthly salary received (₱)</label>
            <input id="monetization_salary" type="text" :value="monetizationSalary === '' || monetizationSalary == null ? '' : Number(monetizationSalary).toLocaleString('en-PH', { maximumFractionDigits: 2 })" readonly class="w-full rounded-lg border-slate-300 bg-slate-50 text-sm">
            <input name="monetization_salary" type="hidden" :value="monetizationSalary">
            @if($monetizationSalarySource)
                <p class="mt-1 text-xs text-slate-600">{{ collect([$monetizationSalarySource['grade'], $monetizationSalarySource['step'], $monetizationSalarySource['year'] ? $monetizationSalarySource['year'] : null])->filter()->implode(' · ') }}</p>
            @else
                <p role="status" class="mt-1 text-xs text-amber-700">No salary recorded in the PDS</p>
            @endif
            <x-input-error :messages="$errors->get('monetization_salary')" />
        </div>
    </div>
    <div class="grid gap-3 rounded-lg border border-blue-100 bg-white p-3 sm:grid-cols-2">
        <div><p class="text-xs text-slate-500">Estimated gross amount</p><p class="font-bold text-blue-900" x-text="(Number(monetizationSalary || 0) * Number(monetizationDays || 0) * activeFactor).toLocaleString('en-PH', { style: 'currency', currency: 'PHP' })"></p></div>
        <div><p class="text-xs text-slate-500">Estimated remaining credits</p><p class="font-bold" x-text="Math.max(0, Number(info?.monetization?.balance ?? info?.balance ?? 0) - Number(monetizationDays || 0)).toFixed(3) + ' days'"></p></div>
    </div>
    <p class="text-xs text-slate-600" x-text="`Salary × days × ${activeRule.factor || '{{ $monetizationConfig['factor'] }}'}. Amount is subject to HR verification and approval. Credits are deducted after final approval.`"></p>
</fieldset>
