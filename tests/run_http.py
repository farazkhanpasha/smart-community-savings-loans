import requests, re, subprocess, json, time, os, sys
B='http://127.0.0.1:8099/'
ROOT=os.environ.get('SC_ROOT') or os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DBU=os.environ.get('DB_USER','sc'); DBP=os.environ.get('DB_PASS','')
R=[]
def rec(i,name,exp,act,ok):
    R.append(dict(id=i,name=name,expected=exp,actual=act,ok=bool(ok))); print(f"{i:7} {'PASS' if ok else 'FAIL'} {name} | exp={exp} act={act}")
def sess(): 
    s=requests.Session(); s.allow_redirects=False; return s
def get(s,p): return s.get(B+p,allow_redirects=False)
def post(s,p,d): return s.post(B+p,data=d,allow_redirects=False)
def csrf(s,p='public/dashboard.php'):
    r=s.get(B+p,allow_redirects=True); m=re.search(r'name="csrf_token" value="([^"]+)"',r.text)
    if m: return m.group(1)
    m=re.search(r'csrf[^>]*content="([^"]+)"',r.text); return m.group(1) if m else ''
def sql(q): return subprocess.run(['mariadb','-N','smart_community','-e',q],capture_output=True,text=True).stdout.strip()
def loc(r): return r.headers.get('Location','')
def login(email,pw='Password123'):
    s=sess(); r=post(s,'public/login.php',{'email':email,'password':pw}); return s,r

# fresh DB
subprocess.run("mariadb -e \"DROP DATABASE IF EXISTS smart_community; CREATE DATABASE smart_community CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\" && mariadb smart_community < %s/database/schema.sql"%ROOT,shell=True,check=True)
env=dict(os.environ,SC_ADMIN_NAME='Test Super',SC_ADMIN_EMAIL='sa@test.local',SC_ADMIN_PASSWORD='Password123!Long',APP_ENV='development',DB_USER=DBU,DB_PASS=DBP)
rs=subprocess.run(['php','database/seed.php'],cwd=ROOT,env=env,capture_output=True,text=True)
print('seed:',rs.stdout.strip()[:120],rs.stderr.strip()[:120])
for f in ['storage/mail_dev.log','storage/auth_rate_limits.json']:
    try: os.remove(f'{ROOT}/{f}')
    except: pass
srv=subprocess.Popen(['php','-S','127.0.0.1:8099','-t',ROOT],env=dict(os.environ,APP_ENV='development',DB_USER=DBU,DB_PASS=DBP,APP_BASE_URL=B,MAIL_MODE='log'),stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
time.sleep(1.5)
try:
    # ---- unauthenticated access
    s=sess()
    for i,p in enumerate(['public/dashboard.php','public/loans/manage.php','public/users/list.php','public/allocations/add.php'],1):
        r=get(s,p); rec(f'AC-0{i}',f'Unauthenticated request to {p}','302 redirect to login',f'{r.status_code} -> {loc(r)}',r.status_code==302 and 'login.php' in loc(r))
    # ---- registration validation
    s=sess()
    cases=[('REG-01','Missing required fields',dict(full_name='',email='',password='',password_confirm=''),'required'),
           ('REG-02','Invalid email format',dict(full_name='A B',email='not-an-email',password='Password123',password_confirm='Password123'),'valid email'),
           ('REG-03','Password shorter than 8 characters',dict(full_name='A B',email='a@test.local',password='short',password_confirm='short'),'at least 8'),
           ('REG-04','Password confirmation mismatch',dict(full_name='A B',email='a@test.local',password='Password123',password_confirm='Different123'),'do not match')]
    for i,n,d,k in cases:
        r=post(s,'public/register.php',d); ok=r.status_code==200 and k.lower() in r.text.lower()
        rec(i,n,'form re-displayed with error "%s"; no user created'%k,f'{r.status_code}; users={sql("select count(*) from users where email in (\'a@test.local\')")}',ok and sql("select count(*) from users where email='a@test.local'")=='0')
    # ---- valid registration + OTP
    r=post(s,'public/register.php',dict(full_name='Member One',email='m1@test.local',phone='03001234567',password='Password123',password_confirm='Password123'))
    row=sql("select role,status,email_verified from users where email='m1@test.local'")
    rec('REG-05','Valid registration creates member account pending verification','redirect to verify_otp; role=member status=pending email_verified=0',f'{r.status_code} -> {loc(r)}; {row}',r.status_code==302 and 'verify_otp' in loc(r) and row=='member\tpending\t0')
    hash_=sql("select password_hash from users where email='m1@test.local'")
    rec('REG-06','Password is stored as a bcrypt hash, not plain text','hash begins $2y$',hash_[:7],hash_.startswith('$2y$') and 'Password123' not in hash_)
    r=post(s,'public/register.php',dict(full_name='Dup',email='m1@test.local',password='Password123',password_confirm='Password123'))
    rec('REG-07','Duplicate email is refused','error "already registered"; still one user','already registered' in r.text and sql("select count(*) from users where email='m1@test.local'")=='1' and 'already registered' or 'none','already registered' in r.text)
    log=open(f'{ROOT}/storage/mail_dev.log').read()
    otp=re.findall(r'm1@test.local \| Email verification code \| Your verification code is (\d{6})',log)[-1]
    stored=sql("select otp_code from users where email='m1@test.local'")
    rec('OTP-01','OTP is delivered by e-mail (dev log) and only its SHA-256 hash is stored','6-digit code in mail; DB holds 64-char hash',f'code length {len(otp)}; stored length {len(stored)}; plain not stored={otp!=stored}',len(otp)==6 and len(stored)==64 and otp!=stored)
    wrong='000000' if otp!='000000' else '111111'
    r=post(s,'public/verify_otp.php',{'otp':wrong}); 
    rec('OTP-02','Wrong OTP is rejected','email_verified stays 0',sql("select email_verified from users where email='m1@test.local'"),sql("select email_verified from users where email='m1@test.local'")=='0')
    r=post(s,'public/verify_otp.php',{'otp':otp})
    rec('OTP-03','Correct OTP verifies e-mail and clears stored code','email_verified=1; otp_code NULL',sql("select email_verified, ifnull(otp_code,'NULL') from users where email='m1@test.local'").replace('\t','; '),sql("select email_verified from users where email='m1@test.local'")=='1' and sql("select otp_code from users where email='m1@test.local'")=='NULL')
    # expired OTP
    post(s,'public/register.php',dict(full_name='Expiry',email='ex@test.local',password='Password123',password_confirm='Password123'))
    log=open(f'{ROOT}/storage/mail_dev.log').read(); otp2=re.findall(r'ex@test.local \| Email verification code \| Your verification code is (\d{6})',log)[-1]
    sql("update users set otp_expires_at = NOW() - INTERVAL 1 MINUTE where email='ex@test.local'")
    post(s,'public/verify_otp.php',{'otp':otp2})
    rec('OTP-04','Expired OTP is rejected','email_verified=0',sql("select email_verified from users where email='ex@test.local'"),sql("select email_verified from users where email='ex@test.local'")=='0')
    # ---- login before approval
    s2,r=login('m1@test.local')
    rec('AUTH-01','Verified but unapproved (pending) account cannot log in','no session; message mentions pending',f'{r.status_code}; pending shown={"pending" in r.text}',r.status_code==200 and 'pending' in r.text.lower() and get(s2,'public/dashboard.php').status_code==302)
    # ---- admin approves
    sa,r=login('sa@test.local','Password123!Long')
    rec('AUTH-02','Super Admin login with valid credentials','302 to dashboard',f'{r.status_code} -> {loc(r)}',r.status_code==302 and 'dashboard' in loc(r))
    rec('AUTH-03','Dashboard accessible after login','200',get(sa,'public/dashboard.php').status_code,get(sa,'public/dashboard.php').status_code==200)
    uid=sql("select id from users where email='m1@test.local'"); tok=csrf(sa)
    r=post(sa,'public/users/action.php',{'id':uid,'action':'approve','csrf_token':tok})
    rec('USR-01','Super Admin approves a pending member','status=active',sql("select status from users where email='m1@test.local'"),sql("select status from users where email='m1@test.local'")=='active')
    # ---- invalid login
    s3,r=login('m1@test.local','WrongPass999')
    rec('AUTH-04','Login with wrong password is refused','200 + "Invalid email or password"; no session',f'{r.status_code}; msg={"Invalid email or password" in r.text}',r.status_code==200 and 'Invalid email or password' in r.text and get(s3,'public/dashboard.php').status_code==302)
    s3,r=login('nobody@test.local','Whatever123')
    rec('AUTH-05','Login with unknown e-mail gives the same generic message (no account enumeration)','same message',f'{"Invalid email or password" in r.text}','Invalid email or password' in r.text)
    sm,r=login('m1@test.local')
    rec('AUTH-06','Approved member logs in','302 dashboard',f'{r.status_code} -> {loc(r)}',r.status_code==302 and 'dashboard' in loc(r))
    # ---- role restrictions (member)
    for i,p in enumerate(['public/users/list.php','public/loans/manage.php','public/contributions/verify.php','public/allocations/add.php','public/expenses/verify.php','public/audit/list.php','public/projects/manage.php'],1):
        r=get(sm,p); rec(f'RBAC-0{i}',f'Member requests {p}','403 Forbidden',r.status_code,r.status_code==403)
    # ---- role restrictions (category admin)
    sql("insert into users(full_name,email,password_hash,role,status,email_verified) select 'Cat Admin','ca@test.local',password_hash,'category_admin','active',1 from users where email='m1@test.local'")
    sc,r=login('ca@test.local')
    for i,p in enumerate(['public/users/list.php','public/loans/manage.php','public/allocations/add.php','public/audit/list.php'],1):
        r=get(sc,p); rec(f'RBAC-1{i}',f'Category Admin requests Super-Admin page {p}','403 Forbidden',r.status_code,r.status_code==403)
    r=get(sc,'public/contributions/verify.php'); rec('RBAC-15','Category Admin can open Verify Contributions','200',r.status_code,r.status_code==200)
    # ---- privilege escalation attempt
    r=post(sm,'public/users/action.php',{'id':uid,'action':'approve','csrf_token':csrf(sm)})
    rec('RBAC-16','Member POSTs directly to the admin user-action endpoint','403; nothing changes',r.status_code,r.status_code==403)
    # ---- CSRF
    r=post(sa,'public/users/action.php',{'id':sql("select id from users where email='ca@test.local'"),'action':'suspend'})
    rec('CSRF-01','State-changing POST without CSRF token is rejected','redirect; ca still active',f'{r.status_code}; status={sql("select status from users where email=\'ca@test.local\'")}',sql("select status from users where email='ca@test.local'")=='active')
    r=post(sa,'public/users/action.php',{'id':sql("select id from users where email='ca@test.local'"),'action':'suspend','csrf_token':'forged'})
    rec('CSRF-02','POST with forged CSRF token is rejected','ca still active',sql("select status from users where email='ca@test.local'"),sql("select status from users where email='ca@test.local'")=='active')
    # ---- contribution verification rules
    caid=sql("select id from users where email='ca@test.local'"); sa_id=sql("select id from users where email='sa@test.local'")
    sql(f"insert into projects(title,target_amount,status,category_admin_id,created_by) values('P1',1000,'open',{caid},{sa_id})")
    pid=sql("select id from projects limit 1")
    sql(f"insert into contributions(member_id,project_id,amount,proof_image) values({caid},{pid},500,'x.png')")   # CA own
    sql(f"insert into contributions(member_id,project_id,amount,proof_image) values({uid},{pid},700,'x.png')")    # ordinary member
    sql(f"insert into contributions(member_id,project_id,amount,proof_image) values({uid},NULL,300,'x.png')")     # general fund
    cA=sql(f"select id from contributions where member_id={caid}"); cM=sql(f"select id from contributions where member_id={uid} and project_id is not null"); cG=sql(f"select id from contributions where project_id is null")
    stat=lambda i: sql(f"select status from contributions where id={i}")
    r=post(sc,'public/contributions/verify.php',{'id':cA,'decision':'verified','csrf_token':csrf(sc,'public/contributions/verify.php')})
    rec('VER-01','Category Admin cannot verify their own contribution','still pending',stat(cA),stat(cA)=='pending')
    r=post(sa,'public/contributions/verify.php',{'id':cM,'decision':'verified','csrf_token':csrf(sa,'public/contributions/verify.php')})
    rec('VER-02','Super Admin cannot verify an ordinary member\'s project contribution','still pending',stat(cM),stat(cM)=='pending')
    r=post(sc,'public/contributions/verify.php',{'id':cG,'decision':'verified','csrf_token':csrf(sc,'public/contributions/verify.php')})
    rec('VER-03','Category Admin cannot verify a general-fund contribution','still pending',stat(cG),stat(cG)=='pending')
    r=post(sc,'public/contributions/verify.php',{'id':cM,'decision':'verified','csrf_token':csrf(sc,'public/contributions/verify.php')})
    rec('VER-04','Assigned Category Admin verifies a member\'s contribution to their project','verified; verified_by = category admin',stat(cM)+'; by='+sql(f"select verified_by from contributions where id={cM}"),stat(cM)=='verified' and sql(f"select verified_by from contributions where id={cM}")==caid)
    r=post(sa,'public/contributions/verify.php',{'id':cG,'decision':'verified','csrf_token':csrf(sa,'public/contributions/verify.php')})
    rec('VER-05','Super Admin verifies a general-fund contribution','verified',stat(cG),stat(cG)=='verified')
    r=post(sa,'public/contributions/verify.php',{'id':cA,'decision':'verified','csrf_token':csrf(sa,'public/contributions/verify.php')})
    rec('VER-06','Super Admin verifies the assigned Category Admin\'s own contribution','verified',stat(cA),stat(cA)=='verified')
    # ---- notifications / audit
    rec('NOT-01','Registration generated notifications (welcome + admin alert)','>= 2 rows',sql("select count(*) from notifications where title in ('Welcome to the community!','New user registration')"),int(sql("select count(*) from notifications where title in ('Welcome to the community!','New user registration')"))>=2)
    rec('AUD-01','Admin actions are written to the audit log','user.approve and contribution verifications present',sql("select group_concat(distinct action) from audit_log"),int(sql("select count(*) from audit_log"))>=3)
    ap=get(sa,'public/audit/list.php'); rec('AUD-02','Super Admin can open the audit log page','200',ap.status_code,ap.status_code==200)

    # ---- community modules
    tk=lambda p,sx: csrf(sx,p)
    r=post(sm,'public/announcements/create.php',{'title':'T','body':'B','csrf_token':csrf(sm)})
    rec('ANN-01','Member cannot create an announcement','403; no row',f'{r.status_code}; rows={sql("select count(*) from announcements")}',r.status_code==403 and sql("select count(*) from announcements")=='0')
    r=post(sa,'public/announcements/create.php',{'title':'Water project update','body':'Work has started.','csrf_token':csrf(sa,'public/announcements/create.php')})
    rec('ANN-02','Super Admin publishes an announcement','row created',sql("select count(*) from announcements"),sql("select count(*) from announcements")=='1')
    sm,_=login('m1@test.local')
    page=get(sm,'public/announcements/list.php')
    rec('ANN-03','Member can read the published announcement','200 and title visible',f'{page.status_code}; visible={"Water project update" in page.text}',page.status_code==200 and 'Water project update' in page.text)
    r=post(sa,'public/polls/create.php',{'question':'Which project first?','description':'d','options[]':['Well','School'],'csrf_token':csrf(sa,'public/polls/create.php')})
    pollid=sql("select id from polls limit 1")
    rec('POL-01','Super Admin creates a poll with two options','1 poll, 2 options',f'polls={sql("select count(*) from polls")}, options={sql("select count(*) from poll_options")}',sql("select count(*) from polls")=='1' and sql("select count(*) from poll_options")=='2')
    opt=sql(f"select id from poll_options where poll_id={pollid} order by id limit 1")
    r=post(sm,f'public/polls/view.php?id={pollid}',{'option_id':opt,'csrf_token':csrf(sm,f'public/polls/view.php?id={pollid}')})
    rec('POL-02','Member casts a vote','1 vote recorded',sql("select count(*) from poll_votes"),sql("select count(*) from poll_votes")=='1')
    r=post(sm,f'public/polls/view.php?id={pollid}',{'option_id':opt,'csrf_token':csrf(sm,f'public/polls/view.php?id={pollid}')})
    rec('POL-03','A second vote by the same member is refused','still 1 vote',sql("select count(*) from poll_votes"),sql("select count(*) from poll_votes")=='1')
    sql(f"update polls set is_active=0 where id={pollid}")
    opt2=sql(f"select id from poll_options where poll_id={pollid} order by id desc limit 1")
    r=post(sc,f'public/polls/view.php?id={pollid}',{'option_id':opt2,'csrf_token':csrf(sc,f'public/polls/view.php?id={pollid}')})
    rec('POL-04','Voting on a closed poll is refused','still 1 vote',sql("select count(*) from poll_votes"),sql("select count(*) from poll_votes")=='1')
    r=post(sm,'public/complaints/new.php',{'subject':'Receipt delay','message':'My contribution is pending for days.','category':'general','csrf_token':csrf(sm,'public/complaints/new.php')})
    rec('CMP-01','Member submits a complaint','status=open; admin notified',f'{sql("select status from complaints")}; admin notices={sql("select count(*) from notifications where title=\'New complaint submitted\'")}',sql("select status from complaints")=='open' and int(sql("select count(*) from notifications where title='New complaint submitted'"))>=1)
    r=get(sm,'public/complaints/manage.php'); rec('CMP-02','Member cannot open the complaint management page','403',r.status_code,r.status_code==403)
    cid=sql("select id from complaints limit 1")
    r=post(sa,'public/complaints/manage.php',{'action':'reply','id':cid,'reply':'Verified now.','csrf_token':csrf(sa,'public/complaints/manage.php')})
    rec('CMP-03','Super Admin replies; complaint becomes answered; member notified','answered; notification',f'{sql("select status from complaints")}; {sql("select count(*) from notifications where title=\'Admin replied to your complaint\'")}',sql("select status from complaints")=='answered' and sql("select count(*) from notifications where title='Admin replied to your complaint'")=='1')
    # protected files
    os.makedirs(f'{ROOT}/uploads/contributions',exist_ok=True)
    png=bytes.fromhex('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360000002000001e221bc330000000049454e44ae426082')
    open(f'{ROOT}/uploads/contributions/test_proof.png','wb').write(png)
    sql(f"insert into contributions(member_id,project_id,amount,proof_image) values({caid},NULL,10,'contributions/test_proof.png')")
    fp='public/file.php?path=contributions/test_proof.png'
    r=get(sess(),fp); rec('FILE-01','Unauthenticated request for a proof file','302 to login',f'{r.status_code}',r.status_code==302)
    r=get(sm,fp); rec('FILE-02','A different member requests another member\'s proof file','403',r.status_code,r.status_code==403)
    r=get(sc,fp); rec('FILE-03','The owning member requests their own proof file','200 image/png',f'{r.status_code} {r.headers.get("Content-Type")}',r.status_code==200 and r.headers.get('Content-Type')=='image/png')
    r=get(sa,fp); rec('FILE-04','Super Admin requests the proof file','200',r.status_code,r.status_code==200)
    r=get(sa,'public/file.php?path=../config/db.php'); rec('FILE-05','Path-traversal attempt (../config/db.php) is refused','404',r.status_code,r.status_code==404)
    os.remove(f'{ROOT}/uploads/contributions/test_proof.png')
    # loan visibility
    sql(f"insert into loans(member_id,amount,total_payable,reason,status) values({caid},500,500,'x','under_review')")
    lid=sql("select max(id) from loans")
    r=get(sm,f'public/loans/view.php?id={lid}'); rec('LN-ACL','A member cannot open another member\'s loan record','403',r.status_code,r.status_code==403)
    r=get(sc,f'public/loans/view.php?id={lid}'); rec('LN-ACL2','The loan owner can open their own loan record','200',r.status_code,r.status_code==200)
    # output encoding
    sm_name="<script>alert(1)</script>"
    sql(f"update users set full_name='{sm_name}' where email='m1@test.local'")
    pg=get(sa,'public/users/list.php')
    rec('XSS-01','A name containing <script> is HTML-escaped when displayed','raw tag absent; escaped form present',f'raw={"<script>alert(1)</script>" in pg.text}; escaped={"&lt;script&gt;alert(1)&lt;/script&gt;" in pg.text}',"<script>alert(1)</script>" not in pg.text and "&lt;script&gt;" in pg.text)
    sql("update users set full_name='Member One' where email='m1@test.local'")
    sm,_=login('m1@test.local')
    # ---- logout
    r=get(sm,'public/logout.php'); r2=get(sm,'public/dashboard.php')
    rec('AUTH-07','Logout ends the session','dashboard redirects to login',f'{r2.status_code} -> {loc(r2)}',r2.status_code==302 and 'login' in loc(r2))
    # ---- login rate limit
    for k in range(5): login('ca@test.local','bad'+str(k))
    s5,r=login('ca@test.local')
    rec('AUTH-08','Account is temporarily locked after repeated failed logins (5 attempts)','correct password refused with "Too many login attempts"',f'{"Too many" in r.text}','Too many' in r.text)
finally:
    srv.terminate()
p=sum(r['ok'] for r in R); print(f"\nTOTAL {len(R)} PASSED {p}")
json.dump(R,open(os.path.join(os.path.dirname(os.path.abspath(__file__)),'http_results.json'),'w'),indent=1)
