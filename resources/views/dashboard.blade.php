@extends('layouts.app')
@section('page-title', 'Queue Status')
@section('content')
{{-- Fix #2: Full-width guest layout, not squeezed into auth-wrap --}}
<div class="w-full max-w-6xl mx-auto">

    {{-- Brand bar --}}
    <header class="mb-6">
        <div class="flex items-center gap-2.5 min-w-0">
            <img src="/1973802-removebg-preview.png" alt="ACLC Mandaue Logo" class="w-9 h-9 object-contain shrink-0">
            <div class="min-w-0">
                <div class="text-sm font-black text-slate-900 tracking-tight leading-tight">ACLC Mandaue</div>
                <div class="text-[11px] font-semibold text-slate-400 leading-tight">Virtual Queue System</div>
            </div>
        </div>
    </header>

    {{-- Hero + live summary --}}
    <div class="text-center mb-6">
        <h1 class="text-2xl lg:text-3xl font-black text-slate-900 tracking-tight">Live Queue Status</h1>
        <p class="text-slate-400 text-sm mt-1">Real-time updates for every open department.</p>

        @php
            $openCount = $departments->count();
            $totalWaiting = $departmentStates->sum(fn ($d) => $d['state']['waitingCount']);
        @endphp
        <div class="mt-4 inline-flex flex-wrap items-center justify-center gap-x-2.5 gap-y-1 bg-white border border-slate-200 rounded-full px-4 py-2 text-xs font-semibold text-slate-500">
            <span class="inline-flex items-center gap-1.5 text-green-600">
                <span class="w-1.5 h-1.5 rounded-full bg-green-500 badge-live" aria-hidden="true"></span> Live
            </span>
            <span class="text-slate-200" aria-hidden="true">|</span>
            <span id="dashboard-summary">{{ $openCount }} open department{{ $openCount === 1 ? '' : 's' }} · {{ $totalWaiting }} student{{ $totalWaiting === 1 ? '' : 's' }} waiting</span>
            <span class="text-slate-200" aria-hidden="true">|</span>
            <span id="dashboard-updated" class="text-slate-400 font-medium">updating…</span>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-5 gap-4">

        {{-- One queue card per department --}}
        <div class="md:col-span-3">
            @if($departments->isEmpty())
                <div class="bg-white rounded-2xl border border-dashed border-slate-200 p-10 text-center">
                    <div class="w-12 h-12 mx-auto mb-3 rounded-2xl bg-slate-50 flex items-center justify-center text-slate-300">
                        <i class="bi bi-building text-xl"></i>
                    </div>
                    <div class="text-sm font-semibold text-slate-400">No active departments</div>
                    <div class="text-xs text-slate-300 mt-1">Queues will show up here as soon as they open.</div>
                </div>
            @else
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4" id="department-cards">
                    @foreach($departments as $department)
                        @php($dept = $departmentStates[$department->id])
                        <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col gap-4 transition-shadow hover:shadow-sm hover:border-slate-300" id="dept-card-{{ $department->id }}">
                            <div class="flex items-center justify-between gap-2">
                                <div class="text-[11px] font-bold text-slate-400 uppercase tracking-widest">{{ $department->name }}</div>
                                <span id="dept-{{ $department->id }}-status" class="{{ $dept['queuePaused'] ? 'bg-yellow-50 text-yellow-700' : 'badge-live bg-green-50 text-green-700' }} inline-flex items-center gap-1.5 text-xs font-bold px-3 py-1.5 rounded-full">
                                    <span class="w-1.5 h-1.5 {{ $dept['queuePaused'] ? 'bg-yellow-500' : 'bg-green-500' }} rounded-full" aria-hidden="true"></span>
                                    {{ $dept['queuePaused'] ? 'ON BREAK' : 'LIVE' }}
                                </span>
                            </div>

                            <div id="dept-{{ $department->id }}-pause-note" class="{{ $dept['queuePaused'] ? '' : 'hidden' }} rounded-xl border px-3 py-2 text-xs font-semibold text-center
                                {{ $dept['pauseSource'] === 'lunch' ? 'bg-amber-50 border-amber-200 text-amber-700' : 'bg-yellow-50 border-yellow-200 text-yellow-700' }}">
                                {{ $dept['queuePaused'] && $dept['pauseSource'] === 'lunch' ? 'Lunch break — queues resume at '.$dept['lunchEnd'] : ($dept['queuePaused'] ? 'Queue is temporarily paused — please wait' : '') }}
                            </div>

                            <div class="text-center">
                                <div class="text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-3">Now Serving</div>

                                <div id="dept-{{ $department->id }}-serving-single">
                                    <div class="ticket-xl text-primary" id="dept-{{ $department->id }}-current">{{ $dept['state']['currentNumber'] }}</div>
                                </div>
                                <div id="dept-{{ $department->id }}-serving-multi" class="hidden grid grid-cols-2 gap-3"></div>

                                <div id="dept-{{ $department->id }}-windows" class="mt-3 text-xs font-semibold text-slate-400">
                                    @if($dept['state']['servingCount'] > 1)
                                        {{ $dept['state']['servingCount'] }} windows serving
                                    @elseif($dept['state']['servingCount'] === 1 && $dept['state']['currentServing']?->counter)
                                        Serving at <span class="text-slate-600">{{ $dept['state']['currentServing']->counter->name }}</span>
                                    @elseif($dept['state']['servingCount'] === 1)
                                        1 window serving
                                    @endif
                                </div>
                            </div>

                            <div class="text-center pt-3 border-t border-dashed border-slate-200">
                                <div class="text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-2">Next in Line</div>
                                <div class="ticket-lg text-slate-400" id="dept-{{ $department->id }}-next">{{ $dept['state']['nextNumber'] }}</div>
                                <div class="flex flex-wrap justify-center gap-1.5 mt-3" id="dept-{{ $department->id }}-waiting-list">
                                    @forelse($dept['state']['waitingList']->take(5) as $entry)
                                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-500 text-[11px] font-bold">{{ $entry->ticket_number }}</span>
                                    @empty
                                        <span class="text-xs text-slate-300 font-semibold">No one in line yet</span>
                                    @endforelse
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div class="bg-yellow-50 rounded-xl p-3 text-center">
                                    <div class="text-2xl font-black text-yellow-600" id="dept-{{ $department->id }}-waiting-count">{{ $dept['state']['waitingCount'] }}</div>
                                    <div class="text-[11px] font-semibold text-yellow-500 mt-0.5">Students Waiting</div>
                                </div>
                                <div class="bg-blue-50 rounded-xl p-3 text-center">
                                    <div class="text-2xl font-black text-blue-600" id="dept-{{ $department->id }}-est-wait">
                                        {{ $dept['queuePaused'] ? 'On Break' : ($dept['state']['waitingCount'] > 0 ? '~' . round($dept['state']['waitingCount'] * $dept['avgServeTime']) . ' min' : 'Ready') }}
                                    </div>
                                    <div class="text-[11px] font-semibold text-blue-400 mt-0.5" id="dept-{{ $department->id }}-avg-label">Est. Wait (avg {{ $dept['avgServeTime'] }} min/ticket)</div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- CTA + How it works --}}
        <div class="md:col-span-2 flex flex-col gap-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col flex-1">
                <div class="w-12 h-12 rounded-2xl bg-primary flex items-center justify-center text-white text-2xl mx-auto mb-4">
                    <i class="bi bi-ticket-perforated-fill"></i>
                </div>
                <h2 class="text-lg font-bold text-slate-800 text-center mb-2">Virtual Ticketing</h2>
                <p class="text-sm text-slate-400 text-center mb-6 leading-relaxed">
                    Skip the line. Get a virtual ticket and we'll notify you via SMS when it's your turn.
                </p>
                <div class="flex flex-col gap-2 mt-auto">
                    <a href="{{ route('register') }}"
                        class="w-full flex items-center justify-center gap-2 bg-primary hover:bg-primary-dark text-white font-semibold text-sm px-4 py-3 rounded-xl transition-colors">
                        <i class="bi bi-phone"></i> Verify Phone to Get a Ticket
                    </a>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-6">
                <div class="text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-4 text-center">How it works</div>
                <ol class="flex flex-col gap-3.5">
                    @foreach([
                        ['Verify your phone', 'One-time SMS OTP code'],
                        ['Get your ticket', 'A ticket number is issued instantly'],
                        ['Get notified', "We'll text you when it's your turn"],
                        ['Go to your window', 'Show your ticket at the assigned counter'],
                    ] as $index => $step)
                        <li class="flex gap-3 items-start">
                            <span class="w-6 h-6 rounded-full bg-primary/10 text-primary text-[11px] font-black flex items-center justify-center shrink-0 mt-0.5">{{ $index + 1 }}</span>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-700 leading-tight">{{ $step[0] }}</p>
                                <p class="text-xs text-slate-400 mt-0.5 leading-snug">{{ $step[1] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

    </div>

    <footer class="mt-8 pb-2 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-[11px] font-semibold text-slate-400">
        <span>© {{ now()->year }} ACLC Mandaue</span>
        <a href="{{ route('tv') }}" class="hover:text-primary transition-colors">TV Display</a>
    </footer>
</div>
@endsection

@section('scripts')
<script>
const departmentIds = @json($departments->pluck('id')->values());
const initialWaiting = @json($departments->map(fn ($d) => $departmentStates[$d->id]['state']['waitingCount'])->values());
const lunchEnd = @json($lunchEnd);

const waitingTotals = {};
departmentIds.forEach((id, index) => { waitingTotals[id] = Number(initialWaiting[index] ?? 0); });

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[char]));
}

function updateSummary() {
    const el = document.getElementById('dashboard-summary');
    if (!el || !departmentIds.length) return;

    const total = departmentIds.reduce((sum, id) => sum + (waitingTotals[id] ?? 0), 0);
    const depts = departmentIds.length;
    el.textContent = `${depts} open department${depts === 1 ? '' : 's'} · ${total} student${total === 1 ? '' : 's'} waiting`;
}

function markUpdated() {
    const el = document.getElementById('dashboard-updated');
    if (!el) return;
    el.textContent = 'updated ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

function renderPublicQueue(data) {
    const id = data.department_id;
    if (!id) return;

    const current = document.getElementById(`dept-${id}-current`);
    const single = document.getElementById(`dept-${id}-serving-single`);
    const multi = document.getElementById(`dept-${id}-serving-multi`);
    const windows = document.getElementById(`dept-${id}-windows`);
    const next = document.getElementById(`dept-${id}-next`);
    const waiting = document.getElementById(`dept-${id}-waiting-count`);
    const estimate = document.getElementById(`dept-${id}-est-wait`);
    const averageLabel = document.getElementById(`dept-${id}-avg-label`);
    const status = document.getElementById(`dept-${id}-status`);
    const pauseNote = document.getElementById(`dept-${id}-pause-note`);
    const list = document.getElementById(`dept-${id}-waiting-list`);
    const average = Number(data.avg_serve_mins ?? 0);
    const paused = Boolean(data.queue_paused);
    const servings = Array.isArray(data.current_servings) ? data.current_servings : [];

    if (single && multi) {
        if (servings.length > 1) {
            single.classList.add('hidden');
            multi.classList.remove('hidden');
            multi.innerHTML = servings.map(item => `
                <div class="rounded-xl bg-primary/5 border border-primary/10 p-3 text-center">
                    <div class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">${escapeHtml(item.counter_name || 'Window')}</div>
                    <div class="ticket-lg text-primary mt-1">${escapeHtml(item.ticket_number || '--')}</div>
                </div>`).join('');
        } else {
            multi.classList.add('hidden');
            multi.innerHTML = '';
            single.classList.remove('hidden');
            if (current && data.current !== undefined) current.innerText = data.current;
        }
    }

    if (windows) {
        const count = Number(data.serving_count ?? servings.length);
        if (count > 1) {
            windows.textContent = `${count} windows serving`;
        } else if (count === 1) {
            const counterName = servings[0]?.counter_name;
            windows.innerHTML = counterName
                ? `Serving at <span class="text-slate-600">${escapeHtml(counterName)}</span>`
                : '1 window serving';
        } else {
            windows.textContent = '';
        }
    }

    if (next && data.next !== undefined) next.innerText = data.next;
    if (waiting && data.waiting_count !== undefined) {
        waiting.innerText = data.waiting_count;
        waitingTotals[id] = Number(data.waiting_count);
    }
    if (estimate && data.waiting_count !== undefined) {
        estimate.innerText = paused
            ? 'On Break'
            : (data.waiting_count > 0 ? `~${Math.round(data.waiting_count * average)} min` : 'Ready');
    }
    if (averageLabel && average) averageLabel.innerText = `Est. Wait (avg ${average} min/ticket)`;

    if (list && Array.isArray(data.waiting_list)) {
        list.innerHTML = data.waiting_list.length
            ? data.waiting_list.slice(0, 5).map(item =>
                `<span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-500 text-[11px] font-bold">${escapeHtml(item.ticket_number)}</span>`
            ).join('')
            : '<span class="text-xs text-slate-300 font-semibold">No one in line yet</span>';
    }

    if (status) {
        status.className = `${paused ? 'bg-yellow-50 text-yellow-700' : 'badge-live bg-green-50 text-green-700'} inline-flex items-center gap-1.5 text-xs font-bold px-3 py-1.5 rounded-full`;
        status.innerHTML = `<span class="w-1.5 h-1.5 ${paused ? 'bg-yellow-500' : 'bg-green-500'} rounded-full" aria-hidden="true"></span>${paused ? 'ON BREAK' : 'LIVE'}`;
    }

    if (pauseNote) {
        if (paused) {
            const isLunch = data.pause_source === 'lunch';
            pauseNote.classList.remove('hidden');
            pauseNote.className = `rounded-xl border px-3 py-2 text-xs font-semibold text-center ${isLunch ? 'bg-amber-50 border-amber-200 text-amber-700' : 'bg-yellow-50 border-yellow-200 text-yellow-700'}`;
            pauseNote.innerText = isLunch
                ? `Lunch break — queues resume at ${lunchEnd || '13:30'}`
                : 'Queue is temporarily paused — please wait';
        } else {
            pauseNote.classList.add('hidden');
        }
    }

    updateSummary();
}

async function refreshPublicQueue() {
    try {
        const response = await fetch('{{ route("api.queueStatus") }}?all=1');
        if (!response.ok) return;
        const data = await response.json();
        (data.departments || []).forEach(renderPublicQueue);
        markUpdated();
    } catch (error) {
        // Keep the last known state and retry on the next polling interval.
    }
}

var echoAttached = false;
function attachRealtime() {
    if (echoAttached || !window.Echo || !departmentIds.length) return;
    echoAttached = true;
    departmentIds.forEach(id => {
        window.Echo.channel(`queue.${id}`).listen('.queue.updated', data => {
            renderPublicQueue(data);
            markUpdated();
        });
    });
}
attachRealtime();
window.addEventListener('echo:ready', attachRealtime);

// Pause polling while the tab is hidden; refresh immediately on return.
var pollTimer = null;
function startPolling() {
    if (pollTimer) return;
    pollTimer = setInterval(refreshPublicQueue, 5000);
}
function stopPolling() {
    clearInterval(pollTimer);
    pollTimer = null;
}
document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
        stopPolling();
    } else {
        refreshPublicQueue();
        startPolling();
    }
});

refreshPublicQueue();
startPolling();
</script>
@endsection
