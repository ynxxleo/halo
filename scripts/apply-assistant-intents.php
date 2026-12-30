<?php
// CLI-only two-file assistant update. Does not bootstrap Laravel or contact providers.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
umask(0077);
function assistantIntentGitIdentity(string $release): array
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

function assistantIntentRuntime(string $release): array
{
    clearstatcache();
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
        assistantIntentGitIdentity($release),
    ];
}

$files = [
    'app/Services/AccountBusinessIntents.php' => 'efe17d2b99415f99f1eb625e49c6861db443c70e86a58d32da051f80c066f6f1',
    'app/Http/Controllers/HaloAssistantController.php' => 'e4d455733ded566c89fcd7924e366adcdbf344c304eabcbe877e3ee329c4b01d',
];
$baselines = [
    'app/Http/Controllers/HaloAssistantController.php' => ['9be746ce7b4b13a5349d72f4cd099136fdc98552386111bca760f0730d55cdf9', 'a937387883abe7a6d47b5461d876c4be75a43ebebca3cda309d80a43de698a60'],
    'app/Services/AccountBusinessIntents.php' => ['68d8c308904fd7e2c3857d3a4e636d37ca05d77b1d87bfc094477a3245255de6'],
];
$dependencies = [
    'app/Models/User.php' => 'd817e4ffb62094debb071bd9bc4d7daacfc01f8179a75e36a07f297d04462237',
    'app/Models/Order.php' => '1cbbc6c9f854ac8513bd8421a0823d0ea26990bb207f717a665e6f25f1837543',
    'app/Services/ProductCreationConversation.php' => '65ecb5f3ccd91bebec3cdc61456b621baf572225990986cc00884907dd773cf3',
    'app/Http/Middleware/RequirePlanFeature.php' => '156cc01431afee8e2041a1a3881b1954530cb5a3c53c90a0c423edc2cde1b967',
    'app/Http/Controllers/BookingController.php' => '704ec8f85e565e6abd6523b3925ad6544bbbf470bcd06fe8cf13ee4d93acdbb4',
];

function assistantIntentDirectories(string $root, string $relative): void {
    $directory=$root;
    foreach(explode('/',dirname($relative)) as $part){
        $directory.='/'.$part;
        if(is_link($directory)||!is_dir($directory))throw new RuntimeException('A deployment directory needs review: '.$relative);
    }
}
function assistantIntentPublish(string $source,string $destination,int $mode,string $checksum): void {
    $temporary=tempnam(dirname($destination),'.mygee-assistant-intents-');
    if($temporary===false)throw new RuntimeException('Cannot stage an assistant file.');
    try{
        if(!copy($source,$temporary)||hash_file('sha256',$temporary)!==$checksum||!chmod($temporary,$mode)||!rename($temporary,$destination))throw new RuntimeException('Cannot publish an assistant file.');
    }finally{if(is_file($temporary))unlink($temporary);}
}
function assistantIntentLint(string $path,string $relative): void {
    // Hosting disables PHP subprocess execution. TOKEN_PARSE checks syntax with
    // the running PHP parser without evaluating the file or launching a process.
    try {
        $source=file_get_contents($path);
        if($source===false)throw new RuntimeException('Cannot read assistant payload.');
        token_get_all($source,TOKEN_PARSE);
    } catch (Throwable) {
        throw new RuntimeException('PHP lint failed: '.$relative);
    }
}
$lock=null;$backup=null;$published=[];$originals=[];
try{
    if($argc<3||$argc>4||PHP_VERSION_ID<80200)throw new RuntimeException('Use PHP 8.2+: apply-assistant-intents.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    $release=realpath($argv[1]);$payload=realpath($argv[2]);
    if(!$release||!$payload||$release===$payload||!is_file($release.'/artisan')||!is_file($release.'/vendor/autoload.php')||!is_file($release.'/.env')||!is_dir($release.'/storage'))throw new RuntimeException('The existing Laravel app and separate prepared payload are required.');
    if(!is_link($release.'/../public_html')||realpath($release.'/../public_html')!==$release.'/public')throw new RuntimeException('public_html does not point to this release public directory.');
    foreach($dependencies as $relative=>$expected){
        assistantIntentDirectories($release,$relative);
        if(is_link($release.'/'.$relative)||!is_file($release.'/'.$relative)||hash_file('sha256',$release.'/'.$relative)!==$expected)throw new RuntimeException('The assistant ownership or entitlement dependency needs review: '.$relative);
    }
    foreach(['halo-ai.message'=>'halo_ai','bookings.index'=>'bookings','commerce'=>'commerce'] as $name=>$feature){
        $matches=array_filter(file($release.'/routes/web.php'),fn($line)=>str_contains($line,"name('".$name."')")&&str_contains($line,"plan.feature:".$feature));
        if(count($matches)!==1)throw new RuntimeException('An assistant route or plan guard needs review: '.$name);
    }
    if(!is_file($release.'/resources/views/bookings/index.blade.php')||!str_contains(file_get_contents($release.'/resources/views/bookings/index.blade.php'),'id="new-booking-service"'))throw new RuntimeException('The native booking service creation form is required.');
    $backupRoot=$argv[3]??rtrim((string)getenv('HOME'),'/').'/halo-deployment-backups';
    if(is_link($backupRoot)||(!is_dir($backupRoot)&&!mkdir($backupRoot,0700,true)))throw new RuntimeException('A private backup directory is required.');
    $backupRoot=realpath($backupRoot);
    if(!$backupRoot||str_starts_with($backupRoot.'/',$release.'/')||!chmod($backupRoot,0700))throw new RuntimeException('Backups must be private and outside the app.');
    $lockPath=$backupRoot.'/.contactless-deploy.lock';
    if(is_link($lockPath))throw new RuntimeException('Deployment lock needs review.');
    $lock=fopen($lockPath,'c');
    if(!$lock||!chmod($lockPath,0600)||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Another MyGee deployment is running.');
    $allCurrent=true;
    foreach($files as $relative=>$expected){
        assistantIntentDirectories($payload,$relative);assistantIntentDirectories($release,$relative);
        if(is_link($payload.'/'.$relative)||!is_file($payload.'/'.$relative)||hash_file('sha256',$payload.'/'.$relative)!==$expected)throw new RuntimeException('Payload checksum failed: '.$relative);
        $destination=$release.'/'.$relative;
        if(is_link($destination)||(file_exists($destination)&&!is_file($destination)))throw new RuntimeException('A destination file needs review: '.$relative);
        if(is_file($destination)){
            $current=hash_file('sha256',$destination);
            if(!in_array($current,array_merge($baselines[$relative]??[],[$expected]),true))throw new RuntimeException('Existing server edits must be reviewed: '.$relative);
            $originals[$relative]=['sha256'=>$current,'mode'=>fileperms($destination)&0777];
        }else{
            if($relative==='app/Http/Controllers/HaloAssistantController.php')throw new RuntimeException('The existing assistant controller is required.');
            $originals[$relative]=null;
        }
        assistantIntentLint($payload.'/'.$relative,$relative);
        if(($originals[$relative]['sha256']??null)!==$expected)$allCurrent=false;
    }
    $runtime=assistantIntentRuntime($release);
    if($allCurrent){echo "PASS this exact assistant voice update is already installed\n";exit(0);}
    $backup=$backupRoot.'/assistant-intents-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if(!mkdir($backup,0700))throw new RuntimeException('Cannot create private assistant backup.');
    foreach($originals as $relative=>$original){
        if($original===null)continue;$saved=$backup.'/originals/'.$relative;
        if(!is_dir(dirname($saved))&&!mkdir(dirname($saved),0700,true))throw new RuntimeException('Cannot prepare backup.');
        if(!copy($release.'/'.$relative,$saved)||!chmod($saved,0600)||hash_file('sha256',$saved)!==$original['sha256'])throw new RuntimeException('Original assistant backup failed.');
    }
    if(file_put_contents($backup.'/manifest.json',json_encode(['release'=>$release,'files'=>$originals,'runtime'=>$runtime],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot save private backup manifest.');
    echo 'PASS private assistant backup: '.$backup."\n";
    // Publish the new service before its caller; the preceding controller remains compatible.
    foreach($files as $relative=>$expected){
        assistantIntentPublish($payload.'/'.$relative,$release.'/'.$relative,0644,$expected);$published[]=$relative;
        if(hash_file('sha256',$release.'/'.$relative)!==$expected)throw new RuntimeException('Published assistant checksum failed.');
    }
    if(assistantIntentRuntime($release)!==$runtime)throw new RuntimeException('Runtime identity changed during deployment.');
    echo "PASS two linted assistant runtime files installed\nPASS environment, cached configuration, storage and Git HEAD preserved\nPASS no network calls, migrations, application data writes or presentation changes\nREADY MyGee voice and revenue answers\n";
}catch(Throwable $error){
    $failed=false;
    foreach(array_reverse($published) as $relative){
        try{
            $destination=$release.'/'.$relative;
            if(is_link($destination)||!is_file($destination)||hash_file('sha256',$destination)!==$files[$relative])throw new RuntimeException('A deployed assistant file changed during recovery.');
            if($originals[$relative]===null){if(!unlink($destination))throw new RuntimeException('Cannot remove the new assistant service.');}
            else assistantIntentPublish($backup.'/originals/'.$relative,$destination,$originals[$relative]['mode'],$originals[$relative]['sha256']);
        }catch(Throwable){$failed=true;}
    }
    fwrite(STDERR,'STOP: '.$error->getMessage()."\n");
    if($published)fwrite(STDERR,$failed?"Recovery needs review. Private backup: $backup\n":"RESTORED the preceding assistant files; application data was preserved.\n");
    exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
