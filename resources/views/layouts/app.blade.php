<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" @if(app()->getLocale()==='ar') dir="rtl" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Centre Sigma') — {{ $appSettings->nom_etablissement ?? 'NOOR ACADEMY' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) ?: time() }}">
    <style>
        :root {
            --gold: {{ $appSettings->couleur_principale ?? '#f7be1d' }};
            --sidebar: {{ $appSettings->couleur_sidebar ?? '#081f52' }};
        }
    </style>
    @stack('styles')
</head>
@if(app()->getLocale()==='ar')<body dir="rtl">@else<body>@endif
@php
    $yearLabel = $activeYear->nom ?? '2026/2027';
    $locale = app()->getLocale();
    $nav = [
        ['group' => null, 'items' => [
            ['totals'=>true,'route'=>'dashboard','label'=>__('Tableau de bord'),'match'=>'dashboard'],
        ]],
        ['group' => __('SCOLAIRE'), 'items' => [
            ['route'=>'students.index','label'=>__('Élèves'),'match'=>'students.*'],
            ['route'=>'parents.index','label'=>__('Parents / Tuteurs'),'match'=>'parents.*'],
            ['route'=>'classes.index','label'=>__('Classes'),'match'=>'classes.*'],
            ['route'=>'teachers.index','label'=>__('Enseignants'),'match'=>'teachers.*'],
            ['route'=>'subjects.index','label'=>__('Matières'),'match'=>'subjects.*'],
            ['route'=>'timetable.index','label'=>__('Emploi du temps'),'match'=>'timetable.*'],
            ['teacher'=>true,'route'=>'sessions.index','label'=>'الحصص والغياب','match'=>'sessions.*'],
            ['route'=>'attendance.index','label'=>__('Présences'),'match'=>'attendance.*'],
        ]],
        ['group' => __('FINANCES'), 'items' => [
            ['route'=>'payments.index','label'=>__('Paiements élèves'),'match'=>'payments.*'],
            ['totals'=>true,'route'=>'payments.stats','label'=>'إحصائيات الأداء','match'=>'payments.stats'],
            ['route'=>'cash.index','label'=>'صندوقي','match'=>'cash.*'],
            ['route'=>'fees.index','label'=>__('Config. frais'),'match'=>'fees.*'],
            ['admin'=>true,'route'=>'payroll_teachers.index','label'=>__('Paie enseignants'),'match'=>'payroll_teachers.*'],
            ['admin'=>true,'route'=>'staff.index','label'=>__('Employés admin.'),'match'=>'staff.*'],
            ['admin'=>true,'route'=>'staff_payroll.index','label'=>__('Paie employés'),'match'=>'staff_payroll.*'],
            ['totals'=>true,'route'=>'expenses.index','label'=>__('Dépenses'),'match'=>'expenses.*'],
        ]],
        ['group' => __('GESTION'), 'items' => [
            ['route'=>'departures.index','label'=>__('Élèves sortants'),'match'=>'departures.*'],
            ['route'=>'trainings.index','label'=>__('Formations'),'match'=>'trainings.*'],
            ['admin'=>true,'route'=>'years.index','label'=>__('Années scolaires'),'match'=>'years.*'],
        ]],
        ['group' => __('SYSTÈME'), 'items' => [
            ['route'=>'documents.index','label'=>__('Documents'),'match'=>'documents.*'],
            ['totals'=>true,'route'=>'reports.index','label'=>__('Rapports'),'match'=>'reports.*'],
            ['admin'=>true,'route'=>'users.index','label'=>__('Utilisateurs'),'match'=>'users.*'],
            ['admin'=>true,'route'=>'activity.index','label'=>'حركات المستخدمين','match'=>'activity.*'],
            ['admin'=>true,'route'=>'settings.index','label'=>__('Paramètres'),'match'=>'settings.*'],
        ]],
    ];
    $isAdmin = auth()->user()?->isAdmin() ?? false;
    $seesTotals = auth()->user()?->seesTotals() ?? false;
    $isTeacher = auth()->user()?->isTeacher() ?? false;
@endphp
<div class="app {{ app()->getLocale()==='ar' ? 'is-rtl' : '' }}">
    <aside class="sidebar{{ app()->getLocale()==='ar' ? ' is-rtl' : '' }}" id="sidebar">
        <div class="sidebar-brand">
            <div class="logo">
                @if(!empty($appSettings?->logo))
                    <img src="{{ asset('storage/'.$appSettings->logo) }}" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:10px">
                @else
                    N
                @endif
            </div>
            <div class="titles">
                <strong>{{ $appSettings->nom_etablissement ?? 'NOOR ACADEMY' }}</strong>
                <span>{{ $appSettings->sous_titre ?? 'SOUTIEN SCOLAIRE' }}</span>
            </div>
            <button type="button" class="sidebar-close" data-nav-close aria-label="إغلاق القائمة">✕</button>
        </div>
        <nav style="padding:8px 0 20px;flex:1">
            @foreach($nav as $section)
                <div class="nav-group">
                    @if($section['group'])
                        <div class="nav-group-title">{{ $section['group'] }}</div>
                    @endif
                    @foreach($section['items'] as $item)
                        @continue($isTeacher && empty($item['teacher']))
                        @continue(!empty($item['admin']) && !$isAdmin)
                        @continue(!empty($item['totals']) && !$seesTotals)
                        <a href="{{ route($item['route']) }}" class="nav-link {{ request()->routeIs($item['match']) ? 'active' : '' }}">
                            <span class="ico">•</span> {{ $item['label'] }}
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
        <div class="sidebar-footer">{{ __('Année scolaire') }} {{ $yearLabel }}</div>
    </aside>
    <div class="nav-backdrop" data-nav-close></div>
    <div class="main">
        <header class="topbar">
            <button type="button" class="nav-toggle" id="navToggle" aria-label="القائمة" aria-controls="sidebar" aria-expanded="false">☰</button>
            <span class="pill gold topbar-year">{{ $yearLabel }}</span>
            <div class="lang-toggle">
                <a href="{{ route('locale.switch', 'fr') }}" class="lang-btn {{ $locale==='fr' ? 'active' : '' }}" title="Français">FR</a>
                <a href="{{ route('locale.switch', 'ar') }}" class="lang-btn {{ $locale==='ar' ? 'active' : '' }}" title="العربية">AR</a>
            </div>
            @php
                $reminderCount = \App\Services\SessionReminders::count(auth()->user());
                $alertCount = ($seesTotals && \Illuminate\Support\Facades\Schema::hasTable('student_alerts')) ? \App\Models\StudentAlert::whereNull('read_at')->count() : 0;
                $bellCount = $reminderCount + $alertCount;
            @endphp
            <a href="{{ route('reminders.index') }}" title="الإشعارات" style="position:relative;font-size:20px;text-decoration:none;margin:0 8px">🔔@if($bellCount)<span style="position:absolute;top:-6px;right:-10px;background:#dc2626;color:#fff;border-radius:999px;font-size:11px;padding:1px 6px">{{ $bellCount }}</span>@endif</a>
            <div class="user-chip">
                <div class="avatar">{{ strtoupper(substr(auth()->user()->name ?? 'A',0,1)) }}</div>
                <div class="user-chip-text" style="font-size:12.5px;line-height:1.2">
                    <strong>{{ auth()->user()->name ?? __('Administrateur') }}</strong><br>
                    <span class="muted">{{ auth()->user()->role ?? '' }}</span>
                </div>
                <form method="POST" action="{{ route('logout') }}" style="margin:0 0 0 6px">
                    @csrf
                    <button class="btn btn-sm btn-ghost" type="submit">{{ __('Quitter') }}</button>
                </form>
            </div>
        </header>
        <div class="content">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-error">
                    <ul style="margin:0;padding-left:18px">
                        @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
                    </ul>
                </div>
            @endif
            @yield('content')
        </div>
    </div>
</div>
<script>
(function () {
    // Mobile menu: ☰ opens the sidebar as a drawer; backdrop / ✕ / Esc / a link closes it.
    var body = document.body, toggle = document.getElementById('navToggle');
    function setOpen(open) {
        body.classList.toggle('nav-open', open);
        if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    if (toggle) toggle.addEventListener('click', function () { setOpen(!body.classList.contains('nav-open')); });
    document.querySelectorAll('[data-nav-close], .sidebar .nav-link').forEach(function (el) {
        el.addEventListener('click', function () { setOpen(false); });
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });

    // Wide tables scroll sideways inside their own box instead of stretching the whole page.
    document.querySelectorAll('.content table').forEach(function (t) {
        if (t.closest('.table-wrap, .tt-scroll')) return;
        var w = document.createElement('div');
        w.className = 'table-wrap';
        t.parentNode.insertBefore(w, t);
        w.appendChild(t);
    });
})();
</script>
@stack('scripts')
</body>
</html>
