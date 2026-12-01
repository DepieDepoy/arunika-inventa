<style>
    :root { --navy:#0b2447; --blue:#1f5fbf; --ink:#0f1b2d; --muted:#5b6b82; --line:#dbe3ef; --err:#dc2626; --ok:#16a34a; --warn:#d97706; }
    * { box-sizing:border-box; }
    body { margin:0; font-family:"Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color:var(--ink); background:#f3f6fb; -webkit-font-smoothing:antialiased; }
    .wrap { max-width:560px; margin:0 auto; padding:16px 16px 28px; min-height:100vh; display:flex; flex-direction:column; gap:14px; }
    .head { display:flex; gap:12px; align-items:center; background:linear-gradient(135deg,#0b2447,#1f5fbf); color:#fff; border-radius:18px; padding:16px; }
    .logo { width:48px; height:48px; object-fit:contain; background:#fff; border-radius:12px; padding:4px; flex:none; }
    .entity { font-weight:800; font-size:1.05rem; line-height:1.25; }
    .place { opacity:.85; font-size:.85rem; margin-top:2px; }
    .card { background:#fff; border-radius:18px; padding:20px 18px; box-shadow:0 1px 2px rgba(15,27,45,.05), 0 10px 30px -18px rgba(15,27,45,.25); }
    .center { text-align:center; }
    .center-text { text-align:center; }
    h1 { font-size:1.25rem; margin:0 0 6px; }
    .muted { color:var(--muted); }
    .small { font-size:.82rem; }
    .mt { margin-top:14px; }
    .big { font-size:3rem; display:block; margin-bottom:8px; }
    .ok { color:var(--ok); }
    .lbl { display:block; font-weight:700; font-size:.85rem; margin:14px 0 6px; }
    .req { color:var(--err); }
    input[type=text], input[type=tel], textarea, input[type=file] { width:100%; font:inherit; font-size:16px; padding:12px 14px; border:1.5px solid var(--line); border-radius:12px; background:#fff; color:var(--ink); }
    textarea:focus, input:focus { outline:none; border-color:var(--blue); box-shadow:0 0 0 3px rgba(31,95,191,.15); }
    .kinds { display:grid; gap:8px; }
    .kind { display:block; cursor:pointer; }
    .kind input { position:absolute; opacity:0; }
    .kind span { display:flex; gap:8px; align-items:center; padding:12px 14px; border:1.5px solid var(--line); border-radius:12px; font-weight:600; }
    .kind input:checked + span { border-color:var(--blue); background:#eef4ff; color:var(--blue); }
    .kind.warn input:checked + span { border-color:var(--warn); background:#fff7ed; color:#b45309; }
    .grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    @media (max-width:420px) { .grid { grid-template-columns:1fr; } }
    .btn { display:inline-flex; gap:8px; align-items:center; justify-content:center; background:var(--blue); color:#fff; border:0; border-radius:12px; padding:13px 18px; font:inherit; font-weight:700; text-decoration:none; cursor:pointer; }
    .btn.full { width:100%; margin-top:18px; font-size:1rem; }
    .link { display:inline-block; margin-top:10px; color:var(--blue); font-weight:600; }
    .alert { background:#fef2f2; color:var(--err); border-radius:12px; padding:10px 12px; font-size:.88rem; margin-top:10px; }
    .ticket { font-size:1.5rem; font-weight:800; letter-spacing:.04em; margin:6px 0 12px; }
    .status { display:inline-block; padding:5px 12px; border-radius:99px; font-weight:700; font-size:.85rem; }
    .status.new { background:#eef4ff; color:var(--blue); }
    .status.in_progress { background:#fff7ed; color:#b45309; }
    .status.resolved { background:#ecfdf3; color:var(--ok); }
    .status.rejected { background:#f3f4f6; color:var(--muted); }
    .row { display:flex; justify-content:space-between; gap:10px; padding:10px 0; border-top:1px solid var(--line); font-size:.9rem; }
    .row:first-of-type { border-top:0; }
    .note { background:#f8fafc; border-radius:12px; padding:12px; margin-top:10px; white-space:pre-line; }
    .foot { text-align:center; color:var(--muted); font-size:.78rem; margin-top:auto; }
</style>
