/* Starts the phone bridge from its .env (see .env.example). */
import dgram from 'node:dgram';
import { lookup } from 'node:dns/promises';
import { startBridge } from './bridge.mjs';

const env = process.env;
const need = (name) => {
    if (!env[name]) {
        console.error(`${name} is missing. Copy .env.example to .env and fill it in.`);
        process.exit(1);
    }
    return env[name];
};
const range = (value) => (value ? value.split('-').map(Number) : [0, 0]);

const [host, port = '5060'] = need('SIP_SERVER').split(':');
const upstreamIp = (await lookup(host, 4)).address;

/** The address of this computer that is used to reach the phone company. */
const localIp = await new Promise((ok, bad) => {
    const s = dgram.createSocket('udp4').once('error', bad);
    s.connect(Number(port), upstreamIp, () => {
        ok(s.address().address);
        s.close();
    });
});

const [rtpMin, rtpMax] = range(env.RTP_PORTS);
const [webrtcMin, webrtcMax] = range(env.WEBRTC_PORTS);
const bridge = await startBridge(
    {
        upstreamIp,
        upstreamPort: Number(port),
        localIp,
        publicIp: env.PUBLIC_IP || null,
        host: env.LISTEN_HOST || '127.0.0.1',
        port: Number(env.LISTEN_PORT || 8089),
        origins: need('ALLOWED_ORIGINS').split(',').map((o) => o.trim().replace(/\/$/, '')),
        maxLines: Number(env.MAX_LINES || 20),
        maxCallMinutes: Number(env.MAX_CALL_MINUTES || 60),
        iceServers: (env.STUN_SERVERS || '').split(',').filter(Boolean).map((urls) => ({ urls })),
        rtpMin,
        rtpMax,
        webrtcMin,
        webrtcMax,
    },
    (...text) => console.log(new Date().toISOString(), ...text),
);
console.log(`Phone bridge ready on port ${bridge.port}`);

for (const signal of ['SIGINT', 'SIGTERM'])
    process.once(signal, async () => {
        await bridge.stop();
        process.exit(0);
    });
