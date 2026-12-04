<?php

namespace App\Http\Controllers;

use App\Events\QueueUpdated;
use App\Http\Requests\StoreQueueRequest;
use App\Models\Counter;
use App\Models\Department;
use App\Models\QueueEntry;
use App\Services\QueueMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QueueController extends Controller
{
    public function __construct(private QueueMetricsService $metrics)
    {
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function resolveDepartment(Request $request, ?QueueEntry $ticket = null): ?Department
    {
        if ($ticket?->department_id) {
            return Department::find($ticket->department_id);
        }

        if ($request->integer('department_id')) {
            return Department::active()->find($request->integer('department_id'));
        }

        return Department::active()->orderBy('name')->first();
    }

    private function queueState(?Department $department): array
    {
        if (! $department) {
            return [
                'currentNumber' => '--',
                'currentServing' => null,
                'currentServings' => collect(),
                'servingCount' => 0,
                'nextNumber' => 'Waiting',
                'waitingCount' => 0,
                'waitingList' => collect(),
            ];
        }

        $baseQuery = QueueEntry::where('department_id', $department->id)
            ->where('queue_date', today()->toDateString());

        // Optimized: 3 queries instead of 5.
        // 1) serving list (reuses first + count in PHP), 2) waiting count, 3) waiting top-8.
        $currentServings = (clone $baseQuery)
            ->where('status', 'serving')
            ->with(['counter', 'servedBy'])
            ->orderBy('id')
            ->get();
        $currentServing = $currentServings->first();
        $currentNumber = $currentServing?->ticket_number ?? '--';

        $waitingCount = (clone $baseQuery)->where('status', 'waiting')->count();
        $waitingList = (clone $baseQuery)->where('status', 'waiting')->orderBy('id')->take(8)->get();
        $nextNumber = $waitingList->first()?->ticket_number ?? 'Waiting';

        return [
            'currentNumber' => $currentNumber,
            'currentServing' => $currentServing,
            'currentServings' => $currentServings,
            'servingCount' => $currentServings->count(),
            'nextNumber' => $nextNumber,
            'waitingCount' => $waitingCount,
            'waitingList' => $waitingList,
        ];
    }

    private function broadcastQueueState(int $departmentId): void
    {
        // Invalidate the short-lived polling cache so next poll is fresh.
        Cache::forget("queue_status_dept_{$departmentId}");
        $department = Department::findOrFail($departmentId);
        $state = $this->queueState($department);

        event(new QueueUpdated(
            $departmentId,
            $state['currentNumber'],
            $state['nextNumber'],
            $state['waitingCount']
        ));
    }

    /**
     * Windows a ticket may be served at:
     *  - serving → the window actually serving it
     *  - purpose assigned to windows in its department → those windows
     *    (plus any general window that takes every purpose)
     *  - "Other"/unmatched purpose → general windows only; null when none
     *    exist (nothing can call the ticket until an admin assigns the
     *    purpose or adds a general window)
     *
     * [] = any window, null = no window can serve it.
     */
    private function windowNamesFor(QueueEntry $ticket): ?array
    {
        if (! in_array($ticket->status, ['waiting', 'serving'], true)) {
            return [];
        }

        if ($ticket->status === 'serving' && $ticket->counter_id) {
            $name = Counter::whereKey($ticket->counter_id)->value('name');

            return $name ? [$name] : [];
        }

        return $this->windowsForPurpose($ticket->department_id, $ticket->purpose_id);
    }

    /**
     * [] = any window, null = no window can serve this purpose.
     */
    private function windowsForPurpose(?int $departmentId, ?int $purposeId): ?array
    {
        if (! $departmentId) {
            return [];
        }

        // Paused windows are skipped: their purposes fall to the remaining
        // windows until they resume.
        $counters = Counter::where('department_id', $departmentId)
            ->where('is_active', true)
            ->where('queue_paused', false)
            ->with('purposes')
            ->orderBy('id')
            ->get();

        if ($counters->isEmpty()) {
            return [];
        }

        $general = $counters
            ->filter(fn ($counter) => $counter->purposes->isEmpty())
            ->pluck('name')
            ->values()
            ->all();

        $overflowNames = fn () => $counters
            ->whereIn('id', Counter::overflowIds($departmentId))
            ->pluck('name')
            ->values()
            ->all();

        if (! $purposeId) {
            return $general ?: $overflowNames();
        }

        $matched = $counters->contains(
            fn ($counter) => $counter->purposes->pluck('id')->contains($purposeId)
        );

        if ($matched) {
            return $counters
                ->filter(fn ($counter) => $counter->purposes->isEmpty()
                    || $counter->purposes->pluck('id')->contains($purposeId))
                ->pluck('name')
                ->values()
                ->all();
        }

        // Purpose assigned to no window: general windows, or else the window
        // with the fewest purposes, take it.
        return $general ?: $overflowNames();
    }

    // ─── TV Display (all active departments) ──────────────────────────────────

    public function tv(Request $request)
    {
        $departments = Department::active()->orderBy('name')->get();
        $lunchEnd = DB::table('settings')->where('key', 'lunch_break_end')->value('value') ?: '13:30';

        $departmentStates = $departments->mapWithKeys(function ($department) use ($lunchEnd) {
            $paused = (bool) $department->queue_paused;

            return [$department->id => [
                'state' => $this->queueState($department),
                'counters' => Counter::where('department_id', $department->id)
                    ->where('is_active', true)
                    ->with('purposes')
                    ->orderBy('id')
                    ->get(),
                'queuePaused' => $paused,
                'pauseSource' => $paused
                    ? ($department->lunch_break_paused ? 'lunch' : 'manual')
                    : null,
                'avgServeTime' => $this->metrics->averageServeMinutes($department->id),
                'lunchEnd' => $lunchEnd,
            ]];
        });

        return view('tv', compact('departments', 'departmentStates', 'lunchEnd'));
    }

    // ─── Index (Public + Student View) ────────────────────────────────────────

    public function index(Request $request)
    {
        $user = Auth::guard('web')->user();
        $guest = Auth::guard('student')->user();

        if ($user && in_array($user->role, ['admin', 'staff'], true)) {
            return redirect()->route($user->role === 'admin' ? 'admin.overview' : 'admin.queue');
        }

        $departments = Department::active()->orderBy('name')->get();

        if ($guest) {
            Auth::shouldUse('student');

            $myTicket = QueueEntry::where('guest_id', $guest->id)
                ->where('queue_date', today()->toDateString())
                ->whereIn('status', ['waiting', 'serving'])
                ->latest()
                ->first();

            $selectedDepartment = $this->resolveDepartment($request, $myTicket);

            $myPosition = null;
            if ($myTicket && $myTicket->status === 'waiting') {
                $myPosition = QueueEntry::where('department_id', $myTicket->department_id)
                    ->where('queue_date', today()->toDateString())
                    ->where('status', 'waiting')
                    ->where('id', '<=', $myTicket->id)
                    ->count();
            }

            $purposes = \App\Models\Purpose::where('is_active', true)->orderBy('name', 'asc')->get();
            $state = $this->queueState($selectedDepartment);
            extract($state);

            $queuePaused = (bool) $selectedDepartment?->queue_paused;
            $avgServeTime = $this->metrics->averageServeMinutes($selectedDepartment?->id);

            $myTicketWindows = $myTicket ? $this->windowNamesFor($myTicket) : [];
            $purposeWindowMap = [];
            foreach ($purposes as $purpose) {
                $purposeWindowMap[$purpose->id] = $this->windowsForPurpose($selectedDepartment?->id, $purpose->id);
            }
            $purposeWindowMap['other'] = $this->windowsForPurpose($selectedDepartment?->id, null);

            return view('student.index', compact('currentNumber', 'nextNumber', 'waitingCount', 'purposes', 'myTicket', 'myPosition', 'queuePaused', 'avgServeTime', 'departments', 'selectedDepartment', 'myTicketWindows', 'purposeWindowMap'));
        }

        // Public dashboard: one queue card per active department.
        $lunchEnd = DB::table('settings')->where('key', 'lunch_break_end')->value('value') ?: '13:30';
        $departmentStates = $departments->mapWithKeys(function ($department) use ($lunchEnd) {
            $paused = (bool) $department->queue_paused;

            return [$department->id => [
                'state' => $this->queueState($department),
                'avgServeTime' => $this->metrics->averageServeMinutes($department->id),
                'queuePaused' => $paused,
                'pauseSource' => $paused
                    ? ($department->lunch_break_paused ? 'lunch' : 'manual')
                    : null,
                'lunchEnd' => $lunchEnd,
            ]];
        });

        return view('dashboard', compact(
            'departments',
            'departmentStates',
            'lunchEnd'
        ));
    }

    /**
     * Shared per-department status payload (cached 3s) used by both the
     * single-department poll and the all-departments dashboard poll.
     */
    private function departmentStatusPayload(?Department $selectedDepartment): array
    {
        $cacheKey = 'queue_status_dept_'.($selectedDepartment?->id ?? 'none');

        return Cache::remember($cacheKey, 3, function () use ($selectedDepartment) {
            $state = $this->queueState($selectedDepartment);

            return [
                'department_id' => $selectedDepartment?->id,
                'department_name' => $selectedDepartment?->name,
                'current' => $state['currentNumber'],
                'next' => $state['nextNumber'],
                'waiting_count' => $state['waitingCount'],
                'waiting_list' => $state['waitingList']->map(fn ($entry, $index) => [
                    'ticket_number' => $entry->ticket_number,
                    'position' => $index + 1,
                ])->values(),
                'current_serving' => $state['currentServing'] ? [
                    'ticket_number' => $state['currentServing']->ticket_number,
                ] : null,
                'current_servings' => $state['currentServings']->map(fn ($s) => [
                    'ticket_number' => $s->ticket_number,
                    'counter_id' => $s->counter_id,
                    'counter_name' => $s->counter?->name,
                ])->values(),
                'serving_count' => $state['servingCount'],
                'counters' => $selectedDepartment
                    ? \App\Models\Counter::where('department_id', $selectedDepartment->id)
                        ->where('is_active', true)
                        ->with('purposes')
                        ->orderBy('id')
                        ->get()
                        ->map(fn ($c) => [
                            'id' => $c->id,
                            'name' => $c->name,
                            'queue_paused' => $c->queue_paused,
                            'services' => $c->purposes->pluck('name')->values(),
                        ])
                        ->values()
                    : collect(),
                'queue_paused' => (bool) $selectedDepartment?->queue_paused,
                'pause_source' => $selectedDepartment?->queue_paused
                    ? ($selectedDepartment->lunch_break_paused ? 'lunch' : 'manual')
                    : null,
                'lunch_end' => DB::table('settings')->where('key', 'lunch_break_end')->value('value') ?: '13:30',
                'avg_serve_mins' => $this->metrics->averageServeMinutes($selectedDepartment?->id),
            ];
        });
    }

    // ─── API: Get Status (for polling fallback) ──────────────────────────────

    public function getStatus(Request $request)
    {
        $guest = Auth::guard('student')->user();

        // All-departments mode: one payload per active department so the
        // public dashboard can poll every queue with a single request.
        if ($request->boolean('all')) {
            $departments = Department::active()->orderBy('name')->get();

            return response()->json([
                'departments' => $departments
                    ->map(fn ($department) => $this->departmentStatusPayload($department))
                    ->values(),
            ]);
        }

        $departmentId = $request->integer('department_id');
        $selectedDepartment = $departmentId
            ? Department::active()->find($departmentId)
            : Department::active()->orderBy('name')->first();

        if (! $selectedDepartment && $guest && $departmentId) {
            $ownsActiveTicket = QueueEntry::where('guest_id', $guest->id)
                ->where('department_id', $departmentId)
                ->where('queue_date', today()->toDateString())
                ->whereIn('status', ['waiting', 'serving'])
                ->exists();

            if ($ownsActiveTicket) {
                $selectedDepartment = Department::find($departmentId);
            }
        }

        // Hot polling path (every 5s per open tab): cache the shared
        // department state for 3s so parallel polls skip all DB queries.
        // Per-guest `my_ticket` is computed below and never cached.
        $payload = $this->departmentStatusPayload($selectedDepartment);
        $myTicket = null;

        if ($guest && $selectedDepartment) {
            $ticket = QueueEntry::where('guest_id', $guest->id)
                ->where('department_id', $selectedDepartment->id)
                ->where('queue_date', today()->toDateString())
                ->latest()
                ->first();

            if ($ticket) {
                $position = $ticket->status === 'waiting'
                    ? QueueEntry::where('department_id', $selectedDepartment->id)
                        ->where('queue_date', today()->toDateString())
                        ->where('status', 'waiting')
                        ->where('id', '<=', $ticket->id)
                        ->count()
                    : null;

                $myTicket = [
                    'ticket_number' => $ticket->ticket_number,
                    'status' => $ticket->status,
                    'position' => $position,
                    'windows' => $this->windowNamesFor($ticket),
                ];
            }
        }

        return response()->json(array_merge($payload, [
            'my_ticket' => $myTicket,
        ]));
    }

    // ─── Store (Join Queue) ───────────────────────────────────────────────────

    /**
     * Compute the next numeric ticket sequence with a single aggregate query
     * instead of loading every ticket number for the day.
     */
    private function nextTicketSequence($query): int
    {
        $cast = match (DB::connection()->getDriverName()) {
            'sqlite', 'pgsql' => 'CAST(ticket_number AS INTEGER)',
            default => 'CAST(ticket_number AS UNSIGNED)',
        };

        $max = (clone $query)
            ->selectRaw("MAX({$cast}) as max_ticket")
            ->first()?->max_ticket;

        return (int) $max + 1;
    }

    public function store(StoreQueueRequest $request)
    {
        $guest = Auth::guard('student')->user();

        abort_unless($guest && $guest->isPhoneVerified(), 403);

        $departmentId = $request->integer('department_id');
        $today = today()->toDateString();

        // Resolve purpose name — handle "Other" free-text option
        if ($request->purpose_id === 'other') {
            $purposeName = trim($request->other_purpose) ?: 'Other';
            $purposeId = null;
        } else {
            $purpose = \App\Models\Purpose::find($request->purpose_id);
            $purposeName = $purpose ? $purpose->name : 'Unknown';
            $purposeId = $request->purpose_id;
        }

        $maxCapacity = (int) config('queue_system.max_capacity', 50);
        $queueEntry = DB::transaction(function () use ($departmentId, $guest, $maxCapacity, $purposeId, $purposeName, $today) {
            $lockedGuest = $guest->newQuery()->whereKey($guest->id)->lockForUpdate()->firstOrFail();
            $department = Department::whereKey($departmentId)->lockForUpdate()->first();

            if (! $department?->is_active) {
                throw ValidationException::withMessages([
                    'department_id' => 'Please select an active department.',
                ]);
            }

            if ($department->queue_paused) {
                throw ValidationException::withMessages([
                    'department_id' => 'This department queue is currently paused.',
                ]);
            }

            $hasActiveTicket = QueueEntry::where('guest_id', $lockedGuest->id)
                ->where('queue_date', $today)
                ->whereIn('status', ['waiting', 'serving'])
                ->exists();

            if ($hasActiveTicket) {
                throw ValidationException::withMessages([
                    'purpose_id' => 'You already have an active ticket in the queue.',
                ]);
            }

            if ($this->windowsForPurpose($department->id, $purposeId) === null) {
                throw ValidationException::withMessages([
                    'purpose_id' => 'No window is assigned to this purpose yet. Please choose another purpose or ask the front desk.',
                ]);
            }

            $departmentQueue = QueueEntry::where('department_id', $department->id)
                ->where('queue_date', $today);
            $currentCount = (clone $departmentQueue)
                ->whereIn('status', ['waiting', 'serving'])
                ->count();

            if ($maxCapacity > 0 && $currentCount >= $maxCapacity) {
                throw ValidationException::withMessages([
                    'purpose_id' => "The queue is currently full (max {$maxCapacity} students). Please try again later.",
                ]);
            }

            $sequence = $this->nextTicketSequence($departmentQueue);

            return QueueEntry::create([
                'ticket_number' => str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
                'name' => $lockedGuest->student_id ?: 'Guest',
                'purpose' => $purposeName,
                'purpose_id' => $purposeId,
                'phone_number' => $lockedGuest->phone_number,
                'status' => 'waiting',
                'guest_id' => $lockedGuest->id,
                'department_id' => $department->id,
                'queue_date' => $today,
                'source' => 'online',
            ]);
        });

        $this->broadcastQueueState($departmentId);

        return back()
            ->with('success', 'You have successfully joined the queue!')
            ->with('my_number', $queueEntry->ticket_number);
    }
}
