<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminPlanController extends Controller
{
    public function index():View{return view('pages.admin-plans',['plans'=>Plan::withCount(['users','subscriptions'])->orderBy('sort_order')->get(),'featureCatalog'=>Plan::FEATURE_CATALOG]);}
    public function store(Request $request):RedirectResponse{$data=$this->validated($request);$plan=Plan::create($data);$this->audit($request,'plan.created',$plan,[],$plan->toArray());return back()->with('status','Plan created.');}
    public function update(Request $request,Plan $plan):RedirectResponse{$old=$plan->toArray();$plan->update($this->validated($request,$plan));$this->audit($request,'plan.updated',$plan,$old,$plan->fresh()->toArray());return back()->with('status','Plan updated.');}
    public function destroy(Request $request,Plan $plan):RedirectResponse{if($plan->users()->exists()||$plan->subscriptions()->exists())return back()->withErrors(['plan'=>'This plan has account history. Deactivate it instead of deleting it.']);$old=$plan->toArray();$this->audit($request,'plan.deleted',$plan,$old,[]);$plan->delete();return back()->with('status','Plan deleted.');}
    private function validated(Request $request,?Plan $plan=null):array{
        $data=$request->validate(['name'=>['required','string','max:80'],'slug'=>['nullable','alpha_dash','max:80',Rule::unique('plans','slug')->ignore($plan?->id)],'description'=>['nullable','string','max:1000'],'price'=>['required','integer','min:0'],'billing_interval'=>['required','in:month,year,forever'],'features'=>['nullable','array'],'features.*'=>['string',Rule::in(array_keys(Plan::FEATURE_CATALOG))],'is_active'=>['required','boolean'],'is_featured'=>['required','boolean'],'sort_order'=>['required','integer','min:0','max:1000']]);
        $limitRules=['limits'=>'nullable|array'];
        foreach(['responses','tokens','voice','images','orders','connections'] as $kind)$limitRules['limits.whatsapp_'.$kind]='nullable|integer|min:0|max:1000000000';
        $limits=$request->validate($limitRules)['limits']??[];
        $allowed=array_map(fn($kind)=>'whatsapp_'.$kind,['responses','tokens','voice','images','orders','connections']);
        $data['limits']=array_merge($plan?->limits??[],array_filter(\Illuminate\Support\Arr::only($limits,$allowed),fn($v)=>$v!==null));
        $data['slug']=Str::slug($data['slug']?:$data['name']);$selected=$data['features']??[];$data['features']=collect(Plan::FEATURE_CATALOG)->mapWithKeys(fn($_,$key)=>[$key=>in_array($key,$selected,true)])->all();return $data;
    }
    private function audit(Request $request,string $action,Plan $plan,array $old,array $new):void{AuditLog::create(['user_id'=>$request->user()->id,'action'=>$action,'auditable_type'=>Plan::class,'auditable_id'=>$plan->id,'ip_address'=>$request->ip(),'user_agent'=>$request->userAgent(),'old_values'=>$old,'new_values'=>$new,'created_at'=>now()]);}
}
