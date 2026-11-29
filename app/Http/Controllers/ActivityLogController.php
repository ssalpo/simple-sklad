<?php

namespace App\Http\Controllers;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('administrator'), 403);

        $filters = $request->validate([
            'user_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
        ]);
        $logs = Activity::query()->whereIn('log_name', ['http', 'legacy-http'])->orderByDesc('created_at')->orderByDesc('id');
        if (! empty($filters['user_id'])) {
            $logs->where('causer_type', User::class)->where('causer_id', $filters['user_id']);
        }
        if (! empty($filters['from'])) {
            $logs->where('created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $logs->where('created_at', '<', Carbon::parse($filters['to'])->addDay()->format('Y-m-d'));
        }

        return Inertia::render('Activity/Index', [
            'logs' => $logs->paginate(25)->withQueryString()->through(fn (Activity $activity): array => [
                'id' => $activity->id,
                'user_id' => $activity->causer_id,
                'user_name' => $activity->getProperty('user_name'),
                'method' => $activity->getProperty('method'),
                'route_name' => $activity->getProperty('route_name'),
                'path' => $activity->getProperty('path'),
                'status' => $activity->getProperty('status'),
                'created_at' => $activity->created_at->format('Y-m-d H:i:s'),
            ]),
            'users' => DB::table('users')->orderBy('name')->get(['id', 'name']),
            'filters' => array_merge(['user_id' => '', 'from' => '', 'to' => ''], $filters),
        ]);
    }

    public function show(Request $request, Activity $activity): Response
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('administrator'), 403);
        abort_unless(in_array($activity->log_name, ['http', 'legacy-http'], true), 404);

        return Inertia::render('Activity/Show', [
            'activity' => [
                'id' => $activity->id,
                'user_id' => $activity->causer_type === User::class ? $activity->causer_id : null,
                'user_name' => $activity->getProperty('user_name'),
                'method' => $activity->getProperty('method'),
                'route_name' => $activity->getProperty('route_name'),
                'path' => $activity->getProperty('path'),
                'status' => $activity->getProperty('status'),
                'subject_type' => $activity->subject_type ? class_basename($activity->subject_type) : null,
                'subject_id' => $activity->subject_id,
                'created_at' => $activity->created_at->toISOString(),
            ],
        ]);
    }
}
