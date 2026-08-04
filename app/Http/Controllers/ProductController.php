<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function store(Request $request): RedirectResponse {
        $data=$request->validate(['name'=>['required','string','max:160'],'description'=>['nullable','string','max:5000'],'type'=>['required','in:digital,physical,service'],'price'=>['required','integer','min:0'],'stock'=>['nullable','integer','min:0'],'image'=>['nullable','image','max:10240'],'file'=>['nullable','file','max:51200'],'collections'=>['nullable','array'],'collections.*'=>['integer',function($attribute,$value,$fail)use($request){if(!$request->user()->productCollections()->whereKey($value)->exists())$fail('A selected collection is invalid.');}]]);
        $data['slug']=$this->uniqueSlug($request->user()->id,$data['name']);
        if($request->hasFile('image'))$data['image_path']=$request->file('image')->store('products','public');
        if($request->hasFile('file'))$data['file_path']=$request->file('file')->store('products/files');
        $product=$request->user()->products()->create($data);$product->collections()->sync($data['collections']??[]);
        return back()->with('status','Product published.');
    }
    public function update(Request $request,Product $product): RedirectResponse {
        abort_unless($product->user_id===$request->user()->id,403);
        $data=$request->validate([
            'name'=>['required','string','max:160'],'description'=>['nullable','string','max:5000'],
            'type'=>['required','in:digital,physical,service'],'price'=>['required','integer','min:0'],
            'stock'=>['nullable','integer','min:0'],'is_active'=>['required','boolean'],
            'image'=>['nullable','image','max:10240'],'file'=>['nullable','file','max:51200'],'collections'=>['nullable','array'],'collections.*'=>['integer',function($attribute,$value,$fail)use($request){if(!$request->user()->productCollections()->whereKey($value)->exists())$fail('A selected collection is invalid.');}],
        ]);
        if($request->hasFile('image')){
            if($product->image_path)Storage::disk('public')->delete($product->image_path);
            $data['image_path']=$request->file('image')->store('products','public');
        }
        if($request->hasFile('file')){
            if($product->file_path)Storage::delete($product->file_path);
            $data['file_path']=$request->file('file')->store('products/files');
        }
        $product->update($data);$product->collections()->sync($data['collections']??[]);
        return back()->with('status','Product updated.');
    }
    public function destroy(Request $request,Product $product): RedirectResponse {
        abort_unless($product->user_id===$request->user()->id,403);$product->delete();
        return back()->with('status','Product archived.');
    }
    private function uniqueSlug(int $userId,string $name):string{$base=Str::slug($name);$slug=$base;$i=2;while(Product::where('user_id',$userId)->where('slug',$slug)->exists())$slug=$base.'-'.$i++;return $slug;}
}
