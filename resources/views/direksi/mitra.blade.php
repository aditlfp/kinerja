<x-app-layout>
    @section('title', 'Mitra')
    <section class="mx-auto max-w-6xl px-4 pb-10 pt-5 text-slate-800 sm:px-7 sm:pt-9" id="partner-directory">
        <div class="mb-6 flex items-center gap-3">
            <a href="{{ route('dashboard.index') }}" aria-label="Kembali ke dashboard"
                class="grid size-11 shrink-0 place-items-center rounded-2xl bg-white text-xl shadow-xs ring-1 ring-slate-200 hover:text-blue-700">
                <i class="ri-arrow-left-line"></i>
            </a>
            <div>
                <p class="text-xs font-semibold tracking-widest text-blue-700">DIREKSI</p>
                <h1 class="text-2xl font-bold tracking-tight">Kontrak mitra</h1>
            </div>
        </div>
        <form role="search" action="{{ route('direksi.mitra') }}" class="mb-4 flex gap-2">
            <input type="hidden" name="status" value="{{ $filter }}">
            <label class="flex min-w-0 flex-1 items-center rounded-xl bg-white pl-4 shadow-xs ring-1 ring-slate-200 focus-within:ring-2 focus-within:ring-blue-500">
                <i class="ri-search-line text-lg text-slate-500"></i>
                <input name="q" type="search" maxlength="80" value="{{ $search }}" aria-label="Cari nama mitra" placeholder="Cari nama mitra"
                    class="h-12 min-w-0 flex-1 rounded-xl border-0 bg-transparent text-base placeholder:text-slate-400 focus:ring-0">
            </label>
            <button class="rounded-xl bg-blue-600 px-5 font-semibold text-white hover:bg-blue-700">Cari</button>
        </form>
        <div id="partner-results" aria-live="polite" class="transition-opacity aria-busy:opacity-60">
            @include('direksi.mitra-results')
        </div>
    </section>
    <script>
        (() => {
            const root = document.getElementById('partner-directory');
            const form = root.querySelector('form');
            const results = root.querySelector('#partner-results');
            const input = form.elements.q;
            let timer, pending;
            async function load(url, scroll = false) {
                clearTimeout(timer);
                pending?.abort();
                const request = pending = new AbortController();
                results.setAttribute('aria-busy', 'true');
                try {
                    const response = await fetch(url, {
                        signal: request.signal,
                        headers: {'X-Requested-With': 'XMLHttpRequest'}
                    });
                    if (!response.ok || response.redirected) throw new Error();
                    const html = await response.text();
                    if (request.signal.aborted) return;
                    results.innerHTML = html;
                    form.elements.namedItem('status').value = url.searchParams.get('status') || 'all';
                    input.value = url.searchParams.get('q') || '';
                    history.replaceState(null, '', url);
                    if (scroll) root.scrollIntoView({block: 'start'});
                } catch (error) {
                    if (!request.signal.aborted) location.assign(url);
                } finally {
                    if (pending === request) results.removeAttribute('aria-busy');
                }
            }
            function search() {
                const url = new URL(form.action);
                url.search = new URLSearchParams(new FormData(form));
                load(url);
            }
            input.addEventListener('input', () => {
                pending?.abort();
                clearTimeout(timer);
                timer = setTimeout(search, input.value ? 300 : 0);
            });
            form.addEventListener('submit', event => { event.preventDefault(); search(); });
            results.addEventListener('click', event => {
                const link = event.target.closest('a[href]');
                if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                const url = new URL(link.href);
                if (url.pathname !== location.pathname || url.origin !== location.origin) return;
                event.preventDefault();
                if (link.closest('nav[aria-label="Filter masa kontrak"]')) {
                    url.searchParams.set('q', input.value.trim());
                }
                load(url, url.searchParams.has('page'));
            });
        })();
    </script>
</x-app-layout>
