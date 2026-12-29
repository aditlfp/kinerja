@if (!empty($recapReminder))
    <dialog id="recap-reminder" aria-labelledby="recap-title" aria-describedby="recap-description"
        data-account="{{ $recapReminder['account'] }}" data-date="{{ $recapReminder['date'] }}">
        <form method="dialog">
            <header>
                <h2 id="recap-title" tabindex="-1" autofocus>Rekap {{ $recapReminder['period'] }}</h2>
                <button aria-label="Tutup" class="recap-close">&times;</button>
            </header>
            <p id="recap-description">{{ $recapReminder['message'] }}</p>
            @if ($recapReminder['deadline'])
                <div class="recap-limit">
                    <span>Batas pengajuan</span>
                    <strong>{{ $recapReminder['deadline'] }}&nbsp;WIB</strong>
                </div>
            @endif
            <a href="{{ route('index.rekap.data.leader') }}">Buka Data Rekap</a>
            <button value="today" class="recap-dismiss">Jangan tampilkan lagi hari ini</button>
        </form>
    </dialog>
    <style>
        #recap-reminder {
            box-sizing: border-box;
            margin: auto;
            width: min(420px, calc(100% - 32px));
            max-height: calc(100dvh - 40px);
            overflow-y: auto;
            overscroll-behavior: contain;
            padding: 16px 20px 10px;
            border: 0;
            border-radius: 16px;
            background: white;
            color: #1f2937;
            box-shadow: 0 6px 20px rgb(0 0 0 / 10%);
        }
        #recap-reminder::backdrop { background: rgb(15 23 42 / 42%); }
        #recap-reminder header { display: flex; align-items: center; gap: 4px; margin-right: -10px; }
        #recap-reminder h2 { flex: 1; margin: 0; font-size: 1.3125rem; line-height: 1.25; letter-spacing: -.025em; font-weight: 750; }
        #recap-reminder button { cursor: pointer; color: #475569; background: transparent; border: 0; padding: 0; }
        #recap-reminder .recap-close { flex: none; width: 44px; height: 44px; font-size: 24px; line-height: 1; }
        #recap-reminder p { margin: 8px 0 0; font-size: .9375rem; line-height: 1.5; color: #475569; }
        #recap-reminder .recap-limit { margin-top: 18px; padding-top: 14px; border-top: 1px solid #e5e7eb; }
        #recap-reminder .recap-limit span { color: #475569; font-size: .8125rem; }
        #recap-reminder .recap-limit strong { display: block; margin-top: 3px; font-size: 1rem; line-height: 1.4; font-weight: 700; }
        #recap-reminder a, #recap-reminder .recap-dismiss {
            display: flex; align-items: center; justify-content: center; width: 100%; min-height: 48px;
            text-align: center; line-height: 1.35; font-size: .875rem; font-weight: 600;
        }
        #recap-reminder a { margin-top: 22px; background: #2452dd; color: white; border-radius: 10px; text-decoration: none; }
        #recap-reminder a:hover { background: #173faf; }
        #recap-reminder .recap-dismiss { margin-top: 4px; }
        #recap-reminder .recap-dismiss:hover { text-decoration: underline; }
        #recap-reminder h2:focus { outline: none; }
        #recap-reminder :is(a,button):focus-visible { outline: 2px solid #2452dd; outline-offset: 1px; }
    </style>
    <script>
        (() => {
            const modal = document.getElementById('recap-reminder');
            const key = 'recap-dismissed-' + modal.dataset.account;
            try { if (localStorage.getItem(key) === modal.dataset.date) return; } catch {}
            modal.addEventListener('close', () => {
                if (modal.returnValue === 'today') {
                    try { localStorage.setItem(key, modal.dataset.date); } catch {}
                }
            });
            modal.showModal();
        })();
    </script>
@endif
