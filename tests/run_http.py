import requests, re, subprocess, json, time, os, sys
B='http://127.0.0.1:8099/'
ROOT=os.environ.get('SC_ROOT') or os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
TEST_DB=os.environ.get('TEST_DB', '').strip()
DBH=os.environ.get('DB_HOST','127.0.0.1')
DBPORT=os.environ.get('DB_PORT','3306')
DBU=os.environ.get('DB_USER','sc'); DBP=os.environ.get('DB_PASS','')
TEST_ADMIN_USER=os.environ.get('TEST_ADMIN_DB_USER','')
TEST_ADMIN_PASS=os.environ.get('TEST_ADMIN_DB_PASS','')

# This runner drops its target database. Require a deliberately configured local test DB;
# do not infer the target from the application's DB_NAME setting.
if not TEST_DB:
    raise SystemExit("Refusing to run: set TEST_DB=smart_community_test explicitly.")
if not re.fullmatch(r'[A-Za-z0-9_]+', TEST_DB):
    raise SystemExit(f"Refusing to run: invalid TEST_DB name '{TEST_DB}'. Use letters, digits, and underscores only.")
if TEST_DB.lower() != 'smart_community_test':
    raise SystemExit("Refusing to run: the destructive HTTP suite is restricted to TEST_DB=smart_community_test.")
if DBH.lower() not in ('127.0.0.1', 'localhost', '::1'):
    raise SystemExit(f"Refusing to run: destructive HTTP tests require a local DB_HOST, got '{DBH}'.")

CONFIRM_RESET = ('--yes' in sys.argv) or ('--confirm-reset' in sys.argv)
if not CONFIRM_RESET:
    print(f"WARNING: This runner will DROP and RECREATE the test database '{TEST_DB}' and import database/schema.sql.")
    print(f"Target database verified safe ('{TEST_DB}'). Re-run with --yes (or --confirm-reset) to continue.")
    raise SystemExit(2)

def mariadb_env(use_admin=False):
    e = dict(os.environ)
    pwd = TEST_ADMIN_PASS if use_admin else DBP
    if pwd:
        e['MYSQL_PWD'] = pwd
    return e

def mariadb_args(db_name=None, batch=False, use_admin=False):
    cmd = ['mariadb']
    if batch:
        cmd.append('-N')
    user = TEST_ADMIN_USER if use_admin else (DBU if os.environ.get('DB_USER') else '')
    if user:
        cmd.extend(['-h', DBH, '-P', str(DBPORT), '-u', user])
    if db_name:
        cmd.append(db_name)
    return cmd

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
def sql(q):
    res=subprocess.run(mariadb_args(db_name=TEST_DB,batch=True)+['-e',q],capture_output=True,text=True,env=mariadb_env())
    return res.stdout.strip()
def sql_script(script):
    subprocess.run(mariadb_args(db_name=TEST_DB),input=script,text=True,check=True,env=mariadb_env())
def loc(r): return r.headers.get('Location','')
def login(email,pw='Password123'):
    s=sess(); r=post(s,'public/login.php',{'email':email,'password':pw}); return s,r

# Repeat explicit target checks immediately before destructive SQL; do not rely on assert,
# which can be disabled by Python optimization flags.
if TEST_DB.lower() != 'smart_community_test' or DBH.lower() not in ('127.0.0.1', 'localhost', '::1'):
    raise SystemExit('Refusing to run: unsafe database target immediately before reset.')
drop_sql = f"DROP DATABASE IF EXISTS `{TEST_DB}`; CREATE DATABASE `{TEST_DB}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
subprocess.run(mariadb_args(use_admin=bool(TEST_ADMIN_USER))+['-e', drop_sql], check=True, env=mariadb_env(use_admin=bool(TEST_ADMIN_USER)))
with open(os.path.join(ROOT, 'database', 'schema.sql'), 'rb') as schema_fh:
    subprocess.run(mariadb_args(db_name=TEST_DB, use_admin=bool(TEST_ADMIN_USER)), stdin=schema_fh, check=True, env=mariadb_env(use_admin=bool(TEST_ADMIN_USER)))

env=dict(os.environ,SC_ADMIN_NAME='Test Super',SC_ADMIN_EMAIL='sa@test.local',SC_ADMIN_PASSWORD='Password123!Long',APP_ENV='development',DB_HOST=DBH,DB_PORT=str(DBPORT),DB_NAME=TEST_DB,DB_USER=DBU,DB_PASS=DBP)
rs=subprocess.run(['php','database/seed.php'],cwd=ROOT,env=env,capture_output=True,text=True)
print('seed:',rs.stdout.strip()[:120],rs.stderr.strip()[:120])

# Preserve any existing local dev storage files while tests run.
_saved_files = {}
for rel in ['storage/mail_dev.log','storage/auth_rate_limits.json']:
    fp = os.path.join(ROOT, rel)
    if os.path.isfile(fp):
        with open(fp, 'rb') as fh:
            _saved_files[rel] = fh.read()
        os.remove(fp)

_test_proof_path = os.path.join(ROOT, 'uploads', 'contributions', 'test_proof.png')
_saved_test_proof = None
if os.path.isfile(_test_proof_path):
    with open(_test_proof_path, 'rb') as fh:
        _saved_test_proof = fh.read()

srv=subprocess.Popen(['php','-S','127.0.0.1:8099','-t',ROOT],env=dict(os.environ,APP_ENV='development',DB_HOST=DBH,DB_PORT=str(DBPORT),DB_NAME=TEST_DB,DB_USER=DBU,DB_PASS=DBP,APP_BASE_URL=B,MAIL_MODE='log'),stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
time.sleep(1.5)
try:
    # ---- unauthenticated access
    s=sess()
    for i,p in enumerate(['public/dashboard.php','public/loans/manage.php','public/users/list.php','public/allocations/add.php'],1):
        r=get(s,p); rec(f'AC-0{i}',f'Unauthenticated request to {p}','302 redirect to login',f'{r.status_code} -> {loc(r)}',r.status_code==302 and 'login.php' in loc(r))
    hdr=get(sess(),'public/login.php').headers
    rec('SEC-01','Application responses include shared security headers','CSP, frame, nosniff, referrer policy',str({k:hdr.get(k) for k in ['Content-Security-Policy','X-Frame-Options','X-Content-Type-Options','Referrer-Policy']}),all(hdr.get(k) for k in ['Content-Security-Policy','X-Frame-Options','X-Content-Type-Options','Referrer-Policy']))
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

    # ---- password reset lifecycle
    sql("""
        INSERT INTO users(full_name,email,password_hash,role,status,email_verified)
        SELECT 'Reset Test','reset@test.local',password_hash,'member','active',1
        FROM users WHERE email='m1@test.local'
    """)
    old_hash = sql(
        "select password_hash from users where email='reset@test.local'"
    )

    reset_session = sess()
    post(reset_session, 'public/forgot_password.php', {'email':'reset@test.local'})

    reset_mail = open(f'{ROOT}/storage/mail_dev.log').read()
    reset_links = re.findall(
        r'(http://127\.0\.0\.1:8099/public/reset_password\.php\?token=[a-f0-9]{64})',
        reset_mail
    )
    reset_url = reset_links[-1] if reset_links else ''
    reset_token = reset_url.split('token=')[-1] if reset_url else ''

    rec(
        'PWD-01',
        'Password reset request generates a reset link',
        '64-character token delivered by email',
        f'token length={len(reset_token)}',
        len(reset_token) == 64
    )

    # Valid token must allow unauthenticated password reset.
    r = post(reset_session, 'public/reset_password.php?token=' + reset_token, {
        'password':'NewPassword123',
        'password_confirm':'NewPassword123'
    })

    new_hash = sql("select password_hash from users where email='reset@test.local'")
    reset_token_cleared = sql(
        "select password_reset_token from users where email='reset@test.local'"
    )

    rec(
        'PWD-02',
        'Valid reset token changes password without login',
        '302 redirect to login; new password hash stored; token cleared',
        f'{r.status_code}; hash changed={new_hash != old_hash}; token={reset_token_cleared}',
        r.status_code == 302
        and new_hash.startswith('$2y$')
        and new_hash != old_hash
        and reset_token_cleared == 'NULL'
    )

    # Reusing the same token must fail.
    r = post(reset_session, 'public/reset_password.php?token=' + reset_token, {
        'password':'AnotherPassword123',
        'password_confirm':'AnotherPassword123'
    })

    rec(
        'PWD-03',
        'A successfully used reset token cannot be reused',
        'redirect to forgot-password page',
        f'{r.status_code} -> {loc(r)}',
        r.status_code == 302 and 'forgot_password.php' in loc(r)
    )
    # Invalid reset token must be rejected.
    r = post(reset_session, 'public/reset_password.php?token=' + ('a' * 64), {
        'password': 'AnotherPassword123',
        'password_confirm': 'AnotherPassword123'
    })

    rec(
        'PWD-04',
        'Invalid password reset token is rejected',
        '302 redirect to forgot-password page',
        f'{r.status_code} -> {loc(r)}',
        r.status_code == 302 and 'forgot_password.php' in loc(r)
    )

    # Expired reset token must be rejected.
    post(reset_session, 'public/forgot_password.php', {'email': 'reset@test.local'})

    reset_mail = open(f'{ROOT}/storage/mail_dev.log').read()
    reset_links = re.findall(
        r'(http://127\.0\.0\.1:8099/public/reset_password\.php\?token=[a-f0-9]{64})',
        reset_mail
    )
    expired_token = reset_links[-1].split('token=')[-1]

    sql("""
        UPDATE users
        SET password_reset_expires_at = NOW() - INTERVAL 1 MINUTE
        WHERE email = 'reset@test.local'
    """)

    r = post(reset_session, 'public/reset_password.php?token=' + expired_token, {
        'password': 'ExpiredPassword123',
        'password_confirm': 'ExpiredPassword123'
    })

    expired_hash = sql(
        "select password_hash from users where email='reset@test.local'"
    )

    rec(
        'PWD-05',
        'Expired password reset token is rejected',
        '302 redirect to forgot-password page; password unchanged',
        f'{r.status_code} -> {loc(r)}; password unchanged={expired_hash == new_hash}',
        r.status_code == 302
        and 'forgot_password.php' in loc(r)
        and expired_hash == new_hash
    )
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
    sql(f"insert into projects(title,target_amount,status,category_admin_id,created_by) values('P2',1000,'open',{caid},{sa_id})")
    pid2=sql("select id from projects where title='P2'")
    r=post(sa,'public/users/action.php',{'id':caid,'project_id':pid2,'action':'unassign_project','csrf_token':csrf(sa)})
    unassign_role=sql(f"select role from users where id={caid}")
    unassign_first=sql(f"select category_admin_id from projects where id={pid}")
    unassign_second=sql(f"select category_admin_id from projects where id={pid2}")
    unassign_audit=sql(f"select count(*) from audit_log where action='project.admin_unassign' and entity_type='project' and entity_id={pid2}")
    unassign_notice=sql(f"select count(*) from notifications where user_id={caid} and title='You have been unassigned from a project'")
    rec('USR-01','Project-specific unassignment preserves role and other assignments','role=category_admin; P1 assigned; P2 NULL; audit and notice recorded',f'role={unassign_role}; P1={unassign_first}; P2={unassign_second}; audit={unassign_audit}; notice={unassign_notice}',r.status_code==302 and unassign_role=='category_admin' and unassign_first==caid and unassign_second=='NULL' and unassign_audit=='1' and unassign_notice=='1')
    sql(f"insert into contributions(member_id,project_id,amount,proof_image) values({caid},{pid},500,'x.png')")   # CA own
    sql(f"insert into contributions(member_id,project_id,amount,proof_image) values({uid},{pid},700,'x.png')")    # ordinary member (CA verifies)
    sql(f"insert into contributions(member_id,project_id,amount,proof_image) values({uid},{pid},800,'x.png')")    # ordinary member (SA override)
    sql(f"insert into contributions(member_id,project_id,amount,proof_image) values({uid},NULL,300,'x.png')")     # general fund
    cA=sql(f"select id from contributions where member_id={caid}"); cM=sql(f"select id from contributions where member_id={uid} and project_id is not null and amount=700"); cMOv=sql(f"select id from contributions where member_id={uid} and project_id is not null and amount=800"); cG=sql(f"select id from contributions where project_id is null")
    stat=lambda i: sql(f"select status from contributions where id={i}")
    r=post(sc,'public/contributions/verify.php',{'id':cA,'decision':'verified','csrf_token':csrf(sc,'public/contributions/verify.php')})
    rec('VER-01','Category Admin cannot verify their own contribution','still pending',stat(cA),stat(cA)=='pending')
    r=post(sa,'public/contributions/verify.php',{'id':cMOv,'decision':'verified','csrf_token':csrf(sa,'public/contributions/verify.php')})
    ov_meta=sql(f"select meta from audit_log where action='contribution.verified' and entity_type='contribution' and entity_id={cMOv} order by id desc limit 1")
    rec('VER-02','Super Admin can override-verify an ordinary member\'s project contribution (audited)','verified with admin_override=1',f"{stat(cMOv)}; meta={ov_meta}",stat(cMOv)=='verified' and '"admin_override":1' in ov_meta)
    r=post(sc,'public/contributions/verify.php',{'id':cG,'decision':'verified','csrf_token':csrf(sc,'public/contributions/verify.php')})
    rec('VER-03','Category Admin cannot verify a general-fund contribution','still pending',stat(cG),stat(cG)=='pending')
    r=post(sc,'public/contributions/verify.php',{'id':cM,'decision':'verified','csrf_token':csrf(sc,'public/contributions/verify.php')})
    rec('VER-04','Assigned Category Admin verifies a member\'s contribution to their project','verified; verified_by = category admin',stat(cM)+'; by='+sql(f"select verified_by from contributions where id={cM}"),stat(cM)=='verified' and sql(f"select verified_by from contributions where id={cM}")==caid)
    r=post(sa,'public/contributions/verify.php',{'id':cG,'decision':'verified','csrf_token':csrf(sa,'public/contributions/verify.php')})
    rec('VER-05','Super Admin verifies a general-fund contribution','verified',stat(cG),stat(cG)=='verified')
    r=post(sa,'public/contributions/verify.php',{'id':cA,'decision':'verified','csrf_token':csrf(sa,'public/contributions/verify.php')})
    rec('VER-06','Super Admin verifies the assigned Category Admin\'s own contribution','verified',stat(cA),stat(cA)=='verified')

    # Public project transparency exposes status and amount but never proof paths or private descriptions.
    sql(f"insert into expenses(project_id,submitted_by,title,expense_type,amount,description,proof_image,status) values({pid},{caid},'Verified expense check','material',100,'sensitive-description-marker','expenses/private-proof-marker.png','verified')")
    sql(f"insert into expenses(project_id,submitted_by,title,expense_type,amount,description,proof_image,status) values({pid},{caid},'Pending expense check','transport',20,'pending-private-marker','expenses/pending-proof-marker.png','pending')")
    sql(f"insert into expenses(project_id,submitted_by,title,expense_type,amount,description,proof_image,status) values({pid},{caid},'Rejected expense secret','other',40,'rejected-private-marker','expenses/rejected-proof-marker.png','rejected')")
    public_page=get(sess(),f'public/projects/view.php?id={pid}')
    rec('EXP-PUB-01','Public project details show verified and pending expenses with their statuses','both titles and statuses visible',f'verified={"Verified expense check" in public_page.text and "Verified</span>" in public_page.text}; pending={"Pending expense check" in public_page.text and "Pending</span>" in public_page.text}',public_page.status_code==200 and 'Verified expense check' in public_page.text and 'Pending expense check' in public_page.text and 'Verified</span>' in public_page.text and 'Pending</span>' in public_page.text)
    rec('EXP-PUB-02','Rejected expense, proof paths, and private descriptions are omitted','all sensitive markers absent',f'rejected={"Rejected expense secret" in public_page.text}; proof={"proof-marker" in public_page.text}; private={"private-marker" in public_page.text}',public_page.status_code==200 and 'Rejected expense secret' not in public_page.text and 'proof-marker' not in public_page.text and 'private-marker' not in public_page.text)
    rec('EXP-PUB-03','Pending expenses do not affect verified expense total or project balance','expense total Rs. 100.00; available Rs. 1,900.00',f'expense_total={"Rs. 100.00" in public_page.text}; available={"Rs. 1,900.00" in public_page.text}',public_page.status_code==200 and 'Rs. 100.00' in public_page.text and 'Rs. 1,900.00' in public_page.text)
    visitor=sess()
    for exp_route in ['public/expenses/verify.php','public/expenses/manage.php','public/expenses/add.php']:
        blocked=get(visitor,exp_route)
        rec('EXP-PUB-ACL-'+str(['public/expenses/verify.php','public/expenses/manage.php','public/expenses/add.php'].index(exp_route)+1),f'Visitor cannot open administrative expense route {exp_route}','302 login redirect',f'{blocked.status_code} -> {loc(blocked)}',blocked.status_code==302 and 'login.php' in loc(blocked))
    pending_expense_id=sql(f"select id from expenses where project_id={pid} and title='Pending expense check'")
    blocked_post=post(visitor,'public/expenses/verify.php',{'id':pending_expense_id,'decision':'verified'})
    pending_expense_status=sql(f"select status from expenses where id={pending_expense_id}")
    rec('EXP-PUB-ACL-4','Visitor cannot submit an expense verification operation','redirect to login; expense remains pending',f'{blocked_post.status_code} -> {loc(blocked_post)}; status={pending_expense_status}',blocked_post.status_code==302 and 'login.php' in loc(blocked_post) and pending_expense_status=='pending')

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
    sql(f"update polls set is_active=1 where id={pollid}")
    sql(f"insert into polls(question,created_by) values('Separate integrity poll',{sa_id})")
    poll2=sql("select max(id) from polls")
    sql(f"insert into poll_options(poll_id,option_text) values({poll2},'Other option')")
    other_opt=sql(f"select id from poll_options where poll_id={poll2}")
    r=post(sc,f'public/polls/view.php?id={pollid}',{'option_id':other_opt,'csrf_token':csrf(sc,f'public/polls/view.php?id={pollid}')})
    rec('POL-05','Vote cannot use an option belonging to a different poll','still 1 vote',sql("select count(*) from poll_votes"),sql("select count(*) from poll_votes")=='1')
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

    # Inject a project update failure to verify demotion rolls its role update back.
    sql("insert into users(full_name,email,password_hash,role,status,email_verified) select 'Rollback Admin','rollback_ca@test.local',password_hash,'category_admin','active',1 from users where email='m1@test.local'")
    rollback_caid=sql("select id from users where email='rollback_ca@test.local'")
    sa_id=sql("select id from users where email='sa@test.local'")
    sql(f"insert into projects(title,target_amount,status,category_admin_id,created_by) values('Rollback project',100,'open',{rollback_caid},{sa_id})")
    rollback_pid=sql("select id from projects where title='Rollback project'")
    sql_script("CREATE TRIGGER test_fail_project_unassign BEFORE UPDATE ON projects FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced rollback test failure';")
    try:
        rollback_response=post(sa,'public/users/action.php',{'id':rollback_caid,'action':'demote_member','csrf_token':csrf(sa)})
    finally:
        subprocess.run(mariadb_args(db_name=TEST_DB,batch=True)+['-e','DROP TRIGGER IF EXISTS test_fail_project_unassign'], check=True, env=mariadb_env())
    rollback_role=sql(f"select role from users where id={rollback_caid}")
    rollback_assignment=sql(f"select category_admin_id from projects where id={rollback_pid}")
    rollback_audit=sql(f"select count(*) from audit_log where action='user.demote' and entity_type='user' and entity_id={rollback_caid}")
    rollback_notice=sql(f"select count(*) from notifications where user_id={rollback_caid} and title='Your role has changed'")
    rec('USR-03','Demotion rolls back role when project unassignment fails','role=category_admin; project remains assigned; no audit/notice',f'role={rollback_role}; project admin={rollback_assignment}; audit={rollback_audit}; notice={rollback_notice}',rollback_response.status_code==302 and rollback_role=='category_admin' and rollback_assignment==rollback_caid and rollback_audit=='0' and rollback_notice=='0')

    # An audit insert failure must also roll back the corresponding demotion.
    sql_script("""DROP TRIGGER IF EXISTS test_fail_demote_audit;
DELIMITER //
CREATE TRIGGER test_fail_demote_audit BEFORE INSERT ON audit_log FOR EACH ROW
BEGIN
  IF NEW.action IN ('user.demote','project.admin_unassign') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced audit failure';
  END IF;
END//
DELIMITER ;
""")
    try:
        audit_unassign_response=post(sa,'public/users/action.php',{'id':rollback_caid,'project_id':rollback_pid,'action':'unassign_project','csrf_token':csrf(sa)})
        audit_unassign_assignment=sql(f"select category_admin_id from projects where id={rollback_pid}")
        audit_failure_response=post(sa,'public/users/action.php',{'id':rollback_caid,'action':'demote_member','csrf_token':csrf(sa)})
    finally:
        subprocess.run(mariadb_args(db_name=TEST_DB,batch=True)+['-e','DROP TRIGGER IF EXISTS test_fail_demote_audit'], check=True, env=mariadb_env())
    audit_failure_role=sql(f"select role from users where id={rollback_caid}")
    audit_failure_assignment=sql(f"select category_admin_id from projects where id={rollback_pid}")
    rec('USR-04','Project unassignment rolls back when its audit insert fails','project remains assigned',f'project admin={audit_unassign_assignment}',audit_unassign_response.status_code==302 and audit_unassign_assignment==rollback_caid)
    rec('USR-05','Global demotion rolls back when its audit insert fails','role=category_admin; project remains assigned',f'role={audit_failure_role}; project admin={audit_failure_assignment}',audit_failure_response.status_code==302 and audit_failure_role=='category_admin' and audit_failure_assignment==rollback_caid)

    # Role demotion atomically unassigns managed projects and tells the user what happened.
    r=post(sa,'public/users/action.php',{'id':caid,'action':'demote_member','csrf_token':csrf(sa)})
    demotion_notice=sql(f"select body from notifications where user_id={caid} and title='Your role has changed' order by id desc limit 1")
    assigned_admin=sql(f"select category_admin_id from projects where id={pid}")
    demoted_role=sql(f"select role from users where id={caid}")
    demotion_audit=sql(f"select count(*) from audit_log where action='user.demote' and entity_type='user' and entity_id={caid}")
    rec('USR-02','Demotion changes role and unassigns projects for Super Admin review','role=member; project admin=NULL; audit and notice recorded',f'role={demoted_role}; project admin={assigned_admin}; audit={demotion_audit}; notice={demotion_notice}',r.status_code==302 and demoted_role=='member' and assigned_admin=='NULL' and demotion_audit=='1' and 'unassigned for Super Admin review' in demotion_notice)

    # Disbursement uses the approved -> repaying lifecycle and records a timestamp.
    sql(f"insert into loans(member_id,amount,interest_percent,total_payable,reason,status,approved_by,approved_at) values({uid},100,0,100,'HTTP lifecycle check','approved',{sa_id},NOW())")
    test_loan=sql(f"select id from loans where member_id={uid} and reason='HTTP lifecycle check' order by id desc limit 1")
    sa_loan,sa_loan_login=login('sa@test.local','Password123!Long')
    disburse_token=csrf(sa_loan,'public/loans/manage.php')
    r=post(sa_loan,'public/loans/evaluate.php',{'id':test_loan,'decision':'disburse','csrf_token':disburse_token})
    loan_status=sql(f"select status from loans where id={test_loan}")
    disbursed_at=sql(f"select disbursed_at is not null from loans where id={test_loan}")
    disburse_audits=sql(f"select count(*) from audit_log where action='loan.disburse' and entity_type='loan' and entity_id={test_loan}")
    rec('LN-HTTP-01','Disbursement moves approved loan to repaying and records disbursed_at','repaying; timestamp set; one audit',f'login={sa_loan_login.status_code}; response={r.status_code}->{loc(r)}; status={loan_status}; timestamp={disbursed_at}; audit={disburse_audits}',sa_loan_login.status_code==302 and r.status_code==302 and loan_status=='repaying' and disbursed_at=='1' and disburse_audits=='1')
    r=post(sa_loan,'public/loans/evaluate.php',{'id':test_loan,'decision':'disburse','csrf_token':disburse_token})
    loan_status=sql(f"select status from loans where id={test_loan}")
    disburse_audits=sql(f"select count(*) from audit_log where action='loan.disburse' and entity_type='loan' and entity_id={test_loan}")
    rec('LN-HTTP-02','Duplicate disbursement leaves loan and audit unchanged','repaying; one audit',f'status={loan_status}; audits={disburse_audits}',r.status_code==302 and loan_status=='repaying' and disburse_audits=='1')
finally:
    srv.terminate()
    try:
        srv.wait(timeout=5)
    except subprocess.TimeoutExpired:
        srv.kill()
    if os.path.isfile(_test_proof_path):
        try: os.remove(_test_proof_path)
        except OSError: pass
    if _saved_test_proof is not None:
        try:
            with open(_test_proof_path, 'wb') as fh:
                fh.write(_saved_test_proof)
        except OSError: pass
    for rel in ['storage/mail_dev.log','storage/auth_rate_limits.json']:
        fp = os.path.join(ROOT, rel)
        if rel in _saved_files:
            with open(fp, 'wb') as fh:
                fh.write(_saved_files[rel])
        elif os.path.isfile(fp):
            try: os.remove(fp)
            except OSError: pass
p=sum(r['ok'] for r in R); print(f"\nTEST_DB={TEST_DB} TOTAL {len(R)} PASSED {p}")
json.dump(R,open(os.path.join(os.path.dirname(os.path.abspath(__file__)),'http_results.json'),'w'),indent=1)
