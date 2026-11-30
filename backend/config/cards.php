<?php

return [

    /*
    | Secret key for HMAC-SHA256 hashing of activation and backup codes.
    | Generate once per environment and keep it out of git:
    |   php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
    | Changing or losing it invalidates every card that has not been activated yet.
    */
    'hash_key' => env('CARD_HASH_KEY'),

    // Batches with quantity >= this need approval (SA/AUD) before generation.
    'large_batch_threshold' => (int) env('LARGE_BATCH_THRESHOLD', 2000),

    'min_quantity' => 1,
    'max_quantity' => 10000,

    // Serials are PFX-NNNNNN, so a university can issue at most 999,999 cards.
    'serial_digits' => 6,

    // Rows per INSERT while generating a batch.
    'generation_chunk' => 500,

    // Activation code (hidden QR under the scratch layer): 24 chars ≈ 119 bits of entropy.
    'activation_code_length' => 24,

    // Backup code (typed by hand when the QR is unreadable): 12 chars ≈ 59 bits, shown as XXXX-XXXX-XXXX
    // (safe because the activation service rate-limits attempts).
    'backup_code_length' => 12,

    // Optional activation deadline, in days after the batch was delivered (null = no deadline).
    // Open product question; off by default.
    // Empty or 0 = off (an empty value must never mean "0 days", which would expire every card).
    'activation_deadline_days' => ((int) env('ACTIVATION_DEADLINE_DAYS')) ?: null,

    // Private disk holding the encrypted plaintext codes until export.
    'secrets_disk' => 'card_secrets',

    // Private disk holding the encrypted export file until it is downloaded.
    'exports_disk' => 'card_exports',

    // Minutes the one-time download link (and the export file) stay valid.
    'export_url_ttl' => 15,

    'export_formats' => ['CSV'], // PDF with QR codes comes later

];
