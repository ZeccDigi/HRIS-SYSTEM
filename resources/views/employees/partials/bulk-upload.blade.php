<section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-bold text-slate-900">Upload employee list</h2>
        <a href="{{ route('employees.bulk.template') }}" class="text-xs font-bold text-blue-800 hover:underline">Download Excel template</a>
    </div>
    <form id="bulk-upload-form" method="POST" action="{{ route('employees.bulk.preview') }}" enctype="multipart/form-data"
        x-data="{ filename: @js($currentFilename ?? ''), dragging: false, loading: false, error: '',
            choose(files) {
                if (!files || !files.length || this.loading) return;
                const file = files[0];
                this.error = '';
                if (!/\.(xlsx|pdf)$/i.test(file.name)) { this.error = 'Choose an XLSX or PDF file.'; return; }
                const limitMb = /\.pdf$/i.test(file.name) ? 20 : 5;
                if (file.size > limitMb * 1024 * 1024) { this.error = 'Choose a file no larger than ' + limitMb + ' MB.'; return; }
                const transfer = new DataTransfer();
                transfer.items.add(file);
                this.$refs.file.files = transfer.files;
                this.filename = file.name;
                this.loading = true;
                this.$refs.upload.requestSubmit();
            }
        }" x-ref="upload">
        @csrf
        <label for="employee-import-file" tabindex="0" role="button" aria-label="Upload or replace employee list"
            @keydown.enter.prevent="if (!loading) $refs.file.click()" @keydown.space.prevent="if (!loading) $refs.file.click()"
            @dragover.prevent="if (!loading) dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="dragging = false; choose($event.dataTransfer.files)"
            class="flex min-h-24 cursor-pointer flex-wrap items-center gap-4 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 px-5 py-4 transition focus-within:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-200"
            :class="{ 'border-blue-500 bg-blue-50': dragging, 'pointer-events-none opacity-70': loading }">
            <svg class="h-8 w-8 shrink-0 text-blue-800" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16V4m0 0L7 9m5-5 5 5M5 15v4a1 1 0 001 1h12a1 1 0 001-1v-4"/></svg>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-semibold text-slate-800" x-text="loading ? 'Opening employee list…' : (filename || 'Click to upload or drag and drop')"></span>
                <span class="mt-1 block text-xs text-slate-500">PDF · Max 20 MB / XLSX · Max 5 MB</span>
            </span>
            <span class="shrink-0 rounded-lg bg-blue-800 px-4 py-2 text-xs font-bold text-white" x-text="filename ? 'Change file' : 'Choose file'"></span>
            <input id="employee-import-file" x-ref="file" name="file" type="file" accept=".xlsx,.pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/pdf"
                class="sr-only" required @change="choose($event.target.files)">
        </label>
        <p x-show="error" x-text="error" x-cloak role="alert" class="mt-2 text-xs text-red-700"></p>
    </form>
</section>

