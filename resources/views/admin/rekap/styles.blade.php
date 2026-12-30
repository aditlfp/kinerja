@push('styles')
<style>
    .admin-content:has(.admin-recap) { min-width: 0; }
    .legacy-admin > .admin-recap {
        --recap-line: var(--md-sys-color-surface-container-highest);
        container: recap / inline-size;
        background: transparent;
        box-shadow: none;
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1.25rem;
        width: 100%;
        padding-block: .5rem;
        color: var(--md-sys-color-on-surface);
        overflow-wrap: anywhere;
    }
    .recap-panel {
        background: var(--md-sys-color-surface);
        border-radius: var(--md-shape-card);
        border: 1px solid var(--recap-line);
    }
    .recap-heading, .recap-contact, .recap-actions, .recap-fields, .recap-back,
    .recap-nav, .recap-nav a, .recap-stats > div {
        display: flex;
        align-items: center;
        gap: .75rem;
    }
    .recap-heading { justify-content: space-between; flex-wrap: wrap; }
    .recap-heading > div { min-width: 0; flex: 1 1 15rem; }
    .admin-recap h2 { font-size: 1.125rem; font-weight: 600; }
    .admin-recap h3 { font-size: .975rem; font-weight: 600; }
    .recap-heading p, .recap-row p, .recap-stats p, .recap-fields label {
        color: var(--md-sys-color-on-surface-variant);
        font-size: .875rem;
    }
    .recap-actions { gap: .5rem; flex-wrap: wrap; }
    .recap-search { flex-wrap: nowrap; min-width: min(100%, 32rem); }
    .recap-search > .relative { flex: 1 1 22rem; min-width: 0; }
    .recap-search .m3-btn { flex: none; white-space: nowrap; }
    .recap-directory, .recap-export, .recap-panel.recap-fields { padding: 1.25rem; }
    .recap-directory form { flex: 1 1 20rem; max-width: 28rem; }
    .recap-directory input { min-width: 8rem; flex: 1; }
    .recap-export h2 { margin-bottom: .875rem; }
    .recap-fields { align-items: end; flex-wrap: wrap; }
    .recap-fields label { display: grid; grid-template-columns: minmax(0,1fr); gap: .375rem; flex: 1 1 11rem; }
    .recap-fields :is(input, select) { min-width: 0; }
    .recap-row, .recap-columns {
        display: grid;
        grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr) minmax(9rem, .65fr) 15rem;
        align-items: center;
        gap: 1rem;
        padding: .875rem 1.25rem;
        border-top: 1px solid var(--recap-line);
    }
    .recap-columns {
        background: var(--md-sys-color-surface-container-low);
        color: var(--md-sys-color-on-surface-variant);
        font-size: .8125rem;
        font-weight: 600;
    }
    .recap-columns span:last-child { text-align: right; padding-right: 1rem; }
    .recap-row > .recap-actions { justify-content: end; }
    .recap-phone { font-variant-numeric: tabular-nums; }
    .recap-row:hover, .recap-nav a:hover, .recap-notice:hover { background: var(--md-sys-color-surface-container-low); }
    .recap-row:last-child { border-radius: 0 0 var(--md-shape-card) var(--md-shape-card); }
    .recap-contact { flex: 1; min-width: 0; }
    .recap-avatar, .recap-stats .material-symbols-outlined {
        display: grid;
        place-items: center;
        flex: none;
        width: 2.625rem;
        height: 2.625rem;
        border-radius: 50%;
        background: var(--md-sys-color-primary-container);
        color: var(--md-sys-color-on-primary-container);
    }
    .recap-title {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: .375rem 1rem;
        align-items: center;
        padding: 1rem 1.25rem;
    }
    .recap-title h1 {
        font-size: clamp(1.125rem, 2.25cqi, 1.375rem);
        font-weight: 600;
        line-height: 1.35;
        letter-spacing: -.015em;
    }
    .recap-back {
        grid-column: 1 / -1;
        justify-self: start;
        gap: .375rem;
        color: var(--md-sys-color-primary);
        font-size: .875rem;
    }
    .recap-back:hover { text-decoration: underline; }
    .recap-back span, .recap-nav span { font-size: 1.25rem; }
    .recap-nav { gap: .375rem; flex-wrap: wrap; }
    .recap-nav a {
        padding: .75rem 1rem;
        border-radius: var(--md-shape-pill);
        color: var(--md-sys-color-on-surface-variant);
        font-size: .875rem;
        font-weight: 600;
    }
    .recap-detail .recap-nav {
        border-top: 1px solid var(--recap-line);
        padding-inline: 1.25rem;
        gap: .5rem;
        flex-wrap: nowrap;
    }
    .recap-detail .recap-nav a {
        position: relative;
        border-radius: 0;
        padding: 1rem .875rem;
        gap: .5rem;
        white-space: nowrap;
    }
    .recap-detail .recap-nav a[aria-current] { color: var(--md-sys-color-primary); }
    .recap-detail .recap-nav a[aria-current]::after {
        content: "";
        position: absolute;
        inset: auto .5rem 0;
        height: 3px;
        border-radius: 3px 3px 0 0;
        background: currentColor;
    }
    .recap-switch { display: none; }
    @container recap (max-width: 52rem) {
        .recap-detail .recap-nav { display: none; }
        .recap-switch {
            display: grid;
            align-items: center;
            grid-template-columns: auto minmax(0, 1fr);
            gap: .75rem;
            padding: 1rem 1.25rem;
            border-top: 1px solid var(--recap-line);
            font-size: .875rem;
            font-weight: 600;
        }
    }
    @container recap (max-width: 36rem) {
        .recap-title, .recap-switch { grid-template-columns: minmax(0,1fr); padding: 1rem; }
        .recap-title .recap-actions { margin-top: .5rem; }
        .recap-title .m3-btn { padding-inline: .625rem; white-space: nowrap; }
        .recap-title .m3-btn:first-child { flex: 1.5; }
    }
    .admin-recap .recap-dialog { padding: 1.25rem; overflow-y: auto; }
    .recap-dialog .recap-heading { margin-bottom: 1rem; flex-wrap: nowrap; }
    .recap-dialog .recap-nav { display: grid; gap: .5rem; }
    .recap-dialog .recap-nav a, .recap-notice {
        background: var(--md-sys-color-surface);
        border-radius: var(--md-shape-field);
        padding: 1rem;
    }
    .recap-dialog .recap-nav a:hover, .recap-notice:hover { background: var(--md-sys-color-primary-container); }
    .recap-dialog .recap-nav a::after { content: '›'; margin-left: auto; font-size: 1.25rem; }
    .recap-notice { display: block; margin-top: .5rem; }
    .recap-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .recap-stats > div { padding: 1.125rem; }
    .recap-stats strong { font-size: 1.25rem; font-weight: 600; }
    .admin-recap #paginationContainer { margin-top: 0; flex-wrap: wrap; overflow-x: auto; }
    @container recap (max-width: 64rem) {
        .recap-columns { display: none; }
        .recap-row {
            grid-template-columns: minmax(0, 1fr) auto;
            gap: .125rem .75rem;
        }
        .recap-row > .recap-actions { grid-column: 2; grid-row: 1 / 4; }
        .recap-email, .recap-phone { grid-column: 1; padding-left: 3.375rem; }
        .recap-export .recap-fields { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); }
        .recap-export .recap-actions { grid-column: 1 / -1; justify-content: end; }
        .recap-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @container recap (max-width: 40rem) {
        .admin-recap > header { flex-direction: column; align-items: stretch; }
        .admin-recap > header > div { flex: auto; }
        .admin-recap > header .m3-btn { flex: 1; }
        .recap-directory, .recap-export, .recap-panel.recap-fields, .recap-row { padding: 1rem; }
        .recap-directory form { max-width: none; flex-basis: 100%; }
        .recap-search { overflow-x: auto; }
        .recap-search > .relative { flex-basis: 18rem; }
        .recap-row, .recap-export .recap-fields { grid-template-columns: minmax(0,1fr); }
        .recap-row > .recap-actions { grid-area: auto; margin-top: .75rem; }
        .recap-row > .recap-actions > button:last-child, .recap-export button, .recap-fields > button { flex: 1; }
        .recap-email, .recap-phone { padding-left: 0; }
        .recap-contact { margin-bottom: .375rem; }
        .recap-avatar { height: 2rem; width: 2rem; }
        .recap-stats > div { padding: .875rem; }
        .recap-stats .material-symbols-outlined { display: none; }
        .recap-nav a { padding: .625rem; gap: .375rem; }
        .recap-fields label { flex-basis: 100%; }
    }
</style>
@endpush
