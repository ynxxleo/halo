<?php

return [
    'halo_ai' => ['driver' => env('HALO_AI_DRIVER', 'local')],
    'openai' => ['key' => env('OPENAI_API_KEY'), 'model' => env('OPENAI_MODEL', 'gpt-5.6-luna')],
    'payments' => ['driver' => env('PAYMENT_DRIVER', 'manual'), 'currency' => env('PLATFORM_CURRENCY', 'NGN')],
    'paystack'=>['public_key'=>env('PAYSTACK_PUBLIC_KEY'),'secret_key'=>env('PAYSTACK_SECRET_KEY'),'base_url'=>env('PAYSTACK_BASE_URL','https://api.paystack.co'),'minimum_withdrawal'=>(int)env('PAYSTACK_MINIMUM_WITHDRAWAL',1000)],
    'whatsapp'=>['token'=>env('WHATSAPP_ACCESS_TOKEN'),'phone_number_id'=>env('WHATSAPP_PHONE_NUMBER_ID'),'verify_token'=>env('WHATSAPP_VERIFY_TOKEN'),'app_secret'=>env('WHATSAPP_APP_SECRET'),'graph_version'=>env('WHATSAPP_GRAPH_VERSION','v23.0'),'otp_template'=>env('WHATSAPP_OTP_TEMPLATE','halo_login_otp'),'template_language'=>env('WHATSAPP_TEMPLATE_LANGUAGE','en_US')],
];
