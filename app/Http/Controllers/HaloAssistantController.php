<?php

namespace App\Http\Controllers;

use App\Models\HaloAssistantMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;
use App\Services\ProductCreationConversation;
use App\Services\AccountBusinessIntents;
use App\Services\AccountAssistantLanguage;
use App\Services\SalesAssistant\LanguagePolicy;
use App\Models\SalesAssistant\Settings;

class HaloAssistantController extends Controller
{
    public function show(Request $request):View
    {
        return view('pages.halo-ai',[
            'messages'=>$request->user()->haloAssistantMessages()->oldest()->limit(100)->get(),
            'aiConfigured'=>filled(config('services.openai.key')),
        ]);
    }

    public function language(Request $request)
    {
        $data=$request->validate(['language_preference'=>'required|string|in:en,pcm,auto']);
        Settings::updateOrCreate(['user_id'=>$request->user()->id],$data);
        return $request->expectsJson() ? response()->json($data) : back()->with('status','Reply language saved.');
    }

    public function message(Request $request,ProductCreationConversation $productConversation,AccountBusinessIntents $businessIntents,AccountAssistantLanguage $languages):JsonResponse
    {
        $data=$request->validate(['content'=>['required','string','max:3000']]);
        $user=$request->user();
        $source=HaloAssistantMessage::create(['user_id'=>$user->id,'role'=>'user','content'=>$data['content']]);
        $history=$user->haloAssistantMessages()->where('id','<=',$source->id)->latest('id')->limit(12)->get()->reverse()->values();
        $preference=$languages->preference($user);
        $locale=$languages->locale($preference,$data['content'],$history);
        $greeting=$languages->isGreeting($data['content'])?$languages->greeting($locale):null;
        $context=$this->accountContext($user);
        $isTransactionDocument=$this->isTransactionDocumentRequest($data['content']);
        $businessAction=($greeting||$isTransactionDocument)?null:$businessIntents->handle($user,$data['content'],$locale);
        $commerceAction=($greeting||$businessAction||$isTransactionDocument)?null:$productConversation->handle($user,$data['content'],$locale);
        $accountAction=($greeting||$businessAction||$commerceAction||$isTransactionDocument)?null:$this->handleAccountAction($user,$data['content'],$locale);
        $action=$businessAction['action']??$commerceAction['action']??null;
        $reply=$greeting ?? ($businessAction['reply']??$commerceAction['reply']??null) ?? $accountAction
            ?? ($isTransactionDocument
            ? ($locale==='pcm'?'I don prepare your complete transaction report as a CSV file. Na only orders from your MyGee account dey inside. You fit open am for Excel or Google Sheets.':'Of course — I’ve prepared your complete transaction report as a CSV file. It includes only orders from your MyGee account, and you can open it in Excel or Google Sheets.')
            : ($this->todaySalesReply($data['content'],$context,$locale) ?? $this->openAIReply($user,$data['content'],$context,$preference,$locale,$history->map(fn($m)=>['role'=>$m->role,'content'=>$m->content])->all())));
        $reply=$this->addressAsMyGee($reply);
        HaloAssistantMessage::create(['user_id'=>$user->id,'role'=>'assistant','content'=>$reply,'model'=>config('services.openai.model'),'metadata'=>['context_generated_at'=>now()->toIso8601String(),'action'=>$action,'language'=>$locale,'language_preference'=>$preference]]);
        return response()->json(['reply'=>$reply,'action'=>$action,'attachment'=>$isTransactionDocument?[
            'url'=>route('halo-ai.transactions'),
            'label'=>'Download transaction report',
            'filename'=>'mygee-transactions-'.now()->format('Y-m-d').'.csv',
        ]:null]);
    }

    public function transactions(Request $request):StreamedResponse
    {
        $filename='mygee-transactions-'.now()->format('Y-m-d').'.csv';
        $orders=$request->user()->sales()->with('items')->latest()->get();
        return response()->streamDownload(function() use($orders){
            $stream=fopen('php://output','w');
            fputcsv($stream,['Order','Date','Customer email','Status','Payment status','Fulfilment','Products','Subtotal (NGN)','Tax (NGN)','Shipping (NGN)','Total (NGN)']);
            foreach($orders as $order)fputcsv($stream,[
                $order->number,$order->created_at?->format('Y-m-d H:i:s'),$order->email,
                ucfirst($order->status),ucfirst($order->payment_status),ucfirst($order->fulfillment_status),
                $order->items->map(fn($item)=>$item->name.' × '.$item->quantity)->join('; '),
                $order->subtotal,$order->tax,$order->shipping,$order->total,
            ]);
            fclose($stream);
        },$filename,['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    private function accountContext($user):array
    {
        $todayStart=now()->startOfDay();
        $todaySales=$user->sales()->where('created_at','>=',$todayStart);
        $topProduct=$user->sales()->join('order_items','orders.id','=','order_items.order_id')
            ->select('order_items.name',DB::raw('SUM(order_items.quantity) as units'),DB::raw('SUM(order_items.total) as revenue'))
            ->groupBy('order_items.name')->orderByDesc('units')->first();
        return [
            'account_name'=>$user->name,'plan'=>$user->plan,
            'profile_views'=>(int)$user->profile->view_count,
            'link_clicks'=>(int)$user->profile->links()->sum('click_count')+(int)$user->profile->bio_click_count,
            'subscribers'=>$user->subscribers()->count(),
            'products'=>$user->products()->count(),
            'orders'=>$user->sales()->count(),
            'paid_revenue_ngn'=>(int)$user->sales()->where('payment_status','paid')->sum('total'),
            'pending_revenue_ngn'=>(int)$user->sales()->where('payment_status','pending')->sum('total'),
            'top_product'=>$topProduct?['name'=>$topProduct->name,'units'=>(int)$topProduct->units,'revenue_ngn'=>(int)$topProduct->revenue]:null,
            'contactless_taps'=>(int)$user->cards()->sum('tap_count'),
            'today'=>[
                'date'=>now()->toDateString(),
                'orders'=>(clone $todaySales)->count(),
                'paid_orders'=>(clone $todaySales)->where('payment_status','paid')->count(),
                'paid_revenue_ngn'=>(int)(clone $todaySales)->where('payment_status','paid')->sum('total'),
                'pending_orders'=>(clone $todaySales)->where('payment_status','pending')->count(),
                'pending_revenue_ngn'=>(int)(clone $todaySales)->where('payment_status','pending')->sum('total'),
            ],
            'product_catalog'=>$user->products()->where('is_active',true)->orderBy('name')->limit(20)->get(['name','description','type','price','stock'])->map(fn($product)=>[
                'name'=>$product->name,'description'=>$product->description,'type'=>$product->type,
                'price_ngn'=>(int)$product->price,'stock'=>$product->stock,
            ])->all(),
            'social_accounts'=>$user->profile->socials??[],
        ];
    }

    private function handleAccountAction($user,string $question,string $locale='en'):?string
    {
        if(!preg_match('/\b(?:change|update|set|replace)\s+(?:my\s+)?(x|twitter|instagram|tiktok|linkedin|youtube|facebook)(?:\s+(?:profile|account))?\s+link\s+(?:to|as)\s+(https?:\/\/\S+)/i',$question,$matches))return null;
        $platform=strtolower($matches[1]);
        $platform=$platform==='twitter'?'x':$platform;
        $url=rtrim($matches[2]," \t\n\r\0\x0B.,;!?)]}");
        if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)){
            return $locale==='pcm'?'I no fit update that link because the address no look correct. Send the full address wey start with `https://`.':'I couldn’t update that link because the URL does not look valid. Please send the full address beginning with `https://`.';
        }
        $profile=$user->profile;
        $socials=$profile->socials??[];
        $previous=$socials[$platform]??null;
        $socials[$platform]=$url;
        $profile->update(['socials'=>$socials]);
        $label=['x'=>'X / Twitter','linkedin'=>'LinkedIn','tiktok'=>'TikTok','youtube'=>'YouTube','facebook'=>'Facebook','instagram'=>'Instagram'][$platform];
        if($locale==='pcm')return $previous ? "I don update your **{$label} link** from `{$previous}` to `{$url}`. The change don show anywhere your social accounts dey." : "I don add `{$url}` as your **{$label} link**. The change don show anywhere your social accounts dey.";
        return $previous
            ? "Done — I updated your **{$label} link** from `{$previous}` to `{$url}`. The change is now live anywhere your social accounts are shown."
            : "Done — I added `{$url}` as your **{$label} link**. The change is now live anywhere your social accounts are shown.";
    }

    private function todaySalesReply(string $question,array $context,string $locale='en'):?string
    {
        $q=strtolower($question);
        if(!str_contains($q,'today')||(!str_contains($q,'sale')&&!str_contains($q,'order')&&!str_contains($q,'made')))return null;
        $today=$context['today'];
        if($locale==='pcm'){
            if($today['orders']===0)return 'You never receive any order today. Your paid revenue for today na **₦0**. New order records go show when dem arrive.';
            $reply='You receive **'.number_format($today['orders']).' orders today**.\n\n- **Paid:** '.number_format($today['paid_orders']).' orders, total **₦'.number_format($today['paid_revenue_ngn']).'**';
            if($today['pending_orders']>0)$reply.="\n- **Pending:** ".number_format($today['pending_orders']).' orders, total **₦'.number_format($today['pending_revenue_ngn']).'**';
            return str_replace('\\n',"\n",$reply);
        }
        if($today['orders']===0)return "You haven’t received any orders today yet. Your paid revenue for today is **₦0**. I’ll use new order records as soon as they arrive.";
        $summary="Yes — you received **".number_format($today['orders'])." ".str('order')->plural($today['orders'])." today**.";
        $details=[];
        $details[]="**Paid:** ".number_format($today['paid_orders'])." ".str('order')->plural($today['paid_orders']).", worth **₦".number_format($today['paid_revenue_ngn'])."**";
        if($today['pending_orders']>0)$details[]="**Pending:** ".number_format($today['pending_orders'])." ".str('order')->plural($today['pending_orders']).", worth **₦".number_format($today['pending_revenue_ngn'])."**";
        return $summary."\n\n- ".implode("\n- ",$details);
    }

    private function openAIReply($user,string $question,array $context,string $preference='en',string $locale='en',array $history=[]):string
    {
        if(!config('services.openai.key'))return $this->localReply($question,$context,$locale);
        try{
            $response=Http::withToken(config('services.openai.key'))->acceptJson()->timeout(45)->retry(2,500)->post('https://api.openai.com/v1/responses',[
                'model'=>config('services.openai.model','gpt-5.6-luna'),
                'instructions'=>'You are MyGee, a warm, capable and thoughtful assistant for creator businesses. Speak naturally, politely, and with quiet confidence—never robotic or overly enthusiastic. Address the user warmly as “my gee”, rather than by their first name. Use this address once per reply, naturally within the answer; for example, “You’ve made ₦31,000, my gee.” Keep it out of product names, amounts, labels, links and structured data. Answer account questions only from the supplied account snapshot; never invent revenue, sales, customers, or performance. Clearly distinguish account facts from recommendations. For growth questions, give practical, ethical experiments tailored to the available data and never promise virality. Use Nigerian naira for money. Keep private data private. If a request is unclear, ask one helpful follow-up question. Keep answers easy to scan and usually under 250 words. Format longer answers in clean Markdown: begin with one short summary sentence, use short headings only when helpful, put each numbered or bulleted item on its own line, leave a blank line between sections, and never place an entire list in one paragraph. Do not use tables unless the user asks for one. '.app(LanguagePolicy::class)->instructions($preference,$locale),
                'input'=>array_merge([['role'=>'developer','content'=>'Current account snapshot: '.json_encode($context)]],$history),
                'reasoning'=>['effort'=>'low'],'text'=>['verbosity'=>'medium'],
                'safety_identifier'=>hash('sha256','halo-user-'.$user->id),
            ])->throw()->json();
            if($reply=$this->extractOutputText($response))return $reply;
            Log::warning('MyGee AI returned no output text',['user_id'=>$user->id,'response_id'=>$response['id']??null]);
        }catch(\Throwable $exception){
            Log::warning('MyGee AI request failed',['user_id'=>$user->id,'error'=>$exception->getMessage()]);
        }
        return ($locale==='pcm'?'I no fit reach my full analysis service now. I still fit help with your recorded MyGee data: ':'I’m sorry — I couldn’t reach my full analysis service just now. I can still help with your live MyGee data: ').$this->localReply($question,$context,$locale);
    }

    private function addressAsMyGee(string $reply):string
    {
        // Apply the same voice to provider replies, account facts and creation prompts.
        // Only presentation text changes; draft fields and downloadable data stay intact.
        if(preg_match('/\bmy gee\b/iu',$reply))return $reply;
        if(preg_match('/^(Absolutely|Of course|Hello|Great|Lovely|Done|Yes|No problem)(?= —|!|,|\.|\s*—)/u',$reply)){
            return preg_replace('/^(Absolutely|Of course|Hello|Great|Lovely|Done|Yes|No problem)(?= —|!|,|\.|\s*—)/u','$1, my gee',$reply,1);
        }
        return "My gee,\n\n".$reply;
    }

    private function extractOutputText(array $response):?string
    {
        if(filled($response['output_text']??null))return trim($response['output_text']);
        foreach($response['output']??[] as $item)foreach($item['content']??[] as $content)
            if(($content['type']??null)==='output_text'&&filled($content['text']??null))return trim($content['text']);
        return null;
    }

    private function isTransactionDocumentRequest(string $question):bool
    {
        $q=strtolower($question);
        return (str_contains($q,'transaction')||str_contains($q,'order'))
            &&(str_contains($q,'document')||str_contains($q,'report')||str_contains($q,'export')||str_contains($q,'download'));
    }

    private function localReply(string $question,array $c,string $locale='en'):string
    {
        $q=strtolower($question);
        if($locale==='pcm'){
            if(str_contains($q,'made')||str_contains($q,'revenue')||str_contains($q,'earn')||str_contains($q,'don make'))return 'You don make ₦'.number_format($c['paid_revenue_ngn']).' in paid revenue, my gee. You still get ₦'.number_format($c['pending_revenue_ngn']).' wey payment never complete across '.number_format($c['orders']).' orders.';
            if(str_contains($q,'sold')||str_contains($q,'top product'))return $c['top_product']?'Your product wey sell pass na '.$c['top_product']['name'].', with '.number_format($c['top_product']['units']).' units and ₦'.number_format($c['top_product']['revenue_ngn']).' in recorded revenue.':'You never get enough order records to know which product sell pass.';
            if(str_contains($q,'viral')||str_contains($q,'grow'))return 'Nobody fit guarantee virality. With your current '.number_format($c['profile_views']).' views and '.number_format($c['link_clicks']).' clicks, try one clear message, post consistently, put your strongest product or link first, and compare your click rate every week.';
            return 'I fit help with your MyGee account, my gee. You get '.number_format($c['profile_views']).' profile views, '.number_format($c['link_clicks']).' link clicks, '.number_format($c['subscribers']).' subscribers and '.number_format($c['orders']).' orders. Wetin you wan check: revenue, products, audience, links or Contactless taps?';
        }
        if(str_contains($q,'made')||str_contains($q,'revenue')||str_contains($q,'earn'))return 'You’ve made ₦'.number_format($c['paid_revenue_ngn']).' in paid revenue, my gee. You also have ₦'.number_format($c['pending_revenue_ngn']).' pending across '.number_format($c['orders']).' orders.';
        if(str_contains($q,'sold')||str_contains($q,'top product'))return $c['top_product']?'Your most-sold product is '.$c['top_product']['name'].' with '.number_format($c['top_product']['units']).' units and ₦'.number_format($c['top_product']['revenue_ngn']).' in recorded revenue.':'You do not have enough order data to identify a most-sold product yet.';
        if(str_contains($q,'viral')||str_contains($q,'grow'))return 'No one can guarantee virality. Based on your current '.number_format($c['profile_views']).' views and '.number_format($c['link_clicks']).' clicks, test one clear content promise, publish consistently, lead with your strongest product or link, and compare click rate weekly.';
        if(preg_match('/\b(hello|hi|hey)\b/',$q))return 'Hello! It’s lovely to hear from you. I can help you understand your revenue, orders, products, audience, links, and Contactless activity. What would you like to look at first?';
        return 'I’d be happy to help. Your account currently has '.number_format($c['profile_views']).' profile views, '.number_format($c['link_clicks']).' link clicks, '.number_format($c['subscribers']).' subscribers, and '.number_format($c['orders']).' orders. You can ask me about revenue, your most-sold product, audience growth, links, or Contactless taps.';
    }
}
