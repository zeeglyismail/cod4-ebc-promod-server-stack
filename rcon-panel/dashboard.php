<?php
// ================================================================
// Busty Dashboard — modern admin UI for the CoD4x stack
// Self-contained, talks rcon UDP directly to cod4x:28960.
// ================================================================
require __DIR__.'/validate.inc.php';     // session login (reuse PHP-Rcon auth)

// ---- server config (loaded from servers/myserver.inc.php) ----
require __DIR__.'/servers/myserver.inc.php';
// $server_ip, $server_port, $server_rconpass already defined.

// ================================================================
// rcon helper — sends UDP packet, reads multi-fragment response
// ================================================================
function rcon($cmd) {
    global $server_ip, $server_port, $server_rconpass;
    $fp = @fsockopen('udp://'.$server_ip, $server_port, $en, $es, 3);
    if (!$fp) return ['ok'=>false,'err'=>"connect: $es"];
    stream_set_timeout($fp, 2);
    fwrite($fp, "\xff\xff\xff\xff" . 'rcon "'.$server_rconpass.'" '.$cmd."\n");
    $out = '';
    do {
        $pre = stream_get_meta_data($fp);
        $chunk = fread($fp, 4096);
        $out .= $chunk;
        $post = stream_get_meta_data($fp);
        if ($post['timed_out']) break;
    } while ($chunk !== '' && $chunk !== false);
    fclose($fp);
    // strip 4-byte 0xff prefix and "print\n" header
    $out = preg_replace('/^\xff\xff\xff\xffprint\n/', '', $out);
    return ['ok'=>true,'data'=>$out];
}

// ================================================================
// AJAX router — frontend hits ?ajax=<endpoint>
// ================================================================
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    $action = $_GET['ajax'];

    if ($action === 'status') {
        $r = rcon('status');
        if (!$r['ok']) { echo json_encode($r); exit; }
        $lines = explode("\n", $r['data']);
        $info = ['hostname'=>'','map'=>'','gametype'=>'','version'=>'','players'=>[]];
        $inTable = false;
        foreach ($lines as $ln) {
            if (preg_match('/^hostname\s*:\s*(.+)$/i', $ln, $m)) $info['hostname'] = trim($m[1]);
            elseif (preg_match('/^map\s*:\s*(\S+)/i', $ln, $m))  $info['map'] = trim($m[1]);
            elseif (preg_match('/^version\s*:\s*(.+)$/i', $ln, $m)) $info['version'] = trim($m[1]);
            elseif (preg_match('/^---\s+-----/', $ln))            $inTable = true;
            elseif ($inTable && preg_match('/^\s*(\d+)\s+(-?\d+)\s+(\d+)\s+(\S+)\s+(\S+)\s+(.+?)\s+(\d+)\s+([\d.:]+)/', $ln, $m)) {
                $info['players'][] = [
                    'num'=>$m[1],'score'=>$m[2],'ping'=>$m[3],
                    'guid'=>$m[4],'steam'=>$m[5],'name'=>trim($m[6]),
                    'lastmsg'=>$m[7],'address'=>$m[8]
                ];
            }
        }
        // also fetch sv_motd, gametype, hostname via getDvar trick
        $cv = rcon('serverinfo');
        if ($cv['ok']) {
            if (preg_match('/sv_motd\s+(.*)/', $cv['data'], $m))  $info['motd'] = trim($m[1]);
            if (preg_match('/g_gametype\s+(\S+)/', $cv['data'], $m)) $info['gametype'] = trim($m[1]);
            if (preg_match('/sv_maxclients\s+(\d+)/', $cv['data'], $m)) $info['maxclients'] = trim($m[1]);
        }
        $info['playercount'] = count($info['players']);
        echo json_encode($info);
        exit;
    }

    if ($action === 'sendcmd') {
        $cmd = $_POST['cmd'] ?? '';
        if (!$cmd) { echo json_encode(['ok'=>false,'err'=>'empty']); exit; }
        $r = rcon($cmd);
        echo json_encode($r);
        exit;
    }

    if ($action === 'setmotd') {
        $motd = $_POST['motd'] ?? '';
        $motd = str_replace('"', '', $motd);  // strip quotes
        $r = rcon('set sv_motd "'.$motd.'"');
        echo json_encode($r);
        exit;
    }

    if ($action === 'log') {
        $logfile = '/var/www/html/srvlogs/games_mp.log';
        if (!is_readable($logfile)) {
            echo json_encode(['ok'=>false,'err'=>'log not mounted (check docker-compose volume)']);
            exit;
        }
        // tail last 60 lines
        $lines = [];
        $fp = fopen($logfile, 'r');
        fseek($fp, -16384, SEEK_END);
        $blob = stream_get_contents($fp);
        fclose($fp);
        $arr = explode("\n", $blob);
        $tail = array_slice($arr, -60);
        echo json_encode(['ok'=>true,'lines'=>$tail]);
        exit;
    }

    if ($action === 'kick' || $action === 'ban') {
        $num = intval($_POST['num'] ?? -1);
        if ($num < 0) { echo json_encode(['ok'=>false,'err'=>'bad id']); exit; }
        $cmd = ($action === 'kick') ? "clientkick $num" : "banclient $num";
        $r = rcon($cmd);
        echo json_encode($r);
        exit;
    }

    echo json_encode(['ok'=>false,'err'=>'unknown action']);
    exit;
}

// ================================================================
// HTML — modern dashboard, Tailwind via CDN, dark theme
// ================================================================
?><!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="UTF-8">
<title>Busty Dashboard</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = { darkMode: 'class', theme: { extend: { colors: { brand: { 500: '#6366f1', 600: '#4f46e5' } } } } }
</script>
<style>
  body { background: linear-gradient(135deg,#0f172a 0%,#1e293b 100%); min-height:100vh; }
  .glass { background: rgba(30,41,59,0.7); backdrop-filter: blur(10px); border: 1px solid rgba(148,163,184,0.15); }
  .glow { box-shadow: 0 0 20px rgba(99,102,241,0.3); }
  pre.log { font-family: 'Cascadia Mono', 'Consolas', monospace; font-size: 11px; line-height: 1.4; max-height: 320px; overflow-y: auto; }
  /* CoD4 color codes — minimal renderer */
  .c0{color:#000} .c1{color:#f87171} .c2{color:#4ade80} .c3{color:#facc15}
  .c4{color:#60a5fa} .c5{color:#22d3ee} .c6{color:#a78bfa} .c7{color:#f3f4f6}
  .c8{color:#000} .c9{color:#94a3b8}
  .pulse-dot { width:8px; height:8px; border-radius:99px; background:#22c55e; box-shadow:0 0 8px #22c55e; animation: pulse 1.6s infinite; }
  @keyframes pulse { 0%,100% { opacity:1 } 50% { opacity:.3 } }
</style>
</head>
<body class="text-slate-100">

<header class="glass sticky top-0 z-10 px-6 py-4 flex items-center justify-between border-b border-slate-700/50">
  <div class="flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-brand-500 to-purple-600 flex items-center justify-center text-xl glow">🎮</div>
    <div>
      <h1 class="text-lg font-bold">Busty Dashboard</h1>
      <p class="text-xs text-slate-400">CoD4x + eBc Promod</p>
    </div>
  </div>
  <div class="flex items-center gap-4 text-sm">
    <span class="flex items-center gap-2"><span class="pulse-dot"></span><span id="hb">live</span></span>
    <a href="index.php" class="text-slate-400 hover:text-slate-100">classic panel</a>
    <a href="login.php?logout=1" class="text-slate-400 hover:text-red-400">logout</a>
  </div>
</header>

<main class="max-w-7xl mx-auto p-6 grid grid-cols-1 lg:grid-cols-3 gap-6">

  <!-- ROW 1: status + MOTD -->
  <section class="glass rounded-2xl p-5 lg:col-span-1">
    <h2 class="text-xs uppercase tracking-wider text-slate-400 mb-3">Server</h2>
    <div id="hostname" class="text-xl font-semibold mb-2 truncate">loading…</div>
    <div class="grid grid-cols-2 gap-3 text-sm">
      <div class="bg-slate-900/50 rounded-lg p-3" title="Currently loaded map">
        <div class="text-slate-400 text-xs">map</div>
        <div id="map" class="font-mono text-cyan-400">—</div>
      </div>
      <div class="bg-slate-900/50 rounded-lg p-3">
        <div class="text-slate-400 text-xs">gametype</div>
        <div id="gametype" class="font-mono text-emerald-400">—</div>
      </div>
      <div class="bg-slate-900/50 rounded-lg p-3">
        <div class="text-slate-400 text-xs">players</div>
        <div id="playercount" class="font-mono">0/0</div>
      </div>
      <div class="bg-slate-900/50 rounded-lg p-3">
        <div class="text-slate-400 text-xs">version</div>
        <div id="version" class="font-mono text-xs truncate">—</div>
      </div>
    </div>
  </section>

  <section class="glass rounded-2xl p-5 lg:col-span-2">
    <h2 class="text-xs uppercase tracking-wider text-slate-400 mb-3">Message of the Day</h2>
    <textarea id="motd" rows="2" class="w-full bg-slate-900/70 border border-slate-700 rounded-lg p-3 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
              placeholder='Use ^1red ^2green ^3yellow ^4blue ^5cyan ^6magenta ^7white'></textarea>
    <div class="flex gap-2 mt-3">
      <button onclick="setMotd()" class="px-4 py-2 rounded-lg bg-brand-600 hover:bg-brand-500 text-sm font-medium">Apply MOTD</button>
      <button onclick="document.getElementById('motd').value=''; setMotd();" class="px-4 py-2 rounded-lg bg-slate-700 hover:bg-slate-600 text-sm font-medium">Clear</button>
      <span id="motd-status" class="self-center text-xs text-slate-400"></span>
    </div>
  </section>

  <!-- ROW 2: players -->
  <section class="glass rounded-2xl p-5 lg:col-span-3">
    <h2 class="text-xs uppercase tracking-wider text-slate-400 mb-3">Players</h2>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="text-slate-400 text-xs uppercase">
          <tr>
            <th class="text-left py-2">id</th>
            <th class="text-left">name</th>
            <th class="text-right">score</th>
            <th class="text-right">ping</th>
            <th class="text-left">address</th>
            <th class="text-right">actions</th>
          </tr>
        </thead>
        <tbody id="players">
          <tr><td colspan="6" class="text-center py-6 text-slate-500">no players connected</td></tr>
        </tbody>
      </table>
    </div>
  </section>

  <!-- ROW 3: quick command + map switcher -->
  <section class="glass rounded-2xl p-5 lg:col-span-1">
    <h2 class="text-xs uppercase tracking-wider text-slate-400 mb-3">Quick Map</h2>
    <select id="mapsel" class="w-full bg-slate-900/70 border border-slate-700 rounded-lg p-2 text-sm">
      <option value="mp_strike">mp_strike</option>
      <option value="mp_crash">mp_crash</option>
      <option value="mp_crossfire">mp_crossfire</option>
      <option value="mp_citystreets">mp_citystreets</option>
      <option value="mp_backlot">mp_backlot</option>
      <option value="mp_overgrown">mp_overgrown</option>
      <option value="mp_vacant">mp_vacant</option>
      <option value="mp_pipeline">mp_pipeline</option>
      <option value="mp_bog">mp_bog</option>
      <option value="mp_bloc">mp_bloc</option>
      <option value="mp_shipment">mp_shipment</option>
      <option value="mp_showdown">mp_showdown</option>
      <option value="mp_killhouse">mp_killhouse</option>
      <option value="mp_creek">mp_creek</option>
      <option value="mp_countdown">mp_countdown</option>
      <option value="mp_convoy">mp_convoy</option>
      <option value="mp_cargoship">mp_cargoship</option>
      <option value="mp_broadcast">mp_broadcast</option>
      <option value="mp_farm">mp_farm</option>
    </select>
    <div class="flex gap-2 mt-3">
      <button onclick="changeMap()" class="flex-1 px-3 py-2 rounded-lg bg-brand-600 hover:bg-brand-500 text-sm font-medium">Change Map</button>
      <button onclick="rotate()" class="px-3 py-2 rounded-lg bg-slate-700 hover:bg-slate-600 text-sm">Rotate</button>
    </div>
  </section>

  <section class="glass rounded-2xl p-5 lg:col-span-2">
    <h2 class="text-xs uppercase tracking-wider text-slate-400 mb-3">Quick rcon command</h2>
    <div class="flex gap-2">
      <input id="cmdbox" placeholder='e.g. "say hi", "map_restart", "set scr_sd_timelimit 3"'
             class="flex-1 bg-slate-900/70 border border-slate-700 rounded-lg p-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-brand-500"
             onkeydown="if(event.key==='Enter')sendCmd()">
      <button onclick="sendCmd()" class="px-4 py-2 rounded-lg bg-brand-600 hover:bg-brand-500 text-sm font-medium">Send</button>
    </div>
    <pre id="cmdout" class="log mt-3 bg-slate-900/50 rounded-lg p-3 text-slate-300 text-xs hidden"></pre>
    <div class="mt-3 flex flex-wrap gap-2 text-xs">
      <button onclick="quick('map_restart')" class="px-2 py-1 rounded bg-slate-800 hover:bg-slate-700">map_restart</button>
      <button onclick="quick('map_rotate')" class="px-2 py-1 rounded bg-slate-800 hover:bg-slate-700">map_rotate</button>
      <button onclick="quick('say ^5Server is being managed')" class="px-2 py-1 rounded bg-slate-800 hover:bg-slate-700">say...</button>
      <button onclick="quick('status')" class="px-2 py-1 rounded bg-slate-800 hover:bg-slate-700">status</button>
      <button onclick="quick('serverinfo')" class="px-2 py-1 rounded bg-slate-800 hover:bg-slate-700">serverinfo</button>
      <button onclick="quick('set promod_mode \x22custom_public\x22')" class="px-2 py-1 rounded bg-slate-800 hover:bg-slate-700">mode: public</button>
      <button onclick="quick('set promod_mode \x22strat\x22')" class="px-2 py-1 rounded bg-slate-800 hover:bg-slate-700">mode: strat</button>
    </div>
  </section>

  <!-- ROW 4: live log -->
  <section class="glass rounded-2xl p-5 lg:col-span-3">
    <div class="flex items-center justify-between mb-3">
      <h2 class="text-xs uppercase tracking-wider text-slate-400">Live Log <span class="text-slate-600">— games_mp.log</span></h2>
      <label class="text-xs text-slate-400 flex items-center gap-2"><input type="checkbox" id="autotail" checked> auto-tail</label>
    </div>
    <pre id="logbox" class="log bg-black/40 rounded-lg p-3 text-slate-300">loading…</pre>
  </section>

</main>

<footer class="text-center text-xs text-slate-500 py-6">
  Busty Dashboard · CoD4x <?= htmlspecialchars($server_ip) ?>:<?= htmlspecialchars($server_port) ?>
</footer>

<script>
function colorize(s) {
  return s.replace(/\^([0-9])/g, '<span class="c$1">') + '</span>'.repeat((s.match(/\^[0-9]/g)||[]).length);
}
function escapeHtml(s) { return s.replace(/[&<>"']/g, c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }

async function refreshStatus() {
  try {
    const r = await fetch('?ajax=status').then(x=>x.json());
    if (!r.ok && r.err) { document.getElementById('hb').textContent='offline'; return; }
    document.getElementById('hb').textContent='live';
    document.getElementById('hostname').innerHTML = colorize(escapeHtml(r.hostname || '—'));
    document.getElementById('map').textContent = r.map || '—';
    document.getElementById('gametype').textContent = r.gametype || '—';
    document.getElementById('version').textContent = (r.version||'').replace('CoD4 X - linux-i386-custom ','');
    document.getElementById('playercount').textContent = `${r.playercount}/${r.maxclients||'?'}`;
    if (typeof r.motd === 'string' && document.activeElement.id !== 'motd')
      document.getElementById('motd').value = r.motd.replace(/^"|"$/g,'');
    const tbody = document.getElementById('players');
    if (!r.players || r.players.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6" class="text-center py-6 text-slate-500">no players connected</td></tr>';
    } else {
      tbody.innerHTML = r.players.map(p => `
        <tr class="border-t border-slate-800 hover:bg-slate-800/40">
          <td class="py-2 font-mono text-slate-400">${p.num}</td>
          <td>${colorize(escapeHtml(p.name))}</td>
          <td class="text-right font-mono">${p.score}</td>
          <td class="text-right font-mono ${p.ping<80?'text-emerald-400':p.ping<150?'text-yellow-400':'text-red-400'}">${p.ping}</td>
          <td class="text-slate-400 font-mono text-xs">${escapeHtml(p.address)}</td>
          <td class="text-right">
            <button onclick="kickPlayer(${p.num})" class="px-2 py-1 rounded bg-yellow-600/30 hover:bg-yellow-600/60 text-yellow-300 text-xs">kick</button>
            <button onclick="banPlayer(${p.num})" class="px-2 py-1 rounded bg-red-600/30 hover:bg-red-600/60 text-red-300 text-xs">ban</button>
          </td>
        </tr>`).join('');
    }
  } catch(e) { document.getElementById('hb').textContent='error'; }
}

async function refreshLog() {
  if (!document.getElementById('autotail').checked) return;
  try {
    const r = await fetch('?ajax=log').then(x=>x.json());
    const box = document.getElementById('logbox');
    if (!r.ok) { box.textContent = '(' + r.err + ')'; return; }
    box.innerHTML = r.lines.map(l=>colorize(escapeHtml(l))).join('\n');
    box.scrollTop = box.scrollHeight;
  } catch(e) {}
}

async function setMotd() {
  const text = document.getElementById('motd').value;
  const r = await fetch('?ajax=setmotd', {method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'motd='+encodeURIComponent(text)}).then(x=>x.json());
  const s = document.getElementById('motd-status');
  s.textContent = r.ok ? '✓ applied' : '✗ '+(r.err||'failed');
  setTimeout(()=>s.textContent='', 2500);
}

async function sendCmd() {
  const cmd = document.getElementById('cmdbox').value.trim();
  if (!cmd) return;
  const out = document.getElementById('cmdout');
  out.classList.remove('hidden'); out.textContent = '> ' + cmd + '\n…';
  const r = await fetch('?ajax=sendcmd', {method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'cmd='+encodeURIComponent(cmd)}).then(x=>x.json());
  out.innerHTML = '<span class="text-emerald-400">&gt; ' + escapeHtml(cmd) + '</span>\n' + (r.ok ? colorize(escapeHtml(r.data||'(no output)')) : '<span class="text-red-400">'+escapeHtml(r.err)+'</span>');
  document.getElementById('cmdbox').value = '';
}

function quick(c) { document.getElementById('cmdbox').value = c; sendCmd(); }
async function changeMap() { await fetch('?ajax=sendcmd',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'cmd=map '+document.getElementById('mapsel').value}); refreshStatus(); }
async function rotate() { await fetch('?ajax=sendcmd',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'cmd=map_rotate'}); refreshStatus(); }
async function kickPlayer(n) { if (!confirm('Kick player '+n+'?')) return; await fetch('?ajax=kick',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'num='+n}); refreshStatus(); }
async function banPlayer(n) { if (!confirm('BAN player '+n+'? (permanent)')) return; await fetch('?ajax=ban',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'num='+n}); refreshStatus(); }

refreshStatus(); refreshLog();
setInterval(refreshStatus, 5000);
setInterval(refreshLog, 4000);
</script>
</body>
</html>
