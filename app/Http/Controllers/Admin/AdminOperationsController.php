<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContactlessCard;
use App\Models\Order;
use App\Models\Product;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Plan;
use App\Services\RecurringPlanBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class AdminOperationsController extends Controller
{
    public function createUser(Request $request):RedirectResponse{
        $data=$request->validate(['name'=>['required','string','max:120'],'email'=>['required','email','unique:users,email'],'password'=>['required','string','min:8'],'role'=>['required','in:user,admin,super_admin'],'plan'=>['required','exists:plans,slug']]);
        $data['plan_id']=Plan::where('slug',$data['plan'])->value('id');
        $data['password']=Hash::make($data['password']);$user=User::create($data);
        $user->profile()->create(['display_name'=>$user->name,'slug'=>str()->slug($user->name).'-'.$user->id]);
        $this->audit($request,'user.created',$user,[],$user->only(['name','email','role','plan']));return back()->with('status','User created.');
    }
    public function user(Request $request,User $user):RedirectResponse{
        $data=$request->validate(['role'=>['sometimes','in:user,admin,super_admin'],'plan'=>['sometimes','exists:plans,slug'],'is_active'=>['sometimes','boolean']]);
        DB::transaction(function () use ($request,$user,$data) {
            $locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $planChanged=false;
            if(isset($data['plan'])){
                $data['plan_id']=Plan::where('slug',$data['plan'])->firstOrFail()->id;
                $planChanged=(int)$data['plan_id']!==(int)$locked->plan_id;
            }
            $deactivating=$locked->is_active&&array_key_exists('is_active',$data)&&!$data['is_active'];
            if($planChanged||$deactivating)app(RecurringPlanBilling::class)->assertCanChange($locked);
            $old=$locked->only(['role','plan','plan_id','is_active']);
            $locked->update($data);
            $this->audit($request,'user.updated',$locked,$old,$locked->only(array_keys($old)));
        });
        return back()->with('status','User updated.');
    }
    public function product(Request $request,Product $product):RedirectResponse{
        $old=$product->only(['status','is_active']);
        $product->update($request->validate(['status'=>['required','in:active,pending_review,hidden,rejected'],'is_active'=>['sometimes','boolean']]));
        $this->audit($request,'product.moderated',$product,$old,$product->only(array_keys($old)));return back()->with('status','Product moderation saved.');
    }
    public function order(Request $request,Order $order):RedirectResponse{
        $old=$order->only(['status','payment_status','fulfillment_status']);
        $order->update($request->validate(['status'=>['sometimes','in:pending,confirmed,completed,cancelled,refunded'],'payment_status'=>['sometimes','in:pending,paid,failed,refunded'],'fulfillment_status'=>['sometimes','in:unfulfilled,processing,shipped,delivered']]));
        $this->audit($request,'order.updated',$order,$old,$order->only(array_keys($old)));return back()->with('status','Order updated.');
    }
    public function card(Request $request,ContactlessCard $card):RedirectResponse{
        $old=$card->only(['status','fulfillment_status']);
        $card->update($request->validate(['status'=>['sometimes','in:reserved,active,paused,blocked'],'fulfillment_status'=>['sometimes','in:ordered,printing,shipped,delivered']]));
        $this->audit($request,'card.updated',$card,$old,$card->only(array_keys($old)));return back()->with('status','Card updated.');
    }
    public function ticket(Request $request):RedirectResponse{
        $ticket=SupportTicket::create($request->validate(['user_id'=>['nullable','exists:users,id'],'subject'=>['required','string','max:180'],'description'=>['required','string','max:5000'],'category'=>['nullable','string','max:60'],'priority'=>['required','in:low,normal,high,urgent']]));
        $this->audit($request,'support.created',$ticket,[], $ticket->toArray());return back()->with('status','Support case created.');
    }
    public function updateTicket(Request $request,SupportTicket $ticket):RedirectResponse{
        $old=$ticket->only(['priority','status','assigned_to']);$ticket->update($request->validate(['priority'=>['sometimes','in:low,normal,high,urgent'],'status'=>['sometimes','in:open,in_progress,resolved,closed'],'assigned_to'=>['nullable','exists:users,id']]));
        $this->audit($request,'support.updated',$ticket,$old,$ticket->only(array_keys($old)));return back()->with('status','Support case updated.');
    }
    public function deleteUser(Request $request,User $user):RedirectResponse
    {
        abort_if($request->user()->is($user),422,'You cannot delete your own account.');
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($request,$user) {
                $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                app(\App\Services\RecurringPlanBilling::class)->cancelForAccountDeletion($locked);
                $old = $locked->only(['name','email','role']);
                $this->audit($request,'user.deleted',$locked,$old,[]);
                $locked->delete();
            });
        } catch (\Illuminate\Validation\ValidationException $error) { throw $error; }
        catch (\Throwable $error) { report($error); return back()->withErrors(['billing'=>'Paystack billing could not be stopped, so this account has not been deleted. Try again or contact support.']); }
        return back()->with('status','User deleted.');
    }
    public function deleteProduct(Request $request,Product $product):RedirectResponse{$old=$product->only(['name','status']);$this->audit($request,'product.deleted',$product,$old,[]);$product->delete();return back()->with('status','Product archived.');}
    public function deleteTicket(Request $request,SupportTicket $ticket):RedirectResponse{$old=$ticket->only(['number','subject']);$this->audit($request,'support.deleted',$ticket,$old,[]);$ticket->delete();return back()->with('status','Support case deleted.');}
    private function audit(Request $request,string $action,$model,array $old,array $new):void{AuditLog::create(['user_id'=>$request->user()->id,'action'=>$action,'auditable_type'=>$model::class,'auditable_id'=>$model->getKey(),'ip_address'=>$request->ip(),'user_agent'=>$request->userAgent(),'old_values'=>$old,'new_values'=>$new,'created_at'=>now()]);}
}
