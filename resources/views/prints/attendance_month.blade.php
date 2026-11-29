<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<style>
body { font-family: cairo, xbriyaz, sans-serif; color: #102043; direction: rtl; }
table { border-collapse: collapse; }
.header { width: 100%; margin: 0 0 1.5mm 0; border-bottom: 2.2pt solid #081f52; }
.header td { border: 0; vertical-align: middle; padding: 0 1mm 2mm 1mm; }
.logo-td { width: 22%; text-align: right; }
.brand { width: 56%; text-align: center; }
.meta { width: 22%; text-align: right; font-size: 7.6pt; line-height: 1.45; color: #081f52; }
.center-name { font-weight: bold; font-size: 13.5pt; color: #081f52; }
.doctitle { font-weight: bold; font-size: 11.5pt; color: #081f52; }
.month { background: #081f52; color: #fff; font-size: 9.5pt; font-weight: bold; padding: 1mm 3mm; }
.gold td { height: 1.6mm; background: #f7be1d; font-size: 1pt; line-height: 1pt; border: 0; }
.sheet { width: 100%; table-layout: fixed; margin-top: 1.6mm; }
.sheet th, .sheet td { border: 0.35pt solid #1e293b; text-align: center; vertical-align: middle; padding: 0; }
.sheet thead th { background: #081f52; color: #fff; font-weight: bold; }
th.n { width: 6.5mm; font-size: 6.5pt; }
th.name { width: 32mm; font-size: 7pt; }
th.sumh { width: 8mm; font-size: 6.2pt; }
th.notesh { width: 11mm; font-size: 6.2pt; }
th.d { color: #fff; font-size: 6.1pt; font-weight: bold; height: 16mm; }
th.num { font-size: 7.2pt; font-weight: bold; height: 5.4mm; background: #12244e; color: #fff; }
th.num.wknd, th.d.wknd { background: #3d4f78; }
th.t { height: 6.2mm; background: #fffbeb; color: #081f52; font-weight: normal; }
th.t.wknd { background: #f4f1e6; }
td.n { font-size: 7pt; font-weight: bold; color: #081f52; }
td.name { text-align: right; padding: 0 1.2mm; font-size: 7.6pt; font-weight: bold; }
td.wknd { background: #f7f4ea; }
td.sum, td.notes { background: #f8fafc; }
tr.stu td, tr.empty td { height: 7.7mm; }
tr.present td { background: #eef2f7; font-size: 6.6pt; font-weight: bold; height: 6.4mm; }
tr.present td.plab { text-align: right; padding: 0 1.2mm; }
tr.sig td { font-size: 6.5pt; font-weight: bold; color: #081f52; }
tr.sig td.sigcell { height: 26mm; background: #fff; }
tr.sig td.wknd { background: #f7f4ea; }
.foot { width: 100%; margin-top: 2mm; border-top: 1.4pt solid #081f52; }
.foot td { border: 0; font-size: 7.3pt; font-weight: bold; color: #081f52; padding-top: 1.6mm; vertical-align: middle; }
.ratebox { border: 0.7pt solid #081f52; padding: 0.8mm 2.5mm; text-align: center; }
.cont { font-size: 7.3pt; font-weight: bold; color: #081f52; text-align: left; padding-top: 1.6mm; }
</style>
</head>
<body>
<table class="header" width="100%">
  <tr>
    <td class="logo-td">{!! $logo ? '<img src="'.e($logo).'" style="height:15mm;width:auto;" alt="SIGMA">' : '' !!}</td>
    <td class="brand">
      <table align="center" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">
        <tr><td class="center-name" align="center" style="padding-bottom:1mm">مركز سيغما مزوضة</td></tr>
        <tr><td class="doctitle" align="center" style="padding-bottom:2.5mm">سجل الغياب الشهري</td></tr>
        <tr><td align="center">
          <table align="center" cellpadding="0" cellspacing="0" style="border-collapse:collapse">
            <tr><td class="month" align="center">{{ $monthLabel }}</td></tr>
          </table>
        </td></tr>
      </table>
    </td>
    <td class="meta" style="direction:ltr">
      <table align="right" cellpadding="0" cellspacing="0" style="border-collapse:collapse">
        <tr><td style="text-align:right;direction:rtl;font-size:7.6pt;line-height:1.45;color:#081f52;white-space:nowrap">
          القسم: <b>{{ $className }}</b><br>
          المستوى: <b>{{ $level }}</b><br>
          الأستاذ(ة): <b>{{ $teacher }}</b><br>
          القاعة: <b>{{ $room }}</b><br>
          الموسم: <b>{{ $season }}</b>
        </td></tr>
      </table>
    </td>
  </tr>
</table>
<table class="gold" width="100%" cellpadding="0" cellspacing="0"><tr><td>&nbsp;</td></tr></table>
<table class="sheet">
  <thead>
    <tr>
      <th class="n" rowspan="3">ر.ت</th>
      <th class="name" rowspan="3">الاسم والنسب</th>
      @foreach($days as $day)
        <th class="d{{ $day['weekend'] ? ' wknd' : '' }}" style="text-rotate: 90;">{{ $day['name'] }}</th>
      @endforeach
      <th class="sumh" rowspan="3">غائب</th>
      <th class="notesh" rowspan="3">ملاحظات</th>
    </tr>
    <tr>
      @foreach($days as $day)
        <th class="num{{ $day['weekend'] ? ' wknd' : '' }}">{{ $day['n'] }}</th>
      @endforeach
    </tr>
    <tr>
      @foreach($days as $day)
        <th class="t{{ $day['weekend'] ? ' wknd' : '' }}"></th>
      @endforeach
    </tr>
  </thead>
  <tbody>
    @foreach($rows as $i => $name)
      <tr class="{{ $name !== '' ? 'stu' : 'empty' }}">
        <td class="n">{{ $startNum + $i }}</td>
        <td class="name">{{ $name }}</td>
        @foreach($days as $day)
          <td class="mk{{ $day['weekend'] ? ' wknd' : '' }}"></td>
        @endforeach
        <td class="sum"></td>
        <td class="notes"></td>
      </tr>
    @endforeach
    @if($isLast)
      <tr class="present">
        <td class="plab" colspan="2">عدد الغائبين</td>
        @foreach($days as $day)
          <td class="{{ $day['weekend'] ? 'wknd' : '' }}"></td>
        @endforeach
        <td></td>
        <td></td>
      </tr>
      <tr class="sig">
        <td colspan="2">توقيع الأستاذ</td>
        @foreach($days as $day)
          <td class="sigcell{{ $day['weekend'] ? ' wknd' : '' }}"></td>
        @endforeach
        <td colspan="2"></td>
      </tr>
    @endif
  </tbody>
</table>
@if($isLast)
<table class="foot" width="100%">
  <tr>
    <td style="width:48%">الرمز: علامة <b>غ</b> أمام التلميذ الغائب فقط. الحاضر تبقى خانته فارغة.</td>
    <td style="width:28%;text-align:center">توقيع الإدارة: ....................</td>
    <td style="width:24%;text-align:left"><div class="ratebox">نسبة الحضور الشهري: ........ ٪</div></td>
  </tr>
</table>
@elseif($pageCount > 1)
<div class="cont">يتبع {{ $pageIndex }} / {{ $pageCount }}</div>
@endif
</body>
</html>
