<?php

return [
    'description_min' => 10,
    'description_max' => 1000,

    'images' => [
        'disk' => 'task_images',
        'max_per_task' => 5,
        'max_upload_kb' => 3072,
        'max_side_px' => 1600,
        // Refuse "decompression bombs": a tiny file that decodes into a huge bitmap.
        'max_source_pixels' => 40_000_000,
        // detected MIME type => stored extension (everything is re-encoded in the same format)
        'allowed_mimes' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
        'quality' => 85,
    ],

    // Patient directory: tasks shown on each doctor card in the list (the profile shows all).
    'card_tasks_limit' => 3,
    'directory_max_page_size' => 50,
];
