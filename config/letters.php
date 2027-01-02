<?php

return [
    // Signing with the USB DSC token (leave space, sign in Adobe, upload the signed PDF).
    // Turned off 2027-01-02: letters use the HR signature image. Set LETTERS_DSC=true in .env to bring it back.
    'dsc' => (bool) env('LETTERS_DSC', false),
];
