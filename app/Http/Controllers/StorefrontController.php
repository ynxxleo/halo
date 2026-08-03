<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function index(Profile $profile):View{
        abort_unless($profile->is_published,404);
        $products=$profile->user->products()->where('is_active',true)->where('status','active')->paginate(12);
        return view('pages.shop',compact('profile','products'));
    }
    public function show(Profile $profile,Product $product):View{
        abort_unless($profile->user_id===$product->user_id&&$profile->is_published&&$product->is_active&&$product->status==='active',404);
        return view('pages.shop-product',compact('profile','product'));
    }
    public function checkout(Request $request,Profile $profile,Product $product):View{
        abort_unless($profile->user_id===$product->user_id&&$profile->is_published&&$product->is_active&&$product->status==='active',404);
        $quantity=max(1,min(20,(int)$request->query('quantity',1)));
        abort_if($product->stock!==null&&$product->stock<$quantity,422,'Insufficient stock.');
        return view('pages.checkout',compact('profile','product','quantity'));
    }
}
