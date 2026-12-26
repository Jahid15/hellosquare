/* The bridge between a pretend browser (WebSocket + WebRTC) and a pretend phone company (UDP + RTP). */
import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { spawnSync } from 'node:child_process';
import dgram from 'node:dgram';
import { describe, test } from 'node:test';
import { MediaStreamTrack, RTCPeerConnection, RTCRtpCodecParameters, RtpHeader, RtpPacket } from 'werift';
import WebSocket from 'ws';
import { startBridge } from '../bridge.mjs';
import { SipMessage, plainSdp, readPlainSdp } from '../sip.mjs';

const ORIGIN = 'https://shop.example.com';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/** Collects messages; next(fn) waits for the first one that fits. */
class Inbox {
    list = [];
    push(m) {
        this.list.push(m);
    }
    async next(fits, what) {
        for (let i = 0; i < 300; i++) {
            const at = this.list.findIndex(fits);
            if (at >= 0) return this.list.splice(at, 1)[0];
            await sleep(20);
        }
        throw new Error('never came: ' + what);
    }
}

async function udp() {
    const s = dgram.createSocket('udp4');
    await new Promise((r) => s.bind(0, '127.0.0.1', r));
    return s;
}

async function setup(t) {
    const company = { sip: await udp(), rtp: await udp(), inbox: new Inbox(), sound: new Inbox() };
    company.sip.on('message', (d, from) => {
        company.from = from;
        const m = SipMessage.parse(d);
        if (m) company.inbox.push(m);
    });
    company.rtp.on('message', (d, from) => company.sound.push({ rtp: RtpPacket.deSerialize(d), from }));
    company.send = (m) => company.sip.send(m.toString(), company.from.port, '127.0.0.1');
    company.reply = (req, status, reason, extra = [], body = '') => {
        const m = req.reply(status, reason);
        if (status > 100 && !/;tag=/.test(m.get('To'))) m.set('To', m.get('To') + ';tag=company');
        m.headers.push(...extra);
        if (body) m.setBody(body);
        company.send(m);
        return m;
    };
    const bridge = await startBridge({
        upstreamIp: '127.0.0.1', upstreamPort: company.sip.address().port, localIp: '127.0.0.1', publicIp: null, host: '127.0.0.1', port: 0,
        origins: [ORIGIN], maxLines: 5, maxCallMinutes: 60, iceServers: [], rtpMin: 0, rtpMax: 0, webrtcMin: 0, webrtcMax: 0,
    });
    const ws = new WebSocket(`ws://127.0.0.1:${bridge.port}`, 'sip', { origin: ORIGIN });
    await new Promise((ok, bad) => ws.once('open', ok).once('error', bad));
    const browser = { ws, inbox: new Inbox(), sound: new Inbox(), send: (m) => ws.send(m.toString()) };
    ws.on('message', (d) => {
        const m = SipMessage.parse(d);
        if (m) browser.inbox.push(m);
    });
    browser.request = (method, { callId = randomUUID(), cseq = 1, to = '<sip:01700000000@pbx.example.com>', branch = 'z9hG4bK' + randomUUID(), body = '', extra = [] } = {}) => {
        const m = new SipMessage(`${method} sip:01700000000@pbx.example.com SIP/2.0`, [
            ['Via', `SIP/2.0/WS abc.invalid;branch=${branch}`], ['Max-Forwards', '70'],
            ['From', '<sip:09600000000@pbx.example.com>;tag=browser'], ['To', to], ['Call-ID', callId], ['CSeq', `${cseq} ${method}`],
            ['Contact', '<sip:rand0m@abc.invalid;transport=ws>;expires=600'], ['Supported', 'outbound'], ...extra,
        ]);
        if (body) m.setBody(body);
        browser.send(m);
        return m;
    };
    t.after(async () => {
        await browser.pc?.close();
        ws.terminate();
        await bridge.stop();
        company.sip.close();
        company.rtp.close();
    });
    return { company, browser, bridge };
}

function webrtc(browser) {
    const codec = (mimeType, payloadType) => new RTCRtpCodecParameters({ mimeType, clockRate: 8000, channels: 1, payloadType });
    const pc = (browser.pc = new RTCPeerConnection({ codecs: { audio: [codec('audio/PCMU', 0), codec('audio/PCMA', 8), codec('audio/telephone-event', 126)] }, iceUseIpv6: false, iceServers: [] }));
    browser.track = new MediaStreamTrack({ kind: 'audio' });
    pc.addTransceiver(browser.track, { direction: 'sendrecv' }).onTrack.subscribe((tr) => tr.onReceiveRtp.subscribe((rtp) => browser.sound.push(rtp)));
    return pc;
}

async function gathered(pc) {
    while (pc.iceGatheringState !== 'complete') await sleep(20);
    return pc.localDescription.sdp;
}

const packet = (pt, text, n) => new RtpPacket(new RtpHeader({ payloadType: pt, sequenceNumber: n, timestamp: n * 160, ssrc: 7 }), Buffer.from(text));

async function soundBothWays(company, browser, linePort) {
    for (let i = 0; i < 200 && browser.pc.connectionState !== 'connected'; i++) await sleep(20);
    assert.equal(browser.pc.connectionState, 'connected');
    browser.track.writeRtp(packet(8, 'hello from the shop', 1));
    const out = await company.sound.next((s) => s.rtp.payload.toString() === 'hello from the shop', 'shop sound at the phone company');
    assert.equal(out.rtp.header.payloadType, 8);
    assert.equal(out.from.port, linePort);
    company.rtp.send(packet(8, 'hello from the customer', 1).serialize(), linePort, '127.0.0.1');
    await browser.sound.next((r) => r.payload.toString() === 'hello from the customer', 'customer sound in the browser');
}

const contact = [['Contact', '<sip:gw@127.0.0.1>']];

async function outgoingCall({ company, browser }) {
    const pc = webrtc(browser);
    await pc.setLocalDescription(await pc.createOffer());
    const sent = browser.request('INVITE', { body: await gathered(pc), extra: [['X-HS-Call-Id', 'u1']] });
    const invite = await company.inbox.next((m) => m.method === 'INVITE', 'INVITE');
    const line = readPlainSdp(invite.body);
    company.reply(invite, 183, 'Session Progress', contact, plainSdp({ ip: '127.0.0.1', port: company.rtp.address().port, codecs: [8] }));
    const progress = await browser.inbox.next((m) => m.status === 183, '183');
    assert.equal(progress.body, '');
    const ok = company.reply(invite, 200, 'OK', contact, plainSdp({ ip: '127.0.0.1', port: company.rtp.address().port, codecs: [8] }));
    const answered = await browser.inbox.next((m) => m.status === 200, '200');
    assert.equal(answered.get('Via'), sent.get('Via'));
    await pc.setRemoteDescription({ type: 'answer', sdp: answered.body });
    browser.request('ACK', { callId: sent.callId, to: answered.get('To') });
    await company.inbox.next((m) => m.method === 'ACK', 'ACK');
    return { invite, sent, ok, line };
}

describe('phone bridge', { concurrency: true }, () => {
test('signs in through the bridge without the bridge changing the login', async (t) => {
    const { company, browser } = await setup(t);
    const sent = browser.request('REGISTER', { extra: [['Authorization', 'Digest username="09600000000", response="abc"']] });
    const seen = await company.inbox.next((m) => m.method === 'REGISTER', 'REGISTER');
    assert.match(seen.get('Via'), /^SIP\/2\.0\/UDP 127\.0\.0\.1:\d+;/);
    assert.match(seen.get('Contact'), /^<sip:rand0m@127\.0\.0\.1:\d+>;expires=600$/);
    assert.equal(seen.get('Authorization'), sent.get('Authorization'));
    company.reply(seen, 200, 'OK', [['Contact', uri(seen) + ';expires=60']]);
    const back = await browser.inbox.next((m) => m.status === 200, '200');
    assert.equal(back.get('Via'), sent.get('Via'));
    assert.equal(back.get('Contact'), '<sip:rand0m@abc.invalid;transport=ws>;expires=60');
});
const uri = (m) => m.get('Contact').split('>')[0] + '>';

test('repeats a request the phone company did not answer, and stops once it does', async (t) => {
    const { company, browser } = await setup(t);
    browser.request('REGISTER');
    const first = await company.inbox.next((m) => m.method === 'REGISTER', 'first');
    await company.inbox.next((m) => m.method === 'REGISTER' && m.branch === first.branch, 'second');
    company.reply(first, 200, 'OK');
    await sleep(100);
    company.inbox.list = [];
    await sleep(1300);
    assert.equal(company.inbox.list.length, 0);
});

test('calls out with sound and key tones both ways, then hangs up', async (t) => {
    const ctx = await setup(t);
    const { company, browser } = ctx;
    const { invite, sent, line } = await outgoingCall(ctx);
    assert.match(invite.body, /RTP\/AVP 8 0 101/);
    assert.equal(invite.get('X-HS-Call-Id'), undefined);
    await soundBothWays(company, browser, line.port);
    browser.pc.getSenders()[0].codec.payloadType = 126; // the test library stamps its own type on every packet
    browser.track.writeRtp(packet(126, 'key', 2));
    const key = await company.sound.next((s) => s.rtp.payload.toString() === 'key', 'key tone');
    assert.equal(key.rtp.header.payloadType, 101);

    const bye = browser.request('BYE', { callId: sent.callId, cseq: 2 });
    company.reply(await company.inbox.next((m) => m.method === 'BYE', 'BYE'), 200, 'OK');
    assert.equal((await browser.inbox.next((m) => m.method === 'BYE', 'BYE answer')).get('Via'), bye.get('Via'));
});

const noFfmpeg = spawnSync('ffmpeg', ['-version']).error ? 'ffmpeg is not installed' : false;
test('plays G.729 sent by a company that had agreed on G.711', { skip: noFfmpeg }, async (t) => {
    const ctx = await setup(t);
    const { company, browser } = ctx;
    const { line } = await outgoingCall(ctx);
    await soundBothWays(company, browser, line.port);
    browser.sound.list = [];
    const frames = Buffer.from('7852ada0ffa8ef9f8bb1'.repeat(2), 'hex');
    for (let i = 0; i < 50; i++) {
        company.rtp.send(new RtpPacket(new RtpHeader({ payloadType: 18, sequenceNumber: i, timestamp: i * 160, ssrc: 7 }), frames).serialize(), line.port, '127.0.0.1');
        await sleep(20);
    }
    const heard = await browser.sound.next((r) => r.payload.length === 160, 'decoded sound');
    assert.equal(heard.header.payloadType, 8);
    await sleep(300);
    assert.ok(browser.sound.list.length > 40, 'only ' + browser.sound.list.length + ' packets heard');
});

test('hangs up the line when the browser disappears during a call', async (t) => {
    const ctx = await setup(t);
    const { invite, ok } = await outgoingCall(ctx);
    ctx.browser.ws.terminate();
    const bye = await ctx.company.inbox.next((m) => m.method === 'BYE', 'BYE');
    assert.equal(bye.callId, invite.callId);
    assert.equal(bye.get('To'), ok.get('To'));
    assert.equal(bye.startLine, 'BYE sip:gw@127.0.0.1 SIP/2.0');
    assert.equal(bye.cseq, 2);
});

test('stops the ringing when the browser disappears before an answer', async (t) => {
    const { company, browser } = await setup(t);
    browser.request('INVITE', { body: 'v=0' });
    const invite = await company.inbox.next((m) => m.method === 'INVITE', 'INVITE');
    company.reply(invite, 180, 'Ringing');
    await browser.inbox.next((m) => m.status === 180, '180');
    browser.ws.terminate();
    const cancel = await company.inbox.next((m) => m.method === 'CANCEL', 'CANCEL');
    assert.equal(cancel.branch, invite.branch);
});

test('keeps the call through the password question and passes on busy', async (t) => {
    const { company, browser } = await setup(t);
    const { callId } = browser.request('INVITE', { body: 'v=0' });
    const first = await company.inbox.next((m) => m.method === 'INVITE', 'INVITE');
    company.reply(first, 407, 'Proxy Authentication Required');
    await browser.inbox.next((m) => m.status === 407, '407');
    browser.request('INVITE', { callId, cseq: 2, body: 'v=0' });
    const second = await company.inbox.next((m) => m.method === 'INVITE' && m.cseq === 2, 'INVITE with login');
    assert.equal(readPlainSdp(second.body).port, readPlainSdp(first.body).port);
    company.reply(second, 486, 'Busy Here');
    await browser.inbox.next((m) => m.status === 486, '486');
});

test('rings the browser for an incoming call, with sound both ways', async (t) => {
    const { company, browser } = await setup(t);
    browser.request('REGISTER');
    const reg = await company.inbox.next((m) => m.method === 'REGISTER', 'REGISTER');
    company.reply(reg, 200, 'OK');
    const call = new SipMessage(`INVITE ${uri(reg).slice(1, -1)} SIP/2.0`, [
        ['Via', 'SIP/2.0/UDP 127.0.0.1;branch=z9hG4bKin'], ['From', '<sip:01800000000@pbx.example.com>;tag=caller'], ['To', '<sip:09600000000@pbx.example.com>'],
        ['Call-ID', 'in-1'], ['CSeq', '1 INVITE'], ['Contact', '<sip:gw@127.0.0.1>'],
    ]);
    call.setBody(plainSdp({ ip: '127.0.0.1', port: company.rtp.address().port }));
    company.send(call);
    const ringing = await browser.inbox.next((m) => m.method === 'INVITE', 'INVITE');
    assert.equal(ringing.startLine, 'INVITE sip:rand0m@abc.invalid;transport=ws SIP/2.0');

    const pc = webrtc(browser);
    await pc.setRemoteDescription({ type: 'offer', sdp: ringing.body });
    await pc.setLocalDescription(await pc.createAnswer());
    const ok = ringing.reply(200, 'OK');
    ok.set('To', ok.get('To') + ';tag=browser').headers.push(['Contact', '<sip:rand0m@abc.invalid;transport=ws>']);
    browser.send(ok.setBody(await gathered(pc)));
    const answer = await company.inbox.next((m) => m.status === 200 && m.method === 'INVITE', '200');
    assert.equal(answer.get('Via'), call.get('Via'));
    company.send(new SipMessage('ACK sip:x SIP/2.0', [...call.headers.filter(([n]) => n !== 'CSeq' && n !== 'Content-Type' && n !== 'Content-Length'), ['CSeq', '1 ACK']]));
    await browser.inbox.next((m) => m.method === 'ACK', 'ACK');
    await soundBothWays(company, browser, readPlainSdp(answer.body).port);

    browser.ws.terminate();
    const bye = await company.inbox.next((m) => m.method === 'BYE', 'BYE');
    assert.equal(bye.get('To'), call.get('From'));
    assert.match(bye.get('From'), /tag=browser/);
});

test('refuses other websites', async (t) => {
    const { bridge } = await setup(t);
    const ws = new WebSocket(`ws://127.0.0.1:${bridge.port}`, 'sip', { origin: 'https://evil.example' });
    const error = await new Promise((r) => ws.once('error', r).once('open', () => r(null)));
    assert.match(error?.message ?? '', /401/);
});
});
