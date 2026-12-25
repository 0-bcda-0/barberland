// Run a repository PHP test with native PHP when available, otherwise with php-wasm.
// php-wasm-cli 3.1.68 cannot start on Windows (it doubles the drive letter in its CA path),
// so Windows needs BARBERLAND_NATIVE_PHP or php on PATH.
import { spawnSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';

const script = process.argv[2];
if (!script) {
    throw new Error('Usage: node tools/run-php.mjs tests/<file>.php');
}
const candidates = [process.env.BARBERLAND_NATIVE_PHP, 'php'].filter(Boolean);
for (const php of candidates) {
    const probe = spawnSync(php, ['-r', 'echo PHP_VERSION;'], { encoding: 'utf8' });
    if (probe.status === 0) {
        const run = spawnSync(php, [script], { stdio: 'inherit' });
        process.exit(run.status ?? 1);
    }
}
if (process.platform === 'win32') {
    console.error('Na Windowsu postavi BARBERLAND_NATIVE_PHP na php.exe (PHP 8.1+, s mbstring/iconv).');
    process.exit(1);
}
const require = createRequire(import.meta.url);
const cli = path.join(path.dirname(require.resolve('@php-wasm/cli/package.json')), 'php-wasm.js');
const run = spawnSync(process.execPath, [cli, script], { encoding: 'utf8' });
process.stdout.write(run.stdout ?? '');
process.stderr.write(run.stderr ?? '');
const output = (run.stdout ?? '') + (run.stderr ?? '');
const passed = (run.stdout ?? '').split(/\r?\n/).some(line => {
    try { return Number.isInteger(JSON.parse(line).passed); } catch { return false; }
});
process.exit(run.status === 0 && passed && !/Fatal error|Uncaught (?:Error|Exception|\w+Exception)/i.test(output) ? 0 : 1);
