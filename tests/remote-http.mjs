import { spawn, execFile } from 'node:child_process';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { promisify } from 'node:util';
const run=promisify(execFile);
import { peers, sync, submit, resume, cancel } from '../tools/remote-worker.mjs';
const config=JSON.parse(readFileSync(process.argv[2],'utf8'));
const output=path.resolve(process.argv[3]);mkdirSync(output,{recursive:true});
const children=[];const logs={};let count=0;
function ok(v,message){if(!v)throw Error(message);count++;}
async function rejects(fn,status,label){try{await fn();}catch(e){if(!e.status)throw e;ok(e.status===status,label+': '+e.message);return;}throw Error('Expected rejection: '+label);}
async function server(role,port){
 const child=spawn(process.execPath,['tools/start-local.mjs',config[role].site],{env:{...process.env,BARBERLAND_POC_PORT:String(port),BARBERLAND_POC_NO_LOGIN:'1'},stdio:['ignore','pipe','pipe']});children.push(child);
 let text='';logs[role]=()=>text;await new Promise((resolve,reject)=>{const timeout=setTimeout(()=>reject(Error(role+' startup timeout: '+text.slice(-500))),55000);child.on('exit',code=>{clearTimeout(timeout);reject(Error(role+' server exited '+code+': '+text.slice(-500)));});for(const stream of [child.stdout,child.stderr])stream.on('data',data=>{text+=data.toString();if(text.includes('Ready!')){clearTimeout(timeout);resolve();}});});
}
async function partialReservation(p,ref,baseline){
 await p.supplier.call('POST','fixture-adjust',{reference:ref('out-of-stock'),sku:'POC-B-CLIPPER',delta:-baseline['POC-B-CLIPPER']});
 await rejects(()=>submit(p,ref('partial-failure'),{'POC-A-CLIPPER':1,'POC-B-CLIPPER':1}),409,'Unavailable second supplier rejects entire purchase');
 const compensated=await p.supplier.call('GET','catalog');ok(compensated.items['POC-A-CLIPPER'].quantity===baseline['POC-A-CLIPPER'],'First supplier reservation compensated');
 const failedJob=await p.hub.call('GET','jobs/'+ref('partial-failure'));ok(failedJob.status==='cancelled'&&failedJob.woo_order_id===null,'No customer order after failed full reservation');
 await p.supplier.call('POST','fixture-adjust',{reference:ref('stock-return'),sku:'POC-B-CLIPPER',delta:baseline['POC-B-CLIPPER']});await sync(p);
}
try {
 await server('hub',9447);await server('supplier',9448);const p=peers(config);
 const health=await p.supplier.call('GET','health');ok(health.role==='supplier'&&health.hub_loaded===false,'Supplier operates without Hub plugin');
 const hubHealth=await p.hub.call('GET','health');ok(hubHealth.role==='hub'&&hubHealth.wp===health.wp,'Two isolated WordPress roles');
 const suffix=Date.now().toString(36);const ref=mode=>'remote-'+mode+'-'+suffix;
 await rejects(()=>p.supplier.call('GET','catalog',undefined,{signature:'0'.repeat(64)}),401,'Bad HMAC');
 await rejects(()=>p.supplier.call('GET','catalog',undefined,{timestamp:'1000000000'}),401,'Old timestamp');
 const nonce='a'.repeat(24)+Date.now().toString(16).slice(-8).padStart(8,'0');
 await p.supplier.call('GET','catalog',undefined,{nonce});await rejects(()=>p.supplier.call('GET','catalog',undefined,{nonce}),409,'Replay');

 const initial=await p.supplier.call('GET','catalog');const baseline=Object.fromEntries(Object.entries(initial.items).map(([k,v])=>[k,v.quantity]));
 const imported=await p.hub.call('POST','sync',initial);
 await rejects(()=>p.hub.call('POST','jobs',{reference:ref('bad-offer'),cart:{'POC-A-CLIPPER':1},expected_plan_hash:'0'.repeat(64)}),409,'Changed offer cannot be silently confirmed');ok(Object.keys(imported.products).length===5,'Five products imported');
 const projection=await p.hub.call('GET','projection');ok(Object.values(projection.products).every(i=>i.description.includes('dobavljački')&&i.image_id>0),'Descriptions and images imported');
 ok(Object.values(projection.products).every(i=>i.image_url.startsWith('http://127.0.0.1:9447/')),'Hub owns local media');
 if(process.argv.includes('--partial-only')){
  await partialReservation(p,ref,baseline);
  const report={passed:count,scope:'signed SQLite import and partial reservation compensation',production_requests:0};
  writeFileSync(output+'/partial-http.json',JSON.stringify(report,null,2));console.log(JSON.stringify(report));
 } else {
 const stale={...initial,revision:initial.revision-1};await rejects(()=>p.hub.call('POST','sync',stale),409,'Stale stock snapshot');
 const same=await p.hub.call('POST','sync',initial);ok(JSON.stringify(same.products)===JSON.stringify(imported.products),'Sync retry preserves Woo product IDs');
 // Edit through the Woo CRUD layer, then prove later sync preserves the editor's fields.
 const edit=async mode=>run(process.execPath,['node_modules/@wp-playground/cli/wp-playground.js','php','--site-url=http://127.0.0.1:9447','--mount-before-install='+config.hub.site+':/wordpress','--mount='+path.resolve('tests')+':/tests','--mount='+output+':/reports','--define','BARBERLAND_REMOTE_TEST_EDIT',mode,'--wordpress-install-mode=do-not-attempt-installing','--php=8.5','--','/tests/remote-edit.php'],{timeout:45000,maxBuffer:100000});
 const rendered=await edit('render');ok(rendered.stdout.includes('\"rendered\":true'),'Admin UI previews consolidated delivery and quote hash before confirmation');
 await edit('edit');await sync(p);const edited=await p.hub.call('GET','projection');ok(edited.products['POC-A-CLIPPER'].description==='Barberland urednički opis'&&Number(edited.products['POC-A-CLIPPER'].price)===101,'Stock sync preserves local description and retail price');await edit('restore');await sync(p);
 const interrupted=await p.supplier.call('GET','catalog');writeFileSync(output+'/remote-source-snapshot.json',JSON.stringify(interrupted));await edit('claim');await sync(p);const syncState=await p.hub.call('GET','jobs');ok(!syncState.sync_claim&&syncState.source_revision>=interrupted.revision,'Interrupted sync resumes stored snapshot before newer stock');
 const originalCall=p.supplier.call.bind(p.supplier);let lostReply=false;
 p.supplier.call=async(...args)=>{const value=await originalCall(...args);if(args[1]==='commit'&&!lostReply){lostReply=true;throw Error('Simulated lost commit response after source accepted it');}return value;};
 const cases={direct:{'POC-A-CLIPPER':1},multi_direct:{'POC-A-CLIPPER':1,'POC-B-CLIPPER':1},consolidated:{'POC-A-WAX':1,'POC-B-BRUSH':1},hybrid:{'POC-A-WAX':1,'POC-B-BRUSH':1,'POC-C-DRYER':1}};
 const results={};
 for(const [mode,cart]of Object.entries(cases)){
  const reference=ref(mode);const job=await submit(p,reference,cart);ok(job.status==='committed'&&job.woo_order_id>0,'Remote job committed '+mode);ok(job.plan.mode===mode,'Remote route '+mode);
  ok(Object.keys(job.supplier_orders).length===Object.keys(job.parts).length,'All source orders '+mode);
  const again=await submit(p,reference,cart);ok(again.woo_order_id===job.woo_order_id&&JSON.stringify(again.supplier_orders)===JSON.stringify(job.supplier_orders),'Network retry no duplicate '+mode);
  for(const [supplier,part]of Object.entries(job.parts)){
   const source=await p.supplier.call('GET','reservation/'+part.reference);const retriedSource=await p.supplier.call('POST','commit',{reference:part.reference,instruction:part.instruction});ok(retriedSource.woo_order_id===source.woo_order_id,'Source commit retry returns same Woo ID');ok(source.woo_order_id===job.supplier_orders[supplier]&&source.status==='committed','Source persisted Woo order');
   ok(source.instruction.mode===part.instruction.mode&&source.instruction.cod_minor===part.instruction.cod_minor,'Source persisted shipping and COD');
  }
  await cancel(p,reference);const twice=await cancel(p,reference);ok(twice.status==='cancelled','Idempotent remote cancellation '+mode);console.log(JSON.stringify({checkpoint:mode,checks:count}));results[mode]={cod_minor:job.plan.total_minor,supplier_orders:Object.keys(job.parts).length};
 }
 ok(lostReply,'Lost source commit reply recovered without duplicate');
 // Durable dispatch journal survives a worker stopping after reserve but before commit.
 const reference=ref('recovery');await p.hub.call('POST','jobs',{reference,cart:{'POC-A-CLIPPER':1}});const queued=await p.hub.call('POST','event',{reference,event:'dispatching'});const part=Object.values(queued.parts)[0];
 await p.supplier.call('POST','reserve',part);const recovered=await resume(peers(config),reference);ok(recovered.status==='committed','Interrupted worker resumed from Hub journal');
 // A separate supplier-side sale must survive restoration of this order.
 await p.supplier.call('POST','fixture-adjust',{reference:ref('sale'),sku:'POC-A-CLIPPER',delta:-1});
 await cancel(p,reference);await sync(p);
 const final=await p.supplier.call('GET','catalog');ok(final.items['POC-A-CLIPPER'].quantity===baseline['POC-A-CLIPPER']-1,'Cancellation preserves independent supplier sale');
 const mirror=await p.hub.call('GET','projection');ok(mirror.products['POC-A-CLIPPER'].quantity===final.items['POC-A-CLIPPER'].quantity,'Hub stock mirrors source');
 await p.supplier.call('POST','fixture-adjust',{reference:ref('sale-undo'),sku:'POC-A-CLIPPER',delta:1});await sync(p);
 await partialReservation(p,ref,baseline);
 await rejects(()=>p.supplier.call('POST','reserve',{reference:ref('bad-price'),cart:{'POC-A-CLIPPER':1},expected_costs:{'POC-A-CLIPPER':1}}),409,'Changed purchase cost rejected');
 const restored=await p.supplier.call('GET','catalog');ok(Object.entries(restored.items).every(([sku,item])=>item.quantity===baseline[sku]),'Only test-owned deltas restored');
 await rejects(()=>submit(p,ref('direct'),{'POC-A-WAX':1}),409,'Same order reference different cart');
 const report={date:'2026-12-10',scope:'two independent local WordPress databases over signed loopback HTTP',passed:count,scenarios:results,production_supplier_requests:0,worker_recovery:'reserved before commit',database:'SQLite',limitations:['External Node worker, not production WP scheduler','Native Woo stock on synthetic source products, without ERP','This suite drives the signed API; guest checkout has a separate suite','Creation crash after durable claim requires manual recovery']};writeFileSync(output+'/remote-http.json',JSON.stringify(report,null,2));console.log(JSON.stringify(report));
 }
}catch(e){console.error(JSON.stringify({error:e.message,status:e.status,code:e.code,cause:String(e.cause),cause_code:e.cause?.code,server_logs:Object.fromEntries(Object.entries(logs).map(([k,v])=>[k,v().slice(-1800)]))}));process.exitCode=1;}
finally{for(const child of children)child.kill('SIGTERM');await new Promise(r=>setTimeout(r,500));}
