"""Traveler account API, end to end, against a LOCAL throwaway WordPress on localhost:8080 (database "wp", mails logged to /tmp/mail.log).
It deletes data: never point it at the live site."""
import json,re,urllib.request,urllib.error,subprocess
B='http://localhost:8080/wp-json/atc/api/v1'; op=urllib.request.build_opener(urllib.request.ProxyHandler({}))
F=0
def c(m,p,b=None,key=None,h={}):
    H={'Content-Type':'application/json',**h}
    if key:H['Authorization']='Bearer '+key
    r=urllib.request.Request(B+p,method=m,headers=H,data=json.dumps(b).encode() if b is not None else None)
    try: x=op.open(r); return x.status,json.loads(x.read()),x.headers
    except urllib.error.HTTPError as e: return e.code,json.loads(e.read()),e.headers
def ok(n,v,i=''):
    global F
    print('ok  ' if v else 'FAIL',n,'' if v else i); F+=not v
def sql(q): return subprocess.run(['mysql','wp','-Ne',q],capture_output=True,text=True).stdout.strip()
def reset(): sql("DELETE FROM wp_options WHERE option_name LIKE '%transient%atc_%'")
def code(): return re.search(r'letter-spacing:8px[^>]*>(\d{6})<',json.loads(open('/tmp/mail.log').readlines()[-1])['message']).group(1)
def login(e,**k):
    c('POST','/auth/traveler-code',{'email':e}); return c('POST','/auth/traveler',{'email':e,'code':code(),**k})
reset()
r=c('POST','/auth/traveler-code',{'email':'bad'}); ok('bad email refused',r[0]==400,r)
r=c('POST','/auth/traveler-code',{'email':'ANA@example.com'}); ok('code sent',r[0]==200,r); k=code()
w='000000' if k!='000000' else '111111'
r=c('POST','/auth/traveler',{'email':'ana@example.com','code':w}); ok('wrong code refused',r[0]==401,r)
r=c('POST','/auth/traveler',{'email':'bob@example.com','code':k}); ok('code is tied to its email',r[0]==401,r)
r=c('POST','/auth/traveler',{'email':'ana@example.com','code':k,'device':'ios'}); ok('sign in',r[0]==200,r); A=r[1]['key']
ok('details from last booking',r[1]['profile']['last_name']=='García' and r[1]['profile']['phone']=='+52 9981234567' and r[1]['profile']['whatsapp'],r[1])
r=c('POST','/auth/traveler',{'email':'ana@example.com','code':k}); ok('code works once',r[0]==401,r)
r=c('GET','/me',key=A); ok('/me role traveler',r[1].get('role')=='traveler',r)
for p in ('/bookings','/drivers','/driver/rides','/operations','/vehicles','/prices','/search'):
    r=c('GET',p,key=A); ok('traveler key refused on '+p,r[0]==403,r[:2])
r=c('GET','/traveler/my-bookings',key=A); ok('own bookings',[b['number'] for b in r[1]['bookings']]==['ATTEST01'],r[1])
ok('no-store',"no-store" in (r[2]['Cache-Control'] or ''),r[2]['Cache-Control'])
r=c('GET','/traveler/me'); ok('no key 401',r[0]==401,r)
r=c('POST','/traveler/me',{'phone':'9981112222'},A); ok('phone without + refused',r[0]==400,r)
r=c('POST','/traveler/me',{'phone':'+44 7700 900123','country':'gb','home_airport':'lhr','driver_note':'<b>Stroller</b>','email':'x@y.com'},A); p=r[1].get('profile',{}); ok('save',p.get('phone')=='+44 7700900123' and p['country']=='GB' and p['home_airport']=='LHR' and p['driver_note']=='Stroller' and p['email']=='ana@example.com',r)
r=c('POST','/traveler/me',{'country':'ZZ'},A); ok('bad country refused',r[0]==400,r)
r=c('POST','/traveler/people',{'first_name':'Luis','last_name':'García','phone':'+1 305 555 0100','relation':'partner','seat':'child'},A); P=r[1]['people'][0]; ok('add person, no seat for adult',P['seat']=='' and P['phone']=='+1 3055550100',r)
r=c('POST','/traveler/people',{'first_name':'Mia','last_name':'García','is_child':True,'seat':'booster','relation':'child'},A); ok('add child',len(r[1]['people'])==2 and r[1]['people'][1]['seat']=='booster',r)
r=c('POST','/traveler/people',{'first_name':'X'},A); ok('person needs both names',r[0]==400,r)
r=login('bob@example.com'); Bk=r[1]['key']; ok('new account without bookings',r[1]['profile']['first_name']=='' and r[1]['people']==[],r)
r=c('POST','/traveler/people/%d'%P['id'],{'first_name':'Hack'},Bk); ok("can't edit someone else's person",r[0]==404,r)
c('DELETE','/traveler/people/%d'%P['id'],key=Bk); r=c('GET','/traveler/me',key=A); ok("can't delete someone else's person",len(r[1]['people'])==2,r)
r=c('POST','/traveler/people/%d'%P['id'],{'relation':'friend'},A); q=r[1]['people'][0]; ok('edit keeps other fields',q['relation']=='friend' and q['phone']=='+1 3055550100',r)
r=c('POST','/push/register',{'token':'ExponentPushToken[abcdefghijklmnop]','platform':'ios'},A); ok('push register as traveler',r[0]==200 and r[1]['role']=='traveler',r)
# website cookie
r=login('ana@example.com',web=1); ck=r[2]['Set-Cookie'] or ''; ok('web sign-in: cookie, key not returned','key' not in r[1] and 'HttpOnly' in ck and 'SameSite=Lax' in ck,(r[1],ck)); C=ck.split(';')[0]
r=c('GET','/traveler/me',h={'Cookie':C}); ok('cookie alone refused',r[0]==401,r)
r=c('GET','/traveler/me',h={'Cookie':C,'X-ATC-Account':'1'}); ok('cookie + header works',r[0]==200,r)
u=c('POST','/traveler/web-link',{},A)[1]['url']
class N(urllib.request.HTTPRedirectHandler):
    def redirect_request(s,*a): return None
o2=urllib.request.build_opener(urllib.request.ProxyHandler({}),N)
def hit(u):
    try: x=o2.open(u); return x.status,x.headers
    except urllib.error.HTTPError as e: return e.code,e.headers
s,h=hit(u); ok('open page signs nobody in by itself',s==200 and not h['Set-Cookie'] and h['CDN-Cache-Control']=='no-store',(s,dict(h)))
S=u.split('s=')[1]; r=c('POST','/auth/traveler-open',{'s':S}); ck2=r[2].get_all('Set-Cookie') or []; W={'Cookie':ck2[0].split(';')[0] if ck2 else '','X-ATC-Account':'1'}; ok('app → website signed in',r[0]==200 and 'atc_acct=atk_' in W['Cookie'],r)
r=c('GET','/traveler/me',h=W); ok('booking window is signed in',r[0]==200,r)
r=c('POST','/auth/traveler-open',{'s':S}); ok('that link works once',r[0]==401 and not r[2]['Set-Cookie'],r)
def page(path,ck=''):
    x=op.open(urllib.request.Request('http://localhost:8080'+path,headers={'Cookie':ck})); return x.read().decode()
h=page('/my-bookings/',C); ok('page html is the same signed in or out',h==page('/my-bookings/') and 'ana@example.com' not in h and 'account.js' in h)
H={'Cookie':C,'X-ATC-Account':'1'}
h=c('POST','/traveler/page',{},h=H)[1]['html']; ok('content signed in',all(x in h for x in('My details','Luis García','ATTEST01','data-ac-delete')))
h=c('POST','/traveler/page',{},h={'Cookie':C})[1]['html']; ok('content needs our header','data-ac-signin' in h and 'ATTEST01' not in h)
h=c('POST','/traveler/page',{})[1]['html']; ok('content signed out','data-ac-signin' in h and 'ATTEST01' not in h)
r=c('POST','/traveler/checkout',{},h=H); ok('checkout details',r[1].get('phone_code')=='+44|GB' and r[1]['phone']=='7700900123' and 'Luis' in r[1]['people'],r)
r=c('POST','/traveler/checkout',{}); ok('checkout details need sign-in',r[0]==401,r)
r=c('POST','/traveler/sign-out',{},A); r=c('GET','/traveler/me',key=A); ok('signed out key dead',r[0]==401,r); r=c('GET','/traveler/me',h=W); ok('booking window signed out too',r[0]==401,r); r=c('GET','/traveler/me',h={'Cookie':C,'X-ATC-Account':'1'}); ok('own web sign-in stays',r[0]==200,r); ok('push phone forgotten',sql("select count(*) from wp_atc_app_tokens")=='0')
reset(); 
for i in range(4): r=c('POST','/auth/traveler-code',{'email':'c@example.com'})
ok('4th code in 15 min refused',r[0]==429,r); 
for i in range(5): r=c('POST','/auth/traveler',{'email':'c@example.com','code':'x'})
r2=c('POST','/auth/traveler',{'email':'c@example.com','code':code()}); ok('5 wrong tries kill the code',r2[0]==401,r2)
r=c('DELETE','/traveler/me',h={'Cookie':C,'X-ATC-Account':'1'}); ok('delete account',r[0]==200,r)
ok('data gone, booking kept',sql("select (select count(*) from wp_atc_travelers where email='ana@example.com'),(select count(*) from wp_atc_traveler_people),(select count(*) from wp_atc_api_keys where email='ana@example.com'),(select count(*) from wp_atc_bookings)")=='0\t0\t0\t1')
print('FAILS',F)
