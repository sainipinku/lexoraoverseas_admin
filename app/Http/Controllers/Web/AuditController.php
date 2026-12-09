<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\SqlSearch;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function index(Request $request): Response
    {
        $from = $request->query('from');
        $to = $request->query('to');
        $actorId = $request->query('actor_id');
        $action = $request->query('action');
        $recordType = $request->query('record_type');
        $search = trim((string) $request->query('search', ''));
        $houseId = $request->session()->get('selected_house_id');

        $logs = AuditLog::query()
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->when($actorId, fn ($q) => $q->where('actor_id', $actorId))
            ->when($action, fn ($q) => $q->where('action', $action))
            ->when($recordType, fn ($q) => $q->where('record_type', $recordType))
            ->when($search !== '', fn ($q) => SqlSearch::applyLike($q, 'record_label', $search))
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'time_label' => $log->created_at?->format('d M, g:i A'),
                'actor_name' => $log->actor_name,
                'actor_role' => $log->actor_role,
                'action' => $log->action,
                'record_type' => $log->record_type,
                'record_label' => $log->record_label,
                'summary' => $log->summary,
                'before_values' => $log->before_values ?? [],
                'after_values' => $log->after_values ?? [],
            ]);

        return Inertia::render('History/WhoDidWhat', [
            'logs' => $logs,
            'filters' => [
                'from' => $from,
                'to' => $to,
                'actor_id' => $actorId ? (int) $actorId : null,
                'action' => $action,
                'record_type' => $recordType,
                'search' => $search,
            ],
            'filterOptions' => [
                'actors' => User::withTrashed()->orderBy('name')->get(['id', 'name']),
                'actions' => AuditLog::query()->distinct()->pluck('action')->values()->all(),
                'recordTypes' => AuditLog::query()->distinct()->pluck('record_type')->values()->all(),
            ],
        ]);
    }
}
