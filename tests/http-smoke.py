from pathlib import Path
import html as html_module
import subprocess,threading,queue,time,urllib.request,urllib.parse,urllib.error,http.cookiejar,json,re,os
import argparse
parser=argparse.ArgumentParser(description='HTTP smoke test ONLY on an isolated local Barberland clone.')
parser.add_argument('site',type=Path)
parser.add_argument('--output',type=Path,required=True,help='Private directory for HTML diagnostics and report')
args=parser.parse_args()
repo=Path(__file__).resolve().parent.parent
output=args.output.resolve();output.mkdir(parents=True,exist_ok=True)
cmd=['node',str(repo/'tools/start-local.mjs'),str(args.site.resolve())]
p=subprocess.Popen(cmd,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,text=True)
q=queue.Queue(); log=[]
def read():
 for l in p.stdout:log.append(l);q.put(l)
threading.Thread(target=read,daemon=True).start()
count=0
def check(v,msg):
 global count
 if not v:raise AssertionError(msg)
 count+=1
try:
 deadline=time.time()+50
 while time.time()<deadline:
  try:
   line=q.get(timeout=1)
   if 'Ready!' in line:break
  except queue.Empty:pass
 else:raise RuntimeError('Local WordPress server did not start')
 root='http://127.0.0.1:9447'
 jar=http.cookiejar.CookieJar();o=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(jar))
 def get(path):return o.open(root+path,timeout=45)
 def post(path,data):return o.open(root+path,urllib.parse.urlencode(data).encode(),timeout=45)
 front=get('/');body=front.read().decode();check(front.status==200 and len(body)>1000,'Front page is rendered')
 (output/'front-preview.html').write_text(body)
 check('noindex' in (front.headers.get('X-Robots-Tag') or ''),'Robots blocked')
 check("connect-src 'self'" in (front.headers.get('Content-Security-Policy') or ''),'External browser calls restricted')
 response=get('/wp-admin/admin.php?page=barberland-poc')
 html=response.read().decode();check('LOKALNA SIMULACIJA' in html and 'wp-login' not in response.url,'Local-only launcher authenticates synthetic administrator')
 check("connect-src 'self'" in (response.headers.get('Content-Security-Policy') or ''),'Admin also restricts external browser requests')
 logged_front=get('/').read().decode();check('barberland' in logged_front.lower() and 'kritična greška' not in logged_front,'Logged-in front page renders cloned design')
 nonce=re.search(r'name="_wpnonce" value="([^"]+)"',html).group(1)
 ref=re.search(r'name="reference" value="([^"]+)"',html).group(1)
 fields={'action':'barberland_poc','poc_action':'create','_wpnonce':nonce,'reference':ref,'qty[POC-A-CLIPPER]':'0','qty[POC-A-WAX]':'1','qty[POC-B-CLIPPER]':'0','qty[POC-B-BRUSH]':'1','qty[POC-C-DRYER]':'0'}
 html=post('/wp-admin/admin-post.php',fields).read().decode()
 def row(h):return re.search(r'<tr><td><code>'+re.escape(ref)+r'</code>.*?</tr>',h,re.S).group(0)
 first=row(html);check('consolidated' in first and '41.00' in first,'HTTP order has consolidated plan and exact COD')
 ids=re.findall(r'>(?:#)(\d+)</a>',first);check(len(ids)==3,'One customer and two supplier Woo orders')
 retried=row(post('/wp-admin/admin-post.php',fields).read().decode());check(re.findall(r'>(?:#)(\d+)</a>',retried)==ids,'Repeated POST returns same orders')
 links=[html_module.unescape(x) for x in re.findall(r'href="([^"]+)"',first)]
 child=next(x for x in links if ('post='+ids[1]+'&' in x.replace('&amp;','&') or 'id='+ids[1] in x))
 child_html=o.open(child.replace('&amp;','&'),timeout=45).read().decode()
 (output/'child-preview.html').write_text(child_html)
 check('HOLD_FOR_BARBERLAND_PICKUP' in child_html and 'POC-A-WAX' in child_html,'Standard Woo supplier detail includes instruction and SKU')
 check('poc-a-wax.png' in child_html,'Woo supplier detail includes product image')
 image=re.search(r'src="([^"]*poc-a-wax\.png[^"]*)"',child_html).group(1)
 check(o.open(html_module.unescape(image),timeout=30).read(8)==bytes.fromhex('89504e470d0a1a0a'),'Fixture image is served')
 cancel={'action':'barberland_poc','poc_action':'cancel','_wpnonce':nonce,'order_id':ids[0]}
 cancelled=row(post('/wp-admin/admin-post.php',cancel).read().decode());check('cancelled' in cancelled and '0.00' in cancelled,'HTTP cancellation and zero contribution')
 bad=dict(cancel);bad['_wpnonce']='invalid'
 try:post('/wp-admin/admin-post.php',bad);raise AssertionError('Invalid nonce accepted')
 except urllib.error.HTTPError as e:check(e.code==403,'CSRF rejected')
 report={'passed':count,'scope':'local HTTP: frontend, CSP, authentication, admin form, Woo order detail, idempotency, cancellation, CSRF','production_requests':0}
 (output/'http-report.json').write_text(json.dumps(report,indent=2));print(json.dumps(report))
except Exception as e:
 if isinstance(e,urllib.error.HTTPError):
  failure=e.read().decode(errors='replace');(output/'http-failure.html').write_text(failure)
  title=re.findall(r'<title>(.*?)</title>',failure,re.S)
  message=re.findall(r'class="wp-die-message"[^>]*>(.*?)</div>',failure,re.S)
  print(json.dumps({'failure_path':urllib.parse.urlparse(e.url).path,'title':title,'message':[re.sub('<[^>]*>','',m)[:300] for m in message]}))
 print(json.dumps({'error':str(e),'server_log_tail':''.join(log[-6:])[:1000]}));raise
finally:
 p.terminate()
 try:p.wait(timeout=10)
 except subprocess.TimeoutExpired:p.kill()
