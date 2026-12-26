# Add-ons

An add-on is a folder that plugs a feature into HelloSquare without changing core files. HelloSquare loads
every add-on it finds here (shipped with the code) and in `storage/app/addons/` (installed later; kept
across updates). Switch one off with `HELLOSQUARE_ADDONS_DISABLED=slug,slug` in `.env`.

Shipped here, all free (AGPL-3.0, like the rest of HelloSquare):

| Folder | What it adds |
|---|---|
| [`phone`](phone/README.md) | Office phone: call customers from the admin, incoming calls, call history and recordings. Off until you switch it on in Settings → Phone |
| `landing-pack` | 5 more landing-page templates (health, fashion, gadget, beauty, product story) |
| `print-pack` | 11 more invoice and 15 more parcel sticker designs |

Full guide: [docs/ADDONS.md](../docs/ADDONS.md).
