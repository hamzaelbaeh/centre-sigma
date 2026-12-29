{{-- Look of the month cards, shared by the student's card and the payments page. --}}
@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
.months-block { --navy:#081f52; margin-top:28px; scroll-margin-top:76px; font-family:Alexandria, Inter, sans-serif; text-align:right; }
.months-block .btn, .months-block input, .months-block select { font-family:inherit; }
.months-block .ltr-num { font-variant-numeric:tabular-nums; }
.months-block > h2 { margin:0 0 14px; font-size:21px; font-weight:700; color:var(--navy); }
/* two cards a row, always filled: with an odd number of months the newest one takes the whole row */
.months { display:grid; gap:18px; grid-template-columns:repeat(2,minmax(0,1fr)); }
.mc:first-child:nth-last-child(odd) { grid-column:1 / -1; }
.mc { container-type:inline-size; display:flex; flex-direction:column; }
.mc { padding:0; overflow:hidden; scroll-margin-top:76px; border-radius:16px; }
.mc-head { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:14px 24px; padding:16px 22px; background:var(--navy); }
.mc h3 { margin:0; font-size:19px; font-weight:700; color:#fff; }
.months-fold { grid-template-columns:minmax(0,1fr); gap:10px; }
.months + .months-fold { margin-top:18px; }
.months-fold .mc { display:block; }
.months-fold .mc-head { cursor:pointer; list-style:none; background:#fff; flex-wrap:nowrap; }
.months-fold .mc-head::-webkit-details-marker { display:none; }
.months-fold .mc-head:hover { background:#f8fafc; }
.months-fold .mc-head:focus-visible { outline:3px solid #93c5fd; outline-offset:-3px; }
.months-fold .mc-title { flex:1; }
.months-fold .mc-sum strong { color:var(--text); } .months-fold .mc-sum div { color:#64748b; } .months-fold h3 { color:var(--navy); }
.months-fold .mc[open] .mc-head { border-bottom:1px solid var(--border); }
.mc-arrow { flex:none; width:10px; height:10px; margin:0 6px; border:solid var(--navy); border-width:0 2.5px 2.5px 0; transform:rotate(45deg); }
.mc[open] .mc-arrow { transform:rotate(-135deg); }
.mc-title { display:flex; gap:8px 10px; flex-wrap:wrap; align-items:center; }
.mc-sum { display:flex; gap:26px; }
.mc-sum div { font-size:12.5px; color:#bfd3f7; }
.mc-sum strong { display:block; margin-top:3px; font-size:18px; font-weight:700; color:#fff; white-space:nowrap; }
.mc-sum .left strong { color:var(--gold); }
.tag { display:inline-block; padding:4px 11px; border-radius:999px; font-size:12px; font-weight:600; white-space:nowrap; }
.tag-on { background:#dcfce7; color:#166534; } .tag-stop { background:#ffedd5; color:#9a3412; } .tag-off { background:#e2e8f0; color:#334155; }
.tag-due { background:#fee2e2; color:#991b1b; } .tag-part { background:#fef3c7; color:#92400e; } .tag-hand { background:#dbeafe; color:#1e40af; }
.mc-body { padding:4px 22px 20px; display:flex; flex-direction:column; flex:1; }
.ml { display:grid; grid-template-columns:minmax(130px,1fr) repeat(2,minmax(140px,1fr)) minmax(100px,.7fr) minmax(150px,1fr) 185px; gap:16px; align-items:start; padding:18px 0; border-bottom:1px solid #e8edf4; font-size:14.5px; }
.ml-name, .ml-x { align-self:center; }
.ml-name { font-size:16px; } .ml-name strong { font-weight:700; }
.ml-l { display:block; font-size:12px; color:#64748b; margin-bottom:6px; }
.ml .form-input, .ml .form-select { width:100%; min-width:0; min-height:44px; font-size:14px; border-color:#94a3b8; }
.ml .form-input:disabled { background:#f8fafc; color:var(--text); opacity:1; }
.ml small.is-on { color:#15803d; font-weight:600; } .ml small.is-stop { color:#b45309; font-weight:600; }
.ml .btn { min-height:44px; }
.ml small { display:block; margin-top:5px; font-size:12px; color:#64748b; }
.ml-a strong { font-size:17px; font-weight:700; color:var(--navy); white-space:nowrap; }
.six { display:inline-flex; gap:3px; vertical-align:middle; }
.six b { width:9px; height:9px; border-radius:3px; background:#dbe3ee; }
.six[data-six="6"] b, .six[data-six="5"] b:nth-child(-n+5), .six[data-six="4"] b:nth-child(-n+4), .six[data-six="3"] b:nth-child(-n+3), .six[data-six="2"] b:nth-child(-n+2), .six[data-six="1"] b:first-child { background:#2563eb; }
.ml-skip { display:flex; gap:8px; align-items:center; font-size:13px; cursor:pointer; min-height:44px; }
.ml-skip input { width:18px; height:18px; flex:none; } .ml-skip small { margin-top:2px; font-size:11.5px; }
.ml.is-skip .ml-name, .ml.is-skip .ml-f { opacity:.55; } .ml.is-skip .six b { background:#dbe3ee !important; }
.months-block [hidden] { display:none !important; }
.mc-none { color:#64748b; padding:18px 0 4px; margin:0; }
.mc-note, .mc-pre { margin:16px 0 0; padding:14px 16px; border-radius:12px; font-size:14px; line-height:1.9; }
.mc-note { background:#fef9e7; color:#713f12; }
.mc-pre { background:#eff6ff; color:#1e3a8a; } .mc-pre div:first-child { font-size:16px; font-weight:700; }
.mc-pre.err { background:#fee2e2; color:#991b1b; }
.mc-act { display:flex; gap:10px; flex-wrap:wrap; margin-top:auto; padding-top:18px; align-items:center; }
.mc-act .btn { min-height:46px; padding-inline:20px; font-size:14px; }
.mc-total { display:flex; gap:10px; align-items:center; min-height:46px; padding:0 18px; border-radius:10px; background:#eef3fb; color:var(--navy); font-size:14px; }
.mc-total strong { font-size:18px; font-weight:700; white-space:nowrap; }
.mc-act form { margin:0; margin-inline-start:auto; }
@container (max-width:820px) {
 .ml { grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px 16px; }
 .ml-name { grid-column:1; } .ml-x { grid-column:2; grid-row:1; justify-self:end; }
 .ml-name:has(select) { grid-column:1 / -1; } .ml-name:has(select) ~ .ml-x { grid-column:1 / -1; grid-row:auto; }
 .ml-skip { min-height:32px; font-size:12.5px; }
}
@container (max-width:640px) { .mc-sum { width:100%; justify-content:space-between; gap:10px; } }
@container (max-width:480px) {
 .mc-head, .mc-body { padding-inline:16px; }
 .mc-sum strong { font-size:16px; }
 .months-fold .mc-head { flex-wrap:wrap; } .months-fold .mc-sum { order:3; }
 .mc-total { flex:1 1 100%; justify-content:space-between; }
 .mc-act .btn, .mc-act form { flex:1 1 100%; justify-content:center; } .mc-act form .btn { width:100%; }
}
@media (max-width:1100px) { .months { grid-template-columns:minmax(0,1fr); } }
</style>
@endpush
