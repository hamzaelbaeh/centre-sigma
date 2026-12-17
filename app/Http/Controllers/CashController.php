<?php
namespace App\Http\Controllers;

use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * "My cash register": every cash entry recorded by a user, so the owner can find with each person
 * exactly what they collected. A secretary only sees her own; admins can pick any user.
 */
class CashController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();
        $ready = PaymentTransaction::ensureUserColumn();
        $canPick = $me->seesTotals();
        $userId = $canPick && $request->filled('user') ? (int) $request->input('user') : $me->id;
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('mois')) ? $request->input('mois') : now()->format('Y-m');
        $from = $month.'-01';
        $to = \Carbon\Carbon::parse($from)->endOfMonth()->toDateString();

        $base = fn () => PaymentTransaction::query()->when($ready, fn ($q) => $q->where('user_id', $userId), fn ($q) => $q->whereRaw('1 = 0'));
        $rows = $base()->with('payment.student')->whereBetween('date', [$from, $to])->orderByDesc('date')->orderByDesc('id')->get();
        $today = (float) $base()->whereDate('date', today())->sum('montant');
        $monthTotal = (float) $rows->sum('montant');
        $users = $canPick ? User::orderBy('name')->get(['id', 'name', 'username']) : collect();
        $viewed = $userId === $me->id ? $me : User::find($userId);

        return view('cash.index', compact('rows', 'today', 'monthTotal', 'month', 'users', 'userId', 'viewed', 'canPick', 'ready'));
    }
}
