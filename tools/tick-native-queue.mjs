import { spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { setTimeout as delay } from 'node:timers/promises';

let stopped = false;
let child;
for (const signal of ['SIGINT', 'SIGTERM']) {
    process.on(signal, () => {
        stopped = true;
        child?.kill(signal);
    });
}
while (!stopped) {
    child = spawn(process.env.BARBERLAND_NATIVE_PHP, [
        '-d', 'allow_url_fopen=0',
        '-d', 'disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open',
        fileURLToPath(new URL('./run-native-queue.php', import.meta.url)), process.argv[2],
    ], { stdio: 'inherit' });
    const error = await new Promise(resolve => {
        child.once('error', resolve);
        child.once('exit', code => resolve(code === 0 || stopped ? null : Error('Local Woo cron failed: ' + code)));
    });
    if (error) throw error;
    child = undefined;
    if (!stopped) await delay(500);
}
