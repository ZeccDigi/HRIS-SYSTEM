<div class="space-y-2">
    <style>
        .employee-create-form label { font-size: 12px; line-height: 18px; }
        .employee-create-form input:not([type="hidden"]),
        .employee-create-form select { height: 38px; padding: 7px 10px; font-size: 13px; line-height: 22px; }
        .employee-create-form p { font-size: 11px; line-height: 17px; }
        .employee-create-form button { min-height: 36px; font-size: 12px; }
        .employee-create-form input + span { padding-left: 12px; padding-right: 12px; font-size: 12px; }
    </style>
    <x-page-action href="{{ route('employees.index') }}" />
    <div>
    <nav aria-label="Employee entry" class="inline-flex rounded-xl border border-gray-100 bg-white p-1 shadow-sm">
        <a href="{{ route('employees.create') }}" data-employee-entry-tab @if(!request()->routeIs('employees.bulk.*')) aria-current="page" @endif
            class="rounded-lg px-4 py-2 text-sm font-semibold transition {{ !request()->routeIs('employees.bulk.*') ? 'bg-indigo-100 text-indigo-700' : 'text-gray-500 hover:text-gray-700' }}">Add Employee</a>
        @if(in_array(strtolower(auth()->user()->role), ['admin', 'hrstaff'], true))
            <a href="{{ route('employees.bulk.index') }}" data-employee-entry-tab @if(request()->routeIs('employees.bulk.*')) aria-current="page" @endif
                class="rounded-lg px-4 py-2 text-sm font-semibold transition {{ request()->routeIs('employees.bulk.*') ? 'bg-indigo-100 text-indigo-700' : 'text-gray-500 hover:text-gray-700' }}">Add Employee List</a>
        @endif
    </nav>
    </div>
</div>

@once
<script>
    (() => {
        const tabPages = new Set([
            @js(route('employees.create')),
            @js(route('employees.bulk.index')),
        ]);
        const pageCache = new Map();

        const fetchEntryPage = async (url) => {
            const pageUrl = new URL(url, window.location.origin).href;
            if (!pageCache.has(pageUrl)) {
                pageCache.set(pageUrl, fetch(pageUrl, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                }).then(async response => {
                    if (!response.ok) throw new Error('Unable to load employee entry form.');
                    const documentPage = new DOMParser().parseFromString(await response.text(), 'text/html');
                    const content = documentPage.getElementById('employee-entry-content');
                    if (!content) throw new Error('Employee entry form was not found.');
                    return { content, title: documentPage.title };
                }).catch(error => {
                    pageCache.delete(pageUrl);
                    throw error;
                }));
            }
            return pageCache.get(pageUrl);
        };

        window.switchEmployeeEntry = async (event, replaceHistory = false, selectedLink = null) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button > 0) return;
            event.preventDefault();

            const link = selectedLink || event.currentTarget?.closest?.('[data-employee-entry-tab]') || event.target?.closest?.('[data-employee-entry-tab]');
            if (!link?.href) return;
            const url = new URL(link.href, window.location.origin).href;
            if (window.location.href === url) return;

            const current = document.getElementById('employee-entry-content');
            if (!current || current.dataset.loading === 'true') return;
            current.dataset.loading = 'true';
            current.classList.add('pointer-events-none', 'opacity-50');

            try {
                const { content, title } = await fetchEntryPage(url);
                const next = document.importNode(content, true);
                current.replaceWith(next);
                if (window.Alpine) window.Alpine.initTree(next);
                document.title = title;
                if (replaceHistory) history.replaceState({}, '', url); else history.pushState({}, '', url);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            } catch (error) {
                window.location.assign(url);
            }
        };

        document.addEventListener('click', event => {
            const link = event.target.closest('[data-employee-entry-tab]');
            if (link) window.switchEmployeeEntry(event, false, link);
        });
        document.addEventListener('pointerenter', event => {
            const link = event.target.closest('[data-employee-entry-tab]');
            if (link) fetchEntryPage(link.href).catch(() => {});
        }, true);
        window.addEventListener('popstate', () => {
            const url = window.location.href;
            if (tabPages.has(url)) {
                const link = document.querySelector(`[data-employee-entry-tab][href="${CSS.escape(url)}"]`);
                if (link) window.switchEmployeeEntry({ currentTarget: link, preventDefault() {}, button: 0, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false }, true);
            }
        });
    })();
</script>
@endonce

