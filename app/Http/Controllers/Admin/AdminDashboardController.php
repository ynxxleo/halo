<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactlessCard;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\SupportTicket;
use App\Models\AuditLog;
use App\Models\Plan;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(): View {
        return view('pages.admin', [
            'userCount'=>User::count(),
            'activeCardCount'=>ContactlessCard::where('status','active')->count(),
            'gmv'=>Order::where('payment_status','paid')->sum('total'),
            'productReviewCount'=>Product::where('status','pending_review')->count(),
        ]);
    }
    public function users(Request $r): View { $q=User::with(['profile','planRecord'])->latest(); if($s=$r->string('search')->trim())$q->where(fn($x)=>$x->where('name','like',"%$s%")->orWhere('email','like',"%$s%")); return view('pages.admin-users',['users'=>$q->paginate(25)->withQueryString(),'plans'=>Plan::where('is_active',true)->orderBy('sort_order')->get()]); }
    public function orders(Request $r): View { $q=Order::with(['customer','seller','items'])->latest(); if($s=$r->string('search')->trim())$q->where(fn($x)=>$x->where('number','like',"%$s%")->orWhere('email','like',"%$s%")); return view('pages.admin-orders',['orders'=>$q->paginate(25)->withQueryString()]); }
    public function products(Request $r): View { $q=Product::with('user')->latest(); if($s=$r->string('search')->trim())$q->where('name','like',"%$s%"); return view('pages.admin-products',['products'=>$q->paginate(25)->withQueryString()]); }
    public function cards(Request $r): View { $q=ContactlessCard::with('user')->latest(); if($s=$r->string('search')->trim())$q->where(fn($x)=>$x->where('order_number','like',"%$s%")->orWhere('printed_name','like',"%$s%")); return view('pages.admin-cards',['cards'=>$q->paginate(25)->withQueryString()]); }
    public function support(Request $r): View { $q=SupportTicket::with(['user','assignee'])->latest(); if($s=$r->string('search')->trim())$q->where(fn($x)=>$x->where('number','like',"%$s%")->orWhere('subject','like',"%$s%")); return view('pages.admin-support',['tickets'=>$q->paginate(25)->withQueryString(),'users'=>User::orderBy('name')->get(['id','name'])]); }
    public function audit(Request $r): View { $q=AuditLog::with('user')->latest('created_at'); if($s=$r->string('search')->trim())$q->where('action','like',"%$s%"); return view('pages.admin-audit',['logs'=>$q->paginate(50)->withQueryString()]); }
    public function settings(): View { return view('pages.admin-settings'); }
    public function export(string $resource):StreamedResponse {
        abort_unless(in_array($resource,['users','orders','products','cards','audit']),404);
        return response()->streamDownload(function()use($resource){$out=fopen('php://output','w');
            if($resource==='users'){fputcsv($out,['Name','Email','Role','Plan','Active','Joined']);User::chunk(500,fn($rows)=>$rows->each(fn($x)=>fputcsv($out,[$x->name,$x->email,$x->role,$x->plan,$x->is_active,$x->created_at])));}
            if($resource==='orders'){fputcsv($out,['Order','Email','Status','Payment','Fulfilment','Total NGN','Created']);Order::chunk(500,fn($rows)=>$rows->each(fn($x)=>fputcsv($out,[$x->number,$x->email,$x->status,$x->payment_status,$x->fulfillment_status,$x->total,$x->created_at])));}
            if($resource==='products'){fputcsv($out,['Product','Creator ID','Type','Price NGN','Stock','Status']);Product::chunk(500,fn($rows)=>$rows->each(fn($x)=>fputcsv($out,[$x->name,$x->user_id,$x->type,$x->price,$x->stock,$x->status])));}
            if($resource==='cards'){fputcsv($out,['Order','Owner','Name','Status','Fulfilment','Taps']);ContactlessCard::chunk(500,fn($rows)=>$rows->each(fn($x)=>fputcsv($out,[$x->order_number,$x->user_id,$x->printed_name,$x->status,$x->fulfillment_status,$x->tap_count])));}
            if($resource==='audit'){fputcsv($out,['Time','Admin','Action','Type','Record','IP']);AuditLog::chunk(500,fn($rows)=>$rows->each(fn($x)=>fputcsv($out,[$x->created_at,$x->user_id,$x->action,$x->auditable_type,$x->auditable_id,$x->ip_address])));}
            fclose($out);
        },"mygee-$resource-".now()->format('Y-m-d').".csv",['Content-Type'=>'text/csv']);
    }
}
