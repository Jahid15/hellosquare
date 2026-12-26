/*
 * The sound of one call: encrypted WebRTC with the browser on one side, plain RTP with the phone company on the other.
 * Both sides speak G.711, so packets are passed on without re-encoding (almost no CPU, no added delay).
 */
import { spawn } from 'node:child_process';
import dgram from 'node:dgram';
import { MediaStreamTrack, RTCPeerConnection, RTCRtpCodecParameters, RtpHeader, RtpPacket } from 'werift';

const CODEC = { 0: 'audio/PCMU', 8: 'audio/PCMA' };
const BROWSER_DTMF = 101;

/** How loud G.711 sound is, without keeping any of it: shows whether a quiet call was silence or a playback problem. */
class Loudness {
    sum = 0;
    count = 0;
    add(payload, codec) {
        for (let i = 0; i < payload.length; i += 4) {
            const v = codec === 8 ? payload[i] ^ 0x55 : ~payload[i] & 0xff;
            const exp = (v >> 4) & 7;
            const man = v & 15;
            const level = codec === 8 ? (exp ? ((man << 4) + 0x108) << (exp - 1) : (man << 4) + 8) : (((man << 3) + 0x84) << exp) - 0x84;
            this.sum += level * level;
            this.count++;
        }
    }
    toString() {
        return this.sum ? Math.round(10 * Math.log10(this.sum / this.count / 32768 ** 2)) + ' dB' : 'nothing';
    }
}

/**
 * Some phone companies agree on G.711 and then send G.729 anyway (seen on about one call in seven). Browsers cannot
 * play it, so for those calls ffmpeg turns it into the agreed kind. Runs only when such a packet arrives.
 */
class G729 {
    constructor(codec, onSound, onError) {
        this.rest = Buffer.alloc(0);
        this.process = spawn(
            process.env.FFMPEG_PATH || 'ffmpeg',
            ['-hide_banner', '-loglevel', 'error', '-fflags', 'nobuffer', '-probesize', '32', '-analyzeduration', '0', '-f', 'g729', '-i', 'pipe:0', '-ar', '8000', '-ac', '1', '-f', codec === 8 ? 'alaw' : 'mulaw', '-flush_packets', '1', 'pipe:1'],
            { stdio: ['pipe', 'pipe', 'ignore'], windowsHide: true },
        );
        this.process.on('error', onError);
        this.process.stdin.on('error', () => {});
        this.process.stdout.on('data', (data) => {
            this.rest = Buffer.concat([this.rest, data]);
            while (this.rest.length >= 160) {
                onSound(Buffer.from(this.rest.subarray(0, 160))); // 20 ms
                this.rest = this.rest.subarray(160);
            }
        });
    }
    write(payload) {
        // Whole 10 ms frames; a shorter piece at the end only describes background noise.
        const whole = payload.length - (payload.length % 10);
        if (whole && this.process.stdin.writable) this.process.stdin.write(payload.subarray(0, whole));
    }
    close() {
        this.process.kill();
    }
}

export class CallMedia {
    constructor(config) {
        this.config = config;
        this.remote = null; // { ip, port, codec, dtmf } of the phone company
        this.latched = false;
        this.closed = false;
        this.lastFromBrowser = Date.now();
        this.packets = { fromBrowser: 0, fromLine: 0 };
        this.loudness = { fromBrowser: new Loudness(), fromLine: new Loudness() };
        this.ignored = new Map(); // why → count
    }

    /** Opens our RTP port; returns its number. */
    async open() {
        const { rtpMin, rtpMax } = this.config;
        const tries = rtpMin ? Math.floor((rtpMax - rtpMin) / 2) + 1 : 1;
        const first = Math.floor(Math.random() * tries);
        for (let i = 0; i < tries; i++) {
            const port = rtpMin ? rtpMin + ((first + i) % tries) * 2 : 0;
            const socket = dgram.createSocket('udp4');
            try {
                await new Promise((ok, bad) => socket.once('error', bad).bind(port, ok));
            } catch {
                socket.close();
                continue;
            }
            if (this.closed) {
                socket.close();
                throw new Error('call already ended');
            }
            socket.removeAllListeners('error');
            socket.on('error', () => {});
            socket.on('message', (data, from) => this.fromLine(data, from));
            this.socket = socket;
            return (this.port = socket.address().port);
        }
        throw new Error('no free RTP port');
    }

    setRemote(remote) {
        if (this.remote && (this.remote.ip !== remote.ip || this.remote.port !== remote.port)) this.latched = false;
        this.remote = remote;
    }

    peer() {
        const codec = (mimeType, payloadType, parameters) => new RTCRtpCodecParameters({ mimeType, clockRate: 8000, channels: 1, payloadType, parameters });
        this.pc = new RTCPeerConnection({
            codecs: { audio: [codec(CODEC[this.remote.codec], this.remote.codec), codec('audio/telephone-event', BROWSER_DTMF, '0-15')] },
            iceServers: this.config.iceServers,
            iceUseIpv6: false,
            ...(this.config.webrtcMin ? { icePortRange: [this.config.webrtcMin, this.config.webrtcMax] } : {}),
            ...(this.config.publicIp ? { iceAdditionalHostAddresses: [this.config.publicIp] } : {}),
        });
        this.track = new MediaStreamTrack({ kind: 'audio' });
        const transceiver = this.pc.addTransceiver(this.track, { direction: 'sendrecv' });
        transceiver.onTrack.subscribe((track) => track.onReceiveRtp.subscribe((rtp) => this.fromBrowser(rtp)));
        return this.pc;
    }

    /** Call out: the browser offered, the phone company has answered. */
    async answerBrowser(offer) {
        const pc = this.peer();
        await pc.setRemoteDescription({ type: 'offer', sdp: offer });
        await pc.setLocalDescription(await pc.createAnswer());
        return this.gathered();
    }

    /** Call in: the phone company offered, now offer to the browser. */
    async offerBrowser() {
        const pc = this.peer();
        await pc.setLocalDescription(await pc.createOffer());
        return this.gathered();
    }

    async browserAnswered(sdp) {
        await this.pc.setRemoteDescription({ type: 'answer', sdp });
    }

    /** SIP has no trickle: the description must already hold every address. */
    async gathered() {
        for (let i = 0; i < 40 && this.pc.iceGatheringState !== 'complete'; i++) await new Promise((r) => setTimeout(r, 50));
        return this.pc.localDescription.sdp;
    }

    fromBrowser(rtp) {
        this.lastFromBrowser = Date.now();
        if (this.closed || !this.remote?.port) return;
        const isVoice = rtp.header.payloadType === this.remote.codec;
        if (!isVoice && this.remote.dtmf === null) return;
        const header = new RtpHeader({
            payloadType: isVoice ? this.remote.codec : this.remote.dtmf,
            sequenceNumber: rtp.header.sequenceNumber,
            timestamp: rtp.header.timestamp,
            ssrc: rtp.header.ssrc,
            marker: rtp.header.marker,
        });
        this.packets.fromBrowser++;
        if (isVoice) this.loudness.fromBrowser.add(rtp.payload, this.remote.codec);
        this.socket.send(new RtpPacket(header, rtp.payload).serialize(), this.remote.port, this.remote.ip);
    }

    fromLine(data, from) {
        // Only from where the call was agreed; the port may differ behind a router, so follow the first packet.
        if (this.closed || data.length < 13 || data[0] >> 6 !== 2) return;
        if (!this.track || !this.remote) return this.ignore('before the answer');
        if (from.address !== this.remote.ip && from.address !== this.config.upstreamIp) return this.ignore('from ' + from.address);
        if (!this.latched) {
            this.latched = true;
            this.remote = { ...this.remote, ip: from.address, port: from.port };
        }
        const type = data[1] & 0x7f;
        if (type === 18) return this.fromLineG729(data);
        if (type !== this.remote.codec) return this.ignore('type ' + type);
        this.packets.fromLine++;
        const rtp = RtpPacket.deSerialize(data);
        this.loudness.fromLine.add(rtp.payload, type);
        rtp.header.extension = false;
        rtp.header.extensions = [];
        this.track.writeRtp(rtp);
    }

    fromLineG729(data) {
        if (this.g729 === null) return this.ignore('G.729 (install ffmpeg)');
        if (!this.g729) {
            const { codec } = this.remote;
            let n = Math.floor(Math.random() * 1000);
            this.g729 = new G729(
                codec,
                (sound) => {
                    if (this.closed) return;
                    this.loudness.fromLine.add(sound, codec);
                    const header = new RtpHeader({ payloadType: codec, sequenceNumber: n & 0xffff, timestamp: (n * 160) >>> 0, ssrc: 1 });
                    n++;
                    this.track.writeRtp(new RtpPacket(header, sound));
                },
                () => (this.g729 = null),
            );
        }
        this.packets.fromLine++;
        this.packets.g729 = (this.packets.g729 ?? 0) + 1;
        this.g729.write(RtpPacket.deSerialize(data).payload);
    }

    ignore(why) {
        this.ignored.set(why, (this.ignored.get(why) ?? 0) + 1);
    }

    /** One line for the log at the end of a call. */
    summary() {
        const { packets, loudness, ignored } = this;
        const skipped = [...ignored].map(([why, n]) => `, ignored ${n} ${why}`).join('');
        return `sound from browser: ${packets.fromBrowser} packets, ${loudness.fromBrowser}; from the line: ${packets.fromLine} packets${packets.g729 ? ' (G.729)' : ''}, ${loudness.fromLine}${skipped}`;
    }

    close() {
        if (this.closed) return;
        this.closed = true;
        this.g729?.close();
        try {
            this.socket?.close();
        } catch {
            /* already closed */
        }
        this.pc?.close().catch(() => {});
    }
}
