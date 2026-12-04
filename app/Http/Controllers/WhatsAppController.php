<?php
namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Student;
use App\Services\WhatsApp;
use Illuminate\Http\Request;

/**
 * Opens WhatsApp with a ready-made message to the parent and logs the click.
 * Plain links (GET) so they also work on the read-only student Fiche; the only side effect is the log line.
 */
class WhatsAppController extends Controller
{
    public function unpaid(Student $student, string $lang)
    {
        abort_unless(in_array($lang, WhatsApp::LANGS, true), 404);
        $text = WhatsApp::unpaidText($student, $lang);
        if ($text === null) return back()->with('error', __('Aucun montant impayé pour cet élève.'));
        $url = WhatsApp::link(WhatsApp::phone($student), $text);
        if (!$url) return back()->with('error', __('Aucun numéro de téléphone pour cet élève ou ses parents.'));
        WhatsApp::log($student, 'unpaid', $lang);
        return redirect()->away($url);
    }

    public function absence(Attendance $attendance, string $lang)
    {
        abort_unless(in_array($lang, WhatsApp::LANGS, true), 404);
        abort_unless($attendance->status === 'absent' && $attendance->student, 404);
        $url = WhatsApp::link(WhatsApp::phone($attendance->student), WhatsApp::absenceText($attendance, $lang));
        if (!$url) return back()->with('error', __('Aucun numéro de téléphone pour cet élève ou ses parents.'));
        WhatsApp::log($attendance->student, 'absence', $lang, $attendance->id);
        return redirect()->away($url);
    }

    /** Settings: save the four message texts. */
    public function saveTemplates(Request $request)
    {
        $rules = [];
        foreach (array_keys(WhatsApp::DEFAULTS) as $k) $rules[$k] = 'nullable|string|max:1000';
        WhatsApp::saveTemplates($request->validate($rules));
        return back()->with('success', __('Messages WhatsApp enregistrés.'));
    }
}
