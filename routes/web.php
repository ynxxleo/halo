<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminOperationsController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\WhatsAppLoginController;
use App\Http\Controllers\WhatsApp\WhatsAppWebhookController;
use App\Http\Controllers\WhatsApp\WhatsAppDocumentController;
use App\Http\Controllers\ContactlessCardController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardSectionController;
use App\Http\Controllers\HaloAssistantController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicInteractionController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\SubscriberController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\Admin\AdminPlanController;
use App\Http\Controllers\PaystackController;
use App\Http\Controllers\WithdrawalController;
use App\Http\Controllers\ProductCollectionController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/sales_assistant.php';

Route::view('/', 'pages.index')->name('home');
Route::view('/product', 'pages.product')->name('product');
Route::view('/templates', 'pages.templates')->name('templates');
Route::get('/pricing',[PlanController::class,'index'])->name('pricing');
Route::view('/contactless', 'pages.contactless')->name('contactless');
Route::view('/terms', 'pages.legal', [
    'document' => 'terms',
    'title' => 'Terms of Service',
])->name('terms');
Route::view('/legal', 'pages.legal', [
    'document' => 'legal',
    'title' => 'Legal',
])->name('legal');
Route::view('/copyright', 'pages.legal', [
    'document' => 'copyright',
    'title' => 'Copyright',
])->name('copyright');
Route::get('/contact', [ContactController::class,'create'])->name('contact');
Route::post('/contact', [ContactController::class,'store'])->middleware('throttle:5,1')->name('contact.store');
Route::post('/contactless/order', [ContactlessCardController::class,'order'])->name('contactless.order');
Route::get('/webhooks/whatsapp',[WhatsAppWebhookController::class,'verify'])->name('whatsapp.webhook.verify');
Route::post('/webhooks/whatsapp',[WhatsAppWebhookController::class,'receive'])->name('whatsapp.webhook.receive');
Route::post('/webhooks/paystack',[PaystackController::class,'webhook'])->name('paystack.webhook');
Route::get('/payments/paystack/callback',[PaystackController::class,'callback'])->name('paystack.callback');
Route::get('/whatsapp/documents/transactions/{user}',[WhatsAppDocumentController::class,'transactions'])->middleware('signed')->name('whatsapp.transactions');
Route::get('/tap/{uid}', [ContactlessCardController::class,'tap'])->name('card.tap');
Route::get('/h/{slug}', [ProfileController::class,'show'])->name('profile.show');
Route::get('/go/{link}',[PublicInteractionController::class,'link'])->name('links.follow');
Route::post('/h/{profile:slug}/subscribe',[PublicInteractionController::class,'subscribe'])->middleware('throttle:10,1')->name('profile.subscribe');

Route::middleware('guest')->group(function(){
    Route::get('/login',[AuthenticatedSessionController::class,'create'])->name('login');
    Route::post('/login',[AuthenticatedSessionController::class,'store'])->name('login.store');
    Route::get('/login/otp',[AuthenticatedSessionController::class,'otp'])->name('login.otp');
    Route::post('/login/otp',[AuthenticatedSessionController::class,'verifyOtp'])->middleware('throttle:10,1')->name('login.otp.verify');
    Route::post('/login/otp/resend',[AuthenticatedSessionController::class,'resendOtp'])->middleware('throttle:3,1')->name('login.otp.resend');
    Route::get('/login/whatsapp',[WhatsAppLoginController::class,'create'])->name('login.whatsapp');
    Route::post('/login/whatsapp',[WhatsAppLoginController::class,'send'])->middleware('throttle:5,1')->name('login.whatsapp.send');
    Route::get('/login/whatsapp/verify',[WhatsAppLoginController::class,'verifyPage'])->name('login.whatsapp.verify');
    Route::post('/login/whatsapp/verify',[WhatsAppLoginController::class,'verify'])->middleware('throttle:10,1')->name('login.whatsapp.verify.store');
    Route::get('/register',[RegisteredUserController::class,'create'])->name('register');
    Route::post('/register',[RegisteredUserController::class,'store'])->name('register.store');
    Route::get('/forgot-password',[PasswordResetController::class,'create'])->name('password.request');
    Route::post('/forgot-password',[PasswordResetController::class,'store'])->name('password.email');
    Route::get('/reset-password/{token}',[PasswordResetController::class,'edit'])->name('password.reset');
    Route::post('/reset-password',[PasswordResetController::class,'update'])->name('password.update');
});

Route::middleware('auth')->group(function(){
    Route::post('/logout',[AuthenticatedSessionController::class,'destroy'])->name('logout');
    Route::post('/plans/{plan}/upgrade',[PlanController::class,'upgrade'])->name('plans.upgrade');
    Route::post('/onboarding/checkout',[PlanController::class,'checkoutOnboarding'])->middleware('throttle:6,1')->name('onboarding.checkout');
    Route::get('/billing',[\App\Http\Controllers\SubscriptionController::class,'index'])->name('billing');
    Route::post('/billing/{subscription}/cancel',[\App\Http\Controllers\SubscriptionController::class,'cancel'])->middleware('throttle:6,1')->name('billing.cancel');
    Route::post('/billing/{subscription}/manage',[\App\Http\Controllers\SubscriptionController::class,'manage'])->middleware('throttle:6,1')->name('billing.manage');
    Route::get('/dashboard',DashboardController::class)->name('dashboard');
    Route::get('/onboarding/plans',[OnboardingController::class,'plans'])->name('onboarding.plans');
    Route::get('/onboarding/business',[OnboardingController::class,'business'])->name('onboarding.business');
    Route::post('/onboarding/business',[OnboardingController::class,'saveBusiness'])->name('onboarding.business.save');
    Route::get('/onboarding/store',[OnboardingController::class,'store'])->name('onboarding.store');
    Route::post('/onboarding/store',[OnboardingController::class,'saveStore'])->name('onboarding.store.save');
    Route::get('/onboarding/booking',[OnboardingController::class,'booking'])->name('onboarding.booking');
    Route::post('/onboarding/booking',[OnboardingController::class,'saveBooking'])->name('onboarding.booking.save');
    Route::get('/onboarding',[OnboardingController::class,'show'])->name('onboarding');
    Route::post('/onboarding',[OnboardingController::class,'setup'])->name('onboarding.setup');
    Route::post('/onboarding/message',[OnboardingController::class,'message'])->middleware('throttle:30,1')->name('onboarding.message');
    Route::get('/halo-ai',[HaloAssistantController::class,'show'])->middleware('plan.feature:halo_ai')->name('halo-ai');
    Route::post('/halo-ai/message',[HaloAssistantController::class,'message'])->middleware(['plan.feature:halo_ai','throttle:20,1'])->name('halo-ai.message');
    Route::post('/halo-ai/language',[HaloAssistantController::class,'language'])->middleware(['plan.feature:halo_ai','throttle:20,1'])->name('halo-ai.language');
    Route::get('/halo-ai/transactions',[HaloAssistantController::class,'transactions'])->middleware(['plan.feature:halo_ai','throttle:10,1'])->name('halo-ai.transactions');
    Route::get('/review',[OnboardingController::class,'review'])->name('review');
    Route::post('/publish',[OnboardingController::class,'publish'])->name('profile.publish');
    Route::get('/published',[OnboardingController::class,'published'])->name('published');
    Route::get('/links',[DashboardSectionController::class,'links'])->middleware('plan.feature:link_pages')->name('links');
    Route::post('/links',[ProfileController::class,'storeLink'])->middleware('plan.feature:link_pages')->name('links.store');
    Route::patch('/links/contact',[ProfileController::class,'updateContactLinks'])->middleware('plan.feature:link_pages')->name('links.contact.update');
    Route::patch('/links/{link}',[ProfileController::class,'updateLink'])->middleware('plan.feature:link_pages')->name('links.update');
    Route::delete('/links/{link}',[ProfileController::class,'destroyLink'])->middleware('plan.feature:link_pages')->name('links.destroy');
    Route::get('/analytics',[DashboardSectionController::class,'analytics'])->middleware('plan.feature:analytics')->name('analytics');
    Route::get('/appearance',[DashboardSectionController::class,'appearance'])->name('appearance');
    Route::patch('/profile',[ProfileController::class,'update'])->name('profile.update');
    Route::patch('/storefront/banner',[ProfileController::class,'updateStorefront'])->middleware('plan.feature:commerce')->name('storefront.banner.update');
    Route::get('/audience',[DashboardSectionController::class,'audience'])->name('audience');
    Route::get('/audience/export',[DashboardSectionController::class,'exportAudience'])->middleware('plan.feature:audience_export')->name('audience.export');
    Route::patch('/subscribers/{subscriber}',[SubscriberController::class,'update'])->name('subscribers.update');
    Route::delete('/subscribers/{subscriber}',[SubscriberController::class,'destroy'])->name('subscribers.destroy');
    Route::get('/commerce',[DashboardSectionController::class,'commerce'])->middleware('plan.feature:commerce')->name('commerce');
    Route::get('/commerce/collections',[DashboardSectionController::class,'collections'])->middleware('plan.feature:commerce')->name('collections');
    Route::post('/collections',[ProductCollectionController::class,'store'])->middleware('plan.feature:commerce')->name('collections.store');
    Route::patch('/collections/{collection}',[ProductCollectionController::class,'update'])->middleware('plan.feature:commerce')->name('collections.update');
    Route::delete('/collections/{collection}',[ProductCollectionController::class,'destroy'])->middleware('plan.feature:commerce')->name('collections.destroy');
    Route::get('/withdrawals',[WithdrawalController::class,'index'])->middleware('plan.feature:withdrawals')->name('withdrawals');
    Route::get('/withdrawals/banks',[WithdrawalController::class,'banks'])->middleware('plan.feature:withdrawals')->name('withdrawals.banks');
    Route::post('/withdrawals/resolve',[WithdrawalController::class,'resolve'])->middleware(['plan.feature:withdrawals','throttle:10,1'])->name('withdrawals.resolve');
    Route::post('/withdrawals/account',[WithdrawalController::class,'account'])->middleware(['plan.feature:withdrawals','throttle:10,1'])->name('withdrawals.account');
    Route::post('/withdrawals',[WithdrawalController::class,'withdraw'])->middleware(['plan.feature:withdrawals','throttle:5,1'])->name('withdrawals.store');
    Route::post('/products',[ProductController::class,'store'])->middleware('plan.feature:commerce')->name('products.store');
    Route::patch('/products/{product}',[ProductController::class,'update'])->middleware('plan.feature:commerce')->name('products.update');
    Route::delete('/products/{product}',[ProductController::class,'destroy'])->middleware('plan.feature:commerce')->name('products.destroy');
    Route::get('/bookings',[BookingController::class,'index'])->middleware('plan.feature:bookings')->name('bookings.index');
    Route::post('/booking-services',[BookingController::class,'store'])->middleware('plan.feature:bookings')->name('booking-services.store');
    Route::patch('/booking-services/{service}',[BookingController::class,'update'])->middleware('plan.feature:bookings')->name('booking-services.update');
    Route::patch('/bookings/{booking}',[BookingController::class,'updateStatus'])->middleware('plan.feature:bookings')->name('bookings.status');
    Route::get('/card',[DashboardSectionController::class,'card'])->middleware('plan.feature:contactless')->name('card.manage');
    Route::patch('/cards/{card}',[ContactlessCardController::class,'update'])->middleware('plan.feature:contactless')->name('cards.update');
    Route::get('/settings',[DashboardSectionController::class,'settings'])->name('settings');
    Route::patch('/account',[AccountController::class,'update'])->name('account.update');
    Route::patch('/account/password',[AccountController::class,'password'])->name('account.password');
    Route::post('/account/unpublish',[AccountController::class,'unpublish'])->name('account.unpublish');
    Route::delete('/account',[AccountController::class,'destroy'])->name('account.destroy');
});

Route::get('/h/{profile:slug}/bookings',[PublicBookingController::class,'index'])->name('booking.public.index');
Route::get('/h/{profile:slug}/bookings/{service:slug}',[PublicBookingController::class,'show'])->name('booking.public.show');
Route::post('/h/{profile:slug}/bookings/{service:slug}',[PublicBookingController::class,'store'])->middleware('throttle:10,1')->name('booking.public.store');

Route::get('/h/{profile:slug}/shop',[StorefrontController::class,'index'])->name('shop');
Route::get('/h/{profile:slug}/shop/{product:slug}',[StorefrontController::class,'show'])->scopeBindings()->name('shop.product');
Route::get('/h/{profile:slug}/shop/{product:slug}/checkout',[StorefrontController::class,'checkout'])->scopeBindings()->name('shop.checkout');
Route::view('/cart','pages.cart')->name('cart');
Route::get('/checkout',fn()=>redirect()->route('home'))->name('checkout');
Route::post('/orders',[OrderController::class,'store'])->name('orders.store');
Route::get('/orders/{order}/success',[OrderController::class,'success'])->name('order.success');
Route::get('/orders/{order}/receipt',[OrderController::class,'receipt'])->name('order.receipt');
Route::get('/orders/{order}/downloads/{item}',[OrderController::class,'download'])->name('order.download');

Route::get('/admin/login',fn()=>view('auth.admin-login'))->middleware('guest')->name('admin.login');
Route::middleware(['auth','admin'])->prefix('admin')->name('admin.')->group(function(){
    Route::get('/',[AdminDashboardController::class,'index'])->name('dashboard');
    Route::get('/users',[AdminDashboardController::class,'users'])->name('users');
    Route::get('/orders',[AdminDashboardController::class,'orders'])->name('orders');
    Route::get('/products',[AdminDashboardController::class,'products'])->name('products');
    Route::get('/cards',[AdminDashboardController::class,'cards'])->name('cards');
    Route::get('/support',[AdminDashboardController::class,'support'])->name('support');
    Route::get('/audit',[AdminDashboardController::class,'audit'])->name('audit');
    Route::get('/settings',[AdminDashboardController::class,'settings'])->name('settings');
    Route::get('/plans',[AdminPlanController::class,'index'])->name('plans');
    Route::post('/plans',[AdminPlanController::class,'store'])->name('plans.store');
    Route::patch('/plans/{plan}',[AdminPlanController::class,'update'])->name('plans.update');
    Route::delete('/plans/{plan}',[AdminPlanController::class,'destroy'])->name('plans.destroy');
    Route::get('/export/{resource}',[AdminDashboardController::class,'export'])->name('export');
    Route::post('/users',[AdminOperationsController::class,'createUser'])->name('users.store');
    Route::patch('/users/{user}',[AdminOperationsController::class,'user'])->name('users.update');
    Route::delete('/users/{user}',[AdminOperationsController::class,'deleteUser'])->name('users.destroy');
    Route::patch('/orders/{order}',[AdminOperationsController::class,'order'])->name('orders.update');
    Route::patch('/products/{product}',[AdminOperationsController::class,'product'])->name('products.update');
    Route::delete('/products/{product}',[AdminOperationsController::class,'deleteProduct'])->name('products.destroy');
    Route::patch('/cards/{card}',[AdminOperationsController::class,'card'])->name('cards.update');
    Route::post('/support',[AdminOperationsController::class,'ticket'])->name('support.store');
    Route::patch('/support/{ticket}',[AdminOperationsController::class,'updateTicket'])->name('support.update');
    Route::delete('/support/{ticket}',[AdminOperationsController::class,'deleteTicket'])->name('support.destroy');
});

// Compatibility URLs preserve every link in the converted static prototype.
$legacy=[
    'index'=>'home','product'=>'product','templates'=>'templates','pricing'=>'pricing','contactless'=>'contactless','contact'=>'contact',
    'login'=>'login','signup'=>'register','forgot'=>'password.request','dashboard'=>'dashboard','onboarding'=>'onboarding',
    'review'=>'review','published'=>'published','links'=>'links','analytics'=>'analytics','appearance'=>'appearance',
    'audience'=>'audience','commerce'=>'commerce','card'=>'card.manage','settings'=>'settings','cart'=>'cart','checkout'=>'checkout',
];
foreach($legacy as $path=>$route) Route::get("/{$path}.html",fn()=>redirect()->route($route));
Route::get('/maya.html',fn()=>redirect()->route('profile.show','maya'));
Route::get('/shop-product.html',fn()=>redirect()->route('shop.product',['profile'=>'maya','product'=>'thinking-in-systems']));
Route::redirect('/order-success.html','/');
Route::redirect('/admin-login.html','/admin/login');
Route::middleware(['auth','admin'])->group(function(){
    Route::redirect('/admin.html','/admin');
    Route::redirect('/admin-users.html','/admin/users');
    Route::redirect('/admin-orders.html','/admin/orders');
    Route::redirect('/admin-products.html','/admin/products');
    Route::redirect('/admin-cards.html','/admin/cards');
    Route::redirect('/admin-support.html','/admin/support');
    Route::redirect('/admin-audit.html','/admin/audit');
    Route::redirect('/admin-settings.html','/admin/settings');
});
