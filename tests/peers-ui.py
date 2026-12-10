"""Local UI + automatic worker smoke test. Never targets an external website."""
import argparse,json,subprocess,threading,queue,time,urllib.request,urllib.parse,urllib.error,http.cookiejar,hmac,hashlib,secrets
from pathlib import Path
from html.parser import HTMLParser
parser=argparse.ArgumentParser();parser.add_argument('config',type=Path);parser.add_argument('output',type=Path);args=parser.parse_args()
config=json.loads(args.config.read_text());repo=Path(__file__).resolve().parent.parent;args.output.mkdir(parents=True,exist_ok=True)
class Forms(HTMLParser):
 def __init__(self):super().__init__();self.forms=[];self.current=None
 def handle_starttag(self,tag,attrs):
  attrs=dict(attrs)
  if tag=='form':self.current={'action':attrs.get('action',''),'fields':{}}
  elif tag=='input' and self.current is not None and attrs.get('name'):self.current['fields'][attrs['name']]=attrs.get('value','')
 def handle_endtag(self,tag):
  if tag=='form' and self.current is not None:self.forms.append(self.current);self.current=None
 def parse(self,text):self.feed(text);return self.forms
p=subprocess.Popen(['node',str(repo/'tools/start-peers.mjs'),str(args.config.resolve())],cwd=repo,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,text=True)
q=queue.Queue();log=[]
def read():
 for line in p.stdout:log.append(line);q.put(line)
threading.Thread(target=read,daemon=True).start();count=0
opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def check(v,msg):
 global count
 if not v:raise AssertionError(msg)
 count+=1
root='http://127.0.0.1:9447';page=root+'/wp-admin/admin.php?page=barberland-remote-poc'
def get(url):return opener.open(url,timeout=45)
def post(url,body):return opener.open(url,urllib.parse.urlencode(body).encode(),timeout=45)
def api(endpoint,role='hub'):
 peer=config[role];route='/barberland-'+role+'/v1/'+endpoint;ts=str(int(time.time()));nonce=secrets.token_hex(16)
 canonical='\n'.join(['GET',route,hashlib.sha256(b'').hexdigest(),ts,nonce,'local-peer'])
 signature=hmac.new(peer['secret'].encode(),canonical.encode(),hashlib.sha256).hexdigest()
 req=urllib.request.Request(peer['url']+'/wp-json'+route,headers={'Cookie':'playground_auto_login_already_happened=1','X-BL-Key-Id':'local-peer','X-BL-Timestamp':ts,'X-BL-Nonce':nonce,'X-BL-Signature':signature})
 return json.loads(urllib.request.build_opener(urllib.request.ProxyHandler({})).open(req,timeout=45).read())
def wait_status(ref,wanted):
 deadline=time.time()+180
 while time.time()<deadline:
  job=api('jobs/'+ref)
  if job['status']==wanted:return job
  if job['status'] in ['failed','creating']:raise AssertionError('Job blocked: '+job['status'])
  time.sleep(2)
 raise AssertionError('Worker did not reach '+wanted)
try:
 deadline=time.time()+60
 while time.time()<deadline:
  try:
   if 'Automatski radnik je pokrenut' in q.get(timeout=1):break
  except queue.Empty:pass
 else:raise RuntimeError('Pair startup failed')
 deadline=time.monotonic()+120
 while time.monotonic()<deadline:
  response=get(page);body=response.read().decode()
  if 'Probna košarica' in body:break
  time.sleep(2)
 check('Probna košarica' in body,'Hub UI authenticated after the automatic catalogue import')
 check("connect-src 'self'" in response.headers.get('Content-Security-Policy',''),'Admin browser isolation')
 form=Forms().parse(body)[0]['fields'];form.update({'qty[POC-A-CLIPPER]':'0','qty[POC-A-WAX]':'1','qty[POC-B-CLIPPER]':'0','qty[POC-B-BRUSH]':'1','qty[POC-C-DRYER]':'0'})
 preview=post(page,form).read().decode();check('consolidated' in preview and '41.00' in preview and '4–5' in preview,'Pre-confirmation plan and COD')
 confirm=next(f['fields'] for f in Forms().parse(preview) if f['fields'].get('operation')=='create');ref=confirm['reference']
 saved=post(root+'/wp-admin/admin-post.php',confirm).read().decode();check('Zahtjev je spremljen' in saved,'UI enqueues durable purchase')
 job=wait_status(ref,'committed');check(job['woo_order_id']>0 and len(job['supplier_orders'])==2,'Automatic worker creates customer and supplier orders')
 first=next(iter(job['supplier_orders'].values()));supplier=get('http://127.0.0.1:9448/wp-admin/post.php?post='+str(first)+'&action=edit').read().decode()
 check('Barberland — lokalni Supplier POC' in supplier,'Shared browser can open independent Supplier admin')
 check('HOLD_FOR_BARBERLAND_PICKUP' in supplier and 'SOURCE-POC-' in supplier and 'poc-a-wax.png' in supplier,'Standard Woo detail: hold instruction, SKU and image')
 body=get(page).read().decode();cancel=next(f['fields'] for f in Forms().parse(body) if f['fields'].get('operation')=='cancel' and f['fields'].get('reference')==ref)
 post(root+'/wp-admin/admin-post.php',cancel).read();cancelled=wait_status(ref,'cancelled');check(cancelled['status']=='cancelled','UI cancellation processed automatically')
 for part in job['parts'].values():check(api('reservation/'+part['reference'],'supplier')['status']=='cancelled','Source cancellation confirmed')
 bad=dict(confirm);bad['_wpnonce']='invalid'
 try:post(root+'/wp-admin/admin-post.php',bad);raise AssertionError('Invalid nonce accepted')
 except urllib.error.HTTPError as e:check(e.code==403,'UI CSRF blocked')
 report={'date':'2026-12-10','passed':count,'scope':'pair launcher, automatic worker and authenticated admin preview/confirm/cancel across both WordPress sites','production_requests':0}
 (args.output/'peers-ui.json').write_text(json.dumps(report,indent=2));print(json.dumps(report))
except Exception as e:
 if isinstance(e,urllib.error.HTTPError):
  failure=e.read().decode(errors='replace');(args.output/'peers-ui-failure.html').write_text(failure)
 print(json.dumps({'error':str(e),'server_log_tail':''.join(log[-6:])[:2000]}));raise
finally:
 p.terminate()
 try:p.wait(timeout=15)
 except subprocess.TimeoutExpired:p.kill()
