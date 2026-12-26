/*
 * Office phone (PBX) for the admin, D-057.
 *
 * Loaded only when the page has the phone widget (staff with a line). Signs in to the shop's PBX
 * as the staff member's own extension (SIP over WSS + WebRTC, SIP.js), or plays a pretend call in
 * demo mode. The widget sits inside @persist, so the line stays up while staff move between
 * admin pages. Only one browser tab holds the line; Call buttons in other tabs ask it to dial.
 *
 * The server is told each step (started, answered, ended) and stamps the times itself.
 * Any element with data-hs-call data-number="01…" [data-order="123"] [data-name="…"] dials.
 */

const LEADER_KEY = 'hs-phone-leader';
const HEARTBEAT_MS = 2000;
const STALE_MS = 7000;
const tabId = Math.random().toString(36).slice(2);

const state = {
    status: 'off', // off | connecting | ready | offline | elsewhere | error
    message: '',
    call: null, // { uuid, direction, number, name, orderId, phase: dialing|ringing|incoming|talking|ended, startedAt, answeredAt, muted, result, info }
    open: false,
};

let el; // widget root
let config; // from the server
let ua; // SIP.js SimpleUser (sip mode)
let channel; // BroadcastChannel between tabs
let heartbeat;
let ringer;
let timerTick;
let demoTimer;
let signInTimer;

/* ---------- server ---------- */

async function api(path, body) {
    const res = await fetch(el.dataset.base + path, {
        method: body === undefined ? 'GET' : 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': el.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.message || 'Request failed (' + res.status + ')');
    return data;
}

const report = {
    start: (direction, number, orderId) => api('/calls', { direction, number, order_id: orderId || null }).then((d) => d.call),
    answered: (uuid) => (uuid ? api('/calls/' + uuid + '/answered', {}).catch(() => null) : Promise.resolve(null)),
    ended: (uuid, reason) => (uuid ? api('/calls/' + uuid + '/ended', { reason }).catch(() => null) : Promise.resolve(null)),
};

/* ---------- one tab holds the line ---------- */

function readLeader() {
    try {
        return JSON.parse(localStorage.getItem(LEADER_KEY) || 'null');
    } catch {
        return null;
    }
}

function isLeader() {
    const l = readLeader();
    return l && l.id === tabId;
}

function claimLeader(force = false) {
    const l = readLeader();
    if (!force && l && l.id !== tabId && Date.now() - l.at < STALE_MS) return false;
    localStorage.setItem(LEADER_KEY, JSON.stringify({ id: tabId, at: Date.now() }));
    return true;
}

function startHeartbeat() {
    clearInterval(heartbeat);
    heartbeat = setInterval(() => {
        if (isLeader()) {
            claimLeader(true);
        } else if (state.status !== 'elsewhere') {
            // Another tab took the line over.
            disconnect();
            setStatus('elsewhere');
        } else if (claimLeader()) {
            connect(); // the other tab was closed
        }
    }, HEARTBEAT_MS);
}

/* ---------- connect ---------- */

async function connect() {
    setStatus('connecting');
    try {
        config = await api('/config');
    } catch (e) {
        return setStatus('error', 'Could not load your line: ' + e.message);
    }
    if (!config.enabled) return setStatus('off', 'The office phone is not set up for you.');

    if (config.mode === 'demo') return setStatus('ready', 'Demo phone — no real calls are made');

    try {
        const { Web } = await import('sip.js');
        const audio = el.querySelector('[data-remote-audio]');
        ua = new Web.SimpleUser(config.wsServer, {
            aor: config.sipUri,
            media: { remote: { audio } },
            reconnectionAttempts: 6,
            reconnectionDelay: 4,
            userAgentOptions: {
                authorizationUsername: config.username,
                authorizationPassword: config.password,
                displayName: config.displayName,
                logBuiltinEnabled: false,
                sessionDescriptionHandlerFactoryOptions: {
                    iceGatheringTimeout: 1500,
                    peerConnectionConfiguration: { iceServers: config.iceServers.length ? config.iceServers : [{ urls: ['stun:stun.l.google.com:19302'] }] },
                },
            },
            delegate: {
                onCallReceived: onSipIncoming,
                onCallAnswered: () => onAnswered(),
                onCallHangup: () => onSipHangup(),
                onServerConnect: signIn,
                onServerDisconnect: () => setStatus('offline', 'Lost the connection to the PBX. Trying again…'),
                onRegistered: () => {
                    clearTimeout(signInTimer);
                    setStatus('ready');
                },
                onUnregistered: () => state.status === 'ready' && setStatus('offline'),
            },
        });
        config.password = null; // keep it in the phone only
        await ua.connect();
    } catch (e) {
        setStatus('error', 'Could not reach the PBX: ' + (e.message || e));
    }
}

/** Ready only once the PBX says yes (onRegistered); a refusal or silence is shown to the staff member. */
function signIn() {
    const failed = (why) => {
        clearTimeout(signInTimer);
        setStatus('error', 'Line ' + config.extension + ' could not sign in: ' + why);
    };
    clearTimeout(signInTimer);
    signInTimer = setTimeout(() => failed('the phone server did not answer.'), 15000);
    const requestDelegate = {
        onReject: (r) => failed('the phone server refused it (' + r.message.statusCode + '). Check the number and password in Settings → Phone.'),
    };
    ua?.register({ requestDelegate }).catch((e) => failed(e.message));
}

function disconnect() {
    clearTimeout(signInTimer);
    try {
        ua?.unregister().catch(() => {});
        ua?.disconnect().catch(() => {});
    } catch {
        /* already gone */
    }
    ua = null;
}

/* ---------- calls ---------- */

function cleanNumber(raw) {
    return String(raw || '').replace(/[^\d+*#]/g, '');
}

async function dial(number, orderId = null, name = '') {
    number = cleanNumber(number);
    if (!number) return toast('Enter a number to call.', true);

    if (state.status === 'elsewhere') {
        channel?.postMessage({ type: 'dial', number, orderId, name });
        return toast('Calling from your other admin tab, where the phone is open.');
    }
    if (state.status !== 'ready') return toast(state.message || 'The phone is not connected yet.', true);
    if (state.call && state.call.phase !== 'ended') return toast('Finish the current call first.', true);

    state.call = { uuid: null, direction: 'out', number, name, orderId, phase: 'dialing', startedAt: Date.now(), answeredAt: null, muted: false, info: null };
    state.open = true;
    render();
    lookup(number);

    try {
        state.call.uuid = await report.start('out', number, orderId);
    } catch (e) {
        state.call = null;
        render();
        return toast('Could not start the call: ' + e.message, true);
    }

    if (config.mode === 'demo') return demoOutgoing();

    let rejectCode = null;
    const thisCall = state.call;
    const target = 'sip:' + number + '@' + config.sipUri.split('@')[1];
    try {
        await ua.call(
            target,
            { extraHeaders: ['X-HS-Call-Id: ' + state.call.uuid], sessionDescriptionHandlerOptions: await micOptions() },
            { requestDelegate: { onReject: (r) => (rejectCode = r.message.statusCode), onProgress: () => setPhase('ringing') } },
        );
        thisCall.rejectCode = () => rejectCode;
        setPhase('ringing');
    } catch (e) {
        await finish('failed');
        toast('Call failed: ' + (e.message || e), true);
    }
}

function onSipIncoming() {
    const session = ua?.session;
    const identity = session?.remoteIdentity;
    const number = cleanNumber(identity?.uri?.user || '');
    if (state.call && state.call.phase !== 'ended') {
        ua.decline().catch(() => {}); // busy on another call: the PBX tries the next phone
        return;
    }
    incoming(number, identity?.displayName || '');
}

async function incoming(number, name) {
    state.call = { uuid: null, direction: 'in', number, name, orderId: null, phase: 'incoming', startedAt: Date.now(), answeredAt: null, muted: false, info: null };
    state.open = true;
    startRinger();
    render();
    lookup(number);
    if ('Notification' in window && Notification.permission === 'granted' && document.hidden) {
        try {
            new Notification('Incoming call', { body: name || number, tag: 'hs-phone' });
        } catch {
            /* not allowed */
        }
    }
    try {
        state.call.uuid = await report.start('in', number || 'unknown', null);
    } catch {
        /* still let staff answer */
    }
}

async function answer() {
    if (!state.call || state.call.phase !== 'incoming') return;
    stopRinger();
    if (config.mode === 'demo') return onAnswered();
    try {
        await ua.answer({ sessionDescriptionHandlerOptions: await micOptions() });
    } catch (e) {
        toast('Could not answer: ' + (e.message || e), true);
        await finish('failed');
    }
}

async function decline() {
    if (!state.call) return;
    stopRinger();
    if (config.mode !== 'demo') await ua?.decline().catch(() => {});
    await finish('rejected');
}

async function hangup() {
    if (!state.call) return;
    clearTimeout(demoTimer);
    if (config.mode !== 'demo') await ua?.hangup().catch(() => {});
    if (state.call && state.call.phase !== 'ended') await finish(state.call.phase === 'talking' ? 'hangup' : 'cancelled');
}

function onAnswered() {
    if (!state.call) return;
    useSpeaker();
    showSound(); // device names are known once the microphone is allowed
    stopRinger();
    state.call.answeredAt = Date.now();
    setPhase('talking');
    const call = state.call;
    report.answered(call.uuid).then((d) => d?.record && startRecording(call));
}

function onSipHangup() {
    if (!state.call || state.call.phase === 'ended') return;
    const code = state.call.rejectCode?.();
    let reason = 'hangup';
    if (!state.call.answeredAt) {
        reason = state.call.direction === 'in' ? 'missed' : code === 486 || code === 600 || code === 603 ? 'busy' : code === 480 || code === 408 ? 'no_answer' : code && code >= 400 && code !== 487 ? 'failed' : 'cancelled';
    }
    finish(reason);
}

async function finish(reason) {
    const call = state.call;
    if (!call || call.phase === 'ended') return;
    stopRinger();
    clearTimeout(demoTimer);
    call.phase = 'ended';
    call.stopRecording?.();
    render();
    const result = await report.ended(call.uuid, reason);
    if (state.call !== call) return;
    call.result = result ? result.label + (result.status === 'answered' ? ' · ' + result.talk : '') : 'Call ended';
    if (call.orderId && result && result.status !== 'cancelled') call.result += ' — saved on the order';
    render();
    setTimeout(() => {
        if (state.call === call) {
            state.call = null;
            render();
        }
    }, 5000);
}

function toggleMute() {
    if (!state.call || state.call.phase !== 'talking') return;
    state.call.muted = !state.call.muted;
    if (config.mode !== 'demo') state.call.muted ? ua?.mute() : ua?.unmute();
    render();
}

function sendDigit(d) {
    if (state.call?.phase === 'talking') {
        // As a tone in the sound (what bank and mobile menus listen for); as a SIP message only when that is not possible.
        if (config.mode !== 'demo' && !ua?.session?.sessionDescriptionHandler?.sendDtmf(d)) ua?.sendDTMF(d).catch(() => {});
        beep(30);
        return;
    }
    const input = el.querySelector('[data-dial-input]');
    if (input) input.value += d;
}

function setPhase(phase) {
    if (!state.call || state.call.phase === 'ended' || (state.call.answeredAt && phase === 'ringing')) return;
    state.call.phase = phase;
    if (phase === 'ringing' && !ringer) startRingback();
    render();
}

async function lookup(number) {
    if (!number) return;
    try {
        const info = await api('/lookup?number=' + encodeURIComponent(number));
        if (state.call && state.call.number === number) {
            state.call.info = info;
            if (!state.call.name && info.name) state.call.name = info.name;
            render();
        }
    } catch {
        /* the call works without it */
    }
}

/* ---------- demo phone ---------- */

function demoOutgoing() {
    setPhase('ringing');
    const roll = Math.random();
    demoTimer = setTimeout(() => {
        if (roll < 0.7) onAnswered();
        else finish(roll < 0.9 ? 'no_answer' : 'busy');
    }, roll < 0.7 ? 2500 : 6000);
}

/* ---------- recording (when the owner switched it on) ---------- */

const RECORD_PART_MS = 10000;

/** Mixes both voices and sends the sound in parts while the call goes on, so a closed tab loses only the last seconds. */
function startRecording(call) {
    const sound = ua?.session?.sessionDescriptionHandler;
    if (config.mode === 'demo' || call.phase !== 'talking' || !sound || !window.MediaRecorder) return;
    try {
        const mix = new AudioContext();
        const out = mix.createMediaStreamDestination();
        for (const stream of [sound.localMediaStream, sound.remoteMediaStream]) {
            if (stream?.getAudioTracks().length) mix.createMediaStreamSource(stream).connect(out);
        }
        mix.resume().catch(() => {});
        const mimeType = ['audio/webm;codecs=opus', 'audio/mp4'].find((t) => MediaRecorder.isTypeSupported(t));
        const recorder = new MediaRecorder(out.stream, { mimeType, audioBitsPerSecond: 24000 });
        let part = 0;
        let queue = Promise.resolve();
        let broken = false;
        recorder.ondataavailable = ({ data }) => {
            if (!data.size) return;
            const n = part++;
            queue = queue.then(async () => {
                for (let attempt = 0; attempt < 4 && !broken; attempt++) {
                    if (await sendRecordingPart(call.uuid, n, data)) return;
                    await new Promise((r) => setTimeout(r, 1500 * (attempt + 1)));
                }
                if (broken) return;
                broken = true; // a gap would make the rest unplayable
                call.recording = false;
                render();
                toast('This call is no longer being recorded: the recording could not be saved.', true);
            });
        };
        recorder.onstop = () => mix.close().catch(() => {});
        recorder.start(RECORD_PART_MS);
        call.recording = true;
        call.stopRecording = () => recorder.state !== 'inactive' && recorder.stop();
        render();
    } catch {
        toast('This call could not be recorded.', true);
    }
}

async function sendRecordingPart(uuid, part, data) {
    const res = await fetch(el.dataset.base + '/calls/' + uuid + '/recording?part=' + part, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/octet-stream', 'X-CSRF-TOKEN': el.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: data,
    }).catch(() => null);
    return !!res?.ok;
}

/* ---------- speaker and microphone (remembered on this computer) ---------- */

const SOUND_KEY = 'hs-phone-sound';
// Made for recording and streaming: nobody hears a call played into one of these.
const VIRTUAL_DEVICE = /virtual|\bcable\b|voicemeeter|blackhole|soundflower|loopback|stereo mix/i;

function soundChoice() {
    try {
        return JSON.parse(localStorage.getItem(SOUND_KEY) || '{}') || {};
    } catch {
        return {};
    }
}

/** Given to every call as it starts, so a new microphone choice needs no reconnect. */
async function micOptions() {
    const { mic } = soundChoice();
    const here = mic && (await navigator.mediaDevices.enumerateDevices().catch(() => [])).some((d) => d.deviceId === mic);
    return { constraints: { audio: here ? { deviceId: { exact: mic } } : true, video: false } };
}

/** Play the caller, the ringing and the test through the chosen speaker. */
async function useSpeaker() {
    const id = soundChoice().speaker || '';
    const missing = id && !(await navigator.mediaDevices?.enumerateDevices().catch(() => []))?.some((d) => d.deviceId === id);
    const sink = missing ? '' : id; // unplugged: back to the computer's own choice
    for (const target of [el.querySelector('[data-remote-audio]'), audioCtx]) {
        if (target?.setSinkId && target.sinkId !== sink) await target.setSinkId(sink).catch(() => toast('Could not use that speaker.', true));
    }
}

async function showSound(askPermission = false) {
    const box = el.querySelector('[data-sound]');
    if (!box || !navigator.mediaDevices) return;
    if (askPermission) {
        // Browsers hide device names until the microphone is allowed.
        try {
            (await navigator.mediaDevices.getUserMedia({ audio: true })).getTracks().forEach((t) => t.stop());
        } catch {
            toast('Allow the microphone for this site to choose a speaker and microphone.', true);
        }
    }
    const devices = await navigator.mediaDevices.enumerateDevices().catch(() => []);
    const choice = soundChoice();
    const warn = [];
    for (const [key, kind, word] of [['speaker', 'audiooutput', 'speaker'], ['mic', 'audioinput', 'microphone']]) {
        const list = devices.filter((d) => d.kind === kind && d.deviceId && d.label);
        const usual = list.find((d) => d.deviceId === 'default');
        const real = list.filter((d) => d.deviceId !== 'default' && d.deviceId !== 'communications');
        const picked = real.find((d) => d.deviceId === choice[key]);
        const select = box.querySelector('[data-sound-' + key + ']');
        select.replaceChildren(
            new Option(usual ? 'Computer default: ' + usual.label.replace(/^[^-]*- /, '') : 'Computer default', ''),
            ...real.map((d) => new Option(d.label, d.deviceId)),
        );
        select.value = picked ? picked.deviceId : '';
        const used = (picked || usual)?.label || '';
        if (VIRTUAL_DEVICE.test(used)) warn.push(word);
    }
    const note = box.querySelector('[data-sound-warning]');
    note.hidden = !warn.length;
    note.textContent = warn.length ? 'The ' + warn.join(' and ') + ' in use is a virtual device, not real hardware. Choose your headset here.' : '';
    if (warn.length) box.open = true;
}

function onSoundChange(e) {
    const key = e.target.matches('[data-sound-speaker]') ? 'speaker' : e.target.matches('[data-sound-mic]') ? 'mic' : null;
    if (!key) return;
    localStorage.setItem(SOUND_KEY, JSON.stringify({ ...soundChoice(), [key]: e.target.value }));
    if (key === 'speaker') useSpeaker();
    else if (state.call && state.call.phase !== 'ended') toast('The new microphone is used from the next call.');
    showSound();
}

async function testSound() {
    beep(1, 440); // makes the sound output if there is none yet
    await useSpeaker();
    beep(700, 520);
}

/* ---------- sounds (made in the browser: works offline) ---------- */

let audioCtx;
function beep(ms = 400, freq = 440) {
    try {
        if (!audioCtx) {
            audioCtx = new (window.AudioContext || window.webkitAudioContext)();
            useSpeaker();
        }
        const o = audioCtx.createOscillator();
        const g = audioCtx.createGain();
        o.frequency.value = freq;
        g.gain.value = 0.08;
        o.connect(g).connect(audioCtx.destination);
        o.start();
        o.stop(audioCtx.currentTime + ms / 1000);
    } catch {
        /* no audio */
    }
}

function startRinger() {
    stopRinger();
    const ring = () => {
        beep(350, 480);
        setTimeout(() => beep(350, 440), 450);
    };
    ring();
    ringer = setInterval(ring, 2500);
}

/** What the caller hears while the customer's phone rings. */
function startRingback() {
    stopRinger();
    beep(1000, 425);
    ringer = setInterval(() => beep(1000, 425), 4000);
}

function stopRinger() {
    clearInterval(ringer);
    ringer = null;
}

/* ---------- view ---------- */

function setStatus(status, message = '') {
    state.status = status;
    state.message = message;
    render();
}

function toast(message, error = false) {
    window.dispatchEvent(new CustomEvent('hs-toast', { detail: { message, error } }));
}

function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

function clock(ms) {
    const s = Math.max(0, Math.floor(ms / 1000));
    return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
}

const STATUS_TEXT = { off: 'Off', connecting: 'Connecting…', ready: 'Ready', offline: 'Offline', elsewhere: 'Open in another tab', error: 'Not connected' };
const PHASE_TEXT = { dialing: 'Calling…', ringing: 'Ringing…', incoming: 'Incoming call', talking: 'On call', ended: 'Call ended' };

function render() {
    if (!el) return;
    const c = state.call;
    const fab = el.querySelector('[data-fab]');
    fab.dataset.state = c && c.phase !== 'ended' ? (c.phase === 'incoming' ? 'ringing' : 'busy') : state.status;
    fab.setAttribute('aria-expanded', state.open ? 'true' : 'false');
    el.querySelector('[data-fab-time]').textContent = c?.phase === 'talking' ? clock(Date.now() - c.answeredAt) : '';

    const panel = el.querySelector('[data-panel]');
    panel.hidden = !state.open;
    if (!state.open) return;

    el.querySelector('[data-status]').textContent = STATUS_TEXT[state.status] || '';
    el.querySelector('[data-status]').dataset.state = state.status;
    el.querySelector('[data-ext]').textContent = config?.extension ? (config.connection === 'ip' ? 'IP ' : 'Ext. ') + config.extension : '';
    const msg = el.querySelector('[data-message]');
    msg.textContent = state.message;
    msg.hidden = !state.message;
    el.querySelector('[data-takeover]').hidden = state.status !== 'elsewhere';

    el.querySelector('[data-idle]').hidden = !!c;
    const box = el.querySelector('[data-callbox]');
    box.hidden = !c;
    if (!c) return;

    const info = c.info;
    const orders = (info?.orders || [])
        .map((o) => `<a class="hsp-order" href="${esc(o.url)}" data-nav><span class="v">#${esc(o.number)}</span><span class="chip ${esc(o.chip)}">${esc(o.status)}</span><span class="muted">${esc(o.total)} · ${esc(o.when)}</span></a>`)
        .join('');
    box.innerHTML = `
        <div class="hsp-who">
            <span class="ava ava-lg">${esc((c.name || '#').trim().charAt(0).toUpperCase())}</span>
            <div style="min-width:0">
                <p class="v" style="font-size:15px">${esc(c.name || (info && !info.known ? 'New number' : ''))}</p>
                <p style="font-variant-numeric:tabular-nums">${esc(info?.number || c.number || 'Unknown number')}</p>
                <p class="sub sm">${esc(PHASE_TEXT[c.phase])} ${c.phase === 'talking' ? '<b data-clock>' + clock(Date.now() - c.answeredAt) + '</b>' : ''}${c.phase === 'talking' && c.recording ? ' · <span style="color:var(--bad-ink)">● Recording</span>' : ''}</p>
            </div>
        </div>
        ${c.result ? `<div class="banner-note" style="margin-top:10px"><span>${esc(c.result)}</span></div>` : ''}
        ${info ? `<div class="hsp-ctx">
            <p class="k">${info.ordersCount ? info.ordersCount + ' order' + (info.ordersCount === 1 ? '' : 's') : 'No orders yet'}${info.callsCount ? ' · ' + info.callsCount + ' call' + (info.callsCount === 1 ? '' : 's') + ' before' : ''}</p>
            ${orders}
            ${info.lastCall ? `<p class="sub sm">Last call ${esc(info.lastCall.when)}: ${esc(info.lastCall.direction.toLowerCase())}, ${esc(info.lastCall.status.toLowerCase())}${info.lastCall.by ? ' (' + esc(info.lastCall.by) + ')' : ''}</p>` : ''}
            ${info.customerUrl ? `<a class="link" href="${esc(info.customerUrl)}" data-nav>Open customer</a>` : ''}
        </div>` : ''}
        <div class="hsp-actions">
            ${c.phase === 'incoming' ? '<button type="button" class="btn btn-good" data-act="answer">Answer</button><button type="button" class="btn btn-danger-solid" data-act="decline">Decline</button>' : ''}
            ${c.phase === 'talking' ? `<button type="button" class="btn btn-outline" data-act="mute" aria-pressed="${c.muted}">${c.muted ? 'Unmute' : 'Mute'}</button><button type="button" class="btn btn-outline" data-act="keys">Keypad</button>` : ''}
            ${['dialing', 'ringing', 'talking'].includes(c.phase) ? '<button type="button" class="btn btn-danger-solid" data-act="hangup">Hang up</button>' : ''}
        </div>
        ${c.phase === 'talking' && c.keys ? keypad() : ''}`;
}

function keypad() {
    return '<div class="hsp-keys">' + ['1', '2', '3', '4', '5', '6', '7', '8', '9', '*', '0', '#'].map((k) => `<button type="button" class="btn btn-outline" data-key="${k}">${k}</button>`).join('') + '</div>';
}

/* ---------- "office phone or my own phone?" ---------- */

let chooser;
let chooserTarget = null;

function openChooser(button) {
    const number = cleanNumber(button.dataset.number || (button.getAttribute('href') || '').replace(/^tel:/, ''));
    if (!number) return;
    chooserTarget = { number, orderId: button.dataset.order || null, name: button.dataset.name || '' };
    if (!chooser) {
        chooser = document.createElement('div');
        chooser.className = 'pop hsp-choose';
        chooser.setAttribute('role', 'menu');
        el.appendChild(chooser);
    }
    const busy = state.call && state.call.phase !== 'ended';
    const pbxReady = state.status === 'ready' || state.status === 'elsewhere';
    const pbxNote = busy ? 'Finish the current call first' : pbxReady ? (state.status === 'elsewhere' ? 'Rings from your other admin tab' : 'Saved on the order with talk time') : STATUS_TEXT[state.status] || 'Not connected';
    chooser.innerHTML = `
        <p class="k" style="padding:6px 10px 4px">Call ${esc(chooserTarget.name || number)}</p>
        <button type="button" class="pop-i" role="menuitem" data-call-via="pbx" ${pbxReady && !busy ? '' : 'disabled style="opacity:.5;cursor:not-allowed"'}>
            <span class="hsp-ci" style="background:var(--brand)"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/></svg></span>
            <span style="display:flex;flex-direction:column;line-height:1.3"><span class="v">Office phone (PBX)</span><span class="sub sm">${esc(pbxNote)}</span></span>
        </button>
        <button type="button" class="pop-i" role="menuitem" data-call-via="tel">
            <span class="hsp-ci" style="background:var(--good)"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/></svg></span>
            <span style="display:flex;flex-direction:column;line-height:1.3"><span class="v">My own phone</span><span class="sub sm">Opens your phone or calling app · not timed</span></span>
        </button>`;
    chooser.hidden = false;

    // Next to the button, always fully on screen.
    const b = button.getBoundingClientRect();
    const w = chooser.offsetWidth;
    const h = chooser.offsetHeight;
    let left = Math.min(Math.max(8, b.left), window.innerWidth - w - 8);
    let top = b.bottom + 6;
    if (top + h > window.innerHeight - 8) top = Math.max(8, b.top - h - 6);
    chooser.style.left = left + 'px';
    chooser.style.top = top + 'px';
    chooser.querySelector('[data-call-via]:not([disabled])')?.focus();
}

function closeChooser() {
    if (chooser) chooser.hidden = true;
    chooserTarget = null;
}

/* ---------- wiring ---------- */

function onClick(e) {
    // A choice in the "how do you want to call?" menu.
    const pick = e.target.closest('[data-call-via]');
    if (pick) {
        e.preventDefault();
        const t = chooserTarget;
        closeChooser();
        if (!t) return;
        if (pick.dataset.callVia === 'pbx') dial(t.number, t.orderId, t.name);
        else window.location.href = 'tel:' + t.number;
        return;
    }
    const caller = e.target.closest('[data-hs-call]');
    if (caller && state.status !== 'off') {
        e.preventDefault();
        openChooser(caller);
        return;
    }
    if (chooser && !chooser.hidden && !chooser.contains(e.target)) closeChooser();
    if (e.target.closest('[data-hs-dialpad]')) {
        e.preventDefault();
        state.open = true;
        render();
        el.querySelector('[data-dial-input]')?.focus();
        return;
    }
    if (!el.contains(e.target)) return;

    // Links in the panel change page without reloading it, so a live call keeps going.
    const link = e.target.closest('a[data-nav]');
    if (link && window.Livewire?.navigate && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
        e.preventDefault();
        window.Livewire.navigate(link.href);
        return;
    }

    const t = e.target.closest('[data-fab],[data-act],[data-key],[data-takeover],[data-dial],[data-close],[data-demo-in],[data-sound-test]');
    if (!t) return;
    if (t.matches('[data-sound-test]')) return void testSound();
    if (t.matches('[data-fab]')) {
        state.open = !state.open;
        if (state.open) showSound();
    }
    else if (t.matches('[data-close]')) state.open = false;
    else if (t.matches('[data-takeover]')) {
        claimLeader(true);
        channel?.postMessage({ type: 'takeover' });
        connect();
    } else if (t.matches('[data-dial]')) {
        const input = el.querySelector('[data-dial-input]');
        dial(input.value);
        input.value = '';
    } else if (t.matches('[data-demo-in]')) {
        const input = el.querySelector('[data-dial-input]');
        if (config?.mode === 'demo') incoming(cleanNumber(input.value) || '01712345678', '');
        input.value = '';
    } else if (t.dataset.key) sendDigit(t.dataset.key);
    else if (t.dataset.act === 'answer') answer();
    else if (t.dataset.act === 'decline') decline();
    else if (t.dataset.act === 'hangup') hangup();
    else if (t.dataset.act === 'mute') toggleMute();
    else if (t.dataset.act === 'keys' && state.call) state.call.keys = !state.call.keys;
    render();
}

// ---- Move the phone button (drag and drop; the spot is remembered in this browser) -------------

const POS_KEY = 'hs-phone-pos';
let dragJustEnded = false;

function savedPhonePos() {
    try {
        const p = JSON.parse(localStorage.getItem(POS_KEY) || 'null');
        return p && Number.isFinite(p.left) && Number.isFinite(p.top) ? p : null;
    } catch {
        return null;
    }
}

/** Put the button at left/top (kept on screen); the panel opens towards the side with room. */
function placePhone(pos) {
    if (!pos) return null;
    const fab = el.querySelector('[data-fab]');
    const w = fab.offsetWidth || 52;
    const h = fab.offsetHeight || 52;
    const left = Math.min(Math.max(8, pos.left), window.innerWidth - w - 8);
    const top = Math.min(Math.max(8, pos.top), window.innerHeight - h - 8);
    const rightHalf = left + w / 2 > window.innerWidth / 2;
    const bottomHalf = top + h / 2 > window.innerHeight / 2;
    Object.assign(el.style, rightHalf
        ? { right: `${window.innerWidth - left - w}px`, left: 'auto' }
        : { left: `${left}px`, right: 'auto' });
    Object.assign(el.style, bottomHalf
        ? { bottom: `${window.innerHeight - top - h}px`, top: 'auto' }
        : { top: `${top}px`, bottom: 'auto' });
    el.classList.toggle('hsp-left', !rightHalf);
    el.classList.toggle('hsp-top', !bottomHalf);

    return { left, top };
}

function enablePhoneDrag() {
    const fab = el.querySelector('[data-fab]');
    let start = null;
    fab.addEventListener('pointerdown', (e) => {
        if (e.button !== 0) return;
        const r = fab.getBoundingClientRect();
        start = { x: e.clientX, y: e.clientY, left: r.left, top: r.top, moved: false, id: e.pointerId };
    });
    fab.addEventListener('pointermove', (e) => {
        if (!start || e.pointerId !== start.id) return;
        const dx = e.clientX - start.x;
        const dy = e.clientY - start.y;
        if (!start.moved && Math.hypot(dx, dy) < 6) return; // a small wobble is still a click
        if (!start.moved) {
            start.moved = true;
            fab.setPointerCapture(e.pointerId);
            el.classList.add('hsp-dragging');
        }
        start.pos = placePhone({ left: start.left + dx, top: start.top + dy });
    });
    const end = (e) => {
        if (!start || e.pointerId !== start.id) return;
        if (start.moved) {
            dragJustEnded = true; // the click that follows a drag must not open the phone
            setTimeout(() => (dragJustEnded = false), 0);
            el.classList.remove('hsp-dragging');
            if (start.pos) localStorage.setItem(POS_KEY, JSON.stringify(start.pos));
        }
        start = null;
    };
    fab.addEventListener('pointerup', end);
    fab.addEventListener('pointercancel', end);
    // Runs before the phone's own click handler (window capture comes before document capture).
    window.addEventListener('click', (e) => {
        if (dragJustEnded && el.contains(e.target)) {
            e.stopImmediatePropagation();
            e.preventDefault();
            dragJustEnded = false;
        }
    }, true);
    window.addEventListener('resize', () => placePhone(savedPhonePos()));
    placePhone(savedPhonePos());
}

export function startPhone(root) {
    if (el) return; // already running (the widget is persisted across wire:navigate)
    el = root;
    enablePhoneDrag();
    document.addEventListener('click', onClick, true);
    el.querySelector('[data-dial-input]')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            el.querySelector('[data-dial]').click();
        }
    });
    el.addEventListener('change', onSoundChange);
    el.querySelector('[data-sound]')?.addEventListener('toggle', (e) => e.target.open && !el.querySelector('[data-sound-speaker]').options[1] && showSound(true));
    navigator.mediaDevices?.addEventListener?.('devicechange', () => {
        useSpeaker();
        showSound();
    });
    useSpeaker();
    window.hsPhone = { dial, isReady: () => state.status === 'ready' };
    document.addEventListener('keydown', (e) => e.key === 'Escape' && closeChooser());
    window.addEventListener('scroll', closeChooser, { passive: true, capture: true });
    document.addEventListener('livewire:navigating', closeChooser);

    if ('BroadcastChannel' in window) {
        channel = new BroadcastChannel('hs-phone');
        channel.onmessage = (m) => {
            if (m.data?.type === 'dial' && isLeader()) {
                dial(m.data.number, m.data.orderId, m.data.name);
            } else if (m.data?.type === 'takeover' && !isLeader()) {
                disconnect();
                setStatus('elsewhere');
            }
        };
    }
    window.addEventListener('beforeunload', (e) => {
        if (state.call && state.call.phase !== 'ended') {
            e.preventDefault();
            e.returnValue = '';
        }
        if (isLeader()) localStorage.removeItem(LEADER_KEY);
        disconnect();
    });
    timerTick = setInterval(() => {
        if (state.call?.phase === 'talking') {
            const t = clock(Date.now() - state.call.answeredAt);
            el.querySelector('[data-fab-time]').textContent = t;
            const c = el.querySelector('[data-clock]');
            if (c) c.textContent = t;
        }
    }, 1000);

    if ('Notification' in window && Notification.permission === 'default') {
        el.querySelector('[data-fab]').addEventListener('click', () => Notification.requestPermission().catch(() => {}), { once: true });
    }

    if (claimLeader()) connect();
    else setStatus('elsewhere');
    startHeartbeat();
}
