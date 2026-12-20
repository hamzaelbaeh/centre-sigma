@if(\App\Services\WebPush::enabled())
<div class="card" id="push-card" style="display:none">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <div><b>🔔 الإشعارات فالتلفون</b>
            <div class="muted" id="push-state" style="font-size:12.5px">فعّلها باش يوصلك تذكير ساعتين قبل كل حصة، ونهار الاثنين تذكير باش تدخل حصص السيمانة.</div></div>
        <button type="button" class="btn btn-gold" id="push-btn">فعّل الإشعارات فهاد الجهاز</button>
    </div>
</div>
<script>
(function () {
    var card = document.getElementById('push-card'), btn = document.getElementById('push-btn'), st = document.getElementById('push-state');
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;
    card.style.display = '';
    var key = @json(\App\Services\WebPush::publicKey());
    function u8(b64) { var p = '='.repeat((4 - b64.length % 4) % 4), s = atob((b64 + p).replace(/-/g, '+').replace(/_/g, '/')), a = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) a[i] = s.charCodeAt(i); return a; }
    function done(t) { st.textContent = t; btn.style.display = 'none'; }
    navigator.serviceWorker.register('/sw.js').then(function (reg) {
        reg.pushManager.getSubscription().then(function (sub) { if (sub && Notification.permission === 'granted') { done('الإشعارات مفعّلة فهاد الجهاز ✅'); send(sub, true); } });
        btn.onclick = function () {
            btn.disabled = true;
            Notification.requestPermission().then(function (perm) {
                if (perm !== 'granted') { btn.disabled = false; st.textContent = 'ما تعطاتش الموافقة. فإعدادات المتصفح، سمح بالإشعارات لهاد الموقع وعاود.'; return; }
                return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8(key) }).then(function (sub) { return send(sub, false); });
            }).catch(function () { btn.disabled = false; st.textContent = 'وقع مشكل، عاود من بعد.'; });
        };
    });
    function send(sub, quiet) {
        return fetch(@json(route('push.subscribe')), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) }, body: JSON.stringify(sub.toJSON()) })
            .then(function (r) { if (!quiet) done(r.ok ? 'الإشعارات مفعّلة ✅ — خاصو يوصلك دابا إشعار تجريبي.' : 'وقع مشكل فالتسجيل، عاود.'); });
    }
})();
</script>
@endif
