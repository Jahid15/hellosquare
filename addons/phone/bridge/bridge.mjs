/*
 * Phone bridge: lets the HelloSquare browser phone use an ordinary SIP line (an "IP number").
 *
 *   browser  ──SIP over WebSocket + WebRTC──▶  bridge  ──SIP over UDP + RTP──▶  phone company
 *
 * Each browser gets its own UDP port, so whatever the phone company sends to that port belongs to that browser.
 * The bridge talks to one phone company only (fixed in its settings) and never sees a password: the browser signs
 * in itself, and only the one-time answer to the server's challenge passes through here.
 */
import { randomUUID } from 'node:crypto';
import dgram from 'node:dgram';
import http from 'node:http';
import { WebSocketServer } from 'ws';
import { CallMedia } from './media.mjs';
import { SipMessage, hasTag, plainSdp, readPlainSdp, splitRoutes, uriOf } from './sip.mjs';

const T1 = 500;
const T2 = 4000;
const GIVE_UP = 32_000;

export class BrowserLine {
    constructor(ws, config, log) {
        this.ws = ws;
        this.config = config;
        this.log = log;
        this.vias = new Map(); // branch → { via, method, timer }
        this.calls = new Map(); // Call-ID → call
        this.resends = new Map(); // key → timer
        this.contact = null; // the browser's own contact address
        this.queue = Promise.resolve(); // one message at a time, in order
        this.closed = false;
    }

    async start() {
        this.udp = dgram.createSocket('udp4');
        await new Promise((ok, bad) => this.udp.once('error', bad).bind(0, ok));
        this.udp.removeAllListeners('error');
        this.udp.on('error', (e) => this.log('udp error', e.code));
        this.port = this.udp.address().port;
        this.udp.on('message', (data, from) => {
            if (from.address === this.config.upstreamIp && from.port === this.config.upstreamPort) this.enqueue(() => this.fromLine(data));
        });
        this.ws.on('message', (data) => this.enqueue(() => this.fromBrowser(data)));
        this.ws.on('close', () => this.enqueue(() => this.close()));
        this.ws.on('error', () => {});
        this.keepAlive = setInterval(() => this.toLine('\r\n\r\n'), 20_000); // keeps the router's door open
        this.watch = setInterval(() => this.checkCalls(), 5000);
    }

    enqueue(job) {
        this.queue = this.queue.then(job).catch((e) => this.log('error', e.message));
    }

    /* ---------- browser → phone company ---------- */

    async fromBrowser(data) {
        if (this.closed) return;
        const text = data.toString();
        if (/^[\r\n]*$/.test(text)) return void this.toBrowser('\r\n'); // keep-alive
        const msg = SipMessage.parse(text);
        if (!msg) return;
        return msg.isResponse ? this.responseFromBrowser(msg) : this.requestFromBrowser(msg);
    }

    async requestFromBrowser(msg) {
        const { method, branch } = msg;
        if (!branch) return;
        let call = this.calls.get(msg.callId);

        if (method === 'INVITE') {
            if (call?.established || (call && hasTag(msg.get('To')))) return this.toBrowser(msg.reply(488, 'Not Acceptable Here'));
            if (!call) {
                if (this.calls.size) return this.toBrowser(msg.reply(486, 'Busy Here'));
                call = { id: msg.callId, out: true, media: new CallMedia(this.config), offer: msg.body, startedAt: Date.now() };
                this.calls.set(call.id, call);
                try {
                    await call.media.open();
                } catch (e) {
                    this.endCall(call, e.message);
                    return this.toBrowser(msg.reply(503, 'Service Unavailable'));
                }
            }
            msg.setBody(plainSdp({ ip: this.ip, port: call.media.port }));
        }

        if (method !== 'ACK') this.vias.set(branch + method, { via: msg.all('Via'), at: Date.now() });
        msg.set('Via', this.via(branch));
        this.hideContact(msg);
        msg.remove('Supported').remove('X-HS-Call-Id');

        if (method === 'INVITE') call.invite = msg;
        if (method === 'BYE' && call) this.endCall(call, 'browser hung up');
        if (method === 'ACK') return this.toLine(msg);
        this.resend(branch + method, msg, method !== 'INVITE');
    }

    async responseFromBrowser(msg) {
        const call = this.calls.get(msg.callId);
        this.hideContact(msg);
        msg.remove('Supported');
        if (msg.method !== 'INVITE' || !call) return this.toLine(msg);

        if (msg.status >= 200 && msg.status < 300) {
            await call.media.browserAnswered(msg.body);
            msg.setBody(call.plainAnswer);
            call.established = true;
            call.answer = msg;
            call.media.lastFromBrowser = Date.now();
            this.log('call answered', call.id);
            return this.resend('answer' + call.id, msg, true); // until the phone company confirms (ACK)
        }
        if (msg.status >= 300) this.endCall(call, 'declined');
        else msg.setBody('');
        this.toLine(msg);
    }

    /* ---------- phone company → browser ---------- */

    async fromLine(data) {
        if (this.closed) return;
        const msg = SipMessage.parse(data);
        if (!msg) return;
        return msg.isResponse ? this.responseFromLine(msg) : this.requestFromLine(msg);
    }

    async responseFromLine(msg) {
        const { method, status } = msg;
        const key = msg.branch + method;
        const known = this.vias.get(key);
        if (!known) return; // not ours, or answered long ago
        if (method !== 'INVITE' ? status >= 200 : true) this.stopResend(key);

        msg.remove('Via');
        msg.headers.unshift(...known.via.map((v) => ['Via', v]));
        this.showContact(msg);

        const call = method === 'INVITE' ? this.calls.get(msg.callId) : null;
        if (call) {
            if (status < 200) {
                msg.setBody(''); // the browser plays its own ringing tone
            } else if (status < 300) {
                if (!call.browserSdp) {
                    const remote = readPlainSdp(msg.body);
                    call.ok = msg;
                    call.established = true;
                    if (!remote) {
                        this.log('no usable sound format', call.id);
                        this.hangUpLine(call);
                        this.endCall(call, 'no shared codec');
                        return this.toBrowser(this.withStatus(msg, 488, 'Not Acceptable Here'));
                    }
                    call.media.setRemote(remote);
                    this.log('sound agreed with', `${remote.ip}:${remote.port}`, 'codec', remote.codec);
                    call.browserSdp = await call.media.answerBrowser(call.offer);
                    call.media.lastFromBrowser = Date.now();
                    this.log('call answered', call.id);
                }
                msg.setBody(call.browserSdp);
            } else if (status !== 401 && status !== 407) {
                this.endCall(call, 'ended with ' + status);
            }
        }
        this.toBrowser(msg);
    }

    async requestFromLine(msg) {
        const { method } = msg;
        const call = this.calls.get(msg.callId);

        if (method === 'OPTIONS') return this.toLine(msg.reply(200, 'OK'));

        if (method === 'INVITE') {
            if (call?.established && hasTag(msg.get('To'))) return this.lineChangedCall(call, msg);
            if (call) return; // the same invitation again
            if (!this.contact || this.calls.size) return this.toLine(msg.reply(486, 'Busy Here'));
            const remote = readPlainSdp(msg.body);
            if (!remote) return this.toLine(msg.reply(488, 'Not Acceptable Here'));

            const fresh = { id: msg.callId, out: false, media: new CallMedia(this.config), invite: SipMessage.parse(msg.toString()), startedAt: Date.now() };
            this.calls.set(fresh.id, fresh);
            this.toLine(msg.reply(100, 'Trying'));
            try {
                await fresh.media.open();
                fresh.media.setRemote(remote);
                fresh.plainAnswer = plainSdp({ ip: this.ip, port: fresh.media.port, codecs: [remote.codec], dtmf: remote.dtmf });
                msg.setBody(await fresh.media.offerBrowser());
            } catch (e) {
                this.endCall(fresh, e.message);
                return this.toLine(msg.reply(503, 'Service Unavailable'));
            }
            this.log('incoming call', fresh.id);
        }

        if (method === 'ACK') {
            this.stopResend('answer' + msg.callId);
            if (call?.localAckCseq === msg.cseq) return; // confirms something the bridge answered itself
        }
        if (method === 'BYE') {
            this.stopResend('answer' + msg.callId);
            if (call) this.endCall(call, 'other side hung up');
        }
        // CANCEL: the browser answers 487 to the invitation, which ends the call here too.

        if (this.contact) msg.startLine = `${method} ${this.contact} SIP/2.0`;
        this.toBrowser(msg);
    }

    /** The phone company refreshes a running call or moves its sound: nothing the browser needs to know. */
    lineChangedCall(call, msg) {
        const remote = readPlainSdp(msg.body);
        const ok = msg.reply(200, 'OK');
        ok.headers.push(['Contact', `<${this.ownUri(uriOf(this.contact))}>`]);
        if (remote && remote.codec === call.media.remote.codec) call.media.setRemote(remote);
        else if (msg.body) return this.toLine(msg.reply(488, 'Not Acceptable Here'));
        ok.setBody(plainSdp({ ip: this.ip, port: call.media.port, codecs: [call.media.remote.codec], dtmf: call.media.remote.dtmf }));
        call.localAckCseq = msg.cseq;
        this.toLine(ok);
    }

    /* ---------- ending calls ---------- */

    endCall(call, why) {
        if (!this.calls.delete(call.id)) return;
        this.stopResend('answer' + call.id);
        call.media.close();
        this.log('call over:', why, `(${call.media.summary()})`);
    }

    /** The browser is gone but the line is still open: hang up, or the shop keeps paying for an empty call. */
    hangUpLine(call) {
        if (call.out && !call.established) {
            const cancel = new SipMessage(call.invite.startLine.replace(/^INVITE/, 'CANCEL'), [
                ['Via', call.invite.get('Via')],
                ['Max-Forwards', '70'],
                ...['From', 'To', 'Call-ID'].map((h) => [h, call.invite.get(h)]),
                ...call.invite.all('Route').map((r) => ['Route', r]),
                ['CSeq', `${call.invite.cseq} CANCEL`],
            ]);
            return this.toLine(cancel);
        }
        if (!call.established) return this.toLine(call.invite.reply(480, 'Temporarily Unavailable'));

        const source = call.out ? call.ok : call.invite;
        const routes = splitRoutes(source.all('Record-Route'));
        if (call.out) routes.reverse();
        const bye = (cseq) =>
            new SipMessage(`BYE ${uriOf(source.get('Contact')) || uriOf(source.get(call.out ? 'To' : 'From'))} SIP/2.0`, [
                ['Via', this.via('z9hG4bK' + randomUUID())],
                ['Max-Forwards', '70'],
                ...routes.map((r) => ['Route', r]),
                ['From', call.out ? call.ok.get('From') : call.answer.get('To')],
                ['To', call.out ? call.ok.get('To') : call.answer.get('From')],
                ['Call-ID', call.id],
                ['CSeq', `${cseq} BYE`],
            ]);
        const msg = bye((call.out ? call.invite.cseq : 0) + 1);
        this.toLine(msg);
        setTimeout(() => this.toLine(msg), T1); // UDP may lose one; the same message twice is harmless
    }

    checkCalls() {
        const now = Date.now();
        for (const call of this.calls.values()) {
            const silent = call.established && now - call.media.lastFromBrowser > 30_000;
            const tooLong = now - call.startedAt > this.config.maxCallMinutes * 60_000;
            if (silent || tooLong) {
                this.log(silent ? 'no sound from the browser for 30 s' : 'call reached the time limit', call.id);
                this.ws.terminate(); // hangs up below; the browser phone reconnects by itself
            }
        }
        for (const [key, via] of this.vias) if (now - via.at > 10 * 60_000) this.vias.delete(key);
    }

    close() {
        if (this.closed) return;
        for (const call of [...this.calls.values()]) {
            this.hangUpLine(call);
            this.endCall(call, 'browser disconnected');
        }
        this.closed = true;
        clearInterval(this.keepAlive);
        clearInterval(this.watch);
        for (const key of [...this.resends.keys()]) this.stopResend(key);
        setTimeout(() => this.udp.close(), T1 * 2);
    }

    /* ---------- addresses ---------- */

    get ip() {
        return this.config.publicIp || this.config.localIp;
    }

    via(branch) {
        return `SIP/2.0/UDP ${this.ip}:${this.port};branch=${branch};rport`;
    }

    ownUri(browserUri) {
        const user = /^sips?:([^@;>]+)@/i.exec(browserUri)?.[1] ?? 'phone';
        return `sip:${user}@${this.ip}:${this.port}`;
    }

    /** The browser has no address the phone company can reach, so give ours. */
    hideContact(msg) {
        const value = msg.get('Contact');
        if (!value || value === '*') return;
        this.contact = uriOf(value);
        const expires = /;\s*expires=\d+/i.exec(value)?.[0] ?? '';
        msg.set('Contact', `<${this.ownUri(this.contact)}>${expires}`);
    }

    /** SIP.js looks for its own address in the sign-in reply. */
    showContact(msg) {
        if (msg.method !== 'REGISTER' || !this.contact) return;
        for (const header of msg.headers) if (header[0].toLowerCase() === 'contact') header[1] = header[1].replaceAll(this.ownUri(this.contact), this.contact);
    }

    withStatus(msg, status, reason) {
        const out = new SipMessage(`SIP/2.0 ${status} ${reason}`, [...msg.headers]);
        return out.setBody('').remove('Contact').remove('Record-Route');
    }

    /* ---------- sending ---------- */

    toBrowser(msg) {
        if (this.ws.readyState === 1) this.ws.send(msg.toString());
    }

    toLine(msg) {
        this.udp.send(msg.toString(), this.config.upstreamPort, this.config.upstreamIp, () => {});
    }

    /** UDP can lose a message; SIP asks the sender to repeat it until it is answered. */
    resend(key, msg, capped) {
        this.stopResend(key);
        const text = msg.toString();
        const began = Date.now();
        let wait = T1;
        const again = () => {
            if (Date.now() - began > GIVE_UP) return this.resends.delete(key);
            this.toLine(text);
            wait = capped ? Math.min(wait * 2, T2) : wait * 2;
            this.resends.set(key, setTimeout(again, wait));
        };
        this.toLine(text);
        this.resends.set(key, setTimeout(again, wait));
    }

    stopResend(key) {
        clearTimeout(this.resends.get(key));
        this.resends.delete(key);
    }
}

export async function startBridge(config, log = () => {}) {
    const lines = new Set();
    const server = http.createServer((req, res) => {
        const ok = req.url.split('?')[0].endsWith('/health');
        res.writeHead(ok ? 200 : 404, { 'Content-Type': 'application/json' }).end(JSON.stringify(ok ? { ok: true } : { ok: false }));
    });
    const wss = new WebSocketServer({
        server,
        maxPayload: 64 * 1024,
        handleProtocols: (offered) => (offered.has('sip') ? 'sip' : false),
        verifyClient: ({ req }) => config.origins.includes(req.headers.origin) && lines.size < config.maxLines,
    });
    wss.on('connection', async (ws) => {
        const id = randomUUID().slice(0, 6);
        const line = new BrowserLine(ws, config, (...text) => log(`[${id}]`, ...text));
        lines.add(line);
        ws.on('close', () => lines.delete(line));
        ws.pause(); // nothing is lost while the UDP port opens
        await line.start();
        ws.resume();
    });
    await new Promise((ok, bad) => server.once('error', bad).listen(config.port, config.host, ok));
    return {
        port: server.address().port,
        async stop() {
            for (const line of lines) line.close();
            wss.clients.forEach((c) => c.terminate());
            await new Promise((r) => setTimeout(r, T1 * 2 + 50)); // let the hang-ups leave
            await new Promise((r) => server.close(r));
        },
    };
}
