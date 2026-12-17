<?php
// CLI-only installer: guarded files, additive schema, scoped migrations and private recovery data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$files = [
    'app/Http/Controllers/Admin/AdminPlanController.php' => 'd182b166a63d68f1936af715c7a93ce0a85321178f05cde1f24e80447d80d717',
    'app/Http/Controllers/Auth/AuthenticatedSessionController.php' => '5c3820be1857255613e570ad2dbf7079c52da150929dee9fa64fff63ad016649',
    'app/Http/Controllers/Auth/RegisteredUserController.php' => '05ecf7ab7565695b8d9d0fa1b2c4a0da843e445a1d780fc6dd8770bf9cacc4a8',
    'app/Http/Controllers/Auth/WhatsAppLoginController.php' => '0e4005c3f3bc2ccedfcfee070985c9093ab90149ad4053a2bc65c46e2739a923',
    'app/Http/Controllers/BookingController.php' => '704ec8f85e565e6abd6523b3925ad6544bbbf470bcd06fe8cf13ee4d93acdbb4',
    'app/Http/Controllers/ContactController.php' => '4ec0d749445f9321fe642d602a37e64cdcdbc300f1bef12f696a7a57fb0e6170',
    'app/Http/Controllers/DashboardController.php' => 'f45ab2a0faaace8527cd54ea44be4ed9f7a569c80ce379da4d1b66662dac7cc5',
    'app/Http/Controllers/OnboardingController.php' => '37961a91e0f9cc56a21ede385b67acbf5f882119439bfe6f39a85861d9800cd4',
    'app/Http/Controllers/OrderController.php' => '754dd9a4030252c7b896a72b8658242de2d815ef957665436a6bbcd6e44f65cd',
    'app/Http/Controllers/PaystackController.php' => '118847b10378cf80ef73b315f5f56226f4553d212f29bc9f5d0cde976409beca',
    'app/Http/Controllers/PlanController.php' => 'f18532a665ff50e58b1fdb0cfe7aaaeba63fc7129bd49e5750dc17ebbde518e7',
    'app/Http/Controllers/ProfileController.php' => '59a68224c50b72e1b85ced5864db5d922f3ac0c5b3e95b9e6f5f676a7b5ed52e',
    'app/Http/Controllers/PublicBookingController.php' => 'c3af4c4f65a8fb7a0ba2a02353171d58b76e8a40c4f25376006a7491249be5ed',
    'app/Http/Controllers/StorefrontController.php' => 'e8bf24c42d721448acc1e18d22682b63304e44c4869bfb7db733fc8b5fea9202',
    'app/Http/Middleware/CompleteOnboarding.php' => '75a8fbd91e2e959dd1ceaa002b56fe53ddcbc4626cf6091393deff21d63e4636',
    'app/Models/Booking.php' => '6737496cc049dbb045ac79bca874117195d3b83857696ae6fe80325339f151f1',
    'app/Models/BookingService.php' => '64deffe355ba5529119ac2086d552e8328d39e0df829662d37f32acd9419f7db',
    'app/Models/Plan.php' => 'e9d9b0cf507784c4a45bfda085eeafa6d54fb78c4f97a1b2dea5c2a59d34ae8b',
    'app/Models/Profile.php' => 'e01656db4f227e4c625f2ec68080d82653b51507d6be04366f57f968e7642ea6',
    'app/Models/User.php' => '7ba1c036a1009216318e66f519c1c41aeb677ea81aefef8256cee51495e4f482',
    'app/Services/BookingAvailability.php' => 'c04efca1036fcaa32fc04b0688762019dd0c52f2bacfcc57f41814c1987bc6e0',
    'app/Services/BookingServiceManager.php' => 'a6d63c87501efa32ac68ba3fb058b4c8b7d9e78a559d67989401a94cf3519372',
    'app/Services/PaystackPaymentProcessor.php' => '075fbd52e07ebefc62bfcbe02b104f49da94fbd811df7e74ee800095d89616e7',
    'bootstrap/app.php' => '3acfb6412bb91895abdcdbc17d7f6becb8ec41a055a3f7a220505b226070aa08',
    'database/migrations/2026_12_17_000100_add_guided_onboarding_to_users.php' => '7eba41943dcd7b3be78246f74dc5f3f9d9d13fd250d32b396e8b6d5b991837ff',
    'database/migrations/2026_12_17_000200_create_booking_tables.php' => '26374554f66e7eafbe44288c10294432ec4a83bfb48cc694f5f800733b26b94a',
    'database/migrations/2026_12_17_100100_refine_free_and_paid_plan_features.php' => '47698946970592db9b3bd1a96dfa048e71638b26f0de8bf3d2b75a1206967920',
    'public/css/bookings.css' => '5dc28c3ed6bec696386568abca66ed64cc270ba7f85747676769bbdd567ff06d',
    'public/css/dashboard.css' => '7686e436b0fce1b458daa3d272913b89f67c4d093b4bcde5039be3b3f95512a9',
    'public/css/onboarding-workspace.css' => '401e00bf6a6e5c746907c9fe9c58bcb822f4a4cbd7d5fe770a789476136740de',
    'public/css/public-profile.css' => '6ec5cc6ec71638d90b2d4ce9d2583c0bbb79d70794ad9a0faeb96d5c25202c45',
    'public/css/workspace-pages.css' => '85d293355fdd0e58999d93b1a8fd01ce696feb6ac66aee1a2e371582403bf0e8',
    'public/js/dashboard.js' => '1525c9709c909257ea28fc016ad0bb1db1ff7de84d87b571559e502b7eea50f6',
    'public/js/onboarding-workspace.js' => '4b899a5d9f2ee08214dc51ddebce0b2f8e120ba4b7d3c4c3d46bc9279d057b71',
    'public/js/public-profile.js' => 'b5561f434f1d22ffe672f47f75e7b0dcf02ed04c8c59a3b724cc461a005f2bc5',
    'public/js/workspace-pages.js' => '13b4078d9289112f5f36e958ad16f6fc42c381cc4786dfa3e4306746e74fc5c7',
    'resources/views/bookings/index.blade.php' => '5c0e23e4b3e996a793d306673f698dbc4d52b8d749f7191f561a0359c0e7f57d',
    'resources/views/bookings/public-index.blade.php' => '0e820bd40fb993ff1abe769ece3b040c9259e1a1f2a005cae4d4c5ef101475aa',
    'resources/views/bookings/public-layout.blade.php' => '0ac442a006b8f4fd5cb32ec02959e056f7e5a57b22186dd99ebe23df3dac0d28',
    'resources/views/bookings/public-show.blade.php' => '9416b13782a75c6237ab9a1a32f1019036ba00715ac6ec988fd3c7b7956f5e4e',
    'resources/views/bookings/service-fields.blade.php' => '33a2b4b72cd8eb0b2e41caba6b9819f1301cd5ae6bbabda4a5ea7bdf3c9885d1',
    'resources/views/layouts/dashboard.blade.php' => 'bad72b9eaa38c3a208be6dc5c626bf4351e5d51cda929f0df06587a94cd730ad',
    'resources/views/layouts/onboarding.blade.php' => 'fd89f8683be0c4769fc731de89364a23f102078d6746a2546407535f6a3da013',
    'resources/views/layouts/workspace.blade.php' => '6789ff7207b1d479e3ad2e0986c3cc24ea501b5f8f2f0cfd7bd16ce192d499ee',
    'resources/views/pages/admin-plans.blade.php' => '064051a212454dd81623d51f22131aedbeb0360f49f4391ef42456bc4bf10083',
    'resources/views/pages/commerce.blade.php' => 'd01f547b1ad77014a3c34d21f0988ac9273c143c91ece7439c9ea4a287ac16db',
    'resources/views/pages/dashboard.blade.php' => '4f0c9b6b966b53a56fa7b505fe045e7c5cefa685513cfcc53220f92102a8ed7e',
    'resources/views/pages/halo-ai.blade.php' => '7930656ee8efb5d2f00c670027b5911d1a2c9f3ec3a5ad02478dd0543b371f85',
    'resources/views/pages/maya.blade.php' => '543747bc833d48e23cc62a9894c9d6fa2d208945a283ef3afc1e8baeabc1e855',
    'resources/views/pages/onboarding-booking.blade.php' => '4d533182d2f029351354a8dff0561fb6ea07f02935a86f0c9283502543fcb986',
    'resources/views/pages/onboarding-business.blade.php' => '9d8f6365c5a044dcf6162177dbff20526cb4c2b9de4585c901715c205b38e422',
    'resources/views/pages/onboarding-plans.blade.php' => '4525d866a7a4607c0f0f14fa8fbef0ba82203304dda93364179ca50234a72615',
    'resources/views/pages/onboarding-ready.blade.php' => 'afad3a6110d71a47abc7fb2d6a2445dd9d65fef328fbe24e8450d34b65744dbc',
    'resources/views/pages/onboarding-store.blade.php' => 'dc7f9e17412fdfff93e117a96dc85673592ba4ebb4196efd5b2ed4688ac3c516',
    'resources/views/pages/onboarding.blade.php' => 'c06fbda0b99212fd2c6add70ce42e8795795fdf05867490d36fdbaacbaf63ce7',
    'resources/views/pages/published.blade.php' => '76d687083f02e661860271e872c79152d4f932ecb1e972b8299883108978b73c',
    'resources/views/pages/whatsapp-ai.blade.php' => '269881727c556bb0c89f7c5515f913a7882f5ad3fae8f14884a6e10bce57a7f9',
    'resources/views/partials/dashboard-assistant.blade.php' => 'e356885106aeeaa8790d3caf480c460ef3026c1cafdd7b7768a702dea72a7001',
    'resources/views/partials/onboarding-icon.blade.php' => '6da34aeb9077d8dfa3336491f76fe0e7770afc49cc160d355d13b775b3a13770',
    'resources/views/partials/onboarding-preview.blade.php' => '270afec4fb12cf533ac52d567c4464b967d33f3532b34c3030ce12316d010c77',
    'resources/views/partials/profile-bookings.blade.php' => '91039123f4ffd36baaa8b3a3a6d2cb25fd75dbb51317d52ce0b508fd82b6f621',
    'resources/views/partials/public-profile-icon.blade.php' => '6761963c54772733d709da320eeb5b31e4dcd7daff0a0ff41cfe60b006575dc4',
    'resources/views/partials/workspace-icon.blade.php' => '775973c623d70bfaaeb999e1537e9455b2f977dc2425cfecc12f9dacc8d016e1',
    'routes/sales_assistant.php' => 'c08e57052674de2d76b0959c18f223292f67eaa78f6f83a6bb3fc33155e4a0f8',
    'routes/web.php' => 'f8bc1c953693650b588d265ce8c4fa965c7ee75a93006772019c4f80ffe31169',
];
$baselines = [
    'app/Http/Controllers/Admin/AdminPlanController.php' => ['40097b6c9534f77926375199d859c4c8d860024b64cce0714f21da01b3188f21'],
    'app/Http/Controllers/Auth/AuthenticatedSessionController.php' => ['4e5382ca4bf8befe1dbce8a2758694d2faaaab7edefea551040ea5c93db3816b'],
    'app/Http/Controllers/Auth/RegisteredUserController.php' => ['4011702808bdd94fea375fea657e1aae5323caafc8a0a5518a8767e13518114e'],
    'app/Http/Controllers/Auth/WhatsAppLoginController.php' => ['d84e561d1028b2a4e3afeb7fc07b13c819800206ea17c2da771b57db4d57288a'],
    'app/Http/Controllers/ContactController.php' => ['d2ba51ab935f6784684106282c61fcd2296c0cbe07355556fcc69d193cbf81dc'],
    'app/Http/Controllers/DashboardController.php' => ['0dc7a21eebd87bafdcde4d35a35155390a89ead2de4fd01c31c8b7ba4f52694c', 'f45ab2a0faaace8527cd54ea44be4ed9f7a569c80ce379da4d1b66662dac7cc5'],
    'app/Http/Controllers/OnboardingController.php' => ['d91c77ba8e7fc6ed248ba1a79d2fc45780877a7095ceb6d963bbfff105253f4f', '2e587f3dd9fc9c3c3f92977a0e95db4b3aa9a23c1521032871187f4f258c2357'],
    'app/Http/Controllers/OrderController.php' => ['783fe22ac902aa5ecb8c6d30912e98820f603b462b8960852dacd7a785825a48'],
    'app/Http/Controllers/PaystackController.php' => ['8c7e5feb328a1078991057cdf20823babc0f77f004370641ceb8cb481df67b8b'],
    'app/Http/Controllers/PlanController.php' => ['5b0fd63bdfffd40e3fdb1994d66d47a91dff968660e0477390670b94cf5aa74d', '855f9c9bc6365529750bbbb6cb16e3cfc9a9363ca95cb579b2592d8ad4b062f5'],
    'app/Http/Controllers/ProfileController.php' => ['291d58362a36fa1868e2d0d130e1e5487053f53fc0f496e67725595e6c5b6c53', '30fcd1083c310833533bfa1968b078e5475c32e9a0bc70b811afa036548504fb'],
    'app/Http/Controllers/StorefrontController.php' => ['5187bf7892b94c32dfec3fd877ed592f83c5802aedf8b4274b2b13aee43346a5'],
    'app/Models/Plan.php' => ['09bc8b8ad4dd452e0848139a2be8a565b52dd881163c1f09bcd728d52a93e631'],
    'app/Models/Profile.php' => ['b31c013e4e3911f4764f5015cdece8abc6098c604ad6efb41edf5af509a4cf30'],
    'app/Models/User.php' => ['763672f975baa85ca2a3bf3503acd79ca68822829558a33d52b310661c428322'],
    'app/Services/PaystackPaymentProcessor.php' => ['1dba015eb12df549aa42eed126e8853f39e1b2c2d55d6f9c2df9218fc764ba92'],
    'bootstrap/app.php' => ['3c3d466cb38af5b30c4ae4b9f7ae8079cdf78746a37cfd725fec59aae91d302d'],
    'public/css/dashboard.css' => ['7686e436b0fce1b458daa3d272913b89f67c4d093b4bcde5039be3b3f95512a9'],
    'public/css/public-profile.css' => ['6ec5cc6ec71638d90b2d4ce9d2583c0bbb79d70794ad9a0faeb96d5c25202c45'],
    'public/css/workspace-pages.css' => ['85d293355fdd0e58999d93b1a8fd01ce696feb6ac66aee1a2e371582403bf0e8'],
    'public/js/dashboard.js' => ['1525c9709c909257ea28fc016ad0bb1db1ff7de84d87b571559e502b7eea50f6'],
    'public/js/public-profile.js' => ['a6fd21dde90573d22ccc4f474f18c16965c9045723b1b6c5c26463c14c7a25b0'],
    'public/js/workspace-pages.js' => ['13b4078d9289112f5f36e958ad16f6fc42c381cc4786dfa3e4306746e74fc5c7'],
    'resources/views/layouts/dashboard.blade.php' => ['bad72b9eaa38c3a208be6dc5c626bf4351e5d51cda929f0df06587a94cd730ad', 'f43329871b67561da4d0af2f2a61db6428ae72089247bcfd69cf07e7fb88935a'],
    'resources/views/layouts/workspace.blade.php' => ['965e3207f198dea90a50ae6bf434cce145156d2c569bf3b71c698288ad6d14fb', 'c17fd07802cb1759c96a7dcaad7fe0b8be7925ab2f8dafad2e3df7620642b5ee'],
    'resources/views/pages/admin-plans.blade.php' => ['0e919a82ddef4c6374428032b9c3888cf2c2b433d7dcd2297aac99df0c7a4e1b'],
    'resources/views/pages/commerce.blade.php' => ['3ca9451d8e89f0197c5bb2b0d02755fb2df92c43922e4c089ceae4825af30b45', 'd01f547b1ad77014a3c34d21f0988ac9273c143c91ece7439c9ea4a287ac16db'],
    'resources/views/pages/dashboard.blade.php' => ['4f0c9b6b966b53a56fa7b505fe045e7c5cefa685513cfcc53220f92102a8ed7e', 'b6c24dadd4f500243eda33a3d9265ebfa5557ead7c5474832133796ae575d4fa'],
    'resources/views/pages/halo-ai.blade.php' => ['7930656ee8efb5d2f00c670027b5911d1a2c9f3ec3a5ad02478dd0543b371f85', '799988ed3b4939ba8db2234a4cab342263499dcfdf62de4b02df958c87b06076'],
    'resources/views/pages/maya.blade.php' => ['3720874f1297320a431f62432013ffedf7cdad47b4d1e7d052d93859ce6686b1', 'f4dc6fc148f3e1ac0b91825ac29656273100bec7194ae615cae0cbfce1f878ca'],
    'resources/views/pages/onboarding.blade.php' => ['370427db1176b562fcc6a1ca2d6b551fca6850a1489970905d53f312ed6c360f'],
    'resources/views/pages/published.blade.php' => ['76d687083f02e661860271e872c79152d4f932ecb1e972b8299883108978b73c', 'ac3618f9bc3366ef5a777527a925aae63022a296c17b849c7550d15b8fb754c0'],
    'resources/views/pages/whatsapp-ai.blade.php' => ['269881727c556bb0c89f7c5515f913a7882f5ad3fae8f14884a6e10bce57a7f9', '5c7b3c818f65ded8651305b3ef962adad011a0f65fbccbfbb7043e08384dec05'],
    'resources/views/partials/dashboard-assistant.blade.php' => ['e356885106aeeaa8790d3caf480c460ef3026c1cafdd7b7768a702dea72a7001'],
    'resources/views/partials/public-profile-icon.blade.php' => ['6761963c54772733d709da320eeb5b31e4dcd7daff0a0ff41cfe60b006575dc4'],
    'resources/views/partials/workspace-icon.blade.php' => ['d402d7cf5da9b4a1c188aa9c771a7706b508f8ebb88de4908be991d2187f5b22'],
    'routes/sales_assistant.php' => ['2c3f8772d848457cebe7cb6b319c3dcfc8f8b056d3858dbffb359e6c165a611b'],
    'routes/web.php' => ['6521024e80365215117d966829662834b5c367828f599d8de3f4a12857db59df'],
];
$requiredExisting = ['app/Http/Controllers/Admin/AdminPlanController.php', 'app/Http/Controllers/Auth/AuthenticatedSessionController.php', 'app/Http/Controllers/Auth/RegisteredUserController.php', 'app/Http/Controllers/Auth/WhatsAppLoginController.php', 'app/Http/Controllers/ContactController.php', 'app/Http/Controllers/DashboardController.php', 'app/Http/Controllers/OnboardingController.php', 'app/Http/Controllers/OrderController.php', 'app/Http/Controllers/PaystackController.php', 'app/Http/Controllers/PlanController.php', 'app/Http/Controllers/ProfileController.php', 'app/Http/Controllers/StorefrontController.php', 'app/Models/Plan.php', 'app/Models/Profile.php', 'app/Models/User.php', 'app/Services/PaystackPaymentProcessor.php', 'bootstrap/app.php', 'resources/views/layouts/dashboard.blade.php', 'resources/views/pages/admin-plans.blade.php', 'resources/views/pages/commerce.blade.php', 'resources/views/pages/halo-ai.blade.php', 'resources/views/pages/maya.blade.php', 'resources/views/pages/onboarding.blade.php', 'resources/views/pages/published.blade.php', 'routes/sales_assistant.php', 'routes/web.php'];
$migrations = ['database/migrations/2026_12_17_000100_add_guided_onboarding_to_users.php', 'database/migrations/2026_12_17_000200_create_booking_tables.php', 'database/migrations/2026_12_17_100100_refine_free_and_paid_plan_features.php'];

function guidedPublish(string $source, string $destination, int $mode = 0644): void {
    if (!is_dir(dirname($destination)) && !mkdir(dirname($destination),0755,true)) throw new RuntimeException('Cannot create an application directory.');
    $tmp=tempnam(dirname($destination),'.mygee-guided-');
    if ($tmp===false) throw new RuntimeException('Cannot stage a file.');
    try { if(!copy($source,$tmp)||!chmod($tmp,$mode)||!rename($tmp,$destination)) throw new RuntimeException('Cannot publish a file.'); }
    finally {if(is_file($tmp))unlink($tmp);}
}
function guidedIdentity(string $root): array {
    return [hash_file('sha256',$root.'/.env'),is_file($root.'/bootstrap/cache/config.php')?hash_file('sha256',$root.'/bootstrap/cache/config.php'):null,is_link($root.'/storage')?readlink($root.'/storage'):realpath($root.'/storage')];
}
function guidedPlans(): array {return Illuminate\Support\Facades\DB::table('plans')->orderBy('id')->get()->map(fn($row)=>(array)$row)->all();}
function guidedPlanHash(array $rows): string {return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));}
$lock=null;$backup=null;$kernel=null;$application=null;$published=[];$originals=[];$beforePlans=null;$afterPlans=null;$migrationStarted=false;$migrated=false;$wasDown=true;$ownsMaintenance=false;
try {
    if($argc<3||$argc>4||PHP_VERSION_ID<80200)throw new RuntimeException('Use PHP 8.2+: apply-guided-onboarding.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    $root=realpath($argv[1]);$payload=realpath($argv[2]);
    if(!$root||!$payload||!is_file($root.'/artisan')||!is_file($root.'/vendor/autoload.php')||!is_file($root.'/.env'))throw new RuntimeException('The existing Laravel app and prepared payload are required.');
    if(!is_link($root.'/../public_html')||realpath($root.'/../public_html')!==$root.'/public')throw new RuntimeException('public_html does not point to this release public directory.');
    foreach(['public/css/app.css','public/css/branding.css','public/css/site-footer.css','public/css/whatsapp-ai.css','public/js/halo-ai.js','public/js/theme.js','public/js/site-footer.js','resources/views/partials/brand-head.blade.php','resources/views/partials/brand-mark.blade.php','resources/views/partials/site-footer.blade.php'] as $dependency) {
        if(!is_file($root.'/'.$dependency)||!is_readable($root.'/'.$dependency))throw new RuntimeException('Shared dependency missing or unreadable: '.$dependency);
    }
    $backupRoot=$argv[3]??rtrim((string)getenv('HOME'),'/').'/halo-deployment-backups';
    if(is_link($backupRoot)||(!is_dir($backupRoot)&&!mkdir($backupRoot,0700,true)))throw new RuntimeException('A private backup directory is required.');
    $backupRoot=realpath($backupRoot);
    if(!$backupRoot||str_starts_with($backupRoot.'/',$root.'/')||!chmod($backupRoot,0700))throw new RuntimeException('Backups must be private and outside the app.');
    $lockPath=$backupRoot.'/.contactless-deploy.lock';
    if(is_link($lockPath))throw new RuntimeException('Deployment lock needs review.');
    $lock=fopen($lockPath,'c');
    if(!$lock||!chmod($lockPath,0600)||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Another MyGee deployment is running.');
    $allCurrent=true;
    foreach($files as $name=>$hash) {
        if(!is_file($payload.'/'.$name)||is_link($payload.'/'.$name)||hash_file('sha256',$payload.'/'.$name)!==$hash)throw new RuntimeException('Payload checksum failed: '.$name);
        foreach([$root,$payload] as $base) {
            $directory=$base;
            foreach(explode('/',dirname($name)) as $part) {$directory.='/'.$part;if(is_link($directory)||(file_exists($directory)&&!is_dir($directory)))throw new RuntimeException('A deployment directory needs review: '.$name);}
        }
        $path=$root.'/'.$name;
        if(is_link($path)||(file_exists($path)&&!is_file($path)))throw new RuntimeException('A destination file needs review: '.$name);
        if(is_file($path)) {
            $current=hash_file('sha256',$path);
            if(!in_array($current,array_merge($baselines[$name]??[],[$hash]),true))throw new RuntimeException('Existing server edits must be reviewed: '.$name);
            $originals[$name]=['sha256'=>$current,'mode'=>fileperms($path)&0777];
        } else {if(in_array($name,$requiredExisting,true))throw new RuntimeException('Required existing file is missing: '.$name);$originals[$name]=null;}
        if(($originals[$name]['sha256']??null)!==$hash)$allCurrent=false;
    }
    $identity=guidedIdentity($root);chdir($root);require $root.'/vendor/autoload.php';$application=require $root.'/bootstrap/app.php';
    $kernel=$application->make(Illuminate\Contracts\Console\Kernel::class);$kernel->bootstrap();
    $migrationNames=array_map(fn($name)=>basename($name,'.php'),$migrations);
    $done=Illuminate\Support\Facades\DB::table('migrations')->whereIn('migration',$migrationNames)->pluck('migration')->all();
    if($allCurrent&&count($done)===count($migrations)){
        foreach(['booking_services','bookings','booking_slot_reservations'] as $table)if(!Illuminate\Support\Facades\Schema::hasTable($table))throw new RuntimeException('Installed schema needs review.');
        foreach(['plan_selected_at','profile_setup_at','onboarding_completed_at'] as $column)if(!Illuminate\Support\Facades\Schema::hasColumn('users',$column))throw new RuntimeException('Installed user schema needs review.');
        echo "PASS this exact guided onboarding release is already installed\n";exit(0);}
    if(!in_array('2026_12_17_000200_create_booking_tables',$done,true)) {
        foreach(['booking_services','bookings','booking_slot_reservations'] as $table)if(Illuminate\Support\Facades\Schema::hasTable($table))throw new RuntimeException('Existing booking schema needs review before migration.');
    }
    $backup=$backupRoot.'/guided-onboarding-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if(!mkdir($backup,0700))throw new RuntimeException('Cannot create private backup.');
    foreach($originals as $name=>$original) {
        if($original===null)continue;$saved=$backup.'/originals/'.$name;
        if(!is_dir(dirname($saved))&&!mkdir(dirname($saved),0700,true))throw new RuntimeException('Cannot prepare backup.');
        if(!copy($root.'/'.$name,$saved)||!chmod($saved,0600)||hash_file('sha256',$saved)!==$original['sha256'])throw new RuntimeException('Original file backup failed: '.$name);
    }
    $beforePlans=guidedPlans();
    if(file_put_contents($backup.'/plans-before.json',json_encode($beforePlans,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot save the private plan backup.');
    if(file_put_contents($backup.'/manifest.json',json_encode(['release'=>$root,'files'=>$originals,'migrations_preexisting'=>$done],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot save the private backup manifest.');
    echo 'PASS private file and plan backup: '.$backup."\n";
    $wasDown=$application->isDownForMaintenance();
    if(!$wasDown){if($kernel->call('down',['--retry'=>60])!==0)throw new RuntimeException('Cannot enter brief maintenance mode.');$ownsMaintenance=true;}
    // Additive schema is installed before runtime files so no request sees missing columns.
    foreach($migrations as $name){guidedPublish($payload.'/'.$name,$root.'/'.$name);$published[]=$name;}
    $migrationStarted=true;
    if($kernel->call('migrate',['--path'=>$migrations,'--force'=>true])!==0)throw new RuntimeException('Scoped migration failed.');
    $migrated=true;$afterPlans=guidedPlans();
    if(file_put_contents($backup.'/plans-after.json',json_encode($afterPlans,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot record the migrated plan settings.');
    foreach(['booking_services','bookings','booking_slot_reservations'] as $table)if(!Illuminate\Support\Facades\Schema::hasTable($table))throw new RuntimeException('Booking schema verification failed.');
    foreach(['plan_selected_at','profile_setup_at','onboarding_completed_at','onboarding_business_mode','onboarding_product_id','onboarding_booking_service_id'] as $column)if(!Illuminate\Support\Facades\Schema::hasColumn('users',$column))throw new RuntimeException('Onboarding schema verification failed.');
    foreach($files as $name=>$hash) {
        if(in_array($name,$migrations,true))continue;guidedPublish($payload.'/'.$name,$root.'/'.$name);$published[]=$name;
        if(hash_file('sha256',$root.'/'.$name)!==$hash)throw new RuntimeException('Published file checksum failed.');
    }
    if($kernel->call('view:cache')!==0)throw new RuntimeException('Blade view compilation failed.');
    if($kernel->call('route:clear')!==0)throw new RuntimeException('Cannot refresh route definitions.');
    if(guidedIdentity($root)!==$identity)throw new RuntimeException('Runtime identity changed during deployment.');
    if($ownsMaintenance){if($kernel->call('up')!==0)throw new RuntimeException('Cannot leave maintenance mode.');$ownsMaintenance=false;}
    echo "PASS guided onboarding and booking files installed\nPASS only three scoped migrations applied; existing prices preserved\nPASS Blade views compiled and routes refreshed\nPASS environment, cached configuration, storage and Git HEAD preserved\nREADY MyGee guided onboarding and bookings\n";
} catch(Throwable $error) {
    $recoveryFailed=false;
    foreach(array_reverse($published) as $name) {
        // Additive schema and its migration files stay in place; never drop customer data in recovery.
        if($migrationStarted&&in_array($name,$migrations,true))continue;
        try {
            $path=$root.'/'.$name;
            if(is_link($path)||!is_file($path)||hash_file('sha256',$path)!==$files[$name])throw new RuntimeException('A published file changed during recovery.');
            if($originals[$name]===null){if(!unlink($path))throw new RuntimeException('Cannot remove new runtime file.');}
            else guidedPublish($backup.'/originals/'.$name,$path,$originals[$name]['mode']);
        }catch(Throwable){$recoveryFailed=true;}
    }
    if($migrated&&$beforePlans!==null&&$afterPlans!==null) {
        try {
            Illuminate\Support\Facades\DB::transaction(function()use($beforePlans,$afterPlans){
                $current=Illuminate\Support\Facades\DB::table('plans')->orderBy('id')->lockForUpdate()->get()->map(fn($row)=>(array)$row)->all();
                if(guidedPlanHash($current)!==guidedPlanHash($afterPlans))throw new RuntimeException('Plan settings changed during recovery.');
                foreach($beforePlans as $row)Illuminate\Support\Facades\DB::table('plans')->where('id',$row['id'])->update($row);
                // Preserve any newly created free option and every customer record.
                Illuminate\Support\Facades\DB::table('migrations')->where('migration','2026_12_17_100100_refine_free_and_paid_plan_features')->delete();
            });
        }catch(Throwable){$recoveryFailed=true;}
    }
    if($published&&$kernel){try{$kernel->call('view:clear');$kernel->call('route:clear');}catch(Throwable){$recoveryFailed=true;}}
    if($ownsMaintenance&&!$recoveryFailed&&$kernel){try{if($kernel->call('up')!==0)$recoveryFailed=true;}catch(Throwable){$recoveryFailed=true;}}
    fwrite(STDERR,'STOP: '.$error->getMessage()."\n");
    if($published)fwrite(STDERR,$recoveryFailed?"Recovery needs review; maintenance may remain active. Private backup: $backup\n":"RESTORED preceding runtime files. Additive schema and data are preserved; rerun this installer after resolving the reported issue.\n");
    exit(1);
} finally {if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
