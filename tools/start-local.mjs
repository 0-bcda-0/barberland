import { spawn } from 'node:child_process';
import { readFileSync, realpathSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const site = realpathSync(process.argv[2] || path.join(root, 'site'));
const port = process.env.BARBERLAND_POC_PORT || '9447';
const native = process.env.BARBERLAND_NATIVE_PHP;
if (!(native ? ['9447', '9448', '9449', '9450'] : ['9447', '9448']).includes(port)) {
    throw new Error('Only fixed local POC ports are permitted.');
}
const config = readFileSync(path.join(site, 'wp-config.php'), 'utf8');
if (!/define\(\s*['"]BARBERLAND_LOCAL_POC['"]\s*,\s*true\s*\)/.test(config)
    || !/define\(\s*['"]WP_ENVIRONMENT_TYPE['"]\s*,\s*['"]local['"]\s*\)/.test(config)) {
    throw new Error('Odbijeno: odabrana mapa nije potvrđena lokalna Barberland POC kopija.');
}
const require = createRequire(import.meta.url);
const cli = path.join(path.dirname(require.resolve('@wp-playground/cli/package.json')), 'wp-playground.js');
if (native && !/define\(\s*['"]DB_HOST['"]\s*,\s*['"]127\.0\.0\.1:[0-9]{1,5}['"]\s*\)/.test(config)) {
    throw new Error('Native POC requires the prepared loopback database.');
}
const nativeArgs = [
    '-d', 'allow_url_fopen=0', '-d', 'display_errors=0',
    '-d', 'disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec,exec,shell_exec,system,passthru,popen,proc_open',
    '-S', '127.0.0.1:' + port, '-t', site, path.join(root, 'tools/native-router.php'),
];
const args = [
    '--require', path.join(root, 'tools/loopback-only.cjs'), cli, 'server',
    '--site-url=http://127.0.0.1:' + port, '--port=' + port, '--workers=1', '--php=8.5',
    '--wordpress-install-mode=do-not-attempt-installing',
    '--mount-before-install=' + site + ':/wordpress',
    ...(process.env.BARBERLAND_POC_NO_LOGIN === '1' ? [] : ['--blueprint=' + path.join(root, 'tools/local-blueprint.json')]),
    '--php-ini', 'allow_url_fopen', '0',
    '--php-ini', 'disable_functions', 'mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec,exec,shell_exec,system,passthru,popen,proc_open',
];
console.log('Barberland POC — samo lokalna kopija; port ' + port);
const child = spawn(native || process.execPath, native ? nativeArgs : args, {
    stdio: 'inherit',
    env: { ...process.env, ...(native ? { PHP_CLI_SERVER_WORKERS: '4' } : {}) },
    ...(native && process.platform !== 'win32' ? { detached: true } : {}),
});
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => {
    if (child.exitCode !== null) return;
    if (native && process.platform !== 'win32' && child.pid) {
        try { process.kill(-child.pid, signal); } catch (error) { if (error.code !== 'ESRCH') throw error; }
    } else child.kill(signal);
});
child.on('error', (error) => { console.error(error.message); process.exitCode = 1; });
child.on('exit', (code) => { process.exitCode = code ?? 1; });
