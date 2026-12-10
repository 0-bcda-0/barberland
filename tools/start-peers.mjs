import { spawn } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { peers } from './remote-worker.mjs';
const root=path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const file=path.resolve(process.argv[2]||'local-peers.json');
const config=JSON.parse(readFileSync(file,'utf8'));peers(config);
const extraSuppliers = { supplier_b: 9449, supplier_c: 9450 };
for (const [role, port] of Object.entries(extraSuppliers)) {
 if (config[role] && (!process.env.BARBERLAND_NATIVE_PHP || config[role].url !== `http://127.0.0.1:${port}`)) {
  throw Error('Additional suppliers require prepared local native peers.');
 }
}
const children=[];let stopping=false;
function stop(){if(stopping)return;stopping=true;for(const child of children)child.kill('SIGTERM');}
for(const signal of ['SIGINT','SIGTERM'])process.on(signal,stop);
async function start(role,port){
 const child=spawn(process.execPath,[path.join(root,'tools/start-local.mjs'),config[role].site],{env:{...process.env,BARBERLAND_POC_PORT:String(port)},stdio:['inherit','pipe','pipe']});children.push(child);
 await new Promise((resolve,reject)=>{
  const timer=setTimeout(()=>reject(Error(role+' startup timeout')),60000);let tail='';
  for(const stream of [child.stdout,child.stderr])stream.on('data',data=>{process.stdout.write(data);tail=(tail+data).slice(-2000);if(tail.includes('Ready!')||/Development Server .* started/.test(tail)){clearTimeout(timer);resolve();}});
  child.on('exit',code=>{clearTimeout(timer);if(!stopping){process.exitCode=code||1;stop();reject(Error(role+' stopped'));}});
 });
}
try{
 await start('hub',9447);await start('supplier',9448);
 for (const [role, port] of Object.entries(extraSuppliers)) {
  if (config[role]) await start(role, port);
 }
 if(!stopping){
  const native = process.env.BARBERLAND_NATIVE_PHP;
  const nativeQueue = native && readFileSync(path.join(config.hub.site, 'wp-config.php'), 'utf8').includes("define('BARBERLAND_POC_WP_QUEUE', true)");
  const worker = nativeQueue
    ? spawn(process.execPath, [path.join(root, 'tools/tick-native-queue.mjs'), config.hub.site], {stdio:'inherit'})
    : spawn(process.execPath,[path.join(root,'tools/remote-worker.mjs'),file,'watch'],{stdio:'inherit'});children.push(worker);worker.on('exit',code=>{if(!stopping){process.exitCode=code||1;stop();}});
  console.log('Probna kupnja: http://127.0.0.1:9447/?bl_demo_shop=1');
  console.log('Probna kupnja kod dobavljača: http://127.0.0.1:9448/?bl_demo_shop=1');
  for (const [role, port] of Object.entries(extraSuppliers)) {
   if (config[role]) console.log(`Probna kupnja kod dobavljača: http://127.0.0.1:${port}/?bl_demo_shop=1`);
  }
  console.log('Hub: http://127.0.0.1:9447/wp-admin/admin.php?page=barberland-remote-poc');
  console.log('Supplier: http://127.0.0.1:9448/wp-admin/edit.php?post_type=shop_order');
  console.log('Samo lokalni POC. Automatski radnik je pokrenut. Gašenje: Ctrl+C.');
 }
}catch(e){console.error(e.message);process.exitCode=1;stop();}
