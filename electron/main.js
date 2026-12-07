
import { app, BrowserWindow } from 'electron';
import { spawn } from 'node:child_process';
import net from 'node:net';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const currentDirectory = path.dirname(fileURLToPath(import.meta.url));
const projectDirectory = path.resolve(currentDirectory, '..');

const PHP_PATH = 'C:\\Users\\patri\\.config\\herd\\bin\\php85\\php.exe';

const HOST = '127.0.0.1';
const PORT = 8000;
const APP_URL = `http://${HOST}:${PORT}`;

let laravelProcess = null;
let mainWindow = null;

function checkServer() {
    return new Promise((resolve) => {
        const socket = net.createConnection({
            host: HOST,
            port: PORT
        });

        socket.setTimeout(1000);

        socket.on('connect', () => {
            socket.destroy();
            resolve(true);
        });

        socket.on('error', () => {
            socket.destroy();
            resolve(false);
        });

        socket.on('timeout', () => {
            socket.destroy();
            resolve(false);
        });
    });
}

async function waitForLaravel() {
    for (let attempt = 0; attempt < 30; attempt++) {
        if (await checkServer()) {
            return true;
        }

        if (laravelProcess && laravelProcess.exitCode !== null) {
            throw new Error('Laravel server stopped unexpectedly.');
        }

        await new Promise(resolve => setTimeout(resolve, 1000));
    }

    throw new Error('Laravel server did not start within 30 seconds.');
}

function startLaravel() {
    laravelProcess = spawn(
        PHP_PATH,
        ['artisan', 'serve', '--host=' + HOST, '--port=' + PORT],
        {
            cwd: projectDirectory,
            windowsHide: true,
            stdio: 'ignore'
        }
    );

    laravelProcess.on('error', (error) => {
        console.error('Laravel startup error:', error);
    });
}

function createWindow() {
    mainWindow = new BrowserWindow({
        width: 1366,
        height: 768,
        minWidth: 1024,
        minHeight: 600,
        title: 'Barangay Justice System',

        webPreferences: {
            nodeIntegration: false,
            contextIsolation: true
        }
    });

    mainWindow.loadURL(APP_URL);

    mainWindow.on('closed', () => {
        mainWindow = null;
    });
}

app.whenReady().then(async () => {
    try {
        startLaravel();
        await waitForLaravel();
        createWindow();
    } catch (error) {
        console.error(error);
        app.quit();
    }
});

app.on('before-quit', () => {
    if (laravelProcess && laravelProcess.exitCode === null) {
        laravelProcess.kill();
    }
});

app.on('window-all-closed', () => {
    if (process.platform !== 'darwin') {
        app.quit();
    }
});
