<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $session->title }} — Teehive LIVE</title>
    <script>
        window.JITSI = {
            domain: "{{ $jitsi->domain() }}",
            room: "{{ $session->room_name }}",
            jwt: @json($jwt),
            displayName: @json($identity['name']),
            email: @json($identity['email'] ?? null),
            moderator: @json($moderator),
            observer: @json($observer),
            forceLobby: @json($jitsi->shouldForceLobby()),
            enrollmentId: {{ (int) request('enrollment', 0) }},
            attendanceUrl: "{{ route('live.attendance', $session) }}",
            csrf: "{{ csrf_token() }}"
        };
    </script>
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        html,body{height:100%}
        body{background:#0B0D10;color:#FAF5E8;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;display:flex;flex-direction:column;overflow:hidden}
        header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 16px;background:#11141A;border-bottom:2px solid #019F98;flex-wrap:wrap}
        .brand{display:flex;align-items:center;gap:10px;min-width:0}
        .badge-live{background:#019F9820;color:#019F98;border:1px solid #019F9833;font-weight:800;font-size:10px;letter-spacing:2px;padding:4px 8px;border-radius:6px;white-space:nowrap}
        .title{font-weight:800;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .sub{color:#019F98;font-size:10px;letter-spacing:1px;text-transform:uppercase;white-space:nowrap}
        .chip{display:inline-flex;align-items:center;gap:6px;font-size:10px;font-weight:700;padding:5px 10px;border-radius:999px;white-space:nowrap}
        .chip svg,.btn svg.icon{width:11px;height:11px;flex-shrink:0}
        .chip-lobby-on{background:#FDA90220;color:#FDA902;border:1px solid #FDA90244}
        .chip-lobby-off{background:#FAF5E820;color:#FAF5E880;border:1px solid #FAF5E833}
        .chip-moderator{background:#019F9815;color:#019F98;border:1px solid #019F9844}
        .chip-observer{background:#FF007F15;color:#FF007F;border:1px solid #FF007F44}
        nav{display:flex;align-items:center;gap:8px;flex-wrap:wrap;justify-content:flex-end}
        .btn{font:inherit;font-size:10px;font-weight:700;letter-spacing:1px;text-transform:uppercase;padding:7px 12px;border-radius:8px;cursor:pointer;border:1px solid transparent;transition:all .15s}
        .btn-mint{background:#019F98;color:#0B0D10;border-color:#019F98}
        .btn-mint:hover{filter:brightness(1.1)}
        .btn-outline{background:transparent;color:#FAF5E8cc;border-color:#FAF5E833}
        .btn-outline:hover{border-color:#FAF5E866}
        .btn-danger{background:transparent;color:#FF6B6B;border-color:#FF6B6B55}
        .btn-danger:hover{background:#FF6B6B22}
        #meet{flex:1;min-height:0}
        .notice{position:fixed;bottom:16px;left:50%;transform:translateX(-50%);z-index:10;background:#11141A;border:2px solid #019F98;color:#019F98;font-size:10px;font-weight:700;letter-spacing:1px;padding:8px 14px;border-radius:8px;display:none}
        @media(max-width:640px){
            .title{font-size:12px;max-width:38vw}
            .sub{display:none}
            .hide-xs{display:none}
        }
    </style>
</head>
<body>
<header>
    <div class="brand">
        <span class="badge-live">● TEEHIVE LIVE</span>
        <div>
            <div class="title">{{ $session->title }}</div>
            <div class="sub">{{ $jitsi->domain() }}</div>
        </div>
    </div>
    <nav>
        @if($moderator)
            <span class="chip hide-xs chip-moderator"><svg class="icon" fill="currentColor" viewBox="0 0 24 24"><path d="M13 2L3 14h7l-1 8 10-12h-7l1-8z"/></svg> MODERATOR</span>
            <button class="btn btn-mint" id="lobbyBtn">Enable Lobby</button>
        @elseif($observer)
            <span class="chip chip-observer"><svg class="icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg> OBSERVER</span>
        @endif
        <button class="btn btn-outline" id="copyLink" title="Copy private join link">
            <span class="hide-xs">Copy Link</span><svg class="icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 010 5.656l-4 4a4 4 0 01-5.656-5.657l1.914-1.914"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.172 13.828a4 4 0 010-5.657l4-4a4 4 0 015.656 5.657l-1.914 1.914"/></svg>
        </button>
        <a class="btn btn-danger no-underline" href="@if(session('active_child_id')){{ route('child.dashboard') }}@elseif(auth()->user()?->role === 'teacher'){{ route('teacher.dashboard') }}@elseif(auth()->user()?->isParent()){{ route('parent.dashboard') }}@else{{ route('admin.dashboard') }}@endif">
            Leave
        </a>
    </nav>
</header>
<div id="meet"></div>
<div class="notice" id="notice"></div>

<script src="{{ $jitsi->externalApiUrl() }}"></script>
<script>
    (function () {
        const C = window.JITSI;
        const container = document.getElementById('meet');

        const configOverwrite = {
            prejoinConfig: { enabled: true },
            disableDeepLinking: true,
            defaultLanguage: 'en',
            enableClosePage: false,
            liveStreamingEnabled: false,
            recordingEnabled: false,
            hideInviteMoreHeader: true,
            startWithAudioMuted: C.observer || !C.moderator,
            startWithVideoMuted: C.observer || !C.moderator,
            startAudioOnly: C.observer,
            toolbarButtons: [
                'microphone', 'camera', 'closedcaptions', 'desktop', 'fullscreen',
                'fodeviceselection', 'hangup', 'profile', 'chat', 'recording',
                'livestreaming', 'etherpad', 'sharedvideo', 'shareaudio',
                'embedmeeting', 'raisehand', 'videoquality', 'filmstrip',
                'invite', 'feedback', 'stats', 'shortcuts', 'tileview', 'videobackgroundblur', 'download', 'help', 'mute-everyone', 'security'
            ]
        };

        const interfaceConfigOverwrite = {
            TOOLBAR_BUTTONS: [
                'microphone', 'camera', 'fullscreen', 'hangup', 'profile',
                'chat', 'raisehand', 'recording', 'tileview', 'security'
            ],
            SHOW_JITSI_WATERMARK: false,
            SHOW_WATERMARK_FOR_GUESTS: false,
            SHOW_BRAND_WATERMARK: false,
            HIDE_INVITE_MORE_HEADER: true,
            TILE_VIEW_MAX_COLUMNS: 5,
            DEFAULT_BACKGROUND: '#0B0D10',
            MOBILE_APP_PROMO: false,
            DISABLE_JOIN_LEAVE_NOTIFICATIONS: false
        };

        const options = {
            roomName: C.room,
            width: '100%',
            height: '100%',
            parentNode: container,
            configOverwrite,
            interfaceConfigOverwrite,
            userInfo: {
                displayName: C.displayName,
                email: C.email || '',
            },
            lang: 'en'
        };

        if (C.jwt) {
            options.jwt = C.jwt;
        }

        const api = new JitsiMeetExternalAPI(C.domain, options);
        let lobbyOn = C.forceLobby && C.moderator;
        let attendanceSent = false;

        const notice = document.getElementById('notice');
        function flash(msg, ms) {
            notice.textContent = msg;
            notice.style.display = 'block';
            clearTimeout(flash.t);
            flash.t = setTimeout(() => { notice.style.display = 'none'; }, ms || 2600);
        }

        const lobbyBtn = document.getElementById('lobbyBtn');
        function renderLobbyChip() {
            if (!lobbyBtn) return;
            lobbyBtn.textContent = lobbyOn ? 'Lobby ON' : 'Enable Lobby';
            lobbyBtn.style.background = lobbyOn ? '#FDA902' : '#019F98';
            lobbyBtn.style.borderColor = lobbyOn ? '#FDA902' : '#019F98';
        }
        renderLobbyChip();

        function sendAttendance() {
            if (attendanceSent || !C.enrollmentId) return;
            attendanceSent = true;
            fetch(C.attendanceUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': C.csrf
                },
                body: JSON.stringify({ enrollment_id: C.enrollmentId })
            }).catch(() => {});
        }

        api.addEventListeners({
            readyToClose: () => {
                window.location.href = document.querySelector('.btn-danger').href;
            },
            videoConferenceJoined: () => {
                sendAttendance();
                if (C.moderator && C.forceLobby && lobbyOn) {
                    try { api.executeCommand('toggleLobby'); } catch (e) {}
                }
                if (C.moderator) {
                    flash('You are the presenter. Students wait in the lobby until you admit them.', 5000);
                } else if (C.observer) {
                    flash('Observer mode — watching only.', 3000);
                }
            },
            lobbyToggled: (e) => {
                lobbyOn = e.lobbyEnabled;
                renderLobbyChip();
            },
            participantRoleChanged: () => {},
            errorOccurred: (e) => {
                if (e && e.error === 200) {
                    flash('Connection error — try reconnecting.', 4000);
                }
            }
        });

        if (C.moderator && lobbyBtn) {
            lobbyBtn.addEventListener('click', () => {
                lobbyOn = !lobbyOn;
                renderLobbyChip();
                try { api.executeCommand('toggleLobby'); } catch (e) {}
            });
        }

        if (document.getElementById('copyLink')) {
            document.getElementById('copyLink').addEventListener('click', () => {
                const text = window.location.href;
                const done = () => flash('Join link copied.', 1800);
                const fallback = () => {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy'); } catch (e) {}
                    document.body.removeChild(ta);
                    done();
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done).catch(fallback);
                } else {
                    fallback();
                }
            });
        }
    })();
</script>
</body>
</html>