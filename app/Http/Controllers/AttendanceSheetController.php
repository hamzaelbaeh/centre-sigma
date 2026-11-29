<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Services\AttendanceSheetPdf;
use Illuminate\Http\Request;

class AttendanceSheetController extends Controller
{
    public function download(Request $request, SchoolClass $class)
    {
        $data = $request->validate([
            'month' => 'nullable|date_format:Y-m',
        ]);
        $month = $data['month'] ?? now()->format('Y-m');

        $pdf = AttendanceSheetPdf::render($class, $month);
        $filename = AttendanceSheetPdf::filename($class, $month);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename['ascii'].'"; filename*=UTF-8\'\''.rawurlencode($filename['utf8']),
        ]);
    }
}
