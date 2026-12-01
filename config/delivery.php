<?php

return [
    // false = drivers can complete a delivery without the customer's OTP
    // (temporary bypass for driver app 2.4). Defaults to true so any
    // environment without the variable still requires the OTP.
    'require_otp' => env('DELIVERY_REQUIRE_OTP', true),
];
