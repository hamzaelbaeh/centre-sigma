{{-- [data-pay] forms: one click only. An amount above input[data-rest] is allowed: say what happens to the extra, and ask once. --}}
@push('scripts')
<script>
(function(){
  const dh = v => new Intl.NumberFormat('de-DE', {maximumFractionDigits: 2}).format(v);
  const extra = i => i ? Math.round((parseFloat(i.value || 0) - parseFloat(i.dataset.rest)) * 100) / 100 : 0;
  document.querySelectorAll('[data-pay]').forEach(f => {
    const i = f.querySelector('[data-rest]'), n = f.querySelector('[data-extra]');
    if (i && n) i.addEventListener('input', () => {
      const x = extra(i); n.hidden = !(x > 0);
      n.textContent = x > 0 ? 'الزايد ' + dh(x) + ' درهم: كيخلص الشهور الأخرى إلا كان باقي فيها شي حاجة، واللي شاط كيولي رصيد.' : '';
    });
    f.addEventListener('submit', e => {
      const x = extra(i);
      if (x > 0 && !confirm('المبلغ فايت الباقي ب ' + dh(x) + ' درهم. واش نسجلوه، والزايد يولي رصيد؟')) { e.preventDefault(); return; }
      const b = f.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'كيتسجل...';
    });
  });
})();
</script>
@endpush
