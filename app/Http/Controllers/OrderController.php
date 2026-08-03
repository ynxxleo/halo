<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Mail\HaloMail;

class OrderController extends Controller
{
    public function store(Request $request): RedirectResponse {
        $data=$request->validate(['product_id'=>['nullable','required_without:product_slug','exists:products,id'],'product_slug'=>['nullable','required_without:product_id','string'],'quantity'=>['required','integer','min:1','max:20'],'email'=>['required','email'],'name'=>['required','string','max:120'],'address'=>['nullable','string','max:1000']]);
        $product=Product::query()->when($data['product_id']??null,fn($query,$id)=>$query->whereKey($id),fn($query)=>$query->where('slug',$data['product_slug']))->where('is_active',true)->firstOrFail();
        abort_if($product->stock!==null && $product->stock<$data['quantity'],422,'Insufficient stock.');
        $order=DB::transaction(function()use($request,$data,$product){
            $total=$product->price*$data['quantity'];
            $order=Order::create(['customer_id'=>$request->user()?->id,'seller_id'=>$product->user_id,'email'=>$data['email'],'currency'=>'NGN','subtotal'=>$total,'total'=>$total,'shipping_address'=>['name'=>$data['name'],'address'=>$data['address']??null],'payment_status'=>config('services.payments.driver')==='manual'?'pending':'processing']);
            $order->items()->create(['product_id'=>$product->id,'name'=>$product->name,'quantity'=>$data['quantity'],'unit_price'=>$product->price,'total'=>$total]);
            if($product->stock!==null)$product->decrement('stock',$data['quantity']);
            return $order;
        });
        $request->session()->put('recent_order_id',$order->id);
        $order->load(['items','seller']);
        Mail::to($order->email)->send(new HaloMail('Order '.$order->number.' received','order',['order'=>$order,'seller'=>false]));
        if($order->seller)Mail::to($order->seller)->send(new HaloMail('New Halo sale: '.$order->number,'order',['order'=>$order,'seller'=>true]));
        return redirect()->route('order.success',$order);
    }
    public function success(Request $request,Order $order){
        abort_unless($request->user()?->id===$order->customer_id || $request->session()->get('recent_order_id')===$order->id,403);
        return view('pages.order-success',compact('order'));
    }
}
