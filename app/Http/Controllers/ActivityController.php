<?php
namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

/** Admin page «حركات المستخدمين»: every change made in the system, who made it and when. */
class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $ready = ActivityLog::ensureTable();
        $users = User::orderBy('name')->get(['id', 'name', 'username']);
        $from = $this->date($request->input('du')) ?? now()->subDays(6)->toDateString();
        $to = $this->date($request->input('au')) ?? now()->toDateString();
        $userId = $request->integer('user') ?: null;
        $type = $request->input('type') ?: null;
        $action = $request->input('action') ?: null;

        $logs = $ready
            ? ActivityLog::with('user:id,name,username')
                ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->when($userId, fn ($q) => $q->where('user_id', $userId))
                ->when($type, fn ($q) => $q->where('subject_type', $type))
                ->when($action, fn ($q) => $q->where('action', $action))
                ->orderByDesc('id')->paginate(50)->withQueryString()
            : collect();
        $names = $this->names($logs);
        $types = $ready ? ActivityLog::whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type') : collect();

        return view('activity.index', compact('logs', 'names', 'users', 'from', 'to', 'userId', 'type', 'action', 'types', 'ready'));
    }

    /** Names for the ids shown in the details (class_id: 3 → the class name). */
    private function names($logs): array
    {
        $map = ['class_id' => \App\Models\SchoolClass::class, 'teacher_id' => \App\Models\Teacher::class, 'student_id' => \App\Models\Student::class,
            'subject_id' => \App\Models\Subject::class, 'user_id' => User::class];
        $ids = [];
        foreach ($logs as $l) {
            foreach ((array) $l->changes as $f => $pair) {
                if (! isset($map[$f])) continue;
                foreach ((array) $pair as $v) if (is_numeric($v)) $ids[$f][] = (int) $v;
            }
        }
        $out = [];
        foreach ($ids as $f => $list) {
            $out[$f] = $map[$f]::whereIn('id', array_unique($list))->get()
                ->mapWithKeys(fn ($m) => [$m->id => $m->full_name ?? $m->nom ?? $m->name ?? ('#'.$m->id)])->all();
        }
        return $out;
    }

    private function date($v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }
}
