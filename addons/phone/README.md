# Office phone (PBX)

Call customers and answer their calls from the HelloSquare admin. Every call is saved: who called, when, how long
they talked, the result (answered, no answer, busy, missed) and the recording, on the order and on the customer.

It is **off** until you switch it on. You need a PBX (office phone system) that browsers can sign in to. Most do:
Asterisk / FreePBX, FreeSWITCH, hosted PBX services, and EcomDrive's own phone (VoiceDrive).

## Two ways to call

| | IP number (096…) | PBX |
|---|---|---|
| You were given | a number, a password, a server address | extensions (101, 102…) and PINs |
| Examples | VoIP companies' panels, Zoiper details | EcomDrive VoiceDrive, Asterisk, FreePBX |
| Needs | the phone bridge on a VPS **in Bangladesh** | the PBX's WSS address |

Each has its own settings, so a shop can use one or both. Every staff line says which way it calls. Orders, call
history, recording and permissions work the same for both.

## What staff get

- A **phone button** at the bottom right of every admin page. It stays connected while they move between pages.
- The **Call** buttons on orders, customers, the Calls page and the call-centre order layout ask each time:
  **Office phone (PBX)** or **My own phone** (opens the phone or calling app with `tel:`; not timed or saved, use
  the manual "Log a confirmation call" buttons for those). For an office phone call, when the call
  ends, the order gets one more confirmation attempt and a call note ("Call answered · 1m 05s (attempt 2, office
  phone)"). A customer who did not pick up (no answer, busy, failed) moves a **Pending** order to **Call not
  received**, the same as the manual "No answer" button. A call stopped within 15 seconds is not counted.
- **Incoming calls** ring in the browser with the caller's name, their latest orders and their last call, with
  Answer / Decline. A call ringing on several staff phones is saved once, for whoever answers.
- **Calls** page (menu → Calls): today's totals, every call with result, talk time and recording, and the
  **Missed — call back** list. A missed call leaves the list when someone calls the number back, or by
  **Mark handled**.
- Only one browser tab holds the line. Call buttons in other tabs ask that tab to dial.

Who sees what:

| Permission (Roles & permissions) | Gives |
|---|---|
| Make and answer calls with the office phone | the phone button (with a line), own calls, the team's missed calls |
| See every staff member's calls and recordings | everyone's calls and recordings (managers) |
| Manage the office phone (PBX) settings and staff lines | Settings → Phone |

Sales and Customer Support have the first by default; Managers have the first two; Admins have all three.
Every recording someone opens is written to the audit log.

## Switch it on (about 10 minutes)

1. Ask your PBX provider for two things:
   - the **secure WebSocket address (WSS)**, e.g. `wss://pbx.example.com:8089/ws`
   - the **PBX address (SIP domain)**, e.g. `pbx.example.com`
   and one **extension + password (PIN)** for each staff member who calls.
2. Your admin must open on **https://** (browsers only allow the microphone on secure pages).
3. Admin → **Settings → Phone**: tick *Use the office phone in the admin*, fill in *PBX*, paste the two
   addresses, press **Save changes**.
4. **Add a line** for each staff member: staff member, extension, SIP username (usually the extension) and the
   password. Passwords are stored encrypted and only sent to that staff member's own browser.
5. The staff member opens the admin: the phone button turns blue (**Ready**). The first call asks for microphone
   permission: press **Allow**.

To try everything first without a PBX, choose **Demo phone** (only offered in demo mode and on a local copy). It
pretends to ring, answer or not answer, and saves the calls like real ones; *Pretend a customer is calling* in
the phone panel tries the incoming screen.

## Using an IP number (096…) from a VoIP company

VoIP companies usually give a number, a password and a server address for apps like Zoiper or MicroSIP. That is SIP
over UDP, which browsers cannot speak, so a small program on your own server, the **phone bridge** (`bridge/`),
stands in between:

```
browser phone  ── wss:// + WebRTC ──▶  phone bridge  ── SIP/UDP + RTP (G.711) ──▶  VoIP company  ──▶  customer
```

**Tested with registercamp.com only: real outgoing calls to a mobile, with sound. Incoming calls through an IP number
are built but not yet tried with a real call.** For another company, read its SIP or API documentation first and compare it with
this table. If it works differently, adapt the bridge (`bridge/`) to it.

| From the company | Where it goes |
|---|---|
| SIP username (usually the number), password | the staff line |
| SIP domain / server IP | *Company's server address*, and `SIP_SERVER` in the bridge's `.env` |
| Port (usually 5060) | `SIP_SERVER=server:port` when it is not 5060 |
| Outbound proxy | only when it differs from the server: put it in `SIP_SERVER` instead |
| Transport and codec | must allow UDP and G.711 (PCMA or PCMU); nothing to fill in |

It needs a VPS (not shared hosting) with Node.js 20 or newer and ffmpeg (`apt install ffmpeg`; some companies send
G.729 sound on some calls, which browsers cannot play without it). The company must allow the G.711 (PCMA or PCMU) codec.
Calls are paid from the balance of the IP number.

**The server with the bridge must be in Bangladesh.** The company we tested (registercamp.com) worked
from a Bangladeshi internet address, but from our server abroad we could not make it work. The shop can stay on any server; only
the bridge has to be in Bangladesh. On a separate server give the bridge its own https address (for example
`wss://phone.your-shop.com/phone-bridge`). A company may also agree to open its server for your server's IP address.

1. In `bridge/`: `npm ci --omit=dev`, then copy `.env.example` to `.env` and fill in the company's server, your
   admin address and the server's public IP.
2. Open the two UDP port ranges from `.env` in the firewall (also in the hosting company's panel).
3. Let nginx pass the address on, inside the shop's `server` block:

   ```nginx
   location = /phone-bridge {
       proxy_pass http://127.0.0.1:8089;
       proxy_http_version 1.1;
       proxy_set_header Upgrade $http_upgrade;
       proxy_set_header Connection "upgrade";
       proxy_read_timeout 1h;
   }
   ```

4. Keep it running with systemd (`/etc/systemd/system/phone-bridge.service`), then `systemctl enable --now phone-bridge`:

   ```ini
   [Unit]
   After=network-online.target
   [Service]
   User=hellosquare
   WorkingDirectory=/path/to/addons/phone/bridge
   ExecStart=/usr/bin/node --env-file=.env server.mjs
   Restart=always
   [Install]
   WantedBy=multi-user.target
   ```

5. Settings → Phone: under *IP number*: the company's server address, and the bridge address
   `wss://your-shop.com/phone-bridge`. Add a line: *Calls through* = IP number, then the number and its password.

To try it on your own computer: run `npm start` in `bridge/` with `ALLOWED_ORIGINS=http://127.0.0.1:8080`, and use
`ws://127.0.0.1:8089` as the WebSocket address (accepted on a local copy only).

Good to know: the bridge connects to that one company only, refuses other websites, never receives the password and
hangs up when the browser closes, so an abandoned call stops costing money. One call per staff member at a time. One
number can be shared by several staff (the company decides how many can talk at once). The customer's voice starts once they answer, so messages the network plays
before that ("the number is switched off") are not heard. Tests: `npm test` in `bridge/`.

## Using EcomDrive's phone (VoiceDrive)

EcomDrive's phone is a standard Asterisk PBX, so the same lines work here, and calls made from HelloSquare still
show in EcomDrive's call reports.

- Each staff member's extension and PIN: EcomDrive → **Call Center → My Phone Setup → App Setup** (the SIP server is
  shown there; username = extension).
- The **WSS address** is not shown in EcomDrive: ask EcomDrive support for "the WebRTC WebSocket address of my PBX
  server".
- One extension signs in to one phone at a time. EcomDrive gives every staff member two (browser phone + app):
  use the **app** one here if they also keep EcomDrive's browser phone open.
- If your orders are run in EcomDrive (Settings → Order management), calls still count attempts and add notes on
  the order here, but never change the status of an order EcomDrive manages. Many shops simply keep calling from
  EcomDrive and leave this switched off.

## Call recording

Settings → Phone → **Record calls** (off by default). On or off counts from the next call. The staff member's browser
mixes both voices and sends them to the shop every 10 seconds, so it works for an IP number and a PBX. Files are kept
on the shop's private disk (`storage/app/private/call-recordings`, about 11 MB per hour), never as a public link.
Staff hear their own calls, managers all; every listen is written to the audit log.

Old recordings are deleted every night after the time you choose. To delete by hand: **Calls → Recordings**, tick them
or use *Select all*, then **Delete recordings** (needs the permission to manage the phone). The calls stay in the history.
Tell customers that calls are recorded.

## Optional: call records and recordings from the PBX

The browser phone already saves every call it makes or answers. To also see calls from desk phones and mobile
apps, and recordings, let the PBX send each finished call to HelloSquare:

1. Settings → Phone → **Make an address for the PBX**, then **Copy**. Keep it secret.
2. On the PBX, after every call, send a JSON `POST` to that address:

```json
{
  "call_id": "1734170000.42",
  "hs_call_id": "the X-HS-Call-Id SIP header, when the browser phone made the call",
  "direction": "in | out",
  "number": "01712345678",
  "extension": "102",
  "status": "ANSWERED | NO ANSWER | BUSY | FAILED | CANCELLED | MISSED",
  "started_at": "2026-12-14T15:40:00+06:00",
  "answered_at": "2026-12-14T15:40:06+06:00",
  "ended_at": "2026-12-14T15:41:10+06:00",
  "talk_seconds": 64,
  "recording_url": "https://pbx.example.com/recordings/1734170000.42.wav"
}
```

Only `call_id`, `direction`, `number` and `started_at` are required. Sending the same `call_id` again updates the
same call, so retries are safe. Calls made in the admin are matched by `hs_call_id` (or by number, extension and
time), so they are not counted twice.

**Asterisk / FreePBX example** (in `extensions_custom.conf`, hangup handler on every call):

```
[hs-report]
exten => s,1,Set(CURLOPT(httpheader)=Content-Type: application/json)
 same => n,Set(HS=${CURL(https://YOUR-SHOP/webhooks/phone/YOUR-TOKEN,{"call_id":"${UNIQUEID}","hs_call_id":"${PJSIP_HEADER(read,X-HS-Call-Id)}","direction":"${IF($["${CHANNEL(direction)}"="outbound"]?out:in)}","number":"${CALLERID(num)}","extension":"${CDR(dstchannel):6:4}","status":"${DIALSTATUS}","started_at":"${CDR(start)}","answered_at":"${CDR(answer)}","ended_at":"${CDR(end)}","talk_seconds":"${CDR(billsec)}"})})
 same => n,Return()
```

The exact variables depend on your dial plan; your PBX technician will adapt it. If the PBX keeps recordings at a
fixed address, you can instead fill **Recording link** with a pattern such as
`https://pbx.example.com/recordings/{call_id}.wav` (`{date}` becomes `2026/12/14`).

## When it does not work

| You see | Do this |
|---|---|
| Phone button grey, "Not connected" | Check the WSS address (it must start with `wss://`), that the PBX allows WebRTC/WebSocket sign-in, and the extension password. |
| "The PBX did not accept your line" | Wrong extension or password, or the extension is signed in elsewhere. |
| The call connects but you do not hear the customer | Open the phone → **Speaker and microphone**, choose your headset and press **Test sound**. The computer may be sending the sound to another device. |
| Call connects but nobody hears anything | Add your provider's TURN server under *Connection help*, or ask them to enable WebRTC media (ICE, DTLS-SRTP) for the extension. |
| "Open in another tab" | The line is held by another admin tab; press *Use the phone in this tab*. |
| No microphone prompt | The admin must be on https://, and the browser must be allowed to use the microphone for your site. |

## For developers

- Code: `app/Domain/Telephony` (`PhoneSystem` contract, `SipPhoneSystem` and `DemoPhoneSystem` drivers,
  `Telephony` settings, `CallLog`), browser phone `resources/js/phone.js` (SIP.js `SimpleUser`, loaded on demand),
  widget `layouts/partials/admin-phone.blade.php` (`@persist`), endpoints `Admin\PhoneController`
  (`/admin/phone/*`), call records `POST /webhooks/phone/{token}`, pages `Admin\Calls\Index`,
  `Admin\Settings\Phone`.
- Any element with `data-hs-call data-number="01…" [data-order="id"] [data-name="…"]` dials.
- Times are stamped by the server; the browser only reports steps. Decision D-057. Tests:
  `tests/Feature/Telephony`.
- Not built yet: transfer, call queues/ring groups set up from the admin (set them up in the PBX), server-started
  ("click-to-call") calls, a call count filter on the orders list.
