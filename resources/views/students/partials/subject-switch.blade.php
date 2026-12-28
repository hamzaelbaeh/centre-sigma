{{-- Change a subject with a stop date and a start date (App\Services\SubjectSwitches). --}}
@php
  $switches = \App\Services\SubjectSwitches::of($student);
  $enrolled = $student->subjects->pluck('id')->all();
  $switchClasses = \App\Models\SchoolClass::with(['subjects', 'classLevels'])->orderBy('nom')->get()
    ->filter(fn ($c) => $c->subjects->isNotEmpty() && !in_array($c->subjects->first()->id, $enrolled));
  // the classes of the student's level first
  $switchClasses = $switchClasses->sortBy(fn ($c) => in_array($student->niveau_scolaire, $c->levelList(), true) ? 0 : 1);
@endphp
<div class="card" id="subject-switch" style="margin-bottom:14px" dir="rtl">
 <h3>تبديل مادة</h3>
 @foreach(['old_subject_id', 'stop_on', 'new_class_id', 'start_on', 'new_prix', 'switch'] as $f)
  @error($f)<div class="alert alert-error" role="alert">{{ $message }}</div>@enderror
 @endforeach
 @if($student->subjects->isEmpty())
  <p class="muted">التلميذ ما مسجل فحتى مادة.</p>
 @else
 <p class="muted" style="margin:0 0 10px">الشهور اللي قبل التوقيف ما كيتقاسوش. شهر التبديل كيتقسم بين المادتين، والتلميذ كيخلص نفس عدد الفترات.</p>
 <form method="POST" action="{{ route('students.switch.store', $student) }}" id="switch-form" data-preview="{{ route('students.switch.preview', $student) }}"
       onsubmit="return confirm('تأكيد تبديل المادة؟ الفواتير غادي تعاود الحساب.')">@csrf
  <div class="grid grid-2">
   <div class="form-group"><label for="sw-old">المادة القديمة</label>
    <select class="form-select" style="width:100%" id="sw-old" name="old_subject_id" required>
     @foreach($student->subjects as $sub)<option value="{{ $sub->id }}" data-prix="{{ (float) ($sub->pivot->prix ?? $sub->prix) }}" @selected(old('old_subject_id') == $sub->id)>{{ $sub->nom }}</option>@endforeach
    </select></div>
   <div class="form-group"><label for="sw-stop">آخر نهار فالمادة القديمة</label>
    <input class="form-input" style="width:100%" type="date" id="sw-stop" name="stop_on" value="{{ old('stop_on', now()->toDateString()) }}" required></div>
   <div class="form-group"><label for="sw-new">القسم الجديد</label>
    <select class="form-select" style="width:100%" id="sw-new" name="new_class_id" required>
     <option value="">اختار</option>
     @foreach($switchClasses as $c)<option value="{{ $c->id }}" @selected(old('new_class_id') == $c->id)>{{ $c->nom }} — {{ $c->subjects->first()->nom }}</option>@endforeach
    </select></div>
   <div class="form-group"><label for="sw-start">أول نهار فالمادة الجديدة</label>
    <input class="form-input" style="width:100%" type="date" id="sw-start" name="start_on" value="{{ old('start_on', now()->toDateString()) }}" required></div>
   <div class="form-group"><label for="sw-prix">الثمن الشهري ديال المادة الجديدة (درهم)</label>
    <input class="form-input" style="width:100%" type="number" step="0.01" min="0" id="sw-prix" name="new_prix" value="{{ old('new_prix') }}" required></div>
  </div>
  <div id="sw-preview" role="status" aria-live="polite" hidden style="margin:4px 0 12px;padding:10px 12px;border-radius:10px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;line-height:1.8"></div>
  <button class="btn btn-gold" type="submit">بدّل المادة</button>
 </form>
 @endif
 @if($switches->isNotEmpty())
 <div class="table-wrap" style="margin-top:14px"><table class="data">
  <thead><tr><th>المادة القديمة</th><th>آخر نهار</th><th>المادة الجديدة</th><th>أول نهار</th><th></th></tr></thead><tbody>
  @foreach($switches->reverse() as $sw)
  <tr><td>{{ $sw->oldSubject?->nom }}</td><td><span class="ltr-num">{{ $sw->stop_on->format('d/m/Y') }}</span></td>
   <td>{{ $sw->newSubject?->nom }}</td><td><span class="ltr-num">{{ $sw->start_on->format('d/m/Y') }}</span></td>
   <td>@if($loop->first)<form method="POST" action="{{ route('students.switch.destroy', [$student, $sw]) }}" onsubmit="return confirm('نلغيو هاد التبديل ونرجعو المادة القديمة؟')">@csrf @method('DELETE')<button class="btn btn-sm btn-ghost" type="submit">إلغاء التبديل</button></form>@endif</td></tr>
  @endforeach
 </tbody></table></div>
 @endif
</div>
<script>
(function(){
  const f = document.getElementById('switch-form'); if (!f) return;
  const box = document.getElementById('sw-preview'), old = document.getElementById('sw-old'), prix = document.getElementById('sw-prix');
  const fill = () => { if (!prix.dataset.manual) prix.value = old.selectedOptions[0]?.dataset.prix || ''; };
  if (prix.value) prix.dataset.manual = '1'; else fill();
  let timer, turn = 0;
  const show = lines => { box.replaceChildren(...lines.map(t => { const d = document.createElement('div'); d.textContent = t; return d; })); box.hidden = !lines.length; };
  async function preview(){
    const mine = ++turn, q = new URLSearchParams(new FormData(f)); q.delete('_token');
    if (!f.checkValidity()) return show([]);
    try {
      const r = await fetch(f.dataset.preview + '?' + q, {headers: {'Accept': 'application/json'}}), j = await r.json();
      if (mine !== turn) return;
      if (!r.ok) return show([Object.values(j.errors || {}).flat()[0] || 'ما قدرناش نحسبو الفاتورة.']);
      const lines = j.months.map(m => 'شهر ' + m.periode.split('-').reverse().join('/') + ': ' + (m.lines.filter(l => l.periods > 0).map(l => l.subject + ' ' + l.amount + ' درهم (' + l.periods + ' من 6)').join(' + ') || 'والو') + ' = ' + m.total + ' درهم');
      if (j.start !== f.start_on.value) lines.push('القسم الجديد كيبدا نهار ' + j.start.split('-').reverse().join('/') + '، والحساب من تما.');
      show(lines);
    } catch (e) { if (mine === turn) show(['ما قدرناش نحسبو الفاتورة.']); }
  }
  f.addEventListener('input', e => {
    if (e.target === prix) prix.dataset.manual = '1';
    if (e.target === old) fill();
    clearTimeout(timer); timer = setTimeout(preview, 300);
  });
  preview();
})();
</script>
