import { readFileSync } from 'node:fs';
import { createHmac, createHash, randomBytes } from 'node:crypto';
import { pathToFileURL } from 'node:url';

const legacyReservationReasons = new Map([
  ['Insufficient supplier inventory.', 'insufficient_stock'],
  ['Purchase price changed.', 'purchase_price_changed'],
  ['Reference conflict or inactive reservation.', 'reservation_inactive'],
  ['Unknown reservation.', 'reservation_unknown'],
]);

export class Peer {
  constructor(url, secret, namespace) {
    const parsed = new URL(url);
    if (parsed.protocol !== 'http:' || parsed.hostname !== '127.0.0.1' || !['9447','9448'].includes(parsed.port) || parsed.pathname !== '/' || parsed.username || parsed.password || parsed.search || parsed.hash || secret.length < 32) throw Error('Only fixed local POC peers are permitted.');
    this.ready = false; this.url = parsed.origin; this.secret = secret; this.namespace = namespace;
  }
  async call(method, endpoint, payload, overrides = {}) {
    // Playground CLI emits a one-time self-redirect before PHP sees a request.
    // Prime the login page without following redirects or acquiring WP privileges.
    if(!this.ready){this.ready=true;const probe=await fetch(this.url+'/wp-login.php',{redirect:'manual',signal:AbortSignal.timeout(12000),headers:{Cookie:'playground_auto_login_already_happened=1'}});await probe.arrayBuffer();}
    const body = payload === undefined ? '' : JSON.stringify(payload);
    const route = `/${this.namespace}/${endpoint}`;
    const timestamp = overrides.timestamp || String(Math.floor(Date.now()/1000));
    const nonce = overrides.nonce || randomBytes(16).toString('hex');
    const canonical = [method,route,createHash('sha256').update(body).digest('hex'),timestamp,nonce,'local-peer'].join('\n');
    const signature = overrides.signature || createHmac('sha256',this.secret).update(canonical).digest('hex');
    const response = await fetch(this.url+'/wp-json'+route, { method, redirect:'manual', signal:AbortSignal.timeout(12000), headers:{'Cookie':'playground_auto_login_already_happened=1','Content-Type':'application/json','X-BL-Key-Id':'local-peer','X-BL-Timestamp':timestamp,'X-BL-Nonce':nonce,'X-BL-Signature':signature}, ...(body?{body}:{}) });
    if(response.status>=300 && response.status<400){const u=new URL(response.headers.get('location'),this.url);throw Error('Peer redirect refused: '+response.status+' '+u.origin+u.pathname+' keys='+[...u.searchParams.keys()].join(',')+' by='+response.headers.get('x-redirect-by'));}
    const value = await response.json();
    if (!response.ok) {
      const error = Error(value.message || `Peer HTTP ${response.status}`);
      error.status = response.status;
      error.code = value.code;
      error.reason = value.data?.reason ?? legacyReservationReasons.get(error.message);
      throw error;
    }
    return value;
  }
  async retry(method, endpoint, payload) {
    for (let attempt=0;;attempt++) {
      try { return await this.call(method,endpoint,payload); }
      catch(e) { if (attempt>=2 || (e.status && e.status<500)) throw e; await new Promise(resolve=>setTimeout(resolve,150*(attempt+1))); }
    }
  }
}
export function peers(config) {
  return {hub:new Peer(config.hub.url,config.hub.secret,'barberland-hub/v1'),supplier:new Peer(config.supplier.url,config.supplier.secret,'barberland-supplier/v1')};
}
export async function sync(p) {
  const snapshot=await p.supplier.retry('GET','catalog');
  try {return await p.hub.retry('POST','sync',snapshot);}
  catch(e){
    if(e.status!==409||!e.message.startsWith('Another sync is in progress'))throw e;
    const pending=await p.hub.retry('GET','jobs');
    if(!pending.sync_snapshot)throw e;
    await p.hub.retry('POST','sync',pending.sync_snapshot);
    return p.hub.retry('POST','sync',snapshot);
  }
}
export async function submit(p,reference,cart) {
  await p.hub.retry('POST','jobs',{reference,cart});return resume(p,reference);
}
export async function resume(p, reference) {
  let job = await p.hub.retry('GET', `jobs/${reference}`);
  if (job.status === 'committed') return job;
  if (job.status === 'creating') {
    return p.hub.retry('POST', 'event', {
      reference, event: 'complete', supplier_orders: job.supplier_orders,
    });
  }
  if (!['queued', 'dispatching'].includes(job.status)) {
    throw Error(`Job ${job.status}: requires explicit cancellation or recovery.`);
  }

  job = await p.hub.retry('POST', 'event', { reference, event: 'dispatching' });
  // References are frozen in the journal and are reused after a lost response.
  const orders = {};
  try {
    for (const part of Object.values(job.parts)) {
      await p.supplier.retry('POST', 'reserve', {
        reference: part.reference, cart: part.cart, expected_costs: part.expected_costs,
      });
    }
    for (const [id, part] of Object.entries(job.parts)) {
      const result = await p.supplier.retry('POST', 'commit', {
        reference: part.reference, instruction: part.instruction,
      });
      orders[id] = result.woo_order_id;
    }
  } catch (error) {
    // Definitive business conflicts unwind all unshipped parts. For a network
    // failure or an ambiguous write leave dispatching in place and retry.
    if (error.status === 409 && error.code === 'bl_conflict'
      && ['insufficient_stock', 'purchase_price_changed', 'reservation_inactive'].includes(error.reason)) {
      await cancel(p, reference);
    }
    throw error;
  }
  return p.hub.retry('POST', 'event', { reference, event: 'complete', supplier_orders: orders });
}
export async function cancel(p,reference) {
  let job=await p.hub.retry('GET',`jobs/${reference}`);if(job.status==='cancelled')return job;
  job=await p.hub.retry('POST','event',{reference,event:'cancelling'});
  for(const part of Object.values(job.parts)) {
    let r;
    try {
      r = await p.supplier.retry('GET', `reservation/${part.reference}`);
    } catch (error) {
      if (error.code === 'bl_conflict' && error.reason === 'reservation_unknown') continue;
      throw error;
    }
    if(r.status!=='expired')await p.supplier.retry('POST','cancel',{reference:part.reference});
  }
  const result=await p.hub.retry('POST','event',{reference,event:'cancelled'});await sync(p);return result;
}
export async function watch(p,signal) {
  while(!signal.aborted){
    try {
      await sync(p);const state=await p.hub.retry('GET','jobs');
      for(const job of Object.values(state.jobs)){
        if(signal.aborted)break;
        try {if(['queued','dispatching','creating'].includes(job.status))await resume(p,job.reference);else if(job.status==='cancelling')await cancel(p,job.reference);}
        catch(e){console.error(JSON.stringify({reference:job.reference,error:e.message}));}
      }
    }catch(e){console.error(JSON.stringify({worker_error:e.message}));}
    if(!signal.aborted)await new Promise(r=>{const done=()=>{clearTimeout(t);signal.removeEventListener('abort',done);r();};const t=setTimeout(done,5000);signal.addEventListener('abort',done,{once:true});});
  }
}
if(process.argv[1] && import.meta.url===pathToFileURL(process.argv[1]).href) {
  const [file,command,reference,cart]=process.argv.slice(2);
  try {
    const p=peers(JSON.parse(readFileSync(file,'utf8')));
    if(command==='watch'){const stop=new AbortController();for(const signal of ['SIGINT','SIGTERM'])process.on(signal,()=>stop.abort());await watch(p,stop.signal);process.exit(0);}
    const result=command==='sync'?await sync(p):command==='submit'?await submit(p,reference,JSON.parse(cart)):command==='resume'?await resume(p,reference):command==='cancel'?await cancel(p,reference):null;
    if(!result)throw Error('Usage: remote-worker.mjs private-config.json sync|submit|resume|cancel [reference] [cart-json]');
    console.log(JSON.stringify(result));
  }catch(e){console.error(JSON.stringify({error:e.message,status:e.status,code:e.code}));process.exitCode=1;}
}
