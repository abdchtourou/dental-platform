<?php

return [

    // Fixed list of rejection reasons; the student app will translate these codes.
    'rejection_reasons' => [
        'image_unclear',
        'name_mismatch',
        'university_mismatch',
        'document_expired',
    ],

    // What a student may upload (student app, POST /api/app/v1/verification).
    'student_document_types' => ['university_card', 'registration_slip'],
    'max_upload_kb' => 5120,
    // Detected (content-based) MIME type => extension used for the stored file.
    'allowed_mimes' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ],

    // Private disk holding uploaded ID documents (never served directly).
    'document_disk' => 'documents',

    // Minutes a signed document link stays valid.
    'document_url_ttl' => 5,

    // Shown next to the document in the review screen.
    'review_hint' => 'طابِق الاسم والجامعة والرقم الجامعي في الوثيقة مع ملف الطالب.',

];
