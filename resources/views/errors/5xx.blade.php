@php($errorStatus=method_exists($exception,'getStatusCode') ? $exception->getStatusCode() : 500)
@include('errors.template',['status'=>$errorStatus,'label'=>'Service error','headline'=>'Halo hit some turbulence.','message'=>'Something unexpected happened on our side. Your information is safe; please try again shortly.'])
