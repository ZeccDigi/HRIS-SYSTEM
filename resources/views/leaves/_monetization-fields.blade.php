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
        },
        get activeOptionMeta() {
            return this.monetizationOptionsMap[this.monetizationBasis] || this.info?.monetization?.[this.monetizationBasis] || {};
        },
        get monetizationDaysWarning() {
            if (!this.monetization || this.monetizationDays === '' || this.monetizationDays === null) return '';
            const days = Number(this.monetizationDays);
            const balance = Number(this.info?.monetization?.balance ?? this.info?.balance ?? 0);
            const r = this.activeRule || {};
            const minBalance = Number(r.min_balance || 0);
            const minDays = Number(r.min_days || 0);
            const minRetained = Number(r.min_retained || 0);
            const maxAnnual = Number(r.max_annual || 0);
            const minPercent = Number(r.min_percent || 0);
            const annualUsed = Number(this.activeOptionMeta?.annual_used || 0);
            const combinedVlSl = Number(this.info?.monetization?.combined_vl_sl ?? balance);

            if (!Number.isFinite(days) || days <= 0) {
                return 'Enter a valid number of days greater than 0.';
            }
            if (days > balance + 0.0001) {
                return `The requested days exceed your available credits (${balance.toFixed(3)}).`;
            }
            if (minBalance > 0 && balance < minBalance) {
                return `This monetization option requires at least ${minBalance} available credits.`;
            }
            if (minDays > 0 && days < minDays) {
                return `This monetization option requires at least ${minDays} days requested.`;
            }
            if (minRetained > 0 && (balance - days) < minRetained) {
                const maxAllowed = Math.max(0, balance - minRetained);
                return `At least ${minRetained} credits must be retained after monetization (max ${maxAllowed.toFixed(3)} days).`;
            }
            if (maxAnnual > 0 && (annualUsed + days) > maxAnnual) {
                const remainingAnnual = Math.max(0, maxAnnual - annualUsed);
                return `Exceeds the ${maxAnnual}-day annual limit (remaining: ${remainingAnnual.toFixed(3)} days).`;
            }
            if (minPercent > 0 && combinedVlSl > 0) {
                const minPercentDays = combinedVlSl * (minPercent / 100);
                if (days + 0.0001 < minPercentDays) {
                    return `Must cover at least ${minPercent}% of combined VL + SL credits (min ${minPercentDays.toFixed(3)} days).`;
                }
            }
            return '';
        }
    }"
    class="mt-4 space-y-4 rounded-xl border border-blue-100 bg-blue-50/60 p-4"
>
    <legend class="px-1 text-sm font-bold text-blue-900">Monetization of Leave Credits</legend>
    <p class="text-sm text-slate-700">
        Available for monetization:
        <strong x-text="Number(info?.monetization?.balance ?? info?.balance ?? 0).toFixed(3) + ' days'"></strong>
        <span x-show="Number(info?.balance ?? 0) > Number(info?.monetization?.balance ?? info?.balance ?? 0) + 0.0001"
              x-cloak
              class="text-xs text-slate-500"
              x-text="`(${Number(info?.balance ?? 0).toFixed(3)} balance − ${(Number(info?.balance ?? 0) - Number(info?.monetization?.balance ?? 0)).toFixed(3)} pending)`"></span>
    </p>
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
            <input id="monetization_days" name="monetization_days" type="number" min="0.001" step="0.001" x-model="monetizationDays" :required="monetization"
                   :class="monetizationDaysWarning ? 'border-red-500 focus:border-red-500 focus:ring-red-500' : 'border-slate-300'"
                   class="w-full rounded-lg text-sm">
            <p x-show="monetizationDaysWarning" x-text="monetizationDaysWarning" role="alert" class="mt-1 text-xs font-semibold text-red-600"></p>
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
