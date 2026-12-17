<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use App\Mail\HaloMail;
use App\Models\OrderItem;
use App\Services\PaystackService;

class OrderController extends Controller
{
    public function store(Request $request,PaystackService $paystack): RedirectResponse {
        $data=$request->validate(['product_id'=>['nullable','required_without:product_slug','exists:products,id'],'product_slug'=>['nullable','required_without:product_id','string'],'quantity'=>['required','integer','min:1','max:20'],'email'=>['required','email'],'name'=>['required','string','max:120'],'address'=>['nullable','string','max:1000']]);
        $product=Product::query()->when($data['product_id']??null,fn($query,$id)=>$query->whereKey($id),fn($query)=>$query->where('slug',$data['product_slug']))->where('is_active',true)->firstOrFail();
        abort_unless($product->status === 'active' && $product->user->is_active && $product->user->hasPlanFeature('commerce') && $product->user->profile?->is_published,404);
        abort_if($product->stock!==null && $product->stock<$data['quantity'],422,'Insufficient stock.');
        $order=DB::transaction(function()use($request,$data,$product){
            $total=$product->price*$data['quantity'];
            $reference=config('services.payments.driver')==='paystack'?'halo-order-'.str()->lower(str()->random(24)):null;
            $order=Order::create(['customer_id'=>$request->user()?->id,'seller_id'=>$product->user_id,'email'=>$data['email'],'currency'=>'NGN','subtotal'=>$total,'total'=>$total,'shipping_address'=>['name'=>$data['name'],'address'=>$data['address']??null],'payment_status'=>config('services.payments.driver')==='paystack'?'processing':'pending','payment_reference'=>$reference]);
            $order->items()->create(['product_id'=>$product->id,'name'=>$product->name,'quantity'=>$data['quantity'],'unit_price'=>$product->price,'total'=>$total]);
            if($product->stock!==null)$product->decrement('stock',$data['quantity']);
            return $order;
        });
        $request->session()->put('recent_order_id',$order->id);
        if(config('services.payments.driver')==='paystack')try{$payment=$paystack->initialize($order->email,$order->total,$order->payment_reference,route('paystack.callback'),['type'=>'order','order_id'=>$order->id]);return redirect()->away($payment['authorization_url']);}catch(\Throwable $e){$order->update(['payment_status'=>'failed']);report($e);return back()->withInput()->withErrors(['payment'=>'Paystack checkout could not be started. Please try again.']);}
        $order->load(['items','seller']);
        Mail::to($order->email)->send(new HaloMail('Order '.$order->number.' received','order',['order'=>$order,'seller'=>false]));
        if($order->seller)Mail::to($order->seller)->send(new HaloMail('New MyGee sale: '.$order->number,'order',['order'=>$order,'seller'=>true]));
        return redirect()->route('order.success',$order);
    }
    public function success(Request $request,Order $order){
        $this->authorizeCustomer($request,$order);
        $order->load(['items.product','seller.profile']);
        return view('pages.order-success',compact('order'));
    }
    public function receipt(Request $request,Order $order){
        $this->authorizeCustomer($request,$order);
        $order->load(['items.product','seller.profile']);
        return response(view('pages.order-receipt',compact('order')))
            ->header('Content-Type','text/html; charset=UTF-8')
            ->header('Content-Disposition','attachment; filename="receipt-'.$order->number.'.html"');
    }
    public function download(Request $request,Order $order,OrderItem $item){
        $this->authorizeCustomer($request,$order);
        abort_unless($order->payment_status==='paid'||config('services.payments.driver')!=='paystack',402,'Payment is required before downloading this product.');
        abort_unless($item->order_id===$order->id,404);
        $product=$item->product;
        abort_unless($product && $product->type==='digital' && filled($product->file_path),404);
        abort_unless(Storage::exists($product->file_path),404);
        return Storage::download($product->file_path);
    }
    private function authorizeCustomer(Request $request,Order $order):void{
        abort_unless($request->user()?->id===$order->customer_id || $request->session()->get('recent_order_id')===$order->id,403);
    }
}
