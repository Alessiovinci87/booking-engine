import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join, resolve } from 'node:path';

import { E2E_ENV, E2E_PORT } from './environment';

/*
 * Server E2E con Herd in locale su Windows (ADR-0027): nginx di Herd e i suoi processi php-cgi di PHP 8.4
 * rispondono a più richieste insieme, mentre `php -S` su Windows ne serve una alla volta (niente
 * PHP_CLI_SERVER_WORKERS). Nulla cambia per i test: stessa porta 8001, stesso indirizzo 127.0.0.1, stesse
 * variabili d'ambiente (E2E_ENV), passate a PHP come parametri FastCGI. Laravel le legge da $_SERVER prima
 * di .env, esattamente come con `php -S`.
 *
 * Il global setup scrive un blocco `server` dedicato in config/valet/Nginx (che nginx.conf di Herd include)
 * e ricarica nginx; il global teardown lo toglie. Con E2E_SERVER=php, fuori da Windows (CI) o senza Herd si
 * usa `php -S` come prima.
 */

const HERD_CONFIG = join(homedir(), '.config', 'herd', 'config');
const NGINX_PREFIX = join(HERD_CONFIG, 'nginx');
const NGINX_EXE = 'C:\\Program Files\\Herd\\resources\\app.asar.unpacked\\resources\\bin\\nginx\\nginx.exe';
const SITE_DIR = join(HERD_CONFIG, 'valet', 'Nginx');
export const HERD_SITE_FILE = join(SITE_DIR, `booking-engine-e2e-${E2E_PORT}.conf`);
/** Processi php-cgi di PHP 8.4 avviati da Herd (map $herd_sock_84 in config/pro/nginx/debug.conf). */
const PHP84_FASTCGI = '127.0.0.1:9084';

/** Herd solo se disponibile e non escluso: Windows, nginx di Herd presente e nginx.conf che include valet/Nginx. */
export function useHerd(): boolean {
    if (process.env.E2E_SERVER === 'php' || process.platform !== 'win32') {
        return false;
    }

    const nginxConf = join(NGINX_PREFIX, 'nginx.conf');

    return existsSync(NGINX_EXE) && existsSync(nginxConf) && readFileSync(nginxConf, 'utf8').includes('valet/Nginx/*.conf');
}

/** Valore tra virgolette per nginx: niente virgolette, barre rovesciate o a capo nei valori di E2E_ENV. */
function quoted(value: string): string {
    if (/["\\\r\n;$]/.test(value)) {
        throw new Error(`Valore non ammesso nella configurazione nginx degli E2E: ${value}`);
    }

    return `"${value}"`;
}

function siteConfig(): string {
    const publicDir = resolve('public').replace(/\\/g, '/');
    const params = Object.entries(E2E_ENV)
        .map(([key, value]) => `        fastcgi_param ${key} ${quoted(value)};`)
        .join('\n');

    return `# Generato dai test E2E di booking-engine (tests/E2E/support/herd.ts): lo toglie il global teardown.
server {
    listen 127.0.0.1:${E2E_PORT};
    server_name 127.0.0.1;
    root "${publicDir}";
    index index.php;
    charset utf-8;
    access_log off;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \\.php$ {
        fastcgi_pass ${PHP84_FASTCGI};
        include "${NGINX_PREFIX.replace(/\\/g, '/')}/fastcgi_params";
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
${params}
    }

    location ~ /\\.(?!well-known).* {
        deny all;
    }
}
`;
}

function reloadNginx(): void {
    execFileSync(NGINX_EXE, ['-p', `${NGINX_PREFIX}\\`, '-c', 'nginx.conf', '-s', 'reload'], { cwd: NGINX_PREFIX, stdio: 'pipe' });
}

/** Scrive il server E2E, ricarica nginx e aspetta che /up risponda. */
export async function startHerdServer(baseUrl: string): Promise<void> {
    mkdirSync(SITE_DIR, { recursive: true });
    writeFileSync(HERD_SITE_FILE, siteConfig(), 'utf8');
    execFileSync(NGINX_EXE, ['-p', `${NGINX_PREFIX}\\`, '-c', 'nginx.conf', '-t'], { cwd: NGINX_PREFIX, stdio: 'pipe' });
    reloadNginx();

    const deadline = Date.now() + 30_000;

    while (Date.now() < deadline) {
        try {
            const response = await fetch(`${baseUrl}/up`);

            if (response.ok) {
                return;
            }
        } catch {
            // nginx sta ancora ricaricando la configurazione.
        }

        await new Promise((done) => setTimeout(done, 300));
    }

    throw new Error(`Il server E2E di Herd non risponde su ${baseUrl}/up: controlla che Herd sia avviato.`);
}

/** Toglie il server E2E da Herd (global teardown). */
export function stopHerdServer(): void {
    if (existsSync(HERD_SITE_FILE)) {
        rmSync(HERD_SITE_FILE, { force: true });
        reloadNginx();
    }
}
