<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\RegisterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class RegisterController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'date' => 'nullable|date_format:Y-m-d', 'until'=>'nullable|date_format:Y-m-d|after_or_equal:date', 'branch' => 'nullable|integer',
            'shift' => 'nullable|in:pagi,sore', 'operator' => 'nullable|integer',
            'status' => 'nullable|in:active,pending,done,difference',
        ]);
        $user = $request->user();
        $master = $user->role === 'master_admin';
        $personal = $user->role === 'cashier';
        $date = $filters['date'] ?? today()->toDateString();
        $branch = $master ? ($filters['branch'] ?? null) : $user->branch_id;
        $scope = DB::table('register_sessions as r')
            ->when($branch, fn ($q) => $q->where('r.branch_id', $branch))
            ->when($personal, fn ($q) => $q->where('r.user_id', $user->id));
        $operators = (clone $scope)->join('users as u', 'u.id', '=', 'r.user_id')
            ->select('u.id', 'u.name')->distinct()->orderBy('u.name')->get();
        $sessions = $scope->join('branches as b', 'b.id', '=', 'r.branch_id')
            ->whereBetween('r.work_date', [$date, $filters['until'] ?? $date])
            ->when($filters['operator'] ?? null, fn ($q, $id) => $q->where('r.user_id', $id))
            ->when($filters['shift'] ?? null, fn ($q, $shift) => $q->where('r.shift', $shift))
            ->select('r.id','r.user_id','r.operator','r.shift','r.started_at','r.ended_at','r.last_seen',
                'r.overtime','r.deposited','r.notes','r.reported_at','b.name as branch')
            ->latest('r.id')->get();

        $ids = $sessions->pluck('id');
        $docs = DB::table('documents as d')->leftJoin('document_items as i', 'i.document_id', '=', 'd.id')
            ->whereIn('d.register_session_id', $ids)
            ->select('d.register_session_id', 'd.number', 'd.type', 'd.payment_method as method','d.cancelled_at')
            ->selectRaw('COALESCE(SUM(i.quantity * i.unit_price),0) as amount')
            ->groupBy('d.id','d.register_session_id','d.number','d.type','d.payment_method','d.cancelled_at')->get();
        $payments = DB::table('reseller_payments')->whereIn('register_session_id', $ids)
            ->select('register_session_id','id as number','type','method','amount')->get();
        $entries = $docs->concat($payments)->groupBy('register_session_id');
        foreach ($sessions as $row) {
            $lines = $entries->get($row->id, collect());
            $row->entries = $lines->values();
            $valid = $lines->filter(fn ($line) => empty($line->cancelled_at));
            $row->sales = $valid->whereIn('type', ['retail_sale','consignment_sale','buyout_sale'])->sum('amount');
            $row->cancelled = $lines->count() - $valid->count();
            $cash = $valid->where('method', 'cash');
            $row->expected = round($cash->whereIn('type', ['retail_sale','payment'])->sum('amount')
                - $cash->where('type','refund')->sum('amount'), 2);
            $row->difference = $row->deposited === null ? null : round($row->deposited - $row->expected, 2);
            $row->status = $row->ended_at ? ($row->deposited === null ? 'pending' : ($row->difference == 0 ? 'done' : 'difference'))
                : ($row->last_seen < RegisterService::cutoff()->toDateTimeString() ? 'pending' : 'active');
        }
        return Inertia::render('Registers', [
            'date' => $date, 'filters' => $filters, 'operators' => $operators,
            'branches' => Branch::when(!$master, fn ($q) => $q->whereKey($user->branch_id))->get(),
            'sessions' => $sessions->when($filters['status'] ?? null, fn ($rows, $status) => $rows->where('status', $status))->values(),
        ]);
    }

    public function deposit(Request $request, int $id)
    {
        abort_unless($request->user()->role === 'cashier', 403);
        $data = $request->validate(['deposited' => 'required|numeric|decimal:0,2|between:-999999999999,999999999999', 'notes' => 'nullable|string|max:1000']);
        DB::transaction(function () use ($request, $id, $data) {
            $session = DB::table('register_sessions')->where('id', $id)
                ->where('user_id', $request->user()->id)->where('branch_id', $request->user()->branch_id)
                ->lockForUpdate()->first();
            abort_unless($session, 404);
            abort_if($session->reported_at, 409, 'Setoran sudah dicatat.');
            if (!$session->ended_at) {
                abort_if($session->last_seen >= RegisterService::cutoff()->toDateTimeString(), 422, 'Tutup shift terlebih dahulu.');
            }
            DB::table('register_sessions')->where('id', $id)->update([
                ...$data, 'reported_at' => now(), 'active_user' => null, 'ended_at' => $session->ended_at ?? $session->last_seen,
            ]);
        });
        return back()->with('success', 'Setoran dan catatan shift tersimpan.');
    }
}
