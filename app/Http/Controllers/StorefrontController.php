<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function index(Request $request,Profile $profile):View{
        abort_unless($profile->is_published && $profile->user->is_active && $profile->user->hasPlanFeature('commerce'),404);
        $collections=$profile->user->productCollections()->where('is_active',true)->withCount(['products'=>fn($q)=>$q->where('is_active',true)->where('status','active')])->orderBy('sort_order')->get();
        $selected=$collections->firstWhere('slug',(string)$request->query('collection'));
        $products=$profile->user->products()->with('collections')->where('is_active',true)->where('status','active')->when($selected,fn($q)=>$q->whereHas('collections',fn($c)=>$c->whereKey($selected->id)))->paginate(12)->withQueryString();
        return view('pages.shop',compact('profile','products','collections','selected'));
    }
    public function show(Profile $profile,Product $product):View{
        abort_unless($profile->user->is_active && $profile->user->hasPlanFeature('commerce') && $profile->user_id===$product->user_id&&$profile->is_published&&$product->is_active&&$product->status==='active',404);
        return view('pages.shop-product',compact('profile','product'));
    }
    public function checkout(Request $request,Profile $profile,Product $product):View{
        abort_unless($profile->user->is_active && $profile->user->hasPlanFeature('commerce') && $profile->user_id===$product->user_id&&$profile->is_published&&$product->is_active&&$product->status==='active',404);
        $quantity=max(1,min(20,(int)$request->query('quantity',1)));
        abort_if($product->stock!==null&&$product->stock<$quantity,422,'Insufficient stock.');
        return view('pages.checkout',compact('profile','product','quantity'));
    }
}
