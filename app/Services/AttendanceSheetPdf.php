<?php

namespace App\Services;

use App\Models\SchoolClass;
use App\Models\SchoolYear;
use Carbon\Carbon;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class AttendanceSheetPdf
{
    public const MIN_ROWS = 24;
    public const MAX_ROWS_PER_PAGE = 30;

    public const MONTHS_AR = [
        1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
        5 => 'ماي', 6 => 'يونيو', 7 => 'يوليوز', 8 => 'غشت',
        9 => 'شتنبر', 10 => 'أكتوبر', 11 => 'نونبر', 12 => 'دجنبر',
    ];

    public const DAYS_AR = [
        0 => 'أحد', 1 => 'اثنين', 2 => 'ثلاثاء', 3 => 'أربعاء',
        4 => 'خميس', 5 => 'جمعة', 6 => 'سبت',
    ];

    public static function render(SchoolClass $class, string $month): string
    {
        return self::renderFromData(self::data($class, $month));
    }

    public static function data(SchoolClass $class, string $month): array
    {
        $class->loadMissing(['teacher', 'room', 'schoolYear']);
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $daysInMonth = $start->daysInMonth;

        $days = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = $start->copy()->day($d);
            $dow = (int) $date->dayOfWeek; // 0 = Sunday
            $days[] = [
                'n' => $d,
                'name' => self::DAYS_AR[$dow],
                'weekend' => $dow === 0,
            ];
        }

        $students = $class->students()
            ->where('statut', 'Actif')
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get()
            ->map(fn ($s) => $s->full_name)
            ->values()
            ->all();

        $pages = self::paginate($students);
        $season = $class->schoolYear?->nom ?: (SchoolYear::active()?->nom ?? '—');
        $logo = public_path('images/logo-sigma-bw.png');

        return [
            'className' => trim(preg_replace('/\s+/u', ' ', (string) $class->nom)),
            'level' => self::levelLabel($class->niveau),
            'teacher' => $class->teacher?->full_name ?: '—',
            'room' => $class->room?->nom ?: ($class->salle ?: '—'),
            'season' => $season,
            'monthLabel' => (self::MONTHS_AR[(int) $start->month] ?? $start->month).' '.$start->year,
            'days' => $days,
            'pages' => $pages,
            'logo' => is_file($logo) ? $logo : null,
        ];
    }

    public static function renderFromData(array $data): string
    {
        $mpdf = self::make();
        $mpdf->SetTitle('سجل الغياب الشهري — '.$data['className'].' — '.$data['monthLabel']);
        $pageCount = count($data['pages']);
        foreach ($data['pages'] as $i => $page) {
            if ($i > 0) {
                $mpdf->AddPage();
            }
            $html = view('prints.attendance_month', $data + [
                'rows' => $page['rows'],
                'startNum' => $page['startNum'],
                'pageIndex' => $i + 1,
                'pageCount' => $pageCount,
                'isLast' => ($i + 1) === $pageCount,
            ])->render();
            $mpdf->WriteHTML($html);
        }

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    public static function filename(SchoolClass $class, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01');
        $monthAr = self::MONTHS_AR[(int) $start->month] ?? $start->format('m');
        $name = trim(preg_replace('/\s+/u', ' ', (string) $class->nom));
        $utf8 = 'ورقة-الغياب-'.$name.'-'.$monthAr.'-'.$start->year.'.pdf';
        $ascii = sprintf('feuille-absence-%d-%s.pdf', $class->id, $start->format('Y-m'));

        return ['utf8' => $utf8, 'ascii' => $ascii];
    }

    public static function paginate(array $names): array
    {
        $count = count($names);
        if ($count <= self::MIN_ROWS) {
            $rows = $names;
            while (count($rows) < self::MIN_ROWS) {
                $rows[] = '';
            }

            return [['rows' => $rows, 'startNum' => 1]];
        }
        if ($count <= self::MAX_ROWS_PER_PAGE) {
            return [['rows' => $names, 'startNum' => 1]];
        }

        $chunks = array_chunk($names, self::MAX_ROWS_PER_PAGE);
        $pages = [];
        $num = 1;
        foreach ($chunks as $i => $chunk) {
            if ($i === count($chunks) - 1 && count($chunk) < self::MIN_ROWS) {
                while (count($chunk) < self::MIN_ROWS) {
                    $chunk[] = '';
                }
            }
            $pages[] = ['rows' => $chunk, 'startNum' => $num];
            $num += count(array_filter($chunk, fn ($n) => $n !== ''));
        }

        return $pages;
    }

    public static function levelLabel(?string $niveau): string
    {
        $n = trim((string) $niveau);
        if ($n === '') {
            return '—';
        }
        $l = mb_strtolower($n);
        if (str_contains($l, 'collège') || str_contains($l, 'college') || str_contains($n, 'إعدادي')) {
            return 'إعدادي';
        }
        if (str_contains($l, 'primaire') || str_contains($n, 'ابتدائي')) {
            return 'ابتدائي';
        }
        if (str_contains($l, 'lycée') || str_contains($l, 'lycee') || str_contains($n, 'ثانوي')) {
            return 'ثانوي';
        }

        return $n;
    }

    private static function make(): Mpdf
    {
        $dir = storage_path('app/mpdf');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $fontDirs = (new ConfigVariables())->getDefaults()['fontDir'];
        $fontData = (new FontVariables())->getDefaults()['fontdata'];
        $fontPath = resource_path('fonts');

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'margin_left' => 6,
            'margin_right' => 6,
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_header' => 0,
            'margin_footer' => 0,
            'tempDir' => $dir,
            'fontDir' => array_merge($fontDirs, [$fontPath]),
            'fontdata' => $fontData + [
                'cairo' => [
                    'R' => 'Cairo-Bold.ttf',
                    'B' => 'Cairo-Bold.ttf',
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'default_font' => is_file($fontPath.'/Cairo-Bold.ttf') ? 'cairo' : 'xbriyaz',
            'default_font_size' => 9,
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
        ]);
        $mpdf->SetDirectionality('rtl');
        $mpdf->SetAuthor('Centre Sigma');
        $mpdf->shrink_tables_to_fit = 1;

        return $mpdf;
    }
}
