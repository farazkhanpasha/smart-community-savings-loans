<?php
// Executes the project's real repository functions against the dedicated local test database.
$testDb = trim((string)(getenv('TEST_DB') ?: ''));
if ($testDb === '') {
    fwrite(STDERR, "Refusing to run: set TEST_DB=smart_community_test explicitly.\n");
    exit(1);
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $testDb)) {
    fwrite(STDERR, "Refusing to run: invalid TEST_DB name '$testDb'.\n");
    exit(1);
}
if (strtolower($testDb) !== 'smart_community_test') {
    fwrite(STDERR, "Refusing to run: the financial suite is restricted to TEST_DB=smart_community_test.\n");
    exit(1);
}
$dbHost = strtolower(trim((string)(getenv('DB_HOST') ?: '127.0.0.1')));
if (!in_array($dbHost, ['127.0.0.1', 'localhost', '::1'], true)) {
    fwrite(STDERR, "Refusing to run: financial tests require a local DB_HOST, got '$dbHost'.\n");
    exit(1);
}

putenv('APP_ENV=development');
putenv("DB_NAME=$testDb");
putenv("DB_HOST=$dbHost");
$_ENV['DB_NAME'] = $testDb;
$_SERVER['DB_NAME'] = $testDb;
$_ENV['DB_HOST'] = $dbHost;
$_SERVER['DB_HOST'] = $dbHost;
if (!getenv('DB_USER')) putenv('DB_USER=sc');

$root = getenv('SC_ROOT') ?: dirname(__DIR__);
require_once "$root/config/db.php";
foreach (['projects','allocations','loans','contributions','expenses'] as $r) require_once "$root/includes/{$r}_repo.php";
$pdo = db();
$activeDb = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if (strtolower($activeDb) !== strtolower($testDb) || !str_ends_with(strtolower($activeDb), '_test')) {
    fwrite(STDERR, "Refusing to run: connected database '$activeDb' does not match safe test DB '$testDb'.\n");
    exit(1);
}

$confirmReset = in_array('--yes', $argv ?? [], true) || in_array('--confirm-reset', $argv ?? [], true);
$existingUsers = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($existingUsers > 0) {
    if (!$confirmReset) {
        fwrite(STDERR, "Refusing to run: test database '$activeDb' is not empty ($existingUsers users). Re-run with --yes (or --confirm-reset) to truncate test tables.\n");
        exit(2);
    }
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tables as $tbl) {
        if (preg_match('/^[A-Za-z0-9_]+$/', (string)$tbl)) {
            $pdo->exec("TRUNCATE TABLE `$tbl`");
        }
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

$R=[]; 
function rec($id,$name,$expected,$actual,$ok){ global $R; $R[]=compact('id','name','expected','actual','ok'); printf("%-8s %-4s %s | exp=%s act=%s\n",$id,$ok?'PASS':'FAIL',$name,$expected,$actual);}
function eq($a,$b){return abs((float)$a-(float)$b)<0.005;}
function mk($name,$email,$role){ global $pdo; $pdo->prepare("INSERT INTO users(full_name,email,password_hash,role,status,email_verified) VALUES(?,?,?, ?, 'active',1)")->execute([$name,$email,password_hash('Password123',PASSWORD_BCRYPT),$role]); return (int)$pdo->lastInsertId(); }
function tryit(callable $f){ try{ $r=$f(); return ['ok'=>true,'v'=>$r]; }catch(Throwable $e){ return ['ok'=>false,'msg'=>$e->getMessage()]; } }
$sa=mk('Test Super','sa@test.local','super_admin'); $ca=mk('Test CatAdmin','ca@test.local','category_admin');
$m1=mk('Test Member1','m1@test.local','member'); $m2=mk('Test Member2','m2@test.local','member');
$central=fn()=>central_fund_position()['available'];

// ---- Monetary scale validation at repository boundaries
$invalidMoney = '10.001';
$checks = [
    ['MNY-01', 'Contribution rejects fractions smaller than one cent', fn()=>contribution_create(['member_id'=>$m1,'project_id'=>null,'amount'=>$invalidMoney,'method'=>'cash','proof_image'=>'x.png'])],
    ['MNY-02', 'Expense rejects fractions smaller than one cent', fn()=>expense_create(['project_id'=>1,'submitted_by'=>$m1,'title'=>'precision','expense_type'=>'other','amount'=>$invalidMoney,'proof_image'=>'x.png'])],
    ['MNY-03', 'Allocation rejects fractions smaller than one cent', fn()=>allocation_create(1,(float)$invalidMoney,null,$sa)],
    ['MNY-04', 'Loan application rejects fractions smaller than one cent', fn()=>loan_create(['member_id'=>$m1,'amount'=>$invalidMoney,'reason'=>'precision validation test','guarantor_ids'=>[$m2]])],
    ['MNY-05', 'Repayment rejects fractions smaller than one cent', fn()=>loan_create_repayment(1,$m1,(float)$invalidMoney,'cash',null,'x.png')],
    ['MNY-06', 'Project target rejects fractions smaller than one cent', fn()=>projects_create(['title'=>'precision','target_amount'=>$invalidMoney,'category_admin_id'=>$ca,'created_by'=>$sa])],
    ['MNY-07', 'Surplus transfer rejects fractions smaller than one cent', fn()=>surplus_transfer(1,(float)$invalidMoney,$sa)],
    ['MNY-08', 'Loan interest rejects precision beyond two decimal places', fn()=>loan_evaluate(999999,$sa,'approved',10.001)],
];
foreach ($checks as [$id,$name,$call]) {
    $x=tryit($call);
    if ($id === 'MNY-08') {
        rec($id,$name,'false',var_export($x['v'] ?? null,true),$x['ok'] && $x['v'] === false);
    } else {
        rec($id,$name,'exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);
    }
}

// ---- Step 1: contributions
$c1=contribution_create(['member_id'=>$m1,'project_id'=>null,'amount'=>100000,'method'=>'bank','reference_no'=>'R1','proof_image'=>'x.png','note'=>null]);
$c2=contribution_create(['member_id'=>$m2,'project_id'=>null,'amount'=>5000,'method'=>'cash','reference_no'=>'R2','proof_image'=>'x.png','note'=>null]);
rec('FIN-01','Pending general contribution does not change central balance','0',$central(),eq($central(),0));
contribution_verify($c1,$sa,'verified');
rec('FIN-02','Verifying 100,000 general contribution raises central balance','100000',$central(),eq($central(),100000));
rec('FIN-03','Second pending contribution (5,000) still excluded','100000',$central(),eq($central(),100000));
contribution_verify($c2,$sa,'rejected','invalid proof');
rec('FIN-04','Rejected contribution remains excluded','100000',$central(),eq($central(),100000));
$r=contribution_verify($c1,$sa,'rejected');
rec('FIN-05','An already-verified contribution cannot be re-decided','false',var_export($r,true),$r===false && eq($central(),100000));

// ---- Step 2: project + project contribution
$p1=projects_create(['title'=>'Water Tank','description'=>'t','target_amount'=>50000,'category_admin_id'=>$ca,'created_by'=>$sa,'status'=>'open']);
$pc=contribution_create(['member_id'=>$m1,'project_id'=>$p1,'amount'=>60000,'method'=>'bank','reference_no'=>'R3','proof_image'=>'x.png','note'=>null]);
contribution_verify($pc,$ca,'verified');
$f=project_financials($p1);
rec('FIN-06','Project contribution (60,000) raises project balance only','project=60000, central=100000',"project={$f['available']}, central={$central()}",eq($f['available'],60000)&&eq($central(),100000));
$ownProjectContribution=contribution_create(['member_id'=>$ca,'project_id'=>$p1,'amount'=>50,'method'=>'cash','reference_no'=>null,'proof_image'=>'x.png','note'=>null]);
$ownVerify=contribution_verify($ownProjectContribution,$ca,'verified');
rec('FIN-06A','Repository refuses a Category Admin verifying their own contribution','false',var_export($ownVerify,true),$ownVerify===false);
$ownVerifyBySuperAdmin=contribution_verify($ownProjectContribution,$sa,'verified');
rec('FIN-06B','Super Admin can verify the Category Admin contribution','true',var_export($ownVerifyBySuperAdmin,true),$ownVerifyBySuperAdmin===true);

// ---- Step 3: allocation
$al=allocation_create($p1,40000,'seed',$sa); $f=project_financials($p1);
rec('FIN-07','Allocation of 40,000: central falls, project rises','central=60000, project=100050',"central={$central()}, project={$f['available']}",eq($central(),60000)&&eq($f['available'],100050));
$x=tryit(fn()=>allocation_create($p1,70000,'too much',$sa));
rec('FIN-08','Allocation above available central funds is rejected','exception; central=60000',($x['ok']?'accepted':$x['msg']).'; central='.$central(),!$x['ok']&&eq($central(),60000));
$x=tryit(fn()=>allocation_create($p1,-5,'neg',$sa));
rec('FIN-09','Negative allocation amount is rejected','exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);

// ---- Step 4: loan lifecycle
$loan=loan_create(['member_id'=>$m1,'amount'=>25000,'reason'=>'small shop stock','document_path'=>null,'guarantor_ids'=>[$m2]]);
$st=fn($id)=>$pdo->query("SELECT status FROM loans WHERE id=$id")->fetchColumn();
rec('LN-01','New loan starts as guarantor_pending','guarantor_pending',$st($loan),$st($loan)==='guarantor_pending');
$duplicateLoan = tryit(fn()=>loan_create(['member_id'=>$m1,'amount'=>1000,'reason'=>'duplicate active loan','document_path'=>null,'guarantor_ids'=>[$m2]]));
rec('LN-01A','Backend refuses a second loan while the member has an active application','exception',$duplicateLoan['ok']?'accepted':$duplicateLoan['msg'],!$duplicateLoan['ok']);
$loanOv=loan_create(['member_id'=>$m2,'amount'=>1500,'reason'=>'override test','document_path'=>null,'guarantor_ids'=>[$m1]]);
$okOv=loan_evaluate($loanOv,$sa,'approved',5);
rec('LN-02','Super Admin override approval from guarantor_pending is allowed','true / approved',var_export($okOv,true).' / '.$st($loanOv),$okOv===true&&$st($loanOv)==='approved');
$pdo->prepare('DELETE FROM loans WHERE id = ?')->execute([$loanOv]);
$gid=(int)$pdo->query("SELECT id FROM loan_guarantors WHERE loan_id=$loan")->fetchColumn();
$ok=loan_guarantor_respond($gid,$m1,'accepted');
rec('LN-03','A user who is not the named guarantor cannot respond','false',var_export($ok,true),$ok===false);
$ok=loan_guarantor_respond($gid,$m2,'accepted');
rec('LN-04','Guarantor acceptance moves loan to under_review','under_review',$st($loan),$ok&&$st($loan)==='under_review');
$ok=loan_evaluate($loan,$sa,'disbursed',10);
rec('LN-05','Disbursement before approval is refused','false / under_review',var_export($ok,true).' / '.$st($loan),$ok===false&&$st($loan)==='under_review');
$ok=loan_evaluate($loan,$sa,'approved',10); $l=loan_find($loan);
rec('LN-06','Approval at 10% sets total_payable = 27,500','approved; 27500',$st($loan).'; '.$l['total_payable'],$ok&&eq($l['total_payable'],27500));
rec('LN-07','Approval alone does not change central balance','60000',$central(),eq($central(),60000));
$ok=loan_evaluate($loan,$sa,'disbursed',10);
rec('LN-08','Disbursement enters repaying, records disbursed_at, and reduces central funds','repaying; timestamp set; central=35000',$st($loan).'; disbursed_at='.(!empty(loan_find($loan)['disbursed_at'])?'set':'missing').'; central='.$central(),$ok&&$st($loan)==='repaying'&&!empty(loan_find($loan)['disbursed_at'])&&eq($central(),35000));
$ok=loan_evaluate($loan,$sa,'disbursed',10);
rec('LN-09','Second disbursement of the same loan is refused (deducted once)','false; status repaying; central=35000',var_export($ok,true).'; '.$st($loan).'; central='.$central(),$ok===false&&$st($loan)==='repaying'&&eq($central(),35000));
// insufficient funds disbursement
$loan2=loan_create(['member_id'=>$m2,'amount'=>90000,'reason'=>'large business loan','document_path'=>null,'guarantor_ids'=>[$m1]]);
$g2=(int)$pdo->query("SELECT id FROM loan_guarantors WHERE loan_id=$loan2")->fetchColumn(); loan_guarantor_respond($g2,$m1,'accepted'); loan_evaluate($loan2,$sa,'approved',0);
$ok=loan_evaluate($loan2,$sa,'disbursed',0);
rec('LN-10','Disbursing 90,000 with only 35,000 available is refused','false; status approved',var_export($ok,true).'; '.$st($loan2),$ok===false&&$st($loan2)==='approved'&&eq($central(),35000));
loan_evaluate($loan2,$sa,'rejected',0,'test'); 
rec('LN-11','Approved loan can still be rejected by Super Admin','rejected',$st($loan2),$st($loan2)==='rejected');
// guarantor reject path
$loan3=loan_create(['member_id'=>$ca,'amount'=>1000,'reason'=>'guarantor reject test','document_path'=>null,'guarantor_ids'=>[$m2]]);
$g3=(int)$pdo->query("SELECT id FROM loan_guarantors WHERE loan_id=$loan3")->fetchColumn(); loan_guarantor_respond($g3,$m2,'rejected');
rec('LN-12','A rejecting guarantor keeps the loan out of under_review','guarantor_pending',$st($loan3),$st($loan3)==='guarantor_pending');
rec('LN-13','Member with an open loan is flagged as having an active loan','true',var_export(member_has_active_loan($m1),true),member_has_active_loan($m1)===true);

// ---- Step 5: repayments
$rp=loan_create_repayment($loan,$m1,20000,'bank','RP1','p.png');
rec('LN-08A','First repayment keeps the post-disbursement loan in repaying','repaying',$st($loan),$st($loan)==='repaying');
rec('REP-01','Pending repayment (20,000) does not change central balance','35000',$central(),eq($central(),35000));
$x=tryit(fn()=>loan_create_repayment($loan,$m1,8000,'bank','RP2','p.png'));
rec('REP-02','Repayment exceeding remaining payable (incl. pending) is rejected','exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);
$x=tryit(fn()=>loan_create_repayment($loan,$m2,100,'bank','RPx','p.png'));
rec('REP-03','Another member cannot submit a repayment for this loan','exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);
loan_process_repayment($rp,'verified',$sa);
rec('REP-04','Verified repayment adds 20,000 to central balance','55000',$central(),eq($central(),55000));
$x=tryit(fn()=>loan_process_repayment($rp,'verified',$sa));
rec('REP-05','Same repayment cannot be verified twice (no double counting)','exception; central=55000',($x['ok']?'accepted':$x['msg']).'; central='.$central(),!$x['ok']&&eq($central(),55000));
$rp2=loan_create_repayment($loan,$m1,7500,'cash',null,'p.png');
rec('REP-06','Final repayment equal to remaining balance (7,500) accepted','pending',$pdo->query("SELECT status FROM loan_repayments WHERE id=$rp2")->fetchColumn(),true);
$res=loan_process_repayment($rp2,'verified',$sa);
rec('REP-07','Full repayment marks loan completed; central 62,500','completed; central=62500',$st($loan).'; central='.$central(),$st($loan)==='completed'&&eq($central(),62500));
$x=tryit(fn()=>loan_create_repayment($loan,$m1,1,'bank','z','p.png'));
rec('REP-08','Completed loan accepts no further repayments','exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);
rec('REP-09','Completed loan principal remains counted as disbursed (not re-added)','total_out_loans=25000',"total_out_loans=".central_fund_position()['total_out_loans'],eq(central_fund_position()['total_out_loans'],25000));
rec('REP-10','Member may apply again after the loan is completed','false',var_export(member_has_active_loan($m1),true),member_has_active_loan($m1)===false);

// ---- Step 6: expenses
$e1=expense_create(['project_id'=>$p1,'submitted_by'=>$ca,'title'=>'Cement','expense_type'=>'material','amount'=>30000,'description'=>null,'proof_image'=>'r.png']);
$f=project_financials($p1);
rec('EXP-01','Pending expense does not reduce project balance','100050',$f['available'],eq($f['available'],100050));
expense_verify($e1,$sa,'verified'); $f=project_financials($p1);
rec('EXP-02','Verified expense (30,000) reduces project balance; central unchanged','project=70050, central=62500',"project={$f['available']}, central={$central()}",eq($f['available'],70050)&&eq($central(),62500));
$e2=expense_create(['project_id'=>$p1,'submitted_by'=>$ca,'title'=>'Huge','expense_type'=>'other','amount'=>999999,'description'=>null,'proof_image'=>'r.png']);
$x=tryit(fn()=>expense_verify($e2,$sa,'verified'));
rec('EXP-03','Expense exceeding project available funds cannot be verified','exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);
$x=tryit(fn()=>expense_verify($e1,$sa,'verified'));
rec('EXP-04','Already-verified expense cannot be processed again','exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);

// ---- Step 7: surplus
$sp=project_surplus_position($p1);
rec('SUR-01','Transferable surplus = min(raised-target=10,000, project cash 70,000)','10050',$sp['available'],eq($sp['available'],10050));
$x=tryit(fn()=>surplus_transfer($p1,15000,$sa,'too much'));
rec('SUR-02','Surplus transfer above available surplus is rejected','exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);
surplus_transfer($p1,10000,$sa,'ok'); $f=project_financials($p1);
rec('SUR-03','Surplus 10,000: central 72,500; project 60,000','central=72500, project=60050',"central={$central()}, project={$f['available']}",eq($central(),72500)&&eq($f['available'],60050));

// ---- Step 8: settlement
$s=project_settle($p1,$sa,'close'); $f=project_financials($p1);
$status=$pdo->query("SELECT status FROM projects WHERE id=$p1")->fetchColumn();
rec('SET-01','Settlement returns remaining 60,000; project 0; completed','central=132550, project=0, completed',"central={$central()}, project={$f['available']}, $status",eq($central(),132550)&&eq($f['available'],0)&&$status==='completed');
$x=tryit(fn()=>project_settle($p1,$sa,'again'));
rec('SET-02','A second settlement attempt is rejected','exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);
$x=tryit(fn()=>allocation_create($p1,100,'late',$sa));
rec('SET-03','Allocation to a completed project is rejected','exception',$x['ok']?'accepted':$x['msg'],!$x['ok']);

// ---- Reconciliation: independent SQL
$in=(float)$pdo->query("SELECT (SELECT COALESCE(SUM(amount),0) FROM contributions WHERE status='verified') + (SELECT COALESCE(SUM(amount),0) FROM loan_repayments WHERE status='verified')")->fetchColumn();
$out=(float)$pdo->query("SELECT (SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status='verified') + (SELECT COALESCE(SUM(amount),0) FROM loans WHERE status IN ('repaying','completed','defaulted'))")->fetchColumn();
$cash=$in-$out; $tc=total_community_money();
rec('REC-01','Independent reconciliation: all verified inflow - outflow = central cash (project cash is 0)','132550',$cash,eq($cash,132550)&&eq($central(),$cash));
// Exercise historical disbursement statistics after default without changing prior reconciliation checks.
$pdo->prepare('UPDATE loans SET status = "defaulted", disbursed_at = NOW() WHERE id = ?')->execute([$loan3]);
$stats = loans_stats();
rec('LN-14','Historical disbursement statistics include defaulted loans','26000',$stats['total_disbursed'],eq($stats['total_disbursed'],26000));
// audit rows of rejected operations
$cnt=$pdo->query("SELECT COUNT(*) FROM allocations")->fetchColumn();
rec('REC-02','Rejected allocations created no ledger rows (allocations: 40,000 and settlement return only)','2',$cnt,(int)$cnt===2);

// ---- C1 regression: settlement must not strand pending contributions
$pPending = projects_create([
    'title' => 'Pending Contribution Test',
    'description' => 'C1 regression test',
    'target_amount' => 1000,
    'category_admin_id' => $ca,
    'created_by' => $sa,
    'status' => 'open'
]);

$pendingContribution = contribution_create([
    'member_id' => $m1,
    'project_id' => $pPending,
    'amount' => 500,
    'method' => 'cash',
    'reference_no' => null,
    'proof_image' => 'x.png',
    'note' => 'C1 regression'
]);

$x = tryit(fn() => project_settle($pPending, $sa, 'C1 pending check'));
rec(
    'C1-01',
    'Settlement is blocked while project contributions are pending',
    'exception',
    $x['ok'] ? 'settlement accepted' : $x['msg'],
    !$x['ok']
);
$x = tryit(fn() => contribution_create([
    'member_id' => $m1,
    'project_id' => $p1,
    'amount' => 100,
    'method' => 'cash',
    'reference_no' => null,
    'proof_image' => 'x.png',
    'note' => 'Post-settlement regression'
]));

rec(
    'C1-02',
    'Contribution creation is rejected for a settled project',
    'exception',
    $x['ok'] ? 'accepted' : $x['msg'],
    !$x['ok']
);

$bc=borrower_credibility($m1); $gc=guarantor_credibility($m2);
rec('CRD-01','Borrower credibility reflects history (1 loan, 1 completed, 100% repaid ratio)','total=1, completed=1, ratio=1',"total={$bc['loans_total']}, completed={$bc['loans_completed']}, ratio={$bc['repaid_ratio']}",$bc['loans_total']==1&&$bc['loans_completed']==1&&eq($bc['repaid_ratio'],1));
rec('CRD-02','Guarantor trust score is a bounded rule-based value (0-100)','0 <= score <= 100',"score={$gc['trust_score']}",$gc['trust_score']>=0&&$gc['trust_score']<=100);
$p=count(array_filter($R,fn($r)=>$r['ok'])); echo "\nTOTAL ".count($R)." PASSED $p\n";
file_put_contents(__DIR__.'/financial_results.json',json_encode($R,JSON_PRETTY_PRINT));
