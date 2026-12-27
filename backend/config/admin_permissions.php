<?php

/*
|--------------------------------------------------------------------------
| Admin panel role → permission matrix
|--------------------------------------------------------------------------
|
| The single place that decides what each panel role may do. Routes use the
| `permission:<name>` middleware and services use Admin::hasPermission().
| Cells marked "assumption" are pending product confirmation.
|
*/

return [

    'permissions' => [
        'read' => 'Dashboard, stats and read-only lists',
        'catalog.manage' => 'Create/update universities, courses, tiers, offices',
        'academic_years.manage' => 'Add academic years, rename, reorder, deactivate/reactivate them',
        'terms.manage' => 'Add terms and change their dates (when free courses open and end)',
        'batches.create' => 'Create/generate batches and export them for print',
        'batches.approve' => 'Approve large batches',
        'batches.deliver' => 'Deliver or disable a batch',
        'offices.collect' => 'Record a cash collection from an office',
        'offices.adjust' => 'Post a manual ledger adjustment for an office',
        'verifications.review' => 'Approve or reject student verification requests',
        'students.manual_credit' => 'Grant a manual course credit',
        'students.change_university' => "Correct a student's university",
        'students.card_visibility' => "Show or hide a student's card to patients",
        'reports.handle' => 'Act on patient reports',
        'contacts.handle' => 'See whom to contact on WhatsApp and mark them contacted',
        'fraud.review' => 'Review fraud alerts',
        'cards.lookup' => 'Card lookup and activation log',
        'task_images.remove' => 'Remove an inappropriate task photo',
        'admins.manage' => 'Manage panel users and roles',
    ],

    'roles' => [
        'super_admin' => [
            'read',
            'catalog.manage',
            'academic_years.manage',
            'terms.manage',
            'batches.create',
            'batches.approve',
            'batches.deliver',
            'offices.collect',
            'offices.adjust',
            'verifications.review',
            'students.manual_credit',
            'students.change_university',
            'students.card_visibility',
            'reports.handle',
            'contacts.handle',
            'fraud.review',
            'cards.lookup',
            'task_images.remove',
            'admins.manage',
        ],

        'auditor' => [
            'read',
            'batches.approve',          // assumption
            'offices.collect',          // assumption
            'offices.adjust',
            'verifications.review',
            'students.manual_credit',   // no cap
            'students.change_university',
            'students.card_visibility',
            'reports.handle',
            'contacts.handle',
            'fraud.review',
            'cards.lookup',
            'task_images.remove',
        ],

        'support' => [
            'read',
            'students.manual_credit',   // capped, see limits below
            'students.change_university',
            'reports.handle',
            'contacts.handle',
            'cards.lookup',
            'task_images.remove',
        ],
    ],

    // Shown next to each role in the panel-users screen (Arabic: the panel shows it as is).
    'role_descriptions' => [
        'super_admin' => 'صلاحيات كاملة: الإعداد (الجامعات والمقررات والفئات والمكاتب)، دفعات البطاقات، المالية، التوثيق، الدعم ومستخدمو اللوحة.',
        'auditor' => 'رقابة: يعتمد الدفعات الكبيرة، يسجّل دفعات المكاتب وتسوياتها، يراجع طلبات التوثيق وتنبيهات الاحتيال، ويقوم بأعمال الدعم دون حد للأرصدة اليدوية.',
        'support' => 'الدعم اليومي: البحث عن الطلاب والمرضى، الأرصدة اليدوية (حتى 2 لكل طالب)، تصحيح الجامعة، بلاغات المرضى، والبحث عن البطاقات.',
    ],

    'limits' => [
        // Max manual credits a role may grant to a single student (null = no cap).
        'manual_credits_per_student' => [
            'super_admin' => null,
            'auditor' => null,
            'support' => 2,
        ],
    ],

];
