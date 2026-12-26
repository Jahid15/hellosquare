/* Reading and writing SIP messages. Only what the bridge needs; everything else passes through untouched. */

const COMPACT = { v: 'Via', f: 'From', t: 'To', i: 'Call-ID', m: 'Contact', l: 'Content-Length', c: 'Content-Type', k: 'Supported' };

export class SipMessage {
    constructor(startLine, headers = [], body = '') {
        this.startLine = startLine;
        this.headers = headers; // [name, value] in order
        this.body = body;
    }

    /** null for keep-alives and anything that is not SIP */
    static parse(raw) {
        const text = raw.toString('utf8');
        const split = text.indexOf('\r\n\r\n');
        if (split < 0) return null;
        const lines = text.slice(0, split).replace(/\r\n[ \t]+/g, ' ').split('\r\n');
        const startLine = lines.shift();
        if (!/^SIP\/2\.0 \d{3}|^[A-Z]+ \S+ SIP\/2\.0$/.test(startLine)) return null;
        const headers = [];
        for (const line of lines) {
            const at = line.indexOf(':');
            if (at < 1) return null;
            const name = line.slice(0, at).trim();
            headers.push([COMPACT[name.toLowerCase()] ?? name, line.slice(at + 1).trim()]);
        }
        const msg = new SipMessage(startLine, headers, text.slice(split + 4));
        return msg.get('Call-ID') && msg.get('CSeq') && msg.get('From') && msg.get('To') && msg.get('Via') ? msg : null;
    }

    get isResponse() {
        return this.startLine.startsWith('SIP/');
    }

    get status() {
        return this.isResponse ? Number(this.startLine.slice(8, 11)) : 0;
    }

    /** The request's method; for a response, the method it answers. */
    get method() {
        return this.isResponse ? this.get('CSeq').split(/\s+/)[1] : this.startLine.split(' ')[0];
    }

    get cseq() {
        return parseInt(this.get('CSeq'), 10);
    }

    get callId() {
        return this.get('Call-ID');
    }

    get branch() {
        return /;\s*branch=([^;,\s]+)/i.exec(this.get('Via'))?.[1] ?? '';
    }

    get(name) {
        const n = name.toLowerCase();
        return this.headers.find(([h]) => h.toLowerCase() === n)?.[1];
    }

    all(name) {
        const n = name.toLowerCase();
        return this.headers.filter(([h]) => h.toLowerCase() === n).map(([, v]) => v);
    }

    remove(name) {
        const n = name.toLowerCase();
        this.headers = this.headers.filter(([h]) => h.toLowerCase() !== n);
        return this;
    }

    /** Replace every header of this name by one, kept in the same place. */
    set(name, value) {
        const n = name.toLowerCase();
        const at = this.headers.findIndex(([h]) => h.toLowerCase() === n);
        this.remove(name);
        this.headers.splice(at < 0 ? this.headers.length : at, 0, [name, String(value)]);
        return this;
    }

    setBody(body, type = 'application/sdp') {
        this.body = body;
        return body ? this.set('Content-Type', type) : this.remove('Content-Type');
    }

    toString() {
        this.set('Content-Length', Buffer.byteLength(this.body));
        return [this.startLine, ...this.headers.map(([n, v]) => `${n}: ${v}`)].join('\r\n') + '\r\n\r\n' + this.body;
    }

    /** An answer to this request, made by the bridge itself. */
    reply(status, reason) {
        const headers = this.headers.filter(([n]) => /^(via|from|to|call-id|cseq|record-route)$/i.test(n));
        return new SipMessage(`SIP/2.0 ${status} ${reason}`, headers);
    }
}

export const hasTag = (value) => /;\s*tag=/i.test(value ?? '');
export const uriOf = (value) => /<([^>]+)>/.exec(value ?? '')?.[1] ?? (value ?? '').split(';')[0].trim();
export const splitRoutes = (values) => values.flatMap((v) => v.split(/,(?=\s*<)/)).map((v) => v.trim());

/* ---------- plain phone-line SDP (G.711, no encryption) ---------- */

const NAMES = { 0: 'PCMU', 8: 'PCMA' };

/** offer: both G.711 kinds; answer: only the one that was picked */
export function plainSdp({ ip, port, codecs = [8, 0], dtmf = 101 }) {
    const id = Date.now();
    const types = dtmf === null ? codecs : [...codecs, dtmf];
    return [
        'v=0',
        `o=- ${id} ${id} IN IP4 ${ip}`,
        's=-',
        `c=IN IP4 ${ip}`,
        't=0 0',
        `m=audio ${port} RTP/AVP ${types.join(' ')}`,
        ...codecs.map((pt) => `a=rtpmap:${pt} ${NAMES[pt]}/8000`),
        ...(dtmf === null ? [] : [`a=rtpmap:${dtmf} telephone-event/8000`, `a=fmtp:${dtmf} 0-15`]),
        'a=ptime:20',
        'a=sendrecv',
        '',
    ].join('\r\n');
}

/** Where the other side wants the sound, and in which G.711 kind. null when it has none we can carry. */
export function readPlainSdp(sdp) {
    const audio = /^m=audio (\d+) \S+ ([\d ]+)/m.exec(sdp);
    if (!audio) return null;
    const media = sdp.slice(audio.index).split(/\r?\n(?=m=)/)[0];
    const ip = (/^c=IN IP4 ([\d.]+)/m.exec(media) ?? /^c=IN IP4 ([\d.]+)/m.exec(sdp))?.[1];
    const codec = audio[2].trim().split(/\s+/).map(Number).find((pt) => pt === 8 || pt === 0);
    const dtmf = /^a=rtpmap:(\d+) telephone-event\/8000/im.exec(media)?.[1];
    if (!ip || codec === undefined) return null;
    return { ip, port: Number(audio[1]), codec, dtmf: dtmf ? Number(dtmf) : null };
}
