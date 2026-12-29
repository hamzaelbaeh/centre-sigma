<?php
namespace App\Http\Controllers;

use App\Models\CashMove;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * "My cash register": every cash entry recorded by a user, so the owner can find with each person
 * exactly what they collected. A secretary only sees her own; admins can pick any user, see what each
 * user collected over the period, and the total per student.
 */
class CashController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();
        $ready = PaymentTransaction::ensureUserColumn();
        $canPick = $me->seesTotals();
        $userId = $canPick && $request->filled('user') ? (int) $request->input('user') : $me->id;

        // period: du/au when given, else the chosen month (default: this month)
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('mois')) ? $request->input('mois') : now()->format('Y-m');
        $from = $this->date($request->input('du')) ?? $month.'-01';
        $to = $this->date($request->input('au')) ?? \Carbon\Carbon::parse($month.'-01')->endOfMonth()->toDateString();
        if ($to < $from) [$from, $to] = [$to, $from];

        $base = fn () => PaymentTransaction::query()->when($ready, fn ($q) => $q->where('user_id', $userId), fn ($q) => $q->whereRaw('1 = 0'));
        $rows = $base()->with('payment.student')->whereBetween('date', [$from, $to])->orderByDesc('date')->orderByDesc('id')->get();
        $today = (float) $base()->whereDate('date', today())->sum('montant');
        $periodTotal = (float) $rows->sum('montant');

        // total per student over the period (corrections included, so it matches what is really in hand)
        $byStudent = $rows->groupBy(fn ($t) => $t->payment?->student_id ?? 0)->map(fn ($g) => [
            'name' => $g->first()->payment?->student?->full_name ?? '—',
            'count' => $g->count(),
            'months' => $g->map(fn ($t) => $t->payment?->periode)->filter()->unique()->sort()->implode('، '),
            'total' => (float) $g->sum('montant'),
        ])->sortByDesc('total')->values();

        // admins: what every user collected over the same period
        $perUser = collect();
        if ($canPick && $ready) {
            $sums = PaymentTransaction::whereBetween('date', [$from, $to])->selectRaw('user_id, SUM(montant) as total, COUNT(*) as n')
                ->groupBy('user_id')->get()->keyBy('user_id');
            $perUser = User::orderBy('name')->get(['id', 'name', 'username'])->map(fn ($u) => [
                'user' => $u, 'total' => (float) ($sums[$u->id]->total ?? 0), 'count' => (int) ($sums[$u->id]->n ?? 0),
            ])->filter(fn ($r) => $r['count'] > 0 || $r['user']->id === $userId)->values();
            if (isset($sums[null]) || isset($sums[''])) {
                $s = $sums[null] ?? $sums[''];
                $perUser->push(['user' => null, 'total' => (float) $s->total, 'count' => (int) $s->n]);
            }
        }

        $users = $canPick ? User::orderBy('name')->get(['id', 'name', 'username']) : collect();
        $viewed = $userId === $me->id ? $me : User::find($userId);

        return view('cash.index', compact('rows', 'today', 'periodTotal', 'month', 'from', 'to', 'users', 'userId', 'viewed', 'canPick', 'ready', 'byStudent', 'perUser') + [
            'balance' => CashMove::balance($userId), 'isAdmin' => $me->isAdmin(),
            'moves' => CashMove::ensureTable() ? CashMove::where('user_id', $userId)->orderByDesc('date')->orderByDesc('id')->limit(20)->get() : collect(),
        ]);
    }

    /** The owner counted the drawer, or took money out of it. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'user_id' => 'required|integer|exists:users,id', 'kind' => 'required|in:count,out',
            'montant' => 'required|numeric|min:0|max:1000000', 'date' => 'required|date_format:Y-m-d|before_or_equal:today', 'note' => 'nullable|string|max:150',
        ], ['date.before_or_equal' => 'التاريخ ما يمكنش يكون من بعد اليوم.']);
        CashMove::ensureTable();
        CashMove::create($data + ['created_by' => $request->user()->id]);
        return redirect()->route('cash.index', ['user' => $data['user_id']])->with('success', $data['kind'] === 'count' ? 'تسجل الحساب ديال الصندوق.' : 'تسجل شنو خرج من الصندوق.');
    }

    public function destroy(CashMove $move)
    {
        $move->delete();
        return redirect()->route('cash.index', ['user' => $move->user_id])->with('success', 'تحيد السطر من الصندوق.');
    }

    private function date($v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }
}
