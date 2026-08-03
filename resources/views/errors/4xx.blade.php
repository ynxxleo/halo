@php($errorStatus=method_exists($exception,'getStatusCode') ? $exception->getStatusCode() : 400)
@include('errors.template',['status'=>$errorStatus,'label'=>'Request error','headline'=>'That path could not be completed.','message'=>'Halo could not complete this request. Check the address or information and try again.'])
