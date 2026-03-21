const { WebSocketServer } = require('ws');
const { Client } = require('ssh2');
const jwt = require('jsonwebtoken');
const { readFileSync } = require('fs');
const { resolve } = require('path');

// Load APP_KEY from .env
const envPath = resolve(__dirname, '..', '.env');
let APP_SECRET = '';
try {
    const env = readFileSync(envPath, 'utf8');
    const match = env.match(/^APP_KEY=base64:(.+)$/m);
    if (match) {
        APP_SECRET = Buffer.from(match[1], 'base64');
    }
} catch (e) {
    console.error('Could not read .env for APP_KEY:', e.message);
    process.exit(1);
}

const PORT = process.env.TERMINAL_WS_PORT || 8090;

const wss = new WebSocketServer({ port: PORT });
console.log(`Terminal WebSocket server listening on port ${PORT}`);

wss.on('connection', (ws, req) => {
    console.log(`[WS] New connection from ${req.socket.remoteAddress}`);
    let sshClient = null;
    let sshStream = null;
    let authenticated = false;

    // Connection timeout — must authenticate within 10 seconds
    const authTimeout = setTimeout(() => {
        if (!authenticated) {
            ws.close(4001, 'Authentication timeout');
        }
    }, 10000);

    ws.on('message', (msg) => {
        if (!authenticated) {
            // First message must be JSON auth payload
            let data;
            try {
                data = JSON.parse(msg.toString());
            } catch (e) {
                ws.close(4002, 'Invalid auth payload');
                return;
            }

            // Verify JWT token and extract SSH credentials from payload
            let jwtPayload;
            try {
                jwtPayload = jwt.verify(data.token, APP_SECRET, { algorithms: ['HS256'] });
                console.log('[WS] JWT verified OK');
            } catch (e) {
                console.error('[WS] JWT verify failed:', e.message);
                ws.close(4003, 'Invalid or expired token');
                return;
            }

            clearTimeout(authTimeout);
            authenticated = true;

            // SSH credentials come from the JWT payload (server-side), NOT from the client
            const host = jwtPayload.ssh_host;
            const port = jwtPayload.ssh_port || 22;
            const username = jwtPayload.ssh_username;
            const password = jwtPayload.ssh_password;
            // Only cols/rows are accepted from the client (safe display parameters)
            const cols = data.cols;
            const rows = data.rows;

            console.log(`[WS] Connecting SSH to ${host}:${port} as ${username}`);
            if (!host || !username || !password) {
                console.log('[WS] Missing connection parameters in JWT');
                ws.close(4004, 'Missing connection parameters');
                return;
            }

            // Connect SSH
            sshClient = new Client();

            sshClient.on('ready', () => {
                console.log('[WS] SSH ready, opening shell...');
                sshClient.shell(
                    { term: 'xterm-256color', cols: cols || 80, rows: rows || 24 },
                    (err, stream) => {
                        if (err) {
                            console.error('[WS] Shell open failed:', err.message);
                            ws.send(JSON.stringify({ error: 'Failed to open shell: ' + err.message }));
                            ws.close();
                            return;
                        }

                        console.log('[WS] Shell opened successfully');
                        sshStream = stream;

                        // SSH → WebSocket
                        stream.on('data', (chunk) => {
                            if (ws.readyState === 1) {
                                ws.send(chunk);
                            }
                        });

                        stream.stderr.on('data', (chunk) => {
                            if (ws.readyState === 1) {
                                ws.send(chunk);
                            }
                        });

                        stream.on('close', () => {
                            ws.close(1000, 'SSH session ended');
                        });
                    }
                );
            });

            sshClient.on('error', (err) => {
                console.error('[WS] SSH error:', err.message);
                if (ws.readyState === 1) {
                    // Send JSON error so the client can display it
                    ws.send(JSON.stringify({ error: 'SSH Error: ' + err.message }));
                }
                ws.close(4005, 'SSH connection failed');
            });

            sshClient.on('close', () => {
                console.log('[WS] SSH connection closed');
                if (ws.readyState === 1) {
                    ws.close(1000, 'SSH connection closed');
                }
            });

            sshClient.connect({
                host,
                port: port || 22,
                username,
                password,
                keepaliveInterval: 15000,
                keepaliveCountMax: 3,
                readyTimeout: 10000,
            });

            return;
        }

        // Authenticated — handle data
        const msgStr = msg.toString();

        // Check for resize message
        if (msgStr.startsWith('{"type":"resize"')) {
            try {
                const { cols, rows } = JSON.parse(msgStr);
                if (sshStream && cols && rows) {
                    sshStream.setWindow(rows, cols, 0, 0);
                }
            } catch (e) {
                // Ignore malformed resize
            }
            return;
        }

        // Forward raw keystrokes to SSH
        if (sshStream) {
            sshStream.write(msg);
        }
    });

    ws.on('close', (code, reason) => {
        console.log(`[WS] WebSocket closed: code=${code} reason=${reason}`);
        clearTimeout(authTimeout);
        if (sshStream) {
            sshStream.close();
            sshStream = null;
        }
        if (sshClient) {
            sshClient.end();
            sshClient = null;
        }
    });

    ws.on('error', (err) => {
        console.error('[WS] WebSocket error:', err.message);
    });
});

// Heartbeat to detect dead connections
const interval = setInterval(() => {
    wss.clients.forEach((ws) => {
        if (ws.isAlive === false) {
            return ws.terminate();
        }
        ws.isAlive = false;
        ws.ping();
    });
}, 30000);

wss.on('connection', (ws) => {
    ws.isAlive = true;
    ws.on('pong', () => { ws.isAlive = true; });
});

wss.on('close', () => {
    clearInterval(interval);
});
