<?php
// CLI-only guarded update. No provider calls, account enrollment, full-database migrations, or Git changes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$files = [
    'app/Http/Controllers/AccountController.php' => '69c5716f6ba053081fa3d79c43c25423f1f47d4eeced27a502e62b15c92a0724',
    'app/Http/Controllers/Admin/AdminOperationsController.php' => 'e0bfc956bcb2f2b6fed88239b7b237a85324cfa264b8a814fc24c83cbe11eff1',
    'app/Http/Controllers/Admin/AdminPlanController.php' => 'e7346ae502c18a58fd4d8cab8e3d31b93b8536db2b916c9b7991cdde331d936e',
    'app/Http/Controllers/OnboardingController.php' => '9a158dc72f0b40d7eccfe8251d30b129f439e862efd2414ac8a61cdea54f7db9',
    'app/Http/Controllers/PaystackController.php' => '74a402a8335ab9c2797ba99c0d29ad2b9b3956eff49dba72ac2e789cd3fb95f6',
    'app/Http/Controllers/PlanController.php' => 'faca70f5c99aacaa03df3281cb52a431b8adb6a1e5c76a71b937241aa0b91e43',
    'app/Http/Controllers/SubscriptionController.php' => '55aaef1d5f35b05cd106650b0916a734b7fc8bff4109e081a9a5db13e86961a0',
    'app/Models/Plan.php' => 'fa397d0281ffde8315896bdc2f5ca45038a2c7dd1503d0d36b14736a03422dce',
    'app/Models/RecurringSubscription.php' => '1713c8e52d5a6d97b0b94d3fb9129126b39fffd6155908e350aa3d9cc6e615b4',
    'app/Services/PaystackPaymentProcessor.php' => 'fe00bdd8056f9972b9095f4efbf436f564c84f86e6791c8faa1e69784991e869',
    'app/Services/RecurringPlanBilling.php' => '6fcb428fd51a9ba89627a2827ca37f8b29ac07ff31508030516dedbb67fa1c51',
    'app/Support/SocialProfiles.php' => '823d953e2326dc8b6f5d56b3e11834bdbaa1f48e8a9980984a8d476d8e2c1ea0',
    'database/migrations/2026_12_18_000100_add_annual_plan_prices.php' => '539ddb85adce4e7c597883f13cb24d98236d8459c9fc15782941791888b63c23',
    'database/migrations/2026_12_18_000200_create_recurring_subscription_tables.php' => 'ff02a64c3cd9bd4e078ce36379bd84c167eaaa7c4dcfe46be2125014a801d057',
    'public/css/onboarding-workspace.css' => '8b715aff651a78968bca203bff37f70630a239de6ec135c42f06a3cd366b9c3c',
    'public/css/plan-billing.css' => 'd9c1213d5fe3d0b4364cf3af6c0918048d38c3c39e7d0c28c052522568fb9a3b',
    'public/js/onboarding-workspace.js' => '92d7b03240041fae4e953c334c05f76c8386a6deb0c49c8ceec1517ea96db8b3',
    'resources/views/layouts/onboarding.blade.php' => '525754ddfbaf6446a6b4da5a40437b7d64f88735e066b0d72a693062e4ae33ba',
    'resources/views/pages/admin-plans.blade.php' => '6416584fef4a4fc31b63cde11da8ef8b91ff09417c9506d5254398c2ce70195d',
    'resources/views/pages/billing.blade.php' => '5f7966f54c5cbb7af2b00a0bb14d08d162efd9432c9bf88dd1ef9721ec5591a1',
    'resources/views/pages/onboarding-plans.blade.php' => '27fb52a1cad60c2e9fef1d292327722b0b9b305a0b54c0e97f94ecd6aa907c3a',
    'resources/views/pages/onboarding.blade.php' => '6b7658cdfb479a42789a1f8e4fb5e96bf687c13a462a94f46ad9bd5201f98279',
    'resources/views/pages/pricing.blade.php' => 'cd6bcbf3ff373a8cf0b83a37c9cc98aaab4596b944d523777bcbc6e72d0f1aca',
    'resources/views/pages/settings.blade.php' => '58ac49b0bc5e0ae462d7b9432021f601f35bbd5883cbdeac16155cde9dab95c1',
    'resources/views/partials/onboarding-preview.blade.php' => '7130ad72b0deeaee9d22163142cb5bd215b4fe8e063c89c0f746e13a63c9a0a7',
    'resources/views/partials/plan-billing-switch.blade.php' => 'ac62193c6a4fc3b0a276ebd60f9f804c0868c900054aa31e3951356a091e3993',
    'routes/web.php' => '193d55d87cb2fac432ea8782cdb3bd6917222cc923ca82faed81f9a0a24fa4e2',
];
$baselines = [
    'app/Http/Controllers/AccountController.php' => ['8a538ed34a0b49b3908621ae7ff5966aba89b330c8ad34d81b3bdffc8c692116'],
    'app/Http/Controllers/Admin/AdminOperationsController.php' => ['b451f8d58e46c75f332cf4e413ad68552e85311a766efc0939abe5a52e256b0c'],
    'app/Http/Controllers/Admin/AdminPlanController.php' => ['d182b166a63d68f1936af715c7a93ce0a85321178f05cde1f24e80447d80d717'],
    'app/Http/Controllers/OnboardingController.php' => ['37961a91e0f9cc56a21ede385b67acbf5f882119439bfe6f39a85861d9800cd4'],
    'app/Http/Controllers/PaystackController.php' => ['589d7d627a3bd24907ed4a4a7247c27329b167861ad06aeec49ea5b50a18e7c5'],
    'app/Http/Controllers/PlanController.php' => ['f18532a665ff50e58b1fdb0cfe7aaaeba63fc7129bd49e5750dc17ebbde518e7'],
    'app/Models/Plan.php' => ['e9d9b0cf507784c4a45bfda085eeafa6d54fb78c4f97a1b2dea5c2a59d34ae8b'],
    'app/Services/PaystackPaymentProcessor.php' => ['075fbd52e07ebefc62bfcbe02b104f49da94fbd811df7e74ee800095d89616e7'],
    'public/css/onboarding-workspace.css' => ['401e00bf6a6e5c746907c9fe9c58bcb822f4a4cbd7d5fe770a789476136740de'],
    'public/js/onboarding-workspace.js' => ['4b899a5d9f2ee08214dc51ddebce0b2f8e120ba4b7d3c4c3d46bc9279d057b71'],
    'resources/views/layouts/onboarding.blade.php' => ['fd89f8683be0c4769fc731de89364a23f102078d6746a2546407535f6a3da013'],
    'resources/views/pages/admin-plans.blade.php' => ['064051a212454dd81623d51f22131aedbeb0360f49f4391ef42456bc4bf10083'],
    'resources/views/pages/onboarding-plans.blade.php' => ['4525d866a7a4607c0f0f14fa8fbef0ba82203304dda93364179ca50234a72615'],
    'resources/views/pages/onboarding.blade.php' => ['c06fbda0b99212fd2c6add70ce42e8795795fdf05867490d36fdbaacbaf63ce7'],
    'resources/views/pages/pricing.blade.php' => ['20a6beb346fc13e9b23f73cbeff27abfa0e336fc9c230742c18b12a9b228d00e'],
    'resources/views/pages/settings.blade.php' => ['d014041f55248698bbbd7af45c347cdd3b9fb8db15bf22df90f1fd126d23318d'],
    'resources/views/partials/onboarding-preview.blade.php' => ['270afec4fb12cf533ac52d567c4464b967d33f3532b34c3030ce12316d010c77'],
    'routes/web.php' => ['f8bc1c953693650b588d265ce8c4fa965c7ee75a93006772019c4f80ffe31169'],
];
$requiredExisting = ['app/Http/Controllers/AccountController.php', 'app/Http/Controllers/Admin/AdminOperationsController.php', 'app/Http/Controllers/Admin/AdminPlanController.php', 'app/Http/Controllers/OnboardingController.php', 'app/Http/Controllers/PaystackController.php', 'app/Http/Controllers/PlanController.php', 'app/Models/Plan.php', 'app/Services/PaystackPaymentProcessor.php', 'public/css/onboarding-workspace.css', 'public/js/onboarding-workspace.js', 'resources/views/layouts/onboarding.blade.php', 'resources/views/pages/admin-plans.blade.php', 'resources/views/pages/onboarding-plans.blade.php', 'resources/views/pages/onboarding.blade.php', 'resources/views/pages/pricing.blade.php', 'resources/views/pages/settings.blade.php', 'resources/views/partials/onboarding-preview.blade.php', 'routes/web.php'];
$migrations = ['database/migrations/2026_12_18_000100_add_annual_plan_prices.php', 'database/migrations/2026_12_18_000200_create_recurring_subscription_tables.php'];

function socialBillingPublish(string $source, string $destination, int $mode = 0644, ?string $checksum = null): void {
    if (!is_dir(dirname($destination)) && !mkdir(dirname($destination),0755,true)) throw new RuntimeException('Cannot create an application directory.');
    $tmp=tempnam(dirname($destination),'.mygee-social-billing-');
    if ($tmp===false) throw new RuntimeException('Cannot stage a file.');
    try { if(!copy($source,$tmp)||($checksum!==null&&hash_file('sha256',$tmp)!==$checksum)||!chmod($tmp,$mode)||!rename($tmp,$destination)) throw new RuntimeException('Cannot publish a file.'); }
    finally {if(is_file($tmp))unlink($tmp);}
}
function socialBillingGitIdentity(string $release): array
{
    $git = $release.'/.git';
    $pointer = null;
    if (is_file($git)) {
        $pointer = file_get_contents($git);
        if (!preg_match('/^gitdir: (.+)\s*$/D', trim($pointer), $match)) {
            throw new RuntimeException('The existing Git worktree needs review.');
        }
        $git = realpath(str_starts_with($match[1], '/') ? $match[1] : $release.'/'.$match[1]);
    }
    if (!$git || !is_dir($git) || !is_file($git.'/HEAD')) {
        throw new RuntimeException('The existing Git HEAD is required.');
    }
    $head = file_get_contents($git.'/HEAD');
    $common = is_file($git.'/commondir') ? realpath($git.'/'.trim(file_get_contents($git.'/commondir'))) : $git;
    $reference = null;
    if (str_starts_with($head, 'ref: ')) {
        $name = trim(substr($head, 5));
        if (!preg_match('~^refs/[A-Za-z0-9._/-]+$~D', $name) || str_contains($name, '..')) {
            throw new RuntimeException('The existing Git reference needs review.');
        }
        if ($common && is_file($common.'/'.$name)) { $reference = file_get_contents($common.'/'.$name); }
        elseif ($common && is_file($common.'/packed-refs')) {
            foreach (file($common.'/packed-refs', FILE_IGNORE_NEW_LINES) as $line) {
                if (preg_match('/^([a-f0-9]{40,64}) '.preg_quote($name, '/').'$/D', $line, $match)) { $reference = $match[1]; break; }
            }
        }
    }
    return [$pointer, realpath($git), $head, $reference];
}

function socialBillingIdentity(string $release): array
{
    clearstatcache();
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
        socialBillingGitIdentity($release),
    ];
}


function socialBillingPlans(): array { return Illuminate\Support\Facades\DB::table('plans')->orderBy('id')->get()->map(fn($row)=>(array)$row)->all(); }
function socialBillingExistingPlans(array $rows): array {
    return array_map(function(array $row): array { unset($row['annual_price']); return $row; },$rows);
}
function socialBillingSchema(): void {
    if(!Illuminate\Support\Facades\Schema::hasColumn('plans','annual_price'))throw new RuntimeException('Installed annual price schema needs review.');
    $columns=[
        'recurring_plan_prices'=>['id','plan_id','identity','credential_fingerprint','billing_interval','amount','currency','status','provider_plan_code','provider_plan_id'],
        'recurring_subscriptions'=>['id','user_id','plan_subscription_id','plan_id','recurring_plan_price_id','credential_fingerprint','checkout_reference','billing_interval','amount','currency','status','provider_plan_code','customer_code','provider_subscription_code','initial_paid_at','paid_through_at','next_payment_at','cancelled_at'],
        'recurring_billing_receipts'=>['id','recurring_subscription_id','credential_fingerprint','kind','invoice_code','transaction_reference','provider_subscription_code','provider_plan_code','customer_code','amount','currency','provider_status','period_start','period_end'],
    ];
    foreach($columns as $table=>$names){
        if(!Illuminate\Support\Facades\Schema::hasTable($table))throw new RuntimeException('Installed recurring billing schema needs review: '.$table);
        foreach($names as $column)if(!Illuminate\Support\Facades\Schema::hasColumn($table,$column))throw new RuntimeException('Installed recurring billing column needs review: '.$table.'.'.$column);
    }
}
$lock=null; $backup=null; $kernel=null; $application=null; $published=[]; $originals=[]; $migrationStarted=false; $ownsMaintenance=false;
try {
    if($argc<3||$argc>4||PHP_VERSION_ID<80200)throw new RuntimeException('Use PHP 8.2+: apply-socials-and-subscriptions.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    $root=realpath($argv[1]); $payload=realpath($argv[2]);
    if(!$root||!$payload||$root===$payload||!is_file($root.'/artisan')||!is_file($root.'/vendor/autoload.php')||!is_file($root.'/.env')||!is_dir($root.'/storage'))throw new RuntimeException('The existing Laravel app and separate prepared payload are required.');
    if(!is_link($root.'/../public_html')||realpath($root.'/../public_html')!==$root.'/public')throw new RuntimeException('public_html does not point to this release public directory.');
    foreach(['public/css/app.css','public/css/branding.css','public/css/workspace-pages.css','public/js/theme.js','resources/views/layouts/workspace.blade.php','resources/views/partials/brand-mark.blade.php','resources/views/partials/public-profile-icon.blade.php','app/Models/User.php','app/Services/PaystackService.php'] as $dependency){
        if(is_link($root.'/'.$dependency)||!is_file($root.'/'.$dependency)||!is_readable($root.'/'.$dependency))throw new RuntimeException('Shared dependency missing or unreadable: '.$dependency);
    }
    if(!preg_match('/function\s+onboardingNextRoute\s*\(/',file_get_contents($root.'/app/Models/User.php'))||!preg_match('/function\s+verifyForCallback\s*\(/',file_get_contents($root.'/app/Services/PaystackService.php')))throw new RuntimeException('Deploy guided onboarding and the Paystack callback repair first.');
    $backupRoot=$argv[3]??rtrim((string)getenv('HOME'),'/').'/halo-deployment-backups';
    if(is_link($backupRoot)||(!is_dir($backupRoot)&&!mkdir($backupRoot,0700,true)))throw new RuntimeException('A private backup directory is required.');
    $backupRoot=realpath($backupRoot);
    if(!$backupRoot||str_starts_with($backupRoot.'/',$root.'/')||!chmod($backupRoot,0700))throw new RuntimeException('Backups must be private and outside the app.');
    $lockPath=$backupRoot.'/.contactless-deploy.lock';
    if(is_link($lockPath))throw new RuntimeException('Deployment lock needs review.');
    $lock=fopen($lockPath,'c');
    if(!$lock||!chmod($lockPath,0600)||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Another MyGee deployment is running.');
    $allCurrent=true;
    foreach($files as $name=>$hash){
        if(is_link($payload.'/'.$name)||!is_file($payload.'/'.$name)||hash_file('sha256',$payload.'/'.$name)!==$hash)throw new RuntimeException('Payload checksum failed: '.$name);
        foreach([$root,$payload] as $base){
            $directory=$base;
            foreach(explode('/',dirname($name)) as $part){$directory.='/'.$part;if(is_link($directory)||(file_exists($directory)&&!is_dir($directory)))throw new RuntimeException('A deployment directory needs review: '.$name);}
        }
        $path=$root.'/'.$name;
        if(is_link($path)||(file_exists($path)&&!is_file($path)))throw new RuntimeException('A destination file needs review: '.$name);
        if(is_file($path)){
            $current=hash_file('sha256',$path);
            if(!in_array($current,array_merge($baselines[$name]??[],[$hash]),true))throw new RuntimeException('Existing server edits must be reviewed: '.$name);
            $originals[$name]=['sha256'=>$current,'mode'=>fileperms($path)&0777];
        }else{
            if(in_array($name,$requiredExisting,true))throw new RuntimeException('Required existing file is missing: '.$name);
            $originals[$name]=null;
        }
        if(($originals[$name]['sha256']??null)!==$hash)$allCurrent=false;
    }
    $identity=socialBillingIdentity($root); chdir($root); require $root.'/vendor/autoload.php'; $application=require $root.'/bootstrap/app.php';
    $kernel=$application->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
    $migrationNames=array_map(fn($name)=>basename($name,'.php'),$migrations);
    $done=Illuminate\Support\Facades\DB::table('migrations')->whereIn('migration',$migrationNames)->pluck('migration')->all();
    if($allCurrent&&count($done)===count($migrations)){
        socialBillingSchema();
        if(socialBillingIdentity($root)!==$identity)throw new RuntimeException('Runtime identity changed during verification.');
        echo "PASS this exact socials and subscriptions release is already installed\n"; exit(0);
    }
    if(!in_array('2026_12_18_000200_create_recurring_subscription_tables',$done,true)){
        foreach(['recurring_plan_prices','recurring_subscriptions','recurring_billing_receipts'] as $table)if(Illuminate\Support\Facades\Schema::hasTable($table))throw new RuntimeException('Existing recurring billing schema needs review before migration: '.$table);
    }
    $backup=$backupRoot.'/socials-subscriptions-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if(!mkdir($backup,0700))throw new RuntimeException('Cannot create private backup.');
    foreach($originals as $name=>$original){
        if($original===null)continue; $saved=$backup.'/originals/'.$name;
        if(!is_dir(dirname($saved))&&!mkdir(dirname($saved),0700,true))throw new RuntimeException('Cannot prepare backup.');
        if(!copy($root.'/'.$name,$saved)||!chmod($saved,0600)||hash_file('sha256',$saved)!==$original['sha256'])throw new RuntimeException('Original file backup failed: '.$name);
    }
    $beforePlans=socialBillingPlans();
    if(file_put_contents($backup.'/plans-before.json',json_encode($beforePlans,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot save the private plan backup.');
    if(file_put_contents($backup.'/manifest.json',json_encode(['release'=>$root,'files'=>$originals,'identity'=>$identity,'migrations_preexisting'=>$done],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot save the private backup manifest.');
    echo 'PASS private file and plan backup: '.$backup."\n";
    if(!$application->isDownForMaintenance()){
        if($kernel->call('down',['--retry'=>60])!==0)throw new RuntimeException('Cannot enter brief maintenance mode.'); $ownsMaintenance=true;
    }
    // Only these additive migrations run. Existing users are never enrolled with Paystack by this installer.
    foreach($migrations as $name){socialBillingPublish($payload.'/'.$name,$root.'/'.$name,0644,$files[$name]);$published[]=$name;}
    $migrationStarted=true;
    if($kernel->call('migrate',['--path'=>$migrations,'--force'=>true])!==0)throw new RuntimeException('Scoped migration failed.');
    socialBillingSchema(); $afterPlans=socialBillingPlans();
    if(socialBillingExistingPlans($beforePlans)!==socialBillingExistingPlans($afterPlans))throw new RuntimeException('Existing plan prices or settings changed during migration.');
    if(file_put_contents($backup.'/plans-after.json',json_encode($afterPlans,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot record the migrated annual prices.');
    foreach($files as $name=>$hash){
        if(in_array($name,$migrations,true))continue; socialBillingPublish($payload.'/'.$name,$root.'/'.$name,0644,$files[$name]);$published[]=$name;
        if(hash_file('sha256',$root.'/'.$name)!==$hash)throw new RuntimeException('Published file checksum failed: '.$name);
    }
    if($kernel->call('view:cache')!==0)throw new RuntimeException('Blade view compilation failed.');
    if($kernel->call('route:clear')!==0)throw new RuntimeException('Cannot refresh route definitions.');
    if(socialBillingIdentity($root)!==$identity)throw new RuntimeException('Runtime identity changed during deployment.');
    if($ownsMaintenance){if($kernel->call('up')!==0)throw new RuntimeException('Cannot leave maintenance mode.');$ownsMaintenance=false;}
    echo "PASS social forms and monthly/annual subscription files installed\nPASS only two scoped additive migrations applied; existing prices and accounts preserved\nPASS Blade views compiled and routes refreshed\nPASS environment, cached configuration, storage and Git HEAD preserved\nREADY MyGee socials and automatic subscription billing\n";
}catch(Throwable $error){
    $recoveryFailed=false;
    foreach(array_reverse($published) as $name){
        // Keep additive schema, migration records, and migration files. Never drop billing or customer data.
        if($migrationStarted&&in_array($name,$migrations,true))continue;
        try{
            $path=$root.'/'.$name;
            if(is_link($path)||!is_file($path)||hash_file('sha256',$path)!==$files[$name])throw new RuntimeException('A published file changed during recovery.');
            if($originals[$name]===null){if(!unlink($path))throw new RuntimeException('Cannot remove new runtime file.');}
            else socialBillingPublish($backup.'/originals/'.$name,$path,$originals[$name]['mode'],$originals[$name]['sha256']);
        }catch(Throwable){$recoveryFailed=true;}
    }
    if($published&&$kernel){try{if($kernel->call('view:clear')!==0||$kernel->call('route:clear')!==0)$recoveryFailed=true;}catch(Throwable){$recoveryFailed=true;}}
    if($ownsMaintenance&&!$recoveryFailed&&$kernel){try{if($kernel->call('up')!==0)$recoveryFailed=true;else $ownsMaintenance=false;}catch(Throwable){$recoveryFailed=true;}}
    fwrite(STDERR,'STOP: '.$error->getMessage()."\n");
    if($published)fwrite(STDERR,$recoveryFailed?"Recovery needs review; maintenance may remain active. Private backup: $backup\n":"RESTORED preceding runtime files. Additive schema and data are preserved; rerun this installer after resolving the reported issue.\n");
    exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
