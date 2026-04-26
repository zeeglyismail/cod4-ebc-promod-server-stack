# CoD4x + eBc Promod v1.2 Stack — Linux VM deployment

Full drop-in Docker stack for a CoD4x server running **eBc Promod v1.2**
(Explicit Bouncers Promod — cleaned fork of Promod 2.20 that works on modern
CoD4x 18+/21+, with added ranks and prestiges), plus a pre-configured PHP-Rcon
web admin panel.

## Why this instead of the `linux-stack/` sibling

- `linux-stack/` → vanilla CoD4, no mod
- `linux-stack-ebc-promod/` → this folder, eBc Promod enabled

Everything else (rcon panel, passwords, patches, networking) is identical.

## What's different vs the vanilla stack

| File | Change |
|---|---|
| `mods/pml220/` | Now contains **eBc v1.2** (mod.ff + raw asset folders). Old Promod 2.20 was removed — it's incompatible with modern CoD4x. |
| `docker-compose.yml` | Added `+set fs_game "mods/pml220"` to the game server startup command. |
| `server-config/server.cfg` | Switched `g_gametype` to `sd` (Search & Destroy — eBc's primary mode), updated map rotation, added eBc-specific comment block. |

## Required on the VM

Same as the vanilla stack — nothing extra:

- 2 vCPU / 4 GB RAM / 20 GB disk
- Ubuntu 22.04 LTS or Debian 12
- Bridged NIC to your LAN
- Docker + compose plugin (bootstrap.sh installs if missing)

## Transfer to the VM

```powershell
# From Windows:
scp -r C:\Users\ismai\Downloads\cod4-server-stack\linux-stack-ebc-promod  user@VM_IP:/home/user/cod4-ebc
```

Or WinSCP / rsync — ~7.2 GB total.

## Boot on the VM

```bash
cd /home/user/cod4-ebc
chmod +x bootstrap.sh
sudo ./bootstrap.sh
```

Script verifies game files, fixes ownership, builds the rcon image, starts both
containers. Prints the connect URL + panel URL at the end.

## Credentials (pre-baked, same as vanilla stack)

- Game join password: **`Nadimun1`**
- RCON password: **`Nadimun1`**
- Web panel: `admin` / **`Nadimun1`**

## First-boot log — what success looks like

Watch:

```bash
docker compose logs -f cod4x
```

You should see:

```
Current fs_game: mods/pml220
Loading fastfile 'mod'
used XX.XX MB memory in DB alloc
Loaded fastfile 'mod' in XXms
Loading fastfile 'common_mp'
Loaded fastfile 'common_mp' in XXms
Loading fastfile 'mp_strike'                 <-- first map in rotation
Loaded fastfile 'mp_strike' in XXms
------- Game Initialization -------
```

**Not** this (would mean fs_game didn't load eBc properly):

```
ERROR: BG_LoadWeaponDef: Could not find default weapon
```

If you see that, paste me the first ~80 log lines and I'll patch.

## eBc features — what to expect in-game

- **Ranks 1–55 + 30 prestiges** (scales with playtime; README says ~4–5 months of active play to cap)
- **S&D focus** — scorelimit/timelimit/rounds set for competitive S&D
- **Player menus** — graphics/player settings, prestige awards, VIP, admin
- **Custom killcards, viewmodels, sprays** unlock per prestige
- **FPS limit raised to 333**, slowdown disabled, damage +2 in player_killed
  callback to prevent knife/sniper tag exchanges
- **No perks, no killstreaks, no vehicles** — pure gunfight

Mode switching (via rcon or in `server.cfg`):

```
set promod_mode "custom_public"    # current — pub server mode with ranks
set promod_mode "strat"            # practice mode, no kills
```

Match modes (`match_mr10` etc.) were removed in eBc — only the two above exist.

## Optional — MySQL for persistent ranks

By default, eBc falls back to **local file storage** for ranks/prestiges (works
fine for a private server). If you want MySQL persistence:

1. Add a MySQL service to `docker-compose.yml`
2. Load the **GSCLIB plugin** (`.so` file) into `plugins/`
3. Use a **custom CoD4x binary** with GSCLIB compiled in
4. Set `ebc_mysql "1"` and db creds in server.cfg

Details: `mods/pml220/README.md` on the VM, or https://github.com/kristiandz/ebc-pm

**Recommendation for a friends-only server**: skip MySQL, use file storage.

## Router port-forward (internet friends)

- UDP + TCP **28960** → VM LAN IP
- TCP **8080** → VM LAN IP (restrict to your own WAN IP if you can)

## Connect

```
/connect <VM_LAN_IP>:28960
/password Nadimun1
```

Panel: `http://<VM_LAN_IP>:8080` (login `admin` / `Nadimun1`)

## Rollback to vanilla if eBc misbehaves

Either deploy the sibling `linux-stack/` folder instead, or in this folder:

1. Remove the `+set fs_game "mods/pml220"` line from `docker-compose.yml`
2. Change `g_gametype` back to `war` in `server-config/server.cfg` (or keep sd)
3. `docker compose up -d --force-recreate cod4x`

## Useful commands

```bash
docker compose ps                             # status
docker compose logs -f cod4x                  # tail game server logs
docker compose restart cod4x                  # after editing server.cfg
docker compose up -d --force-recreate cod4x   # after editing docker-compose.yml
docker compose down                           # stop + remove containers
```
