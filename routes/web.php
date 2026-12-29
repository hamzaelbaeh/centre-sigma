<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceSheetController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClassController;
use App\Http\Controllers\ClassSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartureController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\FeeController;
use App\Http\Controllers\ParentController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\MonthlyReportController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StaffPayrollController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TeacherPayrollController;
use App\Http\Controllers\TimetableController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\YearController;
use Illuminate\Support\Facades\Route;

Route::get('/locale/{lang}', [LocaleController::class, 'switch'])->name('locale.switch');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1'); // 5 attempts / minute / IP
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('students/export', [ExportController::class, 'students'])->middleware('totals')->name('students.export');
    Route::get('students/import/template', [StudentController::class, 'importTemplate'])->name('students.import.template');
    Route::get('students/import', [StudentController::class, 'importForm'])->name('students.import');
    Route::post('students/import', [StudentController::class, 'importStore'])->name('students.import.store');
    Route::middleware('totals')->group(function () {
        Route::get('teachers/export', [ExportController::class, 'teachers'])->name('teachers.export');
        Route::get('expenses/export', [ExportController::class, 'expenses'])->name('expenses.export');
        Route::get('payments/export', [ExportController::class, 'payments'])->name('payments.export');
        Route::get('reports/export', [ExportController::class, 'reports'])->name('reports.export');
    });

    Route::get('students/billing-preview', [StudentController::class, 'billingPreview'])->name('students.billing_preview');
    Route::get('students/{student}/receipt', [ReceiptController::class, 'show'])->name('students.receipt');
    Route::get('students/{student}/receipt/download', [ReceiptController::class, 'download'])->name('students.receipt.download');
    Route::resource('students', StudentController::class)->except(['destroy']);
    Route::post('students/{student}/sessions', [StudentController::class, 'adjustSessions'])->name('students.sessions.adjust');
    Route::post('students/{student}/parents', [StudentController::class, 'attachParent'])->name('students.parents.store');
    Route::put('students/{student}/parents/{parent}', [StudentController::class, 'updateParent'])->name('students.parents.update');
    Route::post('students/{student}/parents/replace', [StudentController::class, 'replaceParent'])->name('students.parents.replace');
    Route::post('students/{student}/withdraw', [StudentController::class, 'withdraw'])->name('students.withdraw');
    Route::post('students/{student}/statut', [StudentController::class, 'updateStatut'])->name('students.statut');
    Route::post('students/{student}/payments/cancel', [StudentController::class, 'cancelPayments'])->name('students.payments.cancel');
    Route::post('students/{student}/payments/restore', [StudentController::class, 'restorePayment'])->name('students.payments.restore');
    Route::post('students/{student}/advance', [StudentController::class, 'recordAdvance'])->name('students.advance');
    Route::post('students/{student}/payments/correct', [StudentController::class, 'correctPayment'])->middleware('admin')->name('students.payments.correct');
    Route::post('students/{student}/credit/remove', [StudentController::class, 'removeCredit'])->middleware('admin')->name('students.credit.remove');
    Route::post('students/{student}/credit/rebalance', [StudentController::class, 'rebalanceCredit'])->middleware('admin')->name('students.credit.rebalance');
    Route::post('students/{student}/rebill', [StudentController::class, 'rebillMonth'])->name('students.rebill');
    Route::post('students/{student}/discounts', [StudentController::class, 'storeDiscount'])->name('students.discounts.store');
    Route::get('students/{student}/subject-switch/preview', [StudentController::class, 'previewSubjectSwitch'])->name('students.switch.preview');
    Route::get('students/{student}/months', [\App\Http\Controllers\StudentMonthController::class, 'index'])->name('students.months');
    Route::post('students/{student}/months/{periode}/preview', [\App\Http\Controllers\StudentMonthController::class, 'preview'])->name('students.months.preview');
    Route::post('students/{student}/months/{periode}', [\App\Http\Controllers\StudentMonthController::class, 'store'])->name('students.months.store');
    Route::post('students/{student}/months/{periode}/reset', [\App\Http\Controllers\StudentMonthController::class, 'reset'])->name('students.months.reset');
    Route::post('students/{student}/subject-switch', [StudentController::class, 'storeSubjectSwitch'])->name('students.switch.store');
    Route::delete('students/{student}/subject-switch/{switch}', [StudentController::class, 'destroySubjectSwitch'])->name('students.switch.destroy');
    Route::delete('students/{student}/discounts/{override}', [StudentController::class, 'destroyDiscount'])->name('students.discounts.destroy');
    Route::get('parents/search', [ParentController::class, 'search'])->name('parents.search');
    Route::get('parents/{parent}/children', [ParentController::class, 'children'])->name('parents.children');
    Route::resource('parents', ParentController::class)->except(['show']);
    Route::resource('classes', ClassController::class);
    Route::post('classes/{class}/students', [ClassController::class, 'syncStudents'])->name('classes.students.sync');
    Route::get('classes/{class}/attendance-sheet', [AttendanceSheetController::class, 'download'])->name('classes.attendance_sheet');
    Route::resource('teachers', TeacherController::class)->except(['show']);
    Route::resource('subjects', SubjectController::class)->except(['show']);

    Route::get('timetable', [TimetableController::class, 'index'])->name('timetable.index');
    Route::post('timetable', [TimetableController::class, 'store'])->name('timetable.store');
    Route::delete('timetable/{timetable}', [TimetableController::class, 'destroy'])->name('timetable.destroy');

    // Dated class sessions + attendance per session + reminders (bell). Open to every user; teachers see their own classes only.
    Route::get('sessions', [ClassSessionController::class, 'index'])->name('sessions.index');
    Route::post('sessions', [ClassSessionController::class, 'store'])->name('sessions.store');
    Route::post('sessions/from-timetable', [ClassSessionController::class, 'fromTimetable'])->name('sessions.from_timetable');
    Route::post('sessions/recurring', [ClassSessionController::class, 'recurring'])->name('sessions.recurring');
    Route::post('push/subscribe', [\App\Http\Controllers\PushController::class, 'subscribe'])->name('push.subscribe');
    Route::post('push/unsubscribe', [\App\Http\Controllers\PushController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::post('sessions/{session}/cancel', [ClassSessionController::class, 'cancel'])->name('sessions.cancel');
    Route::delete('sessions/{session}', [ClassSessionController::class, 'destroy'])->name('sessions.destroy');
    Route::get('sessions/{session}/attendance', [ClassSessionController::class, 'attendance'])->name('sessions.attendance');
    Route::post('sessions/{session}/attendance', [ClassSessionController::class, 'saveAttendance'])->name('sessions.attendance.store');
    Route::get('reminders', [ClassSessionController::class, 'reminders'])->name('reminders.index');

    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('attendance', [AttendanceController::class, 'store'])->name('attendance.store');
    Route::get('attendance/absences', [AttendanceController::class, 'absences'])->name('attendance.absences');
    Route::get('whatsapp/unpaid/{student}/{lang}', [WhatsAppController::class, 'unpaid'])->name('whatsapp.unpaid');
    Route::get('whatsapp/absence/{attendance}/{lang}', [WhatsAppController::class, 'absence'])->name('whatsapp.absence');

    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('payments/{payment}/encaisser', [PaymentController::class, 'encaisser'])->name('payments.encaisser');
    Route::post('payments/student/{student}/encaisser', [PaymentController::class, 'encaisserTout'])->name('payments.encaisser_tout');
    Route::get('payments/student/{student}', [PaymentController::class, 'student'])->name('payments.student');
    Route::post('payments/lines/{transaction}/fix', [PaymentController::class, 'fixLine'])->middleware('admin')->name('payments.lines.fix');
    Route::post('payments/generate', [PaymentController::class, 'generateMensualites'])->name('payments.generate');
    Route::get('payments/stats', [PaymentController::class, 'stats'])->middleware('totals')->name('payments.stats');
    Route::post('alerts/{alert}/read', [PaymentController::class, 'readAlert'])->middleware('totals')->name('alerts.read');
    // Each user's own cash register (what they recorded); admins can look at anyone's.
    Route::get('caisse', [\App\Http\Controllers\CashController::class, 'index'])->name('cash.index');
    Route::post('caisse/moves', [\App\Http\Controllers\CashController::class, 'store'])->middleware('admin')->name('cash.moves.store');
    Route::delete('caisse/moves/{move}', [\App\Http\Controllers\CashController::class, 'destroy'])->middleware('admin')->name('cash.moves.destroy');
    Route::get('payments/impayes', [PaymentController::class, 'impayes'])->name('payments.impayes');

    Route::get('fees', [FeeController::class, 'index'])->name('fees.index');
    Route::post('fees', [FeeController::class, 'store'])->name('fees.store');



    Route::resource('expenses', ExpenseController::class)->except(['show'])->middleware('totals');

    Route::get('departures', [DepartureController::class, 'index'])->name('departures.index');
    Route::get('departures/create', [DepartureController::class, 'create'])->name('departures.create');
    Route::post('departures', [DepartureController::class, 'store'])->name('departures.store');
    Route::delete('departures/{departure}', [DepartureController::class, 'destroy'])->name('departures.destroy');

    Route::resource('trainings', TrainingController::class);
    Route::post('trainings/{training}/enroll', [TrainingController::class, 'enroll'])->name('trainings.enroll');
    Route::put('training-participants/{participant}', [TrainingController::class, 'updateParticipant'])->name('trainings.participant');


    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('documents/print/{type}', [DocumentController::class, 'print'])->name('documents.print');

    Route::middleware('totals')->group(function () {
        Route::get('reports/monthly-pdf', [MonthlyReportController::class, 'show'])->name('reports.monthly');
        Route::get('reports/monthly-pdf/download', [MonthlyReportController::class, 'download'])->name('reports.monthly.download');
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    });


    // Admin only (User::ADMIN_ROLES): users, settings, school years, staff, payroll, deleting students.
    Route::middleware("admin")->group(function () {
        Route::delete("students/{student}", [StudentController::class, "destroy"])->name("students.destroy");

        Route::get("payroll-teachers", [TeacherPayrollController::class, "index"])->name("payroll_teachers.index");
        Route::post("payroll-teachers/generate", [TeacherPayrollController::class, "generate"])->name("payroll_teachers.generate");
        Route::post("payroll-teachers/{payroll}/pay", [TeacherPayrollController::class, "pay"])->name("payroll_teachers.pay");

        Route::resource("staff", StaffController::class)->except(["show"]);
        Route::get("staff-payroll", [StaffPayrollController::class, "index"])->name("staff_payroll.index");
        Route::post("staff-payroll/generate", [StaffPayrollController::class, "generate"])->name("staff_payroll.generate");
        Route::put("staff-payroll/{payroll}", [StaffPayrollController::class, "update"])->name("staff_payroll.update");
        Route::post("staff-payroll/{payroll}/pay", [StaffPayrollController::class, "pay"])->name("staff_payroll.pay");

        Route::get("years", [YearController::class, "index"])->name("years.index");
        Route::post("years", [YearController::class, "store"])->name("years.store");
        Route::put("years/{year}", [YearController::class, "update"])->name("years.update");
        Route::post("years/{year}/activate", [YearController::class, "activate"])->name("years.activate");
        Route::delete("years/{year}", [YearController::class, "destroy"])->name("years.destroy");

        Route::resource("users", UserController::class)->except(["show"]);
        Route::get("activite", [\App\Http\Controllers\ActivityController::class, "index"])->name("activity.index");

        Route::get("settings", [SettingController::class, "index"])->name("settings.index");
        Route::post("settings", [SettingController::class, "update"])->name("settings.update");
        Route::delete("settings/logo", [SettingController::class, "deleteLogo"])->name("settings.logo");
        Route::post("settings/whatsapp", [WhatsAppController::class, "saveTemplates"])->name("settings.whatsapp");
    });
});
