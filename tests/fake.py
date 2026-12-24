# A pretended dedicated server for tests. It answers the HTTPS API as the game's own document describes it. It holds no code or data
# of the game and is not it. Run by the test server on a real node: python fake.py
# Knobs, files in its folder: "slow" (five ticks a second), "nosave" (saving fails), "modded", "lag" (seconds a download takes),
# "odd" (lists and objects where words belong), "chat.txt" (lines the server container writes into its console).
import base64, json, os, secrets, signal, ssl, struct, sys, threading, time
from email import message_from_bytes
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

SAVES = 'saves'
os.makedirs(SAVES, exist_ok=True)
lock = threading.Lock()


def load():
    try:
        return json.load(open('state.json', encoding='utf8'))
    except (OSError, ValueError):
        return {'admin': None, 'player': '', 'name': 'Satisfactory Server', 'tokens': {}, 'session': '', 'autoload': '', 'creative': False,
                'rules': {'FG.GameRules.NoPower': 'False', 'FG.GameRules.NoUnlockCost': 'False', 'FG.GameRules.DisableArachnidCreatures': 'False',
                          'FG.PlayerRules.NoBuildCost': 'False', 'FG.PlayerRules.GodMode': 'False', 'FG.PlayerRules.FlightMode': 'False'},
                'options': {'FG.DSAutoPause': 'True', 'FG.DSAutoSaveOnDisconnect': 'True', 'FG.AutosaveInterval': '300.0', 'FG.NetworkQuality': '1', 'FG.SendGameplayData': 'True'},
                'pending': {}, 'players': 0}


def keep():
    with open('state.json', 'w', encoding='utf8') as file:
        json.dump(state, file)


state = load()


def token(level):
    value = base64.b64encode(json.dumps({'pl': level}).encode()).decode() + '.' + secrets.token_hex(16)
    state['tokens'][value] = level
    return value


def header(path):
    raw = open(path, 'rb').read()
    if len(raw) < 8 or struct.unpack('<i', raw[:4])[0] != 14:
        return None
    try:
        return json.loads(raw[8:8 + struct.unpack('<i', raw[4:8])[0]])
    except ValueError:
        return None


def write(name, meta):
    body = json.dumps(meta).encode()
    with open(f'{SAVES}/{name}.sav', 'wb') as file:
        file.write(struct.pack('<ii', 14, len(body)) + body + os.urandom(2000))


def meta(session):
    return {'session': session, 'at': time.strftime('%Y.%m.%d-%H.%M.%S', time.gmtime()), 'played': int(time.monotonic()) + 3600, 'creative': state['creative']}


def headers():
    sessions = {}
    for file in sorted(os.listdir(SAVES)):
        found = header(f'{SAVES}/{file}')
        if found:
            sessions.setdefault(found['session'], []).append({'saveVersion': 46, 'buildVersion': 523335, 'saveName': file[:-4], 'mapName': 'Persistent_Level',
                'mapOptions': '', 'sessionName': found['session'], 'playDurationSeconds': found['played'], 'saveDateTime': found['at'],
                'isModdedSave': os.path.exists('modded'), 'isEditedSave': False, 'isCreativeModeEnabled': found['creative']})
    return [{'sessionName': name, 'saveHeaders': saves} for name, saves in sessions.items()]


def safe(name):
    return name.replace('/', '_').replace('\\', '_')


def answer(function, data, level, upload):
    s = state
    admin = level == 'Administrator'
    if function == 'HealthCheck':
        return {'health': 'healthy', 'serverCustomData': ''}
    if function == 'PasswordlessLogin':
        wanted = data.get('MinimumPrivilegeLevel')
        if wanted == 'InitialAdmin' and s['admin'] is None:
            return {'authenticationToken': token('InitialAdmin')}
        if wanted == 'Client' and not s['player']:
            return {'authenticationToken': token('Client')}
        return 'passwordless_login_not_possible'
    if function == 'PasswordLogin':
        if data.get('Password') != s['admin']:
            return 'wrong_password'
        return {'authenticationToken': token('Administrator')}
    if function == 'ClaimServer':
        if s['admin'] is not None:
            return 'server_claimed'
        if level != 'InitialAdmin':
            return 403
        s['admin'], s['name'], s['tokens'] = data['AdminPassword'], data['ServerName'], {}
        return {'authenticationToken': token('Administrator')}
    if level is None:
        return 403
    if function == 'QueryServerState':
        return {'serverGameState': {'activeSessionName': s['session'] or 'SERVER-SESSION15922', 'numConnectedPlayers': s['players'], 'playerLimit': 4, 'techTier': 3 if s['session'] else 0,
            'activeSchematic': '', 'gamePhase': "/Script/FactoryGame.FGGamePhase'/Game/GP_Project_Assembly_Phase_2.GP_Project_Assembly_Phase_2'", 'isGameRunning': bool(s['session']),
            'totalGameDuration': 45296, 'isGamePaused': bool(s['session']) and s['players'] == 0 and s['options']['FG.DSAutoPause'] == 'True',
            'averageTickRate': 5.0 if os.path.exists('slow') else 29.7, 'autoLoadSessionName': s['autoload']}}
    if not admin:
        return 403
    if function == 'GetServerOptions':
        return {'serverOptions': s['options'], 'pendingServerOptions': s['pending']}
    if function == 'ApplyServerOptions':
        for key, value in data['UpdatedServerOptions'].items():
            if key in s['options']:
                (s['pending'] if key == 'FG.NetworkQuality' else s['options'])[key] = value
        return None
    if function == 'GetAdvancedGameSettings':
        return {'creativeModeEnabled': s['creative'], 'advancedGameSettings': s['rules']}
    if function == 'ApplyAdvancedGameSettings':
        s['creative'] = True
        s['rules'].update({k: v for k, v in data['AppliedAdvancedGameSettings'].items() if k in s['rules']})
        return None
    if function == 'RenameServer':
        s['name'] = data['ServerName']
        return None
    if function == 'SetClientPassword':
        if data['Password'] and data['Password'] == s['admin']:
            return 'password_in_use'
        s['player'] = data['Password']
        return None
    if function == 'EnumerateSessions':
        return {'sessions': headers(), 'currentSessionIndex': 0}
    if function == 'SaveGame':
        if os.path.exists('nosave') or not s['session']:
            return 'save_game_failed'
        write(safe(data['SaveName']), meta(s['session']))
        return None
    if function in ('LoadGame', 'DownloadSaveGame', 'DeleteSaveFile'):
        path = f"{SAVES}/{safe(data['SaveName'])}.sav"
        if not os.path.exists(path):
            return {'LoadGame': 'save_game_load_failed', 'DownloadSaveGame': 'file_not_found', 'DeleteSaveFile': 'delete_save_file_failed'}[function]
        if function == 'DownloadSaveGame':
            return open(path, 'rb').read()
        if function == 'DeleteSaveFile':
            os.remove(path)
            return None
        found = header(path)
        s['session'], s['creative'] = found['session'], found['creative']
        return 202
    if function == 'UploadSaveGame':
        if not upload or len(upload) < 8 or struct.unpack('<i', upload[:4])[0] != 14:
            return 'invalid_save_game'
        path = f"{SAVES}/{safe(data['SaveName'])}.sav"
        open(path, 'wb').write(upload)
        if not header(path):
            os.remove(path)
            return 'invalid_save_game'
        if data['LoadSaveGame']:
            s['session'] = header(path)['session']
            return 202
        return 201
    if function == 'DeleteSaveSession':
        found = [f for f in os.listdir(SAVES) if (header(f'{SAVES}/{f}') or {}).get('session') == data['SessionName']]
        if not found:
            return 'session_not_found'
        for file in found:
            os.remove(f'{SAVES}/{file}')
        return None
    if function == 'SetAutoLoadSessionName':
        s['autoload'] = data['SessionName']
        return None
    if function == 'CreateNewGame':
        new = data['NewGameData']
        if 'GameModeSettings' not in new:
            return 'missing_params'
        print('New game in ' + (new.get('StartingLocation') or 'a random area'), flush=True)
        s['session'], s['autoload'], s['creative'] = new['SessionName'], new['SessionName'], False
        write(safe(new['SessionName']) + '_autosave_0', meta(s['session']))
        return 202
    if function == 'RunCommand':
        print('Command: ' + data['Command'], flush=True)
        return {'commandResult': 'You said: ' + data['Command'], 'returnValue': True}
    return 404


def spoil(function, out):
    out = json.loads(json.dumps(out))
    if function == 'QueryServerState':
        out['serverGameState'].update(activeSessionName=['x'], autoLoadSessionName={'a': 1}, gamePhase=['x'])
    if function == 'EnumerateSessions':
        out['sessions'].append({'sessionName': ['x'], 'saveHeaders': [{'saveName': {'a': 1}, 'saveDateTime': ['x']}]})
    if function == 'RunCommand':
        out['commandResult'] = ['x']
    return out


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_POST(self):
        body = self.rfile.read(int(self.headers.get('Content-Length', 0)))
        kind = self.headers.get('Content-Type', '')
        upload = None
        if kind.startswith('multipart/'):
            parts = {p.get_param('name', header='content-disposition'): p.get_payload(decode=True)
                     for p in message_from_bytes(b'Content-Type: ' + kind.encode() + b'\r\n\r\n' + body).get_payload()}
            body, upload = parts['data'], parts.get('saveGameFile')
        request = json.loads(body)
        if request['function'] == 'DownloadSaveGame' and os.path.exists('lag'):
            time.sleep(float(open('lag').read() or 0))
        sent = self.headers.get('Authorization', '')[7:]
        with lock:
            if sent and sent not in state['tokens']:
                return self.reply(401, {'errorCode': 'invalid_token'})
            out = answer(request['function'], request.get('data') or {}, state['tokens'].get(sent), upload)
            keep()
            if os.path.exists('odd') and isinstance(out, dict):
                out = spoil(request['function'], out)
        if isinstance(out, str):
            return self.reply(200, {'errorCode': out, 'errorMessage': f'Pretended: {out}'})
        if isinstance(out, bytes):
            return self.reply(200, out, {'Content-Disposition': 'attachment; filename="save.sav"', 'Content-Type': 'application/octet-stream'})
        if isinstance(out, int):
            return self.reply(out, {'errorCode': 'denied'} if out >= 400 else None)
        if out is None:
            return self.reply(204, None)
        self.reply(200, {'data': out})

    def reply(self, status, body, extra=None):
        raw = body if isinstance(body, bytes) else (b'' if body is None else json.dumps(body).encode())
        self.send_response(status)
        for name, value in (extra or {'Content-Type': 'application/json'}).items():
            self.send_header(name, value)
        self.send_header('Content-Length', str(len(raw)))
        self.end_headers()
        self.wfile.write(raw)


port = int(os.environ.get('SERVER_PORT', 7777))


def announce():
    print('LogServer: Warning: SHA256:' + open('print.txt').read().strip(), flush=True)
    if os.path.exists('chat.txt'):
        print(open('chat.txt', encoding='utf8').read().strip(), flush=True)
    print(f"LogServer: Display: Server API listening on '0.0.0.0:{port}'", flush=True)


def stop(*_):
    print('LogInit: Display: PreExit Game.', flush=True)
    os._exit(0)


signal.signal(signal.SIGINT, stop)
signal.signal(signal.SIGTERM, stop)

# As the test server itself (python fake.py FactoryServer) it only writes the lines of the game into the console and waits. The API
# then runs beside the panel: on this computer the panel cannot reach a port of a server container directly (see run.sh).
if 'FactoryServer' in sys.argv:
    announce()
    while True:
        time.sleep(3600)


class Server(ThreadingHTTPServer):
    # The certificate is read for every connection, so that a test can change it under a running server.
    def get_request(self):
        sock, address = self.socket.accept()
        context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        context.load_cert_chain('cert.pem', 'key.pem')
        return context.wrap_socket(sock, server_side=True, do_handshake_on_connect=False), address


Server(('127.0.0.1', port), Handler).serve_forever()
