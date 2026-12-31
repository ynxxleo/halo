<?php
// CLI-only scoped AI-language upgrade. Uses the installed Laravel kernel; no subprocesses or provider calls.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
function aiLanguageGitIdentity(string $release): array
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

function aiLanguageRuntime(string $release): array
{
    clearstatcache();
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
        aiLanguageGitIdentity($release),
    ];
}

function aiLanguageDirectories(string $root, string $relative): void {
    $directory=$root;
    foreach(explode('/',dirname($relative)) as $part){
        $directory.='/'.$part;
        if(is_link($directory)||!is_dir($directory))throw new RuntimeException('A deployment directory needs review: '.$relative);
    }
}
function aiLanguagePublish(string $source,string $destination,int $mode,string $checksum): void {
    $temporary=tempnam(dirname($destination),'.mygee-ai-language-');
    if($temporary===false)throw new RuntimeException('Cannot stage a language file.');
    try{
        if(!copy($source,$temporary)||hash_file('sha256',$temporary)!==$checksum||!chmod($temporary,$mode)||!rename($temporary,$destination))throw new RuntimeException('Cannot publish a language file.');
    }finally{if(is_file($temporary))unlink($temporary);}
}
function aiLanguageLint(string $path,string $relative): void {
    // Hosting disables PHP subprocess execution. TOKEN_PARSE checks syntax with
    // the running PHP parser without evaluating the file or launching a process.
    try {
        $source=file_get_contents($path);
        if($source===false)throw new RuntimeException('Cannot read language payload.');
        token_get_all($source,TOKEN_PARSE);
    } catch (Throwable) {
        throw new RuntimeException('PHP lint failed: '.$relative);
    }
}
$files = [
    'database/migrations/2026_12_30_000001_add_language_preference_to_sales_settings.php' => '131a8e4dc27fa102c2fdc0b4b7c2de3c09551ed187d1826808a80e602ae074b0',
    'app/Services/SalesAssistant/LanguagePolicy.php' => '4de55ca02971371f33c51bf81731c4b064791381d5018f053dbfffc82843d3bd',
    'app/Services/SalesAssistant/CustomerMessages.php' => '451dcf45efc7752d5bc5e883be560cfa78f828b790e529c53a915443582b45d8',
    'app/Http/Controllers/SalesAssistant/DashboardController.php' => '0149227b303d360547d639fa1659114f76361ff1a56827b9d113877526a67743',
    'app/Jobs/SalesAssistant/ProcessConversation.php' => '7edba1b8ddd3065392c2d396d723b3bd65db2aebb5687e82b7ff962c4d74431c',
    'app/Models/SalesAssistant/Settings.php' => '539bb03d9dd22f7788201e6f0e96c6691c7358ab06bc0e1d27ad88f3b3d4fc91',
    'app/Services/SalesAssistant/Assistant.php' => '77136d2b1c977a9be30e980ee63e82942bd0e5a9e4df71ab1010254969e3c235',
    'app/Services/SalesAssistant/Commerce.php' => '2818fd0995c7f5e5a3a7e78eff36a16c9d049922c356dceeda988571d38daaf7',
    'app/Services/SalesAssistant/Inbox.php' => '319508ba7f3e88ddba86ce1ecb73317cd12646dff852d6dea97a02985ad98842',
    'app/Services/SalesAssistant/Payments.php' => 'a345120a63f5a18a2362aab253a173c4de3aabccb5e7ab9f4cf801277a883702',
    'app/Services/SalesAssistant/Providers/MockAiProvider.php' => 'a66caedf91250ced66758b2c9217aeee3a7f7f1ea738639621229c1c29ec88b6',
    'app/Services/SalesAssistant/Tools.php' => 'f506e02bcc0b6942d4a812e974fb6046df3b385edc18c24cd2e63896c1647960',
    'app/Services/SalesAssistant/Transport.php' => 'cce2ca87bf5bfde45e5e0a0652f053f80db2251bfba1034f8e199505579460ae',
    'resources/views/sales-assistant/settings.blade.php' => '05339977e6927a107271c27d8070d973d02d39fff6f22c3f5f13f2e6eea10184',
    'app/Services/AccountAssistantLanguage.php' => '65270ca66da8f71b4e986d4d1dc0f9e15f59c13dd238c8d16a297f697f95c8ef',
    'app/Services/AccountBusinessIntents.php' => '3da75dea196651af3a745656f5ed60420f26708bccff2533dd87dd20d6f92242',
    'app/Services/ProductCreationConversation.php' => '58fa1bcc80a8765362ee74923d360bfc5fc7b1af41b7589ecb3911b0c8f2a384',
    'app/Http/Controllers/HaloAssistantController.php' => 'd9e1bfc6c1085ef326be36e405fa1f346c1dccf076fd3e10512598f7e9d08b68',
    'app/Http/Controllers/WhatsApp/WhatsAppWebhookController.php' => '74aeb29a7daed36b0d4dd3401ebc1492c6ecee2747a6960de1e9e0001be468fc',
    'resources/views/partials/account-ai-language.blade.php' => '52f0afd60ef10ac7a7dde70d8d5445fe8b8cec71243ab62601b632b94587b8ee',
    'resources/views/partials/dashboard-assistant.blade.php' => 'b7364440809a9bed20a32ede824de3ab5110546ef9c4eb1ca8c2b63ae938a615',
    'resources/views/pages/halo-ai.blade.php' => 'cf01ea45a755b0a0cf5517b3ec8a7d38a8a3ee707892775d8f7030850b72d638',
    'resources/views/layouts/workspace.blade.php' => 'a0d7a05d8562f8f6c9d1d7370f15af20092a8b15dd7275fd9b6e7682808d112b',
    'public/js/halo-ai.js' => '1c67eaf058288ef2ca2612e6dc365b78b3201658ea90d835224c67c8171e9e6d',
    'routes/web.php' => '97b97b4c0f485141a9f2ac3333dd83391c55cdb87db54464f91b6a85402c489d',
];
$baselines = [
    'database/migrations/2026_12_30_000001_add_language_preference_to_sales_settings.php' => ['131a8e4dc27fa102c2fdc0b4b7c2de3c09551ed187d1826808a80e602ae074b0'],
    'app/Services/SalesAssistant/LanguagePolicy.php' => ['33a887887202b85ce3a99b06f274f1698a04e16676b854a730037f58fe2b1fea'],
    'app/Services/SalesAssistant/CustomerMessages.php' => ['451dcf45efc7752d5bc5e883be560cfa78f828b790e529c53a915443582b45d8'],
    'app/Http/Controllers/SalesAssistant/DashboardController.php' => ['3039f27f38ee61c3b39c35ae155db4265baa84c78b022378d370d30011681f34', '0149227b303d360547d639fa1659114f76361ff1a56827b9d113877526a67743'],
    'app/Jobs/SalesAssistant/ProcessConversation.php' => ['5ccd84474b63f57ea40dd2fd8b0476388093ee367b6d5e880303a67b4f0a3da6', '7edba1b8ddd3065392c2d396d723b3bd65db2aebb5687e82b7ff962c4d74431c'],
    'app/Models/SalesAssistant/Settings.php' => ['fd9dab9ee305d70e2c0292d77f041387b3d200ddbb12ab894507b15f4a10cfbc', '539bb03d9dd22f7788201e6f0e96c6691c7358ab06bc0e1d27ad88f3b3d4fc91'],
    'app/Services/SalesAssistant/Assistant.php' => ['1f82f32ab9167d50449a04c7c1e6c3f4b9d13579e98d6c0f1b5075d0675cce7d', '77136d2b1c977a9be30e980ee63e82942bd0e5a9e4df71ab1010254969e3c235'],
    'app/Services/SalesAssistant/Commerce.php' => ['6276a65adbd719001e6b833f9925488be7db759330888551aea1891d9df31c41', '2818fd0995c7f5e5a3a7e78eff36a16c9d049922c356dceeda988571d38daaf7'],
    'app/Services/SalesAssistant/Inbox.php' => ['e162df61d3cb1032ca09e1c4eab2b599ef3c140c68a2a92f2c975883f70407c6', '319508ba7f3e88ddba86ce1ecb73317cd12646dff852d6dea97a02985ad98842'],
    'app/Services/SalesAssistant/Payments.php' => ['b298b5770fc7401e084aa7fa19119f966a4fd4d9dd6081665d51698d5c3d2c0d', 'a345120a63f5a18a2362aab253a173c4de3aabccb5e7ab9f4cf801277a883702'],
    'app/Services/SalesAssistant/Providers/MockAiProvider.php' => ['84409e46c26e183a3211cbcc9251af7a2ee3b93204a391e34baec538ff20d8d8', 'a66caedf91250ced66758b2c9217aeee3a7f7f1ea738639621229c1c29ec88b6'],
    'app/Services/SalesAssistant/Tools.php' => ['30acb4b285bb2a63167534b417365cf70c020435d64fc95bc5c60ebb5d7e6aef', 'f506e02bcc0b6942d4a812e974fb6046df3b385edc18c24cd2e63896c1647960'],
    'app/Services/SalesAssistant/Transport.php' => ['4cfdc947c8e8456f4f0af207947e6d56f578c8d784d6e24f9098cb3595c4dfe7', 'cce2ca87bf5bfde45e5e0a0652f053f80db2251bfba1034f8e199505579460ae'],
    'resources/views/sales-assistant/settings.blade.php' => ['c545c877c3ea3cefcc1d5123b47fe8e69286d0229e0ffe60336e6d1e5424c5fa', '05339977e6927a107271c27d8070d973d02d39fff6f22c3f5f13f2e6eea10184'],
    'app/Services/AccountBusinessIntents.php' => ['efe17d2b99415f99f1eb625e49c6861db443c70e86a58d32da051f80c066f6f1', '68d8c308904fd7e2c3857d3a4e636d37ca05d77b1d87bfc094477a3245255de6'],
    'app/Services/ProductCreationConversation.php' => ['65ecb5f3ccd91bebec3cdc61456b621baf572225990986cc00884907dd773cf3'],
    'app/Http/Controllers/HaloAssistantController.php' => ['e4d455733ded566c89fcd7924e366adcdbf344c304eabcbe877e3ee329c4b01d', '9be746ce7b4b13a5349d72f4cd099136fdc98552386111bca760f0730d55cdf9', 'a937387883abe7a6d47b5461d876c4be75a43ebebca3cda309d80a43de698a60'],
    'app/Http/Controllers/WhatsApp/WhatsAppWebhookController.php' => ['3b2fef3f6cf5d2d31fc0e6622543383805225d3c3a40ec386e6770ad75f32f02'],
    'resources/views/partials/dashboard-assistant.blade.php' => ['e356885106aeeaa8790d3caf480c460ef3026c1cafdd7b7768a702dea72a7001'],
    'resources/views/pages/halo-ai.blade.php' => ['7930656ee8efb5d2f00c670027b5911d1a2c9f3ec3a5ad02478dd0543b371f85'],
    'resources/views/layouts/workspace.blade.php' => ['6789ff7207b1d479e3ad2e0986c3cc24ea501b5f8f2f0cfd7bd16ce192d499ee'],
    'public/js/halo-ai.js' => ['51d75c9e0f8b87351a112b1c8e35960e43fccc5547425499a98f350e96c732db'],
    'routes/web.php' => ['cac879aa0283b94610e033935dcf210cbb0b57aed7d145ceaea0ac136812690b'],
];
$requiredExisting = ['app/Http/Controllers/SalesAssistant/DashboardController.php', 'app/Jobs/SalesAssistant/ProcessConversation.php', 'app/Models/SalesAssistant/Settings.php', 'app/Services/SalesAssistant/Assistant.php', 'app/Services/SalesAssistant/Commerce.php', 'app/Services/SalesAssistant/Inbox.php', 'app/Services/SalesAssistant/Payments.php', 'app/Services/SalesAssistant/Providers/MockAiProvider.php', 'app/Services/SalesAssistant/Tools.php', 'app/Services/SalesAssistant/Transport.php', 'resources/views/sales-assistant/settings.blade.php', 'app/Services/ProductCreationConversation.php', 'app/Http/Controllers/HaloAssistantController.php', 'app/Http/Controllers/WhatsApp/WhatsAppWebhookController.php', 'resources/views/partials/dashboard-assistant.blade.php', 'resources/views/pages/halo-ai.blade.php', 'resources/views/layouts/workspace.blade.php', 'public/js/halo-ai.js', 'routes/web.php'];
$dependencies = [
    'app/Models/User.php' => 'd817e4ffb62094debb071bd9bc4d7daacfc01f8179a75e36a07f297d04462237',
    'app/Models/Plan.php' => 'fa397d0281ffde8315896bdc2f5ca45038a2c7dd1503d0d36b14736a03422dce',
    'app/Models/Product.php' => 'ab7eeaa4e6569e5d209294f174d23d2b3bc4dbfa61a0ac2961b7840adfeb822e',
    'app/Models/Order.php' => '1cbbc6c9f854ac8513bd8421a0823d0ea26990bb207f717a665e6f25f1837543',
    'app/Models/OrderItem.php' => 'ce700172a3c17b809084b188a724398cbabb89cfaf7e15617f743bf2df1a5a72',
    'app/Models/SalesAssistant/Connection.php' => '98225ca98e1c04da0fdc823a376dd440bc891e10a42722788bbb944362f5b78e',
    'app/Models/SalesAssistant/Conversation.php' => '18aed6bfef794b36c11af2adec77595bbfc1e32c8488f48799b0a858792daaf1',
    'app/Models/SalesAssistant/Message.php' => '2512392cf0f8b0ca378a8afabb9c89c3b083a083235ff9d90673f0fb7c2deb8c',
    'app/Models/SalesAssistant/Cart.php' => 'c3f2c581697fa4e7fd580534ba0cc53025cb6d07b088391af4f9e79d1bf06c00',
    'app/Services/SalesAssistant/Access.php' => '69346cb670de718bb55913fe5bbccd8bf039a8add3146139edfab2e0ca68d0d0',
    'app/Services/SalesAssistant/UsageMeter.php' => '2acc1fe79e29df42bdb9c6b5bf60bb855110f07da9691204c0f1229f0d5a8a09',
    'app/Services/SalesAssistant/ConversationControl.php' => 'd5cacd747fd5fd84579ae07ba8c7129f68c8ff8751b242f8bd4a8ebbafe42b34',
    'app/Services/SalesAssistant/Providers/OpenAiProvider.php' => '9db778776d56ec7d39ad1e646efcc5fa9c625e27fc5eb0c016fa4e42d169cf4d',
    'app/Services/SalesAssistant/Providers/PaystackProvider.php' => '9158ae83d6674afba24ff8b3586674e141aad482fa9ea3be8c6cf45b0d281eb0',
    'app/Services/PaystackService.php' => 'f39e49064efc0c84754d7d15255f9239c46fa9baf0c133c94e7bde109dabd0e3',
    'app/Services/PaystackPaymentProcessor.php' => 'fe00bdd8056f9972b9095f4efbf436f564c84f86e6791c8faa1e69784991e869',
    'app/Console/Commands/SalesWork.php' => 'e533167c1bdda436cdf0b0e5917bfee9ce0d36cae84d7762004cb2296e41c492',
    'config/sales_assistant.php' => '2fdeb706362dc5bf38ae4951b5d6d95a244476c5cc1957afba9832e2fbb6abd1',
    'routes/sales_assistant.php' => 'c08e57052674de2d76b0959c18f223292f67eaa78f6f83a6bb3fc33155e4a0f8',
    'app/Models/HaloAssistantMessage.php' => '6fe87674f17792d78a35d9ea47354a5623baf046586566260ff00c5f8f35cbfd',
    'app/Models/HaloAssistantAction.php' => 'a821d5a86674601b46db1df109fc6a5ca3d2ebc1faf8184103b75aa2c729942c',
    'app/Models/WhatsAppConversation.php' => 'af884010b0b4600c9a2f1ed6e776c4bf857b1e4bd1e1c847ec639a6980cacfd3',
    'app/Services/WhatsAppService.php' => 'ae13365a894638472ed519bda63f4f9ed747c3b86269812ecc9a64764a5a7b5e',
    'app/Http/Middleware/RequirePlanFeature.php' => '156cc01431afee8e2041a1a3881b1954530cb5a3c53c90a0c423edc2cde1b967',
];

function aiLanguageSettings(): array
{
    return Illuminate\Support\Facades\DB::table('sales_settings')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
}

function aiLanguageVerifySettings(array $before, bool $migrated): void
{
    $after = aiLanguageSettings();
    if (count($before) !== count($after)) throw new RuntimeException('The business settings row count changed during deployment.');
    foreach ($before as $index => $row) {
        $expected = $migrated ? (($row['tone'] ?? null) === 'pidgin' ? 'pcm' : 'en') : $row['language_preference'];
        if (($after[$index]['language_preference'] ?? null) !== $expected) throw new RuntimeException('Language migration verification failed.');
        $comparable = $after[$index];
        if ($migrated) unset($comparable['language_preference']);
        if ($comparable !== $row) throw new RuntimeException('Existing business settings changed during deployment.');
    }
}

$lock = null; $worker = null; $workerHeld = false; $backup = null;
$kernel = null; $app = null; $ownsMaintenance = false; $migrationStarted = false;
$published = []; $originals = [];
$exitCode = 0;
$migration = 'database/migrations/2026_12_30_000001_add_language_preference_to_sales_settings.php';
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) throw new RuntimeException('Use PHP 8.2+: apply-ai-language.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    $release = realpath($argv[1]); $payload = realpath($argv[2]);
    if (!$release || !$payload || $release === $payload || !is_file($release.'/artisan') || !is_file($release.'/vendor/autoload.php') || !is_file($release.'/.env') || !is_dir($release.'/storage')) throw new RuntimeException('The existing Laravel app and separate prepared payload are required.');
    if (!is_link($release.'/../public_html') || realpath($release.'/../public_html') !== $release.'/public') throw new RuntimeException('public_html does not point to this release public directory.');
    foreach ($dependencies as $relative => $expected) {
        aiLanguageDirectories($release, $relative);
        if (is_link($release.'/'.$relative) || !is_file($release.'/'.$relative) || hash_file('sha256', $release.'/'.$relative) !== $expected) throw new RuntimeException('A language ownership, provider or worker dependency needs review: '.$relative);
    }
    $backupRoot = $argv[3] ?? rtrim((string) getenv('HOME'), '/').'/halo-deployment-backups';
    if (is_link($backupRoot) || (!is_dir($backupRoot) && !mkdir($backupRoot, 0700, true))) throw new RuntimeException('A private backup directory is required.');
    $backupRoot = realpath($backupRoot);
    if (!$backupRoot || str_starts_with($backupRoot.'/', $release.'/') || str_starts_with($backupRoot.'/', $payload.'/') || !chmod($backupRoot, 0700)) throw new RuntimeException('Backups must be private and outside the app and payload.');
    $lockPath = $backupRoot.'/.contactless-deploy.lock';
    if (is_link($lockPath)) throw new RuntimeException('The deployment lock needs review.');
    $lock = fopen($lockPath, 'c');
    if (!$lock || !chmod($lockPath, 0600) || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another MyGee deployment is running.');
    $allCurrent = true;
    foreach ($files as $relative => $expected) {
        aiLanguageDirectories($release, $relative); aiLanguageDirectories($payload, $relative);
        if (is_link($payload.'/'.$relative) || !is_file($payload.'/'.$relative) || hash_file('sha256', $payload.'/'.$relative) !== $expected) throw new RuntimeException('Payload checksum failed: '.$relative);
        $destination = $release.'/'.$relative;
        if (is_link($destination) || (file_exists($destination) && !is_file($destination))) throw new RuntimeException('A destination file needs review: '.$relative);
        if (is_file($destination)) {
            $current = hash_file('sha256', $destination);
            if (!in_array($current, array_merge($baselines[$relative] ?? [], [$expected]), true)) throw new RuntimeException('Existing server edits must be reviewed: '.$relative);
            $originals[$relative] = ['sha256' => $current, 'mode' => fileperms($destination) & 0777];
        } else {
            if (in_array($relative, $requiredExisting, true)) throw new RuntimeException('An existing language runtime file is missing: '.$relative);
            $originals[$relative] = null;
        }
        aiLanguageLint($payload.'/'.$relative, $relative);
        if (($originals[$relative]['sha256'] ?? null) !== $expected) $allCurrent = false;
    }
    $identity = aiLanguageRuntime($release);
    chdir($release); require $release.'/vendor/autoload.php';
    $app = require $release.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
    if (!Illuminate\Support\Facades\Schema::hasTable('sales_settings') || !Illuminate\Support\Facades\Schema::hasTable('migrations')) throw new RuntimeException('Install the existing business sales assistant before this language upgrade.');
    $done = Illuminate\Support\Facades\DB::table('migrations')->where('migration', basename($migration, '.php'))->exists();
    $column = Illuminate\Support\Facades\Schema::hasColumn('sales_settings', 'language_preference');
    if ($column && !$done) throw new RuntimeException('The language column exists without its migration record. This partial schema needs review; no column will be dropped or overwritten.');
    if ($done && !$column) throw new RuntimeException('The recorded language migration is missing its column; schema needs review.');
    if ($column && Illuminate\Support\Facades\DB::table('sales_settings')->whereNotIn('language_preference', ['en','pcm','auto'])->exists()) throw new RuntimeException('Existing language preferences need review.');
    if ($allCurrent && $done) { echo "PASS this exact AI language upgrade is already installed\n"; exit(0); }
    $cacheName = config('cache.default'); $cacheDriver = config('cache.stores.'.$cacheName.'.driver');
    if (!in_array($cacheDriver, ['database','redis','file','memcached','dynamodb'], true)) throw new RuntimeException('A shared persistent cache is required for the worker lock and restart signal.');
    $worker = Illuminate\Support\Facades\Cache::lock('sales:cron-worker', 300);
    if (!$worker->get()) throw new RuntimeException('An active sales worker is running. Wait three minutes, then rerun this same command.');
    $workerHeld = true;
    if (!$app->isDownForMaintenance()) {
        if ($kernel->call('down', ['--retry' => 60]) !== 0) throw new RuntimeException('Cannot enter brief maintenance mode.');
        $ownsMaintenance = true;
    }
    $backup = $backupRoot.'/ai-language-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) throw new RuntimeException('Cannot create a private language backup.');
    foreach ($originals as $relative => $original) {
        if ($original === null) continue;
        $saved = $backup.'/originals/'.$relative;
        if (!is_dir(dirname($saved)) && !mkdir(dirname($saved), 0700, true)) throw new RuntimeException('Cannot prepare the language backup.');
        if (!copy($release.'/'.$relative, $saved) || !chmod($saved, 0600) || hash_file('sha256', $saved) !== $original['sha256']) throw new RuntimeException('Original language backup failed: '.$relative);
    }
    $settingsBefore = aiLanguageSettings();
    if (file_put_contents($backup.'/settings-before.json', json_encode($settingsBefore, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) throw new RuntimeException('Cannot back up business settings.');
    if (file_put_contents($backup.'/manifest.json', json_encode(['release'=>$release,'files'=>$originals,'identity'=>$identity,'migration_preexisting'=>$done], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) throw new RuntimeException('Cannot save the private language manifest.');
    echo 'PASS private file and settings backup: '.$backup."\n";
    if ($kernel->call('queue:restart') !== 0) throw new RuntimeException('Cannot signal the existing workers to restart.');
    aiLanguagePublish($payload.'/'.$migration, $release.'/'.$migration, 0644, $files[$migration]); $published[] = $migration;
    $migrationStarted = true;
    if ($kernel->call('migrate', ['--path'=>[$migration], '--force'=>true]) !== 0) throw new RuntimeException('The scoped language migration failed.');
    if (!Illuminate\Support\Facades\Schema::hasColumn('sales_settings', 'language_preference') || !Illuminate\Support\Facades\DB::table('migrations')->where('migration', basename($migration, '.php'))->exists()) throw new RuntimeException('The scoped language migration did not complete.');
    aiLanguageVerifySettings($settingsBefore, !$done);
    if (!$worker->isOwnedByCurrentProcess()) throw new RuntimeException('The installer worker lock expired; review is required.');
    foreach ($files as $relative => $expected) {
        if ($relative === $migration) continue;
        $destination = $release.'/'.$relative;
        if (is_link($destination) || ($originals[$relative] === null ? file_exists($destination) : !is_file($destination) || hash_file('sha256', $destination) !== $originals[$relative]['sha256'])) throw new RuntimeException('A runtime file changed during deployment: '.$relative);
        aiLanguagePublish($payload.'/'.$relative, $destination, 0644, $expected); $published[] = $relative;
    }
    if ($kernel->call('view:cache') !== 0) throw new RuntimeException('Blade view compilation failed.');
    if ($kernel->call('route:clear') !== 0) throw new RuntimeException('Cannot refresh route definitions.');
    if ($kernel->call('queue:restart') !== 0) throw new RuntimeException('Cannot signal the updated workers to restart.');
    if (!$worker->isOwnedByCurrentProcess()) throw new RuntimeException('The installer worker lock expired; review is required.');
    foreach ($files as $relative => $expected) if (hash_file('sha256', $release.'/'.$relative) !== $expected) throw new RuntimeException('Installed checksum failed: '.$relative);
    if (aiLanguageRuntime($release) !== $identity) throw new RuntimeException('Runtime identity changed during deployment.');
    aiLanguageVerifySettings($settingsBefore, !$done);
    if ($ownsMaintenance) { if ($kernel->call('up') !== 0) throw new RuntimeException('Cannot leave maintenance mode.'); $ownsMaintenance = false; }
    echo "PASS scoped language migration applied before runtime files\nPASS dashboard, full chat and existing WhatsApp language preferences installed\nPASS business settings, environment, cached configuration, storage and Git HEAD preserved\nPASS Blade views compiled and existing workers signalled to restart\nREADY MyGee business language settings\n";
} catch (Throwable $error) {
    $recoveryFailed = $workerHeld && !$worker->isOwnedByCurrentProcess();
    if (!$recoveryFailed) foreach (array_reverse($published) as $relative) {
        if ($migrationStarted && $relative === $migration) continue;
        try {
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) throw new RuntimeException('A deployed file changed during recovery.');
            if ($originals[$relative] === null) { if (!unlink($destination)) throw new RuntimeException('Cannot remove a new language file.'); }
            else aiLanguagePublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode'], $originals[$relative]['sha256']);
        } catch (Throwable) { $recoveryFailed = true; }
    }
    if ($published && $kernel) { try { if ($kernel->call('view:clear') !== 0 || $kernel->call('route:clear') !== 0 || $kernel->call('queue:restart') !== 0) $recoveryFailed = true; } catch (Throwable) { $recoveryFailed = true; } }
    if ($ownsMaintenance && !$recoveryFailed && $kernel) { try { if ($kernel->call('up') !== 0) $recoveryFailed = true; else $ownsMaintenance = false; } catch (Throwable) { $recoveryFailed = true; } }
    $message = get_class($error) === RuntimeException::class ? $error->getMessage() : 'Deployment failed ('.get_class($error).'); inspect the private application log.';
    fwrite(STDERR, 'STOP: '.$message."\n");
    if ($published) fwrite(STDERR, $recoveryFailed ? "Recovery needs review; maintenance may remain active. Private backup: $backup\n" : "RESTORED preceding runtime files. Additive schema and migration records were retained; no customer data was removed.\n");
    $exitCode = 1;
} finally {
    if ($workerHeld) $worker->release();
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
exit($exitCode);
