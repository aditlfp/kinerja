<style>
    #bulk-names {--ink:#142e47;--muted:#52677b;--line:#d9e3ea;--green:#08704e;--mint:#e5f6ee;--blue:#2057ad;
        width:min(100%,1000px);margin:auto;color:var(--ink);font:15px/1.5 Figtree,system-ui,sans-serif}
    #bulk-names * {box-sizing:border-box}
    #bulk-names [hidden] {display:none!important}
    #bulk-names h1 {font-size:clamp(24px,3vw,32px);font-weight:800;letter-spacing:-.03em;margin:12px 0 2px}
    #bulk-names h2 {font-size:19px;font-weight:750;line-height:1.35}
    #bulk-names .bn-note {font-size:14px;color:var(--muted);margin:5px 0;overflow-wrap:anywhere}
    #bulk-names .bn-back {color:var(--blue);font-weight:650;font-size:14px}
    #bulk-names .bn-panel {background:white;border:1px solid var(--line);border-radius:16px;padding:clamp(16px,3vw,30px);box-shadow:0 4px 15px #142e4706;margin-top:18px;min-width:0}
    #bulk-names .bn-flow {display:flex;list-style:none;padding:0;margin:22px 0 0;gap:8px}
    #bulk-names .bn-flow li {flex:1;display:flex;align-items:center;gap:9px;color:var(--muted);font-size:14px;font-weight:650;border-bottom:3px solid var(--line);padding:0 0 12px}
    #bulk-names .bn-flow b {display:grid;place-items:center;flex:none;width:26px;height:26px;background:#e8eef5;border-radius:50%}
    #bulk-names .bn-flow li[aria-current],#bulk-names .bn-flow li.done {border-color:var(--green);color:var(--green)}
    #bulk-names .bn-flow li[aria-current] b {color:white;background:var(--green)}
    #bulk-names .bn-flow .done b {background:var(--mint)}
    #bulk-names .bn-grid {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px;align-items:center}
    #bulk-names .bn-drop {position:relative;text-align:center;background:#f4fbf8;border:2px dashed #8bbda9;border-radius:14px;padding:32px 12px;color:var(--green);display:grid;justify-items:center;gap:6px;overflow-wrap:anywhere}
    #bulk-names .bn-drop:hover,#bulk-names .bn-drop:focus-within {background:var(--mint);border-color:var(--green)}
    #bulk-names .bn-drop input {position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer}
    #bulk-names .bn-button {display:inline-flex;align-items:center;justify-content:center;gap:8px;background:var(--green);color:white;border:0;border-radius:9px;padding:12px 20px;font-weight:700;cursor:pointer}
    #bulk-names .bn-button:hover {filter:brightness(.92)}
    #bulk-names :focus-visible {outline:3px solid var(--blue);outline-offset:3px}
    #bulk-names .bn-line {display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px}
    #bulk-names .bn-bottom {margin-top:16px;padding-top:12px;border-top:1px solid var(--line)}
    #bulk-names .bn-scroll {overflow:auto;border:1px solid var(--line);border-radius:10px;margin:14px 0;max-height:48vh}
    #bulk-names table {border-collapse:collapse;width:100%;text-align:left;font-size:14px;overflow:visible}
    #bulk-names th,#bulk-names td {padding:8px 12px;border-bottom:1px solid var(--line);vertical-align:middle}
    #bulk-names th,#bulk-names .bn-row {background:#f2f6fa;color:var(--muted);font-size:13px;font-weight:650}
    #bulk-names .bn-sheet td {border-right:1px solid var(--line);max-width:240px;white-space:nowrap;text-overflow:ellipsis;overflow:hidden}
    #bulk-names .bn-sheet th,#bulk-names .bn-row {text-align:center;font-family:ui-monospace,monospace}
    #bulk-names .bn-sheet tr:last-child td {border-bottom:0}
    #bulk-names .bn-sheet tr.chosen td {background:var(--mint);color:var(--green);font-weight:750}
    #bulk-names .bn-sheet tr.chosen td:first-child {background:var(--green);color:white}
    #bulk-names .bn-sheet tr[data-number] {cursor:pointer}
    #bulk-names .bn-sheet tr[data-number]:hover {outline:2px solid var(--green);outline-offset:-2px}
    #bulk-names select {display:block;border:1px solid #b2c3d1;border-radius:9px;width:100%;min-height:46px;padding:10px 36px 10px 12px;background-color:white;color:var(--ink);font-weight:600;font-size:15px;margin:6px 0}
    #bulk-names .bn-label {display:block;font-size:14px;font-weight:700;min-width:0}
    #bulk-names .bn-file {display:flex;align-items:center;gap:10px;min-width:0;overflow-wrap:anywhere}
    #bulk-names .bn-file svg {color:var(--green);flex:none}
    #bulk-names summary {cursor:pointer;font-weight:700;color:var(--blue)}
    #bulk-names .bn-example {font-size:13px;color:var(--muted);display:block;font-weight:500;overflow-wrap:anywhere}
    @media(max-width:760px){
        #bulk-names .bn-grid {grid-template-columns:minmax(0,1fr);gap:16px}
        #bulk-names .bn-button {width:100%}
        #bulk-names .bn-flow li {flex-direction:column;gap:4px;font-size:12px;text-align:center}
        #bulk-names .bn-drop {padding:18px 10px}
        #bulk-names .bn-sheet td {padding:8px;max-width:155px}
    }
</style>
