<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Security Blacklist</title>
    <style>
        :root { color-scheme: light; font-family: Inter, ui-sans-serif, system-ui, sans-serif; color: #0f172a; background: #f1f5f9; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; padding: clamp(16px, 4vw, 48px); }
        main { max-width: 1180px; margin: 0 auto; }
        header, section { background: #fff; border: 1px solid #e2e8f0; border-radius: 20px; box-shadow: 0 1px 3px #0f172a0d; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 22px 24px; margin-bottom: 20px; }
        h1 { margin: 0; font-size: clamp(20px, 3vw, 28px); }
        p { color: #64748b; font-size: 14px; line-height: 1.5; }
        #refresh { border: 0; border-radius: 10px; background: #0f172a; color: white; padding: 11px 16px; font-weight: 700; cursor: pointer; }
        section { overflow: hidden; border-color: #fecdd3; }
        section > div:first-child { padding: 18px 22px; border-bottom: 1px solid #ffe4e6; }
        h2 { margin: 0; font-size: 17px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 760px; font-size: 13px; }
        th, td { text-align: left; padding: 13px 16px; border-bottom: 1px solid #e2e8f0; }
        th { background: #f8fafc; color: #64748b; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
        button.revoke { border: 0; border-radius: 8px; background: #fff1f2; color: #be123c; padding: 8px 11px; font-weight: 700; cursor: pointer; }
        #message { padding: 14px 20px; color: #64748b; font-size: 13px; }
        @media (max-width: 600px) { header { align-items: flex-start; flex-direction: column; } #refresh { width: 100%; } }
    </style>
</head>
<body>
<main id="security-page" data-api="{{ url('/api') }}">
    <header>
        <div>
            <h1>Security Blacklist</h1>
            <p>Admin and SuperAdmin only. Review and revoke device or email blocks. Updates every 3 seconds.</p>
        </div>
        <button id="refresh" type="button">Refresh</button>
    </header>
    <section>
        <div><h2>Blocked devices and station emails</h2></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Type</th><th>Email / Device</th><th>Reason</th><th>Cooldowns</th><th>Blocked</th><th>Action</th></tr></thead>
                <tbody id="blocks"><tr><td colspan="6">Loading security blocks...</td></tr></tbody>
            </table>
        </div>
        <div id="message" role="status" aria-live="polite"></div>
    </section>
</main>
<script>
(() => {
    const root = document.getElementById('security-page');
    const tbody = document.getElementById('blocks');
    const message = document.getElementById('message');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const api = root.dataset.api;
    const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[character]));

    async function refresh() {
        try {
            const response = await fetch(`${api}/admin/telemetry/summary?_=${Date.now()}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error(`Unable to load blocks (${response.status}).`);
            const data = await response.json();
            const entries = [
                ...(data.security_blacklist?.devices ?? []).map((entry) => ({...entry, type: 'device'})),
                ...(data.security_blacklist?.emails ?? []).map((entry) => ({...entry, type: 'email'})),
            ];
            tbody.innerHTML = entries.length ? entries.map((entry) => `<tr><td>${escape(entry.type)}</td><td>${escape(entry.email || entry.key)}</td><td>${escape(entry.reason)}</td><td>${escape(entry.cooldown_count)}</td><td>${escape(entry.blocked_at)}</td><td><button class="revoke" data-type="${escape(entry.type)}" data-key="${escape(entry.key)}">Revoke</button></td></tr>`).join('') : '<tr><td colspan="6" style="text-align:center;color:#64748b;padding:28px">No security blocks are active.</td></tr>';
            message.textContent = `Last refreshed ${new Date().toLocaleTimeString('en-KE', { timeZone: 'Africa/Nairobi' })} EAT`;
        } catch (error) {
            message.textContent = error.message;
        }
    }

    tbody.addEventListener('click', async (event) => {
        const button = event.target.closest('button[data-type]');
        if (!button) return;
        button.disabled = true;
        try {
            const response = await fetch(`${api}/admin/access/security-blacklist/${encodeURIComponent(button.dataset.type)}/${encodeURIComponent(button.dataset.key)}/revoke`, {
                method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'Unable to revoke the block.');
            message.textContent = result.message;
            await refresh();
        } catch (error) {
            message.textContent = error.message;
            button.disabled = false;
        }
    });

    document.getElementById('refresh').addEventListener('click', refresh);
    refresh();
    window.setInterval(refresh, 3000);
})();
</script>
</body>
</html>
