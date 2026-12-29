<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\ParentGuardian;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Setting;
use App\Models\TimetableSlot;
use Illuminate\Pagination\Paginator;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Carbon\Carbon;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Schema::defaultStringLength(191);
        Carbon::setLocale(config('app.locale', 'fr'));
        \Illuminate\Support\Facades\App::setLocale(config('app.locale', 'fr'));
        Paginator::defaultView('vendor.pagination.simple');
        Paginator::defaultSimpleView('vendor.pagination.simple');

        Route::bind('parent', fn ($v) => ParentGuardian::findOrFail($v));
        Route::bind('class', fn ($v) => SchoolClass::findOrFail($v));
        Route::bind('timetable', fn ($v) => TimetableSlot::findOrFail($v));

        // «حركات المستخدمين»: who created / changed / deleted what, and who logged in or out
        foreach ([
            \App\Models\Student::class, \App\Models\ParentGuardian::class, \App\Models\Payment::class, \App\Models\PaymentTransaction::class, \App\Models\CashMove::class,
            \App\Models\Teacher::class, \App\Models\SchoolClass::class, \App\Models\Subject::class, \App\Models\ClassSession::class,
            \App\Models\TimetableSlot::class, \App\Models\Expense::class, \App\Models\Fee::class, \App\Models\TeacherPayroll::class,
            \App\Models\Staff::class, \App\Models\StaffPayroll::class, \App\Models\User::class, \App\Models\Departure::class,
            \App\Models\StudentPriceOverride::class, \App\Models\SubjectSwitch::class, \App\Models\StudentMonthEdit::class, \App\Models\SessionAdjustment::class, \App\Models\Setting::class,
        ] as $model) {
            $model::observe(\App\Observers\ActivityObserver::class);
        }
        Event::listen(Login::class, fn (Login $e) => ActivityLog::record('login', 'User', $e->user->getAuthIdentifier(), $e->user->name ?? null, null, $e->user->getAuthIdentifier()));
        Event::listen(Logout::class, function (Logout $e) {
            if ($e->user) ActivityLog::record('logout', 'User', $e->user->getAuthIdentifier(), $e->user->name ?? null, null, $e->user->getAuthIdentifier());
        });
        Event::listen(Failed::class, fn (Failed $e) => ActivityLog::record('login_failed', 'User', $e->user?->getAuthIdentifier(), (string) ($e->credentials['username'] ?? ''), null, null));

        View::composer('layouts.app', function ($view) {
            try {
                if (Schema::hasTable('settings')) {
                    $view->with('appSettings', Setting::current());
                }
                if (Schema::hasTable('school_years')) {
                    $view->with('activeYear', SchoolYear::active());
                }
            } catch (\Throwable $e) {
                $view->with('appSettings', null)->with('activeYear', null);
            }
        });
    }
}
