<?php

return [
    'invitation_days' => (int) env('SANTA_INVITATION_DAYS', 60),
    'invitation_pepper' => env('SANTA_INVITATION_PEPPER'),
];
