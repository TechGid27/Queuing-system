<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>ACLC Queue Display</title>
    <link rel="icon" type="image/x-icon"      href="/favicon/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon/favicon-32x32.png">
    <link rel="apple-touch-icon"              href="/favicon/apple-touch-icon.png">
    <link rel="manifest"                      href="/favicon/site.webmanifest">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                }
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <script src="https://js.pusher.com/8.2.0/pusher.min.js" defer></script>
    <script>
        window.PUSHER_APP_KEY     = "{{ config('broadcasting.connections.pusher.key') }}";
        window.PUSHER_APP_CLUSTER = "{{ config('broadcasting.connections.pusher.options.cluster') }}";
        window.PUSHER_HOST        = "{{ config('broadcasting.connections.pusher.options.host', '') }}";
        window.PUSHER_PORT        = "{{ config('broadcasting.connections.pusher.options.port', 443) }}";
        window.PUSHER_SCHEME      = "{{ config('broadcasting.connections.pusher.options.scheme', 'https') }}";
    </script>
    <style>
        * { box-sizing: border-box; }
        html { margin: 0; padding: 0; width: 100%; }
        body {
            margin: 0;
            padding: 0;
            width: 100%;
            min-height: 100vh;
            font-family: 'Inter', sans-serif;
            background: #0b1220;
            color: #fff;
        }

        .label-tag {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }

        .tv-ticket {
            font-size: clamp(40px, 12vw, 64px);
            font-weight: 900;
            letter-spacing: -0.04em;
            line-height: 1;
            font-variant-numeric: tabular-nums;
        }

        .tv-ticket-sm {
            font-size: clamp(18px, 5vw, 24px);
            font-weight: 900;
            letter-spacing: -0.03em;
            line-height: 1.1;
            font-variant-numeric: tabular-nums;
        }

        .tv-window-ticket {
            font-size: clamp(18px, 5vw, 24px);
            font-weight: 900;
            letter-spacing: -0.03em;
            line-height: 1;
            font-variant-numeric: tabular-nums;
        }

        .live-dot { opacity: 1; }

        @keyframes ticker {
            from { transform: translateX(0); }
            to   { transform: translateX(-50%); }
        }
        .ticker-inner {
            display: inline-flex;
            white-space: nowrap;
            color: #bfdbfe;
            font-size: 13px;
            font-weight: 500;
            animation: ticker 40s linear infinite;
        }
        .ticker-segment { display: inline-flex; }
        .ticker-item {
            display: inline-flex;
            align-items: center;
            gap: 40px;
            padding-right: 40px;
        }
        .ticker-item::after {
            content: '•';
            color: rgba(148, 163, 184, .45);
        }

        /* ── Mobile-first (default) ── */
        .tv-grid {
            display: grid;
            gap: 12px;
            padding: 12px;
            min-height: 0;
            flex: 1;
            grid-template-columns: 1fr;
            grid-auto-rows: auto;
        }

        .tv-dept-card {
            display: flex;
            flex-direction: column;
            gap: 8px;
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 14px;
            padding: 12px 14px;
            min-width: 0;
            overflow: hidden;
        }

        .tv-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-shrink: 0;
        }

        .tv-card-serving {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
            text-align: center;
            min-height: 0;
            overflow: hidden;
            padding-top: 0;
        }

        .tv-window-grid {
            display: grid;
            gap: 6px;
            width: 100%;
            min-height: 0;
            grid-template-columns: repeat(var(--win-cols, 1), minmax(0, 1fr));
        }

        .tv-window-tile {
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 10px;
            padding: 10px 6px;
            text-align: center;
            min-width: 0;
            min-height: 72px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 4px;
            overflow: hidden;
        }

        .tv-window-tile.is-idle {
            opacity: 1;
            background: rgba(148, 163, 184, 0.1);
            border: 2px dashed rgba(203, 213, 225, 0.5);
        }
        .tv-window-tile.is-idle .tv-window-name {
            color: #f1f5f9 !important;
            font-size: 11px !important;
        }
        .tv-window-tile.is-idle .tv-window-ticket {
            color: #f8fafc !important;
            font-size: clamp(20px, 5vw, 28px) !important;
            font-weight: 900 !important;
            line-height: 1 !important;
            opacity: 1 !important;
        }
        .tv-idle-bar {
            display: block;
            width: 48px;
            height: 6px;
            border-radius: 3px;
            background: #e2e8f0;
            box-shadow: 0 0 0 2px rgba(226, 232, 240, 0.12);
        }
        .tv-window-tile.is-idle .tv-idle-tag {
            display: inline-block !important;
            margin-top: 0 !important;
            padding: 2px 8px !important;
            font-size: 11px !important;
            font-weight: 900 !important;
            letter-spacing: 0.12em !important;
            color: #0f172a !important;
            background: #e2e8f0 !important;
            border-radius: 999px !important;
            line-height: 1.3 !important;
        }

        .tv-card-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 6px;
            border-top: 1px solid rgba(255,255,255,0.08);
            padding-top: 6px;
            flex-shrink: 0;
        }

        .tv-stat { text-align: center; min-width: 0; }

        .tv-stat-label {
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 2px;
        }

        .tv-chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 3px 9px;
            border-radius: 6px;
            background: rgba(255,255,255,0.1);
            color: #e2e8f0;
            font-size: 13px;
            font-weight: 800;
            font-variant-numeric: tabular-nums;
        }

        .tv-chip-first { background: #facc15; color: #0f172a; }

        .tv-upnext {
            flex-shrink: 0;
            border-top: 1px solid rgba(255,255,255,0.08);
            padding-top: 6px;
        }

        .tv-conn {
            display: none;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 6px 16px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            flex-shrink: 0;
        }
        .tv-conn.is-visible { display: flex; }
        .tv-conn.is-warn {
            background: rgba(250, 204, 21, 0.12);
            color: #fde047;
            border-bottom: 1px solid rgba(250, 204, 21, 0.25);
        }
        .tv-conn.is-error {
            background: rgba(248, 113, 113, 0.12);
            color: #fca5a5;
            border-bottom: 1px solid rgba(248, 113, 113, 0.25);
        }

        .tv-idle-note {
            font-size: 12px;
            font-weight: 600;
            color: #64748b;
            margin-top: 6px;
        }

        /* ── Tablet: 2 columns ── */
        @media (min-width: 640px) {
            .tv-grid {
                grid-template-columns: repeat(2, 1fr);
                padding: 14px 16px;
                gap: 14px;
            }
        }

        /* ── Desktop / small TV ── */
        @media (min-width: 1024px) {
            html, body { height: 100%; overflow: hidden; }
            body { height: 100vh; }

            .tv-grid {
                grid-template-columns: repeat(var(--tv-cols, 2), 1fr);
                grid-template-rows: repeat(var(--tv-rows, 2), 1fr);
                grid-auto-rows: unset;
                overflow: hidden;
                padding: 14px 18px 16px;
            }

            .tv-dept-card { overflow: hidden; }

            .tv-window-tile { min-height: 0; height: 100%; }

            .tv-ticket { font-size: 64px; }
            .tv-ticket-sm { font-size: 24px; }
            .tv-window-ticket { font-size: 24px; }
            .tv-window-tile.is-idle .tv-window-ticket { font-size: 28px !important; }
        }

        /* ── Wide TV ── */
        @media (min-width: 1440px) and (min-height: 800px) {
            .label-tag { font-size: 13px; }
        }
    </style>
</head>
<body class="flex flex-col min-h-screen md:h-screen md:overflow-hidden">

    {{-- ── TOP BAR ── --}}
    <header class="flex items-center justify-between gap-3 px-4 sm:px-6 lg:px-8 py-3 border-b border-white/10 shrink-0 bg-white/[0.04]">
        <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
            <img src="/newAclcLogo-BQdiVkLw-removebg-preview.png" alt="ACLC Logo" class="w-9 sm:w-10 h-9 sm:h-10 object-contain shrink-0 rounded-full bg-white">
            <div class="min-w-0">
                <div class="text-white font-black text-base sm:text-lg tracking-tight leading-none">ACLC Mandaue</div>
                <div class="text-slate-400 text-[11px] sm:text-xs font-medium mt-0.5 truncate">All Departments — Virtual Queue</div>
            </div>
        </div>
        <div class="flex items-center gap-2.5 sm:gap-4 shrink-0">
            <div class="flex items-center gap-2 px-2.5 sm:px-3 py-1.5 rounded-full border border-green-500/30 bg-green-500/10" id="tv-live-pill">
                <span class="w-1.5 h-1.5 rounded-full bg-green-400" id="tv-live-dot"></span>
                <span class="text-green-400 text-[10px] sm:text-[11px] font-bold tracking-widest" id="tv-live-label">LIVE</span>
            </div>
            <div class="text-right">
                <div class="text-white font-bold text-sm sm:text-base tabular-nums leading-none" id="tv-clock">--:--</div>
                <div class="text-slate-500 text-[10px] sm:text-[11px] mt-0.5" id="tv-date">--</div>
            </div>
        </div>
    </header>

    {{-- ── CONNECTION STATUS (errors & recovery) ── --}}
    <div class="tv-conn" id="tv-conn" role="status" aria-live="polite">
        <i class="bi" id="tv-conn-icon"></i>
        <span id="tv-conn-text"></span>
    </div>

    {{-- ── DEPARTMENT TILES (fixed grid) ── --}}
    @php
        $deptCount = $departments->count();
        if ($deptCount <= 1) {
            $tvCols = 1; $tvRows = 1;
        } elseif ($deptCount <= 2) {
            $tvCols = 2; $tvRows = 1;
        } elseif ($deptCount <= 4) {
            $tvCols = 2; $tvRows = 2;
        } elseif ($deptCount <= 6) {
            $tvCols = 3; $tvRows = 2;
        } elseif ($deptCount <= 9) {
            $tvCols = 3; $tvRows = 3;
        } else {
            $tvCols = 4; $tvRows = (int) ceil($deptCount / 4);
        }
    @endphp
    <div class="tv-grid" id="tv-grid" style="--tv-cols: {{ $tvCols }}; --tv-rows: {{ $tvRows }};">
        @forelse($departments as $department)
            @php
                $dept = $departmentStates[$department->id];
                $servings = $dept['state']['currentServings'];
                $nextRaw = (string) $dept['state']['nextNumber'];
                $nextDisplay = in_array($nextRaw, ['Waiting', '--', '', '0'], true) ? '—' : $nextRaw;
                $winCols = max(1, $dept['counters']->count() ?: $servings->count() ?: 1);
            @endphp
            <div class="tv-dept-card" data-dept="{{ $department->id }}" id="tv-dept-{{ $department->id }}">

                <div class="tv-card-header">
                    <div class="label-tag text-slate-300 truncate">{{ $department->name }}</div>
                    <span class="tv-dept-status inline-flex items-center gap-1.5 text-[10px] font-bold px-2.5 py-1 rounded-full shrink-0
                        {{ $dept['queuePaused'] ? 'bg-amber-400/15 text-amber-300 border border-amber-400/30' : 'bg-green-500/10 text-green-400 border border-green-500/30' }}">
                        <span class="w-1.5 h-1.5 rounded-full tv-dept-status-dot {{ $dept['queuePaused'] ? 'bg-amber-400' : 'bg-green-400' }}"></span>
                        <span class="tv-dept-status-text">{{ $dept['queuePaused'] ? 'ON BREAK' : 'LIVE' }}</span>
                    </span>
                </div>

                <div class="tv-dept-pause shrink-0 rounded-lg px-3 py-1.5 text-center text-[11px] font-bold
                    {{ $dept['queuePaused'] ? 'bg-amber-400/15 text-amber-200 border border-amber-400/30' : 'hidden' }}"
                    id="tv-dept-{{ $department->id }}-pause">
                    @if($dept['queuePaused'] && $dept['pauseSource'] === 'lunch')
                        LUNCH BREAK — queues resume at {{ $dept['lunchEnd'] }}
                    @elseif($dept['queuePaused'])
                        QUEUE ON BREAK — please wait
                    @endif
                </div>

                <div class="tv-card-serving">
                    <div class="label-tag text-blue-300/90 mb-2 shrink-0">Now Serving</div>
                    <div class="tv-dept-serving w-full">
                        @if($dept['counters']->isNotEmpty())
                            <div class="tv-window-grid" style="--win-cols: {{ $winCols }};">
                                @foreach($dept['counters'] as $counter)
                                    @php
                                        $serving = $servings->firstWhere('counter_id', $counter->id);
                                    @endphp
                                    <div class="tv-window-tile {{ $serving ? '' : 'is-idle' }}" data-window="{{ $counter->id }}">
                                        <div class="tv-window-name text-[11px] font-bold tracking-widest text-blue-200/80 uppercase truncate">{{ $counter->name }}</div>
                                        @if($serving)
                                            <div class="tv-window-ticket text-white" data-window-ticket>{{ $serving->ticket_number }}</div>
                                        @else
                                            <span class="tv-idle-bar" aria-hidden="true"></span>
                                            <div class="tv-window-ticket" data-window-ticket aria-label="No ticket">--</div>
                                            <span class="tv-idle-tag">IDLE</span>
                                        @endif
                                        @if($counter->queue_paused)
                                            <div class="text-[11px] font-bold text-amber-300">PAUSED</div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @elseif($servings->count() > 1)
                            <div class="tv-window-grid" style="--win-cols: {{ $servings->count() }};">
                                @foreach($servings as $serving)
                                    <div class="tv-window-tile">
                                        <div class="text-[10px] font-bold tracking-widest text-blue-200/80 uppercase mb-1">{{ $serving->counter?->name ?? 'Window' }}</div>
                                        <div class="tv-window-ticket text-white">{{ $serving->ticket_number }}</div>
                                    </div>
                                @endforeach
                            </div>
                        @elseif($servings->count() === 1)
                            <div class="tv-ticket text-white">{{ $servings->first()->ticket_number }}</div>
                            <div class="text-blue-200 text-sm font-semibold mt-2">
                                @if($servings->first()->counter?->name)
                                    at <span class="text-white font-bold">{{ $servings->first()->counter->name }}</span>
                                @else
                                    now serving
                                @endif
                            </div>
                        @else
                            <div class="flex flex-col items-center gap-1.5 text-slate-500 pt-3">
                                <i class="bi bi-dash-circle text-2xl"></i>
                                <div class="text-sm font-semibold">No active ticket</div>
                                <div class="tv-idle-note">Next number will appear here</div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="tv-card-stats">
                    <div class="tv-stat">
                        <div class="tv-stat-label">Next</div>
                        <div class="tv-ticket-sm text-slate-200 tv-dept-next">{{ $nextDisplay }}</div>
                    </div>
                    <div class="tv-stat">
                        <div class="tv-stat-label">Waiting</div>
                        <div class="tv-ticket-sm text-yellow-400 tv-dept-waiting">{{ $dept['state']['waitingCount'] }}</div>
                    </div>
                    <div class="tv-stat">
                        <div class="tv-stat-label">Est. Wait</div>
                        <div class="tv-ticket-sm text-blue-400 tv-dept-est">
                            @if($dept['queuePaused'])
                                —
                            @elseif($dept['state']['waitingCount'] > 0)
                                ~{{ round($dept['state']['waitingCount'] * $dept['avgServeTime']) }}m
                            @else
                                None
                            @endif
                        </div>
                    </div>
                </div>

                <div class="tv-upnext">
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <div class="text-[10px] font-bold tracking-widest text-slate-400 uppercase">Up Next</div>
                        <div data-more class="text-[10px] font-bold text-slate-500 {{ $dept['state']['waitingCount'] > 5 ? '' : 'hidden' }}">+{{ max(0, $dept['state']['waitingCount'] - 5) }} more</div>
                    </div>
                    <div class="flex flex-wrap gap-1.5 tv-dept-list">
                        @forelse($dept['state']['waitingList']->take(5) as $entry)
                            <span class="tv-chip">{{ $entry->ticket_number }}</span>
                        @empty
                            <span class="text-xs text-slate-500 font-medium">Queue is clear</span>
                        @endforelse
                    </div>
                </div>
            </div>
        @empty
            <div style="grid-column: 1 / -1; grid-row: 1 / -1;" class="flex flex-col items-center justify-center text-slate-600">
                <i class="bi bi-building text-4xl mb-3"></i>
                <div class="text-base font-bold">No open queues</div>
                <div class="text-sm mt-1">Departments will appear here when they open.</div>
            </div>
        @endforelse
    </div>

    {{-- ── TICKER ── --}}
    <div class="shrink-0 overflow-hidden border-t border-white/10 py-2 bg-blue-900 mt-auto">
        @php
            $tickerMessages = [
                'Welcome to ACLC Mandaue',
                'Have your requirements ready before your number is called',
                'Get a ticket at '.request()->getHttpHost(),
                'You’ll get an SMS when it’s almost your turn',
                'Thank you for your patience',
            ];
        @endphp
        <div class="ticker-inner">
            @for($copy = 0; $copy < 2; $copy++)
                <span class="ticker-segment" @if($copy) aria-hidden="true" @endif>
                    @foreach($tickerMessages as $message)
                        <span class="ticker-item">{{ $message }}</span>
                    @endforeach
                </span>
            @endfor
        </div>
    </div>

<script>
const departmentIds = @json($departments->pluck('id')->values());
let realtimeDown = false;
let fetchFailed = false;

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[char]));
}

function setConnection(state) {
    const dot = document.getElementById('tv-live-dot');
    const label = document.getElementById('tv-live-label');
    const pill = document.getElementById('tv-live-pill');
    const banner = document.getElementById('tv-conn');
    const bannerIcon = document.getElementById('tv-conn-icon');
    const bannerText = document.getElementById('tv-conn-text');
    if (!dot || !label || !pill || !banner) return;

    const styles = {
        live:         { color: '#4ade80', text: 'LIVE',  pill: 'border-green-500/30 bg-green-500/10', labelCls: 'text-green-400' },
        polling:      { color: '#facc15', text: 'SYNC',  pill: 'border-amber-400/30 bg-amber-400/10', labelCls: 'text-amber-300' },
        reconnecting: { color: '#f87171', text: 'WAIT',  pill: 'border-red-400/30 bg-red-400/10',    labelCls: 'text-red-300' },
    };
    const style = styles[state] || styles.live;

    dot.style.background = style.color;
    label.innerText = style.text;
    label.className = style.labelCls + ' text-[11px] font-bold tracking-widest';
    pill.className = 'flex items-center gap-2 px-3 py-1.5 rounded-full border ' + style.pill;

    // Explicit connection banner (errors + recovery)
    if (state === 'live') {
        banner.classList.remove('is-visible', 'is-warn', 'is-error');
        bannerText.innerText = '';
    } else if (state === 'polling') {
        banner.classList.add('is-visible', 'is-warn');
        banner.classList.remove('is-error');
        bannerIcon.className = 'bi bi-arrow-repeat';
        bannerText.innerText = 'Live updates paused — refreshing every 5s';
    } else {
        banner.classList.add('is-visible', 'is-error');
        banner.classList.remove('is-warn');
        bannerIcon.className = 'bi bi-wifi-off';
        bannerText.innerText = 'Connection lost — reconnecting…';
    }
}

function setLiveIndicator(state) { setConnection(state); }

function renderServing(card, data) {
    const el = card.querySelector('.tv-dept-serving');
    if (!el) return;

    const servings = Array.isArray(data.current_servings) ? data.current_servings : [];
    const counters = Array.isArray(data.counters) ? data.counters : [];

        if (counters.length > 0) {
        const byCounter = {};
        servings.forEach(s => { if (s.counter_id) byCounter[String(s.counter_id)] = s; });

        el.innerHTML = `<div class="tv-window-grid" style="--win-cols: ${counters.length};">${counters.map(c => {
            const serving = byCounter[String(c.id)];
            const body = serving
                ? `<div class="tv-window-ticket text-white">${escapeHtml(String(serving.ticket_number ?? ''))}</div>`
                : `<span class="tv-idle-bar" aria-hidden="true"></span>
                   <div class="tv-window-ticket" aria-label="No ticket">--</div>
                   <span class="tv-idle-tag">IDLE</span>`;
            const status = c.queue_paused
                ? '<div class="text-[11px] font-bold text-amber-300">PAUSED</div>'
                : '';
            return `
            <div class="tv-window-tile ${serving ? '' : 'is-idle'}">
                <div class="tv-window-name text-[11px] font-bold tracking-widest text-blue-200/80 uppercase truncate">${escapeHtml(c.name)}</div>
                ${body}
                ${status}
            </div>`;
        }).join('')}</div>`;
    } else if (servings.length > 1) {
        el.innerHTML = `<div class="tv-window-grid" style="--win-cols: ${servings.length};">${servings.map(s => `
            <div class="tv-window-tile">
                <div class="text-[10px] font-bold tracking-widest text-blue-200/80 uppercase mb-1">${escapeHtml(s.counter_name || 'Window')}</div>
                <div class="tv-window-ticket text-white">${escapeHtml(s.ticket_number || '—')}</div>
            </div>`).join('')}</div>`;
    } else if (servings.length === 1) {
        const s = servings[0];
        el.innerHTML = `
            <div class="tv-ticket text-white">${escapeHtml(s.ticket_number || '—')}</div>
            <div class="text-blue-200 text-sm font-semibold mt-2">${s.counter_name
                ? `at <span class="text-white font-bold">${escapeHtml(s.counter_name)}</span>`
                : 'now serving'}</div>`;
    } else {
        el.innerHTML = `
            <div class="flex flex-col items-center gap-1.5 text-slate-500 pt-3">
                <i class="bi bi-dash-circle text-2xl"></i>
                <div class="text-sm font-semibold">No active ticket</div>
                <div class="tv-idle-note">Next number will appear here</div>
            </div>`;
    }
}

function renderTvDepartment(data) {
    const id = data.department_id;
    if (!id) return;

    const card = document.querySelector(`.tv-dept-card[data-dept="${id}"]`);
    if (!card) return;

    const paused = Boolean(data.queue_paused);
    const average = Number(data.avg_serve_mins ?? 0);
    const waitingCount = Number(data.waiting_count ?? 0);
    const nextRaw = data.next !== undefined ? String(data.next) : '';
    const nextDisplay = (!nextRaw || nextRaw === 'Waiting' || nextRaw === '--') ? '—' : nextRaw;

    renderServing(card, data);

    const next = card.querySelector('.tv-dept-next');
    if (next) next.innerText = nextDisplay;

    const waiting = card.querySelector('.tv-dept-waiting');
    if (waiting) waiting.innerText = waitingCount;

    const est = card.querySelector('.tv-dept-est');
    if (est) {
        est.innerText = paused
            ? '—'
            : (waitingCount > 0 ? `~${Math.round(waitingCount * average)}m` : 'None');
    }

    const status = card.querySelector('.tv-dept-status');
    const statusText = card.querySelector('.tv-dept-status-text');
    const statusDot = card.querySelector('.tv-dept-status-dot');
    if (status && statusText && statusDot) {
        status.className = `tv-dept-status inline-flex items-center gap-1.5 text-[10px] font-bold px-2.5 py-1 rounded-full shrink-0 ${paused ? 'bg-amber-400/15 text-amber-300 border border-amber-400/30' : 'bg-green-500/10 text-green-400 border border-green-500/30'}`;
        statusText.innerText = paused ? 'ON BREAK' : 'LIVE';
        statusDot.className = `w-1.5 h-1.5 rounded-full tv-dept-status-dot ${paused ? 'bg-amber-400' : 'bg-green-400'}`;
    }

    const pause = card.querySelector('.tv-dept-pause');
    if (pause) {
        if (paused) {
            const isLunch = data.pause_source === 'lunch';
            pause.classList.remove('hidden');
            pause.className = 'tv-dept-pause shrink-0 rounded-lg px-3 py-1.5 text-center text-[11px] font-bold bg-amber-400/15 text-amber-200 border border-amber-400/30';
            pause.innerText = isLunch
                ? `LUNCH BREAK — queues resume at ${data.lunch_end || '13:30'}`
                : 'QUEUE ON BREAK — please wait';
        } else {
            pause.classList.add('hidden');
            pause.innerText = '';
        }
    }

    const list = card.querySelector('.tv-dept-list');
    if (list && Array.isArray(data.waiting_list)) {
        list.innerHTML = data.waiting_list.length
            ? data.waiting_list.slice(0, 5).map((item, index) =>
                `<span class="tv-chip${index === 0 ? ' tv-chip-first' : ''}">${escapeHtml(item.ticket_number)}</span>`
            ).join('')
            : '<span class="text-xs text-slate-500 font-medium">Queue is clear</span>';
    }

    const moreBadge = card.querySelector('[data-more]');
    if (moreBadge) {
        const extra = Math.max(0, waitingCount - 5);
        moreBadge.innerText = extra > 0 ? `+${extra} more` : '';
        moreBadge.classList.toggle('hidden', extra <= 0);
    }
}

function updateClock() {
    const now = new Date();
    document.getElementById('tv-clock').innerText =
        now.toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit', hour12: true });
    document.getElementById('tv-date').innerText =
        now.toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
}
updateClock();
setInterval(updateClock, 1000);

async function refreshTvState() {
    try {
        const response = await fetch('{{ route("api.queueStatus") }}?all=1');
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const data = await response.json();
        (data.departments || []).forEach(renderTvDepartment);
        fetchFailed = false;
        setConnection(realtimeDown ? 'polling' : 'live');
    } catch (error) {
        fetchFailed = true;
        setConnection('reconnecting');
    }
}

function attachTvRealtime() {
    if (!window.Pusher || !window.PUSHER_APP_KEY || !departmentIds.length) return;
    if (window.__tvPusherAttached) return;
    window.__tvPusherAttached = true;

    const options = {
        cluster: window.PUSHER_APP_CLUSTER || 'mt1',
        forceTLS: window.PUSHER_SCHEME === 'https',
    };
    if (window.PUSHER_HOST) {
        options.wsHost = window.PUSHER_HOST;
        options.wsPort = Number(window.PUSHER_PORT);
        options.wssPort = Number(window.PUSHER_PORT);
        options.enabledTransports = ['ws', 'wss'];
    }

    const pusher = new Pusher(window.PUSHER_APP_KEY, options);
    pusher.connection.bind('connected', () => {
        realtimeDown = false;
        if (!fetchFailed) setConnection('live');
    });
    pusher.connection.bind('disconnected', () => {
        realtimeDown = true;
        if (!fetchFailed) setConnection('polling');
    });
    departmentIds.forEach(id => {
        pusher.subscribe(`queue.${id}`).bind('queue.updated', data => {
            renderTvDepartment(data);
            if (!fetchFailed) setConnection(realtimeDown ? 'polling' : 'live');
        });
    });
}

attachTvRealtime();
window.addEventListener('load', attachTvRealtime);

var pollTimer = null;
function startPolling() {
    if (pollTimer) return;
    pollTimer = setInterval(refreshTvState, 5000);
}
function stopPolling() {
    clearInterval(pollTimer);
    pollTimer = null;
}
document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
        stopPolling();
    } else {
        refreshTvState();
        startPolling();
    }
});

refreshTvState();
startPolling();
</script>
</body>
</html>
